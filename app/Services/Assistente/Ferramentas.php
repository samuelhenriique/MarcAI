<?php

namespace App\Services\Assistente;

use App\Mail\DescricaoDoPrazo;
use App\Models\Agendamento;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Servico;
use App\Services\HorarioLivre;
use App\Services\HorariosLivres;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * O que o assistente pode fazer. Consultar é livre; agendar, cancelar e remarcar
 * viram só uma **proposta**, que o cliente confirma num botão (o modelo nunca confirma).
 */
final class Ferramentas
{
    public function __construct(private readonly HorariosLivres $horariosLivres) {}

    /**
     * Definições das ferramentas (o Claude converte para o formato da API).
     *
     * @return list<array{name: string, description: string, parametros: array<string, mixed>, obrigatorios: list<string>}>
     */
    public function definicoes(Contexto $contexto): array
    {
        $horarios = [
            'name' => 'ver_horarios',
            'description' => 'Lista os horários livres de um dia para um serviço. Sem profissional, mostra os horários em que qualquer profissional pode atender. Use sempre antes de propor um horário: nunca invente horários.',
            'parametros' => [
                'servico_id' => ['type' => 'integer', 'description' => 'O id do serviço (de ver_servicos).'],
                'data' => ['type' => 'string', 'description' => 'O dia, no formato AAAA-MM-DD.'],
                'profissional_id' => ['type' => 'integer', 'description' => 'Opcional: o id do profissional escolhido pelo cliente.'],
            ],
            'obrigatorios' => ['servico_id', 'data'],
        ];

        if ($contexto->peloLink()) {
            return [
                $horarios,
                [
                    'name' => 'propor_remarcacao',
                    'description' => 'Mostra ao cliente um botão para confirmar a mudança do agendamento dele para outro dia e horário (e, se ele quiser, outro profissional). Não remarca sozinho: só o botão confirma.',
                    'parametros' => [
                        'data' => ['type' => 'string', 'description' => 'O novo dia, AAAA-MM-DD.'],
                        'hora' => ['type' => 'string', 'description' => 'O novo horário, HH:MM, tirado de ver_horarios.'],
                        'profissional_id' => ['type' => 'integer', 'description' => 'Opcional: outro profissional.'],
                    ],
                    'obrigatorios' => ['data', 'hora'],
                ],
                [
                    'name' => 'propor_cancelamento',
                    'description' => 'Mostra ao cliente um botão para confirmar o cancelamento do agendamento dele. Não cancela sozinho: só o botão confirma.',
                    'parametros' => [],
                    'obrigatorios' => [],
                ],
            ];
        }

        return [
            [
                'name' => 'ver_servicos',
                'description' => 'Lista os serviços do negócio (id, nome, duração, preço, sinal) e os profissionais que fazem cada um.',
                'parametros' => [],
                'obrigatorios' => [],
            ],
            $horarios,
            [
                'name' => 'propor_agendamento',
                'description' => 'Quando já souber serviço, dia, horário livre, nome, e-mail e telefone do cliente, mostra a ele um resumo com um botão para confirmar. Não agenda sozinho: só o botão confirma.',
                'parametros' => [
                    'servico_id' => ['type' => 'integer'],
                    'data' => ['type' => 'string', 'description' => 'AAAA-MM-DD'],
                    'hora' => ['type' => 'string', 'description' => 'HH:MM, tirado de ver_horarios'],
                    'profissional_id' => ['type' => 'integer', 'description' => 'Opcional: só se o cliente escolheu um profissional.'],
                    'nome' => ['type' => 'string'],
                    'email' => ['type' => 'string'],
                    'telefone' => ['type' => 'string'],
                ],
                'obrigatorios' => ['servico_id', 'data', 'hora', 'nome', 'email', 'telefone'],
            ],
        ];
    }

    /**
     * Executa uma ferramenta. Retorna o texto para o modelo e, nas de proposta, a proposta.
     *
     * @param  array<string, mixed>  $entrada
     * @return array{resultado: string, erro: bool, proposta: array<string, mixed>|null}
     */
    public function executar(Contexto $contexto, string $nome, array $entrada): array
    {
        try {
            return match ($nome) {
                'ver_servicos' => $this->ok($this->verServicos($contexto)),
                'ver_horarios' => $this->ok($this->verHorarios($contexto, $entrada)),
                'propor_agendamento' => $this->proporAgendamento($contexto, $entrada),
                'propor_remarcacao' => $this->proporRemarcacao($contexto, $entrada),
                'propor_cancelamento' => $this->proporCancelamento($contexto),
                default => throw new EntradaInvalida("Ferramenta desconhecida: {$nome}."),
            };
        } catch (EntradaInvalida $erro) {
            return ['resultado' => $erro->getMessage(), 'erro' => true, 'proposta' => null];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function verServicos(Contexto $contexto): array
    {
        return $this->servicos($contexto)->map(fn (Servico $servico) => [
            'id' => $servico->id,
            'nome' => $servico->nome,
            'descricao' => $servico->descricao,
            'duracao_minutos' => $servico->duracao_minutos,
            'preco' => self::reais($servico->preco_centavos),
            'sinal' => $servico->cobraSinal() ? self::reais($servico->sinal_centavos) : null,
            'profissionais' => $this->profissionais($servico)->map(fn (Profissional $p) => ['id' => $p->id, 'nome' => $p->nome])->values()->all(),
        ])->values()->all();
    }

    /**
     * @param  array<string, mixed>  $entrada
     * @return array<string, mixed>
     */
    private function verHorarios(Contexto $contexto, array $entrada): array
    {
        $servico = $this->servicoDaConversa($contexto, $entrada);
        $profissional = $this->profissionalOpcional($servico, $entrada);
        $data = $this->dataValida($contexto, $entrada['data'] ?? null);
        $ignorar = $contexto->agendamento?->id;

        $inicios = $profissional
            ? $this->horariosLivres->doProfissional($profissional, $servico, $data->toDateString(), $ignorar)
            : array_map(fn (HorarioLivre $horario) => $horario->inicio, $this->horariosLivres->deQualquerProfissional($servico, $data->toDateString(), $ignorar));

        return [
            'data' => $data->toDateString(),
            'dia_da_semana' => $data->translatedFormat('l'),
            'servico' => $servico->nome,
            'profissional' => $profissional->nome ?? 'qualquer profissional',
            'horarios_livres' => array_map(fn (CarbonImmutable $inicio) => $inicio->format('H:i'), $inicios),
        ];
    }

    /**
     * @param  array<string, mixed>  $entrada
     * @return array{resultado: string, erro: bool, proposta: array<string, mixed>}
     */
    private function proporAgendamento(Contexto $contexto, array $entrada): array
    {
        $servico = $this->servicoDaConversa($contexto, $entrada);
        $profissional = $this->profissionalOpcional($servico, $entrada);
        $inicio = $this->horarioLivre($contexto, $servico, $profissional, $entrada);

        $validacao = Validator::make($entrada, [
            'nome' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'telefone' => ['required', 'string', 'max:20', 'regex:/^[0-9()+\-\s]{8,20}$/'],
        ]);

        if ($validacao->fails()) {
            throw new EntradaInvalida('Dados do cliente inválidos: '.implode(' ', $validacao->errors()->all()).' Peça ao cliente para corrigir.');
        }

        $proposta = [
            'tipo' => 'agendar',
            'servico_id' => $servico->id,
            'profissional_id' => $profissional?->id,
            'inicio' => $inicio->format('Y-m-d H:i'),
            'cliente' => [
                'nome' => trim((string) $entrada['nome']),
                'email' => trim((string) $entrada['email']),
                'telefone' => trim((string) $entrada['telefone']),
            ],
            'resumo' => array_values(array_filter([
                $servico->nome.' · '.self::reais($servico->preco_centavos),
                ucfirst($inicio->translatedFormat('l, d/m \à\s H:i')),
                'Com '.($profissional->nome ?? 'qualquer profissional livre'),
                $entrada['nome'].' · '.$entrada['email'].' · '.$entrada['telefone'],
                $servico->cobraSinal() ? 'Sinal de '.self::reais($servico->sinal_centavos).' pelo Mercado Pago, em até 30 minutos' : null,
            ])),
        ];

        return ['resultado' => self::AGUARDANDO_BOTAO, 'erro' => false, 'proposta' => $proposta];
    }

    /**
     * @param  array<string, mixed>  $entrada
     * @return array{resultado: string, erro: bool, proposta: array<string, mixed>}
     */
    private function proporRemarcacao(Contexto $contexto, array $entrada): array
    {
        $agendamento = $this->agendamentoAlteravel($contexto);
        $servico = $this->servicoDaConversa($contexto, $entrada);
        $profissional = $this->profissionalOpcional($servico, $entrada);
        $inicio = $this->horarioLivre($contexto, $servico, $profissional, $entrada);

        return ['resultado' => self::AGUARDANDO_BOTAO, 'erro' => false, 'proposta' => [
            'tipo' => 'remarcar',
            'agendamento_id' => $agendamento->id,
            'profissional_id' => $profissional?->id,
            'inicio' => $inicio->format('Y-m-d H:i'),
            'resumo' => [
                'Remarcar '.$servico->nome.' para '.$inicio->translatedFormat('l, d/m \à\s H:i'),
                'Com '.($profissional->nome ?? 'qualquer profissional livre'),
            ],
        ]];
    }

    /**
     * @return array{resultado: string, erro: bool, proposta: array<string, mixed>}
     */
    private function proporCancelamento(Contexto $contexto): array
    {
        $agendamento = $this->agendamentoAlteravel($contexto);
        $inicio = $agendamento->inicio->setTimezone($contexto->negocio->fuso_horario);

        return ['resultado' => self::AGUARDANDO_BOTAO, 'erro' => false, 'proposta' => [
            'tipo' => 'cancelar',
            'agendamento_id' => $agendamento->id,
            'resumo' => ['Cancelar o agendamento de '.$inicio->translatedFormat('l, d/m \à\s H:i')],
        ]];
    }

    private const AGUARDANDO_BOTAO = 'O resumo apareceu para o cliente com um botão "Confirmar". Peça para ele conferir e tocar no botão; você não consegue confirmar por ele e não deve dizer que já está feito.';

    /**
     * @return Collection<int, Servico>
     */
    private function servicos(Contexto $contexto): Collection
    {
        return Servico::withoutGlobalScope(EscopoDoNegocio::class)
            ->where('negocio_id', $contexto->negocio->id)
            ->ativos()
            ->whereIn('id', DB::table('profissional_servico')
                ->join('profissionais', 'profissionais.id', '=', 'profissional_servico.profissional_id')
                ->where('profissionais.ativo', true)
                ->select('profissional_servico.servico_id'))
            ->orderBy('nome')
            ->get()
            ->toBase();
    }

    /**
     * @return Collection<int, Profissional>
     */
    private function profissionais(Servico $servico): Collection
    {
        return Profissional::withoutGlobalScope(EscopoDoNegocio::class)
            ->where('negocio_id', $servico->negocio_id)
            ->ativos()
            ->whereIn('id', DB::table('profissional_servico')->where('servico_id', $servico->id)->select('profissional_id'))
            ->orderBy('nome')
            ->get()
            ->toBase();
    }

    /**
     * No link, o serviço é sempre o do agendamento; na página, um serviço ativo do negócio.
     *
     * @param  array<string, mixed>  $entrada
     */
    private function servicoDaConversa(Contexto $contexto, array $entrada): Servico
    {
        if ($contexto->agendamento) {
            return Servico::withoutGlobalScope(EscopoDoNegocio::class)->findOrFail($contexto->agendamento->servico_id);
        }

        $servico = $this->servicos($contexto)->firstWhere('id', (int) ($entrada['servico_id'] ?? 0));

        if (! $servico) {
            throw new EntradaInvalida('Serviço não encontrado. Use ver_servicos para ver os ids.');
        }

        return $servico;
    }

    /**
     * @param  array<string, mixed>  $entrada
     */
    private function profissionalOpcional(Servico $servico, array $entrada): ?Profissional
    {
        if (empty($entrada['profissional_id'])) {
            return null;
        }

        $profissional = $this->profissionais($servico)->firstWhere('id', (int) $entrada['profissional_id']);

        if (! $profissional) {
            throw new EntradaInvalida('Esse profissional não faz este serviço. Use ver_servicos para ver quem faz.');
        }

        return $profissional;
    }

    private function dataValida(Contexto $contexto, mixed $data): CarbonImmutable
    {
        $negocio = $contexto->negocio;
        $dia = is_string($data) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) === 1
            ? CarbonImmutable::createFromFormat('!Y-m-d', $data, $negocio->fuso_horario)
            : null;

        if (! $dia instanceof CarbonImmutable) {
            throw new EntradaInvalida('Data inválida. Use AAAA-MM-DD.');
        }

        $hoje = CarbonImmutable::now($negocio->fuso_horario)->startOfDay();
        $ultimo = $hoje->addDays($negocio->limite_dias_futuro);

        if ($dia->lt($hoje) || $dia->gt($ultimo)) {
            throw new EntradaInvalida("Só dá para agendar de {$hoje->format('d/m/Y')} até {$ultimo->format('d/m/Y')}.");
        }

        return $dia;
    }

    /**
     * O horário pedido precisa estar entre os livres de agora (com a regra de qualquer profissional).
     *
     * @param  array<string, mixed>  $entrada
     */
    private function horarioLivre(Contexto $contexto, Servico $servico, ?Profissional $profissional, array $entrada): CarbonImmutable
    {
        $livres = $this->verHorarios($contexto, [
            'servico_id' => $servico->id,
            'data' => $entrada['data'] ?? null,
            'profissional_id' => $profissional?->id,
        ]);

        $hora = is_string($entrada['hora'] ?? null) ? $entrada['hora'] : '';

        if (! in_array($hora, $livres['horarios_livres'], true)) {
            throw new EntradaInvalida("O horário {$hora} não está livre nesse dia. Livres: ".(implode(', ', $livres['horarios_livres']) ?: 'nenhum').'.');
        }

        return CarbonImmutable::createFromFormat('Y-m-d H:i', "{$livres['data']} {$hora}", $contexto->negocio->fuso_horario)
            ?: throw new EntradaInvalida('Horário inválido.');
    }

    private function agendamentoAlteravel(Contexto $contexto): Agendamento
    {
        $agendamento = $contexto->agendamento?->fresh();

        if (! $agendamento || ! $agendamento->podeSerAlteradoPeloCliente($contexto->negocio)) {
            throw new EntradaInvalida('Este agendamento não pode mais ser alterado pelo cliente (já passou do prazo, '
                .DescricaoDoPrazo::para($contexto->negocio->prazo_alteracao_minutos).', ou foi cancelado). Sugira falar com o negócio.');
        }

        return $agendamento;
    }

    /**
     * @param  array<mixed>  $dados
     * @return array{resultado: string, erro: bool, proposta: null}
     */
    private function ok(array $dados): array
    {
        return ['resultado' => (string) json_encode($dados, JSON_UNESCAPED_UNICODE), 'erro' => false, 'proposta' => null];
    }

    public static function reais(int $centavos): string
    {
        return 'R$ '.number_format($centavos / 100, 2, ',', '.');
    }
}

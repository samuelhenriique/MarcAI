<?php

namespace App\Services\Assistente;

use App\Exceptions\AgendamentoNaoPodeSerAlterado;
use App\Exceptions\HorarioIndisponivel;
use App\Mail\DescricaoDoPrazo;
use App\Models\Agendamento;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Servico;
use App\Services\AgendarHorario;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;

/**
 * A conversa com o cliente (ver docs/regras-de-negocio.md, seção 13).
 *
 * O histórico fica na sessão do visitante, nunca vem do navegador. O modelo consulta
 * serviços e horários sozinho; para agendar, cancelar ou remarcar, ele só monta uma
 * proposta, e quem executa é {@see confirmar()}, chamado pelo botão do cliente.
 *
 * @phpstan-type Mensagem array{role: string, content: string|list<array<string, mixed>>}
 * @phpstan-type Estado array{mensagens: list<Mensagem>, proposta: array<string, mixed>|null}
 */
final class AssistenteDeAgendamento
{
    /** Mensagens do cliente por conversa: protege o custo da API. */
    public const LIMITE_DE_MENSAGENS = 20;

    /** Chamadas ao modelo por mensagem do cliente (consultas seguidas de resposta). */
    private const LIMITE_DE_PASSOS = 6;

    public function __construct(
        private readonly ModeloDeLinguagem $modelo,
        private readonly Ferramentas $ferramentas,
        private readonly AgendarHorario $agendarHorario,
        private readonly Session $sessao,
    ) {}

    public function disponivel(): bool
    {
        return $this->modelo->configurado();
    }

    /**
     * Responde uma mensagem do cliente.
     *
     * @return array{mensagens: list<array{autor: string, texto: string}>, proposta: array<string, mixed>|null, limiteAtingido: bool}
     *
     * @throws AssistenteIndisponivel
     */
    public function conversar(Contexto $contexto, string $texto): array
    {
        $estado = $this->estado($contexto);

        if ($this->mensagensDoCliente($estado['mensagens']) >= self::LIMITE_DE_MENSAGENS) {
            return $this->paraTela($estado, limiteAtingido: true);
        }

        $mensagens = $estado['mensagens'];
        $mensagens[] = ['role' => 'user', 'content' => $texto];
        $proposta = null;

        for ($passo = 0; $passo < self::LIMITE_DE_PASSOS; $passo++) {
            $resposta = $this->modelo->responder($this->instrucoes($contexto), $mensagens, $this->ferramentas->definicoes($contexto));

            if ($resposta->motivoDeParada === 'refusal') {
                // A mensagem recusada não fica no histórico
                $mensagens = $estado['mensagens'];
                $mensagens[] = ['role' => 'user', 'content' => $texto];
                $mensagens[] = ['role' => 'assistant', 'content' => [['type' => 'text', 'text' => 'Desculpe, não posso ajudar com isso. Posso ajudar a agendar um horário?']]];
                break;
            }

            $mensagens[] = ['role' => 'assistant', 'content' => $resposta->blocos];
            $chamadas = $resposta->chamadasDeFerramenta();

            if ($resposta->motivoDeParada !== 'tool_use' || $chamadas === []) {
                break;
            }

            $resultados = [];
            foreach ($chamadas as $chamada) {
                $execucao = $this->ferramentas->executar($contexto, $chamada['name'], $chamada['input']);
                $proposta = $execucao['proposta'] ?? $proposta;
                $resultados[] = [
                    'type' => 'tool_result',
                    'toolUseID' => $chamada['id'],
                    'content' => $execucao['resultado'],
                    'isError' => $execucao['erro'],
                ];
            }
            $mensagens[] = ['role' => 'user', 'content' => $resultados];
        }

        // Passou do limite de passos sem responder: o cliente não fica sem retorno
        $ultima = $mensagens[array_key_last($mensagens)];
        if ($ultima['role'] !== 'assistant' || ! is_array($ultima['content']) || (new RespostaDoModelo(null, $ultima['content']))->texto() === '') {
            $mensagens[] = ['role' => 'assistant', 'content' => [['type' => 'text', 'text' => $proposta
                ? 'Confira o resumo abaixo e toque em "Confirmar" se estiver tudo certo.'
                : 'Desculpe, não consegui terminar agora. Pode repetir o que precisa, de um jeito mais simples?']]];
        }

        $estado['mensagens'] = $mensagens;
        // Uma proposta nova substitui a anterior; a antiga não vale mais
        $estado['proposta'] = $proposta;
        $this->sessao->put($contexto->chaveDaSessao(), $estado);

        return $this->paraTela($estado);
    }

    /**
     * O cliente tocou em "Confirmar": executa a proposta guardada na sessão, que
     * passa de novo por todas as regras de agendamento.
     *
     * @throws HorarioIndisponivel
     * @throws AgendamentoNaoPodeSerAlterado
     * @throws EntradaInvalida se não há proposta para confirmar
     */
    public function confirmar(Contexto $contexto): Agendamento
    {
        $estado = $this->estado($contexto);
        $proposta = $estado['proposta'];

        if (! is_array($proposta)) {
            throw new EntradaInvalida('Não há nada para confirmar. Peça de novo ao assistente.');
        }

        $agendamento = match ($proposta['tipo']) {
            'agendar' => $this->agendarHorario->executar(
                Servico::withoutGlobalScope(EscopoDoNegocio::class)->where('negocio_id', $contexto->negocio->id)->findOrFail((int) $proposta['servico_id']),
                $this->profissional($contexto, $proposta['profissional_id']),
                $this->inicio($contexto, $proposta['inicio']),
                $proposta['cliente'],
            ),
            'remarcar' => $this->agendarHorario->reagendar(
                $this->agendamentoDoLink($contexto),
                $this->profissional($contexto, $proposta['profissional_id']),
                $this->inicio($contexto, $proposta['inicio']),
            ),
            'cancelar' => $this->agendarHorario->cancelar($this->agendamentoDoLink($contexto)),
            default => throw new EntradaInvalida('Proposta desconhecida.'),
        };

        // Feito: a conversa recomeça do zero
        $this->sessao->forget($contexto->chaveDaSessao());

        return $agendamento;
    }

    public function recomecar(Contexto $contexto): void
    {
        $this->sessao->forget($contexto->chaveDaSessao());
    }

    /**
     * A conversa como a tela mostra (só os textos), para quando a página recarrega.
     *
     * @return array{mensagens: list<array{autor: string, texto: string}>, proposta: array<string, mixed>|null, limiteAtingido: bool}
     */
    public function conversaAtual(Contexto $contexto): array
    {
        return $this->paraTela($this->estado($contexto));
    }

    /**
     * @return Estado
     */
    private function estado(Contexto $contexto): array
    {
        $estado = $this->sessao->get($contexto->chaveDaSessao());

        if (! is_array($estado) || ! isset($estado['mensagens']) || ! is_array($estado['mensagens'])) {
            return ['mensagens' => [], 'proposta' => null];
        }

        // Só o servidor escreve este histórico (ver conversar())
        /** @var list<Mensagem> $mensagens */
        $mensagens = array_values($estado['mensagens']);

        return ['mensagens' => $mensagens, 'proposta' => is_array($estado['proposta'] ?? null) ? $estado['proposta'] : null];
    }

    /**
     * @param  Estado  $estado
     * @return array{mensagens: list<array{autor: string, texto: string}>, proposta: array<string, mixed>|null, limiteAtingido: bool}
     */
    private function paraTela(array $estado, bool $limiteAtingido = false): array
    {
        $tela = [];

        foreach ($estado['mensagens'] as $mensagem) {
            if ($mensagem['role'] === 'user' && is_string($mensagem['content'])) {
                $tela[] = ['autor' => 'cliente', 'texto' => $mensagem['content']];
            } elseif ($mensagem['role'] === 'assistant' && is_array($mensagem['content'])) {
                $texto = (new RespostaDoModelo(null, $mensagem['content']))->texto();

                if ($texto !== '') {
                    $tela[] = ['autor' => 'assistente', 'texto' => $texto];
                }
            }
        }

        return [
            'mensagens' => $tela,
            // Para a tela, só o resumo e o tipo; os dados ficam na sessão
            'proposta' => $estado['proposta'] ? ['tipo' => $estado['proposta']['tipo'], 'resumo' => $estado['proposta']['resumo']] : null,
            'limiteAtingido' => $limiteAtingido || $this->mensagensDoCliente($estado['mensagens']) >= self::LIMITE_DE_MENSAGENS,
        ];
    }

    /**
     * @param  list<Mensagem>  $mensagens
     */
    private function mensagensDoCliente(array $mensagens): int
    {
        return count(array_filter($mensagens, fn (array $m) => $m['role'] === 'user' && is_string($m['content'])));
    }

    private function instrucoes(Contexto $contexto): string
    {
        $negocio = $contexto->negocio;
        $agora = CarbonImmutable::now($negocio->fuso_horario);

        $instrucoes = <<<TEXTO
            Você é o assistente de agendamento de "{$negocio->nome}", no MarcAI. Converse em português do Brasil, com mensagens curtas e simpáticas, em texto simples: sem Markdown (nada de asteriscos, tabelas ou títulos), porque o chat mostra o texto como está.
            Agora são {$agora->translatedFormat('l, d/m/Y, H:i')} (fuso {$negocio->fuso_horario}).

            Regras:
            - Use as ferramentas para saber serviços, preços, profissionais e horários. Nunca invente nada disso, e só ofereça horários que ver_horarios mostrou.
            - Você não agenda, não cancela e não remarca sozinho. Quando tiver tudo, use a ferramenta de proposta: aparece um botão "Confirmar" para o cliente. Só o botão confirma; nunca diga que algo já foi feito.
            - Se o cliente mudar algo depois da proposta, faça uma proposta nova.
            - Só ajude com agendamentos neste negócio. Não fale de outros clientes nem de outros negócios.
            - Se não conseguir ajudar, sugira o formulário da página
            TEXTO;

        $instrucoes .= $negocio->telefone ? " ou o telefone {$negocio->telefone}.\n" : ".\n";

        if (! $contexto->agendamento) {
            return $instrucoes.<<<'TEXTO'

                Para propor um agendamento, você precisa de: serviço, dia, horário livre, nome, e-mail e telefone do cliente. Pergunte o que faltar, de pouco em pouco. Se o serviço cobrar sinal, avise que ele é pago pelo Mercado Pago depois de confirmar.
                Este chat não cancela nem remarca agendamentos: para isso, o cliente usa o link que recebeu por e-mail.
                TEXTO;
        }

        $agendamento = $contexto->agendamento->carregarDetalhes();
        $inicio = $agendamento->inicio->setTimezone($negocio->fuso_horario);
        $prazo = DescricaoDoPrazo::para($negocio->prazo_alteracao_minutos);
        $pode = $agendamento->podeSerAlteradoPeloCliente($negocio) ? 'Ainda dá para cancelar ou remarcar.' : 'Já não dá para cancelar nem remarcar por aqui.';

        return $instrucoes.<<<TEXTO

            O cliente {$agendamento->nomeDoCliente()} abriu o chat pelo link do agendamento dele:
            - {$agendamento->servicosReservados()->nome} (servico_id {$agendamento->servico_id}), {$inicio->translatedFormat('l, d/m/Y \à\s H:i')}, com {$agendamento->profissional->nome}. Situação: {$agendamento->status->rotulo()}.
            - O cliente pode cancelar ou remarcar {$prazo}. {$pode}
            Aqui você só cuida deste agendamento: remarcar (o serviço continua o mesmo) ou cancelar. Para um agendamento novo, ele usa a página do negócio.
            TEXTO;
    }

    private function profissional(Contexto $contexto, mixed $id): ?Profissional
    {
        return $id
            ? Profissional::withoutGlobalScope(EscopoDoNegocio::class)->where('negocio_id', $contexto->negocio->id)->findOrFail((int) $id)
            : null;
    }

    private function inicio(Contexto $contexto, string $inicio): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i', $inicio, $contexto->negocio->fuso_horario)
            ?: throw new EntradaInvalida('Horário inválido.');
    }

    private function agendamentoDoLink(Contexto $contexto): Agendamento
    {
        $agendamento = $contexto->agendamento?->fresh() ?? throw new EntradaInvalida('Este chat não altera agendamentos.');

        // As mesmas regras do link: só o que está ativo e dentro do prazo do negócio
        if (! $agendamento->podeSerAlteradoPeloCliente($contexto->negocio)) {
            throw new AgendamentoNaoPodeSerAlterado;
        }

        return $agendamento;
    }
}

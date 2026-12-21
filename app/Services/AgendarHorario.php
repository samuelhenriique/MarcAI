<?php

namespace App\Services;

use App\Enums\StatusAgendamento;
use App\Enums\StatusPagamento;
use App\Exceptions\AgendamentoNaoPodeSerAlterado;
use App\Exceptions\HorarioIndisponivel;
use App\Jobs\ReembolsarSinal;
use App\Jobs\SincronizarEventoGoogle;
use App\Mail\AgendamentoCancelado;
use App\Mail\AgendamentoConfirmado;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\ContaGoogle;
use App\Models\Negocio;
use App\Models\Pagamento;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Servico;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Cria, remarca e cancela agendamentos, e avisa o cliente por e-mail (pela fila).
 *
 * Proteção contra dois clientes no mesmo horário (ver docs/regras-de-negocio.md, seção 9):
 * 1. trava as linhas dos profissionais envolvidos (SELECT ... FOR UPDATE) dentro de uma transação;
 * 2. com a trava, calcula os horários livres de novo e confere se o escolhido continua livre;
 * 3. se mesmo assim dois pedidos passarem, a restrição de exclusão do PostgreSQL recusa o segundo.
 */
final class AgendarHorario
{
    /** Código do PostgreSQL para violação de restrição de exclusão. */
    private const VIOLACAO_DE_EXCLUSAO = '23P01';

    public function __construct(private readonly HorariosLivres $horariosLivres) {}

    /**
     * @param  Profissional|null  $profissional  null = qualquer profissional livre no horário
     * @param  CarbonImmutable  $inicio  o horário escolhido (qualquer fuso; é convertido para o do negócio)
     * @param  Cliente|array{nome: string, email: string, telefone: string}  $dadosDoCliente
     * @param  bool|null  $cobrarSinal  null mantém a regra pública. Só o dono escolhe no painel.
     *
     * @throws HorarioIndisponivel
     */
    public function executar(Servico|SelecaoServicos $servico, ?Profissional $profissional, CarbonImmutable $inicio, Cliente|array $dadosDoCliente, ?bool $cobrarSinal = null): Agendamento
    {
        $negocio = Negocio::query()->findOrFail($servico->negocio_id);
        $inicio = $inicio->setTimezone($negocio->fuso_horario);

        try {
            return DB::transaction(function () use ($negocio, $servico, $profissional, $inicio, $dadosDoCliente, $cobrarSinal) {
                $cobraSinal = $cobrarSinal ?? $servico->cobraSinal();

                $profissionalId = $profissional
                    ? $this->confirmarProfissional($servico, $profissional, $inicio)
                    : $this->escolherProfissional($negocio, $servico, $inicio);

                // Quem agenda pela página não comprova o e-mail: o cadastro só é criado, nunca
                // sobrescrito, e o nome e o telefone digitados ficam só neste agendamento.
                $cliente = $dadosDoCliente instanceof Cliente ? $dadosDoCliente : Cliente::withoutGlobalScope(EscopoDoNegocio::class)->firstOrCreate(
                    ['negocio_id' => $negocio->id, 'email' => mb_strtolower(trim($dadosDoCliente['email']))],
                    ['nome' => $dadosDoCliente['nome'], 'telefone' => $dadosDoCliente['telefone']],
                );
                if ($cliente->negocio_id !== $negocio->id) {
                    throw new \InvalidArgumentException('Cliente de outro negócio.');
                }

                $agendamento = Agendamento::create([
                    'negocio_id' => $negocio->id,
                    'profissional_id' => $profissionalId,
                    'servico_id' => $servico->id,
                    'itens' => $servico instanceof SelecaoServicos ? $servico->itens : null,
                    'cliente_id' => $cliente->id,
                    'nome_cliente' => $dadosDoCliente instanceof Cliente ? $cliente->nome : $dadosDoCliente['nome'],
                    'telefone_cliente' => $dadosDoCliente instanceof Cliente ? $cliente->telefone : $dadosDoCliente['telefone'],
                    // O banco guarda em UTC
                    'inicio' => $inicio->utc(),
                    'fim' => $inicio->addMinutes($servico->duracao_minutos)->utc(),
                    // Com sinal, o horário fica reservado até o pagamento ser aprovado
                    'status' => $cobraSinal ? StatusAgendamento::Pendente : StatusAgendamento::Confirmado,
                    ...$this->lembretesJaPassados($inicio),
                ]);

                if ($cobraSinal) {
                    // A confirmação (e-mail e Google) só sai quando o sinal for pago
                    Pagamento::create([
                        'agendamento_id' => $agendamento->id,
                        'valor_centavos' => $servico->sinal_centavos,
                        'expira_em' => now()->addMinutes(Pagamento::MINUTOS_PARA_PAGAR),
                    ]);

                    return $agendamento;
                }

                // Vai pela fila, só depois que a transação for gravada
                Mail::to($cliente->email)->send(new AgendamentoConfirmado($agendamento));
                $this->sincronizarGoogle($agendamento);

                return $agendamento;
            });
        } catch (QueryException $erro) {
            throw $this->traduzirSobreposicao($erro);
        }
    }

    /**
     * Muda o dia, o horário e, se o cliente quiser, o profissional. O serviço continua o mesmo
     * e o link (token) também.
     *
     * @param  Profissional|null  $profissional  null = qualquer profissional livre no horário
     *
     * @throws HorarioIndisponivel
     * @throws AgendamentoNaoPodeSerAlterado se já foi cancelado ou já aconteceu
     */
    public function reagendar(Agendamento $agendamento, ?Profissional $profissional, CarbonImmutable $inicio): Agendamento
    {
        $negocio = Negocio::query()->findOrFail($agendamento->negocio_id);
        $servico = $agendamento->servicosParaRemarcar();
        $inicio = $inicio->setTimezone($negocio->fuso_horario);

        try {
            return DB::transaction(function () use ($agendamento, $negocio, $servico, $profissional, $inicio) {
                $atual = $this->travarAgendamento($agendamento);

                // O horário atual não conta como ocupado: o cliente pode ir para um horário que encosta nele
                $profissionalId = $profissional
                    ? $this->confirmarProfissional($servico, $profissional, $inicio, $atual->id)
                    : $this->escolherProfissional($negocio, $servico, $inicio, $atual->id);

                $atual->update([
                    'profissional_id' => $profissionalId,
                    'inicio' => $inicio->utc(),
                    'fim' => $inicio->addMinutes($servico->duracao_minutos)->utc(),
                    // O status não muda: quem ainda não pagou o sinal continua pendente
                    // Horário novo: os lembretes voltam a valer e a presença precisa ser confirmada de novo
                    'presenca_confirmada_em' => null,
                    ...$this->lembretesJaPassados($inicio),
                ]);

                if ($atual->status === StatusAgendamento::Confirmado) {
                    Mail::to($this->emailDoCliente($atual))->send(new AgendamentoConfirmado($atual, reagendado: true));
                    $this->sincronizarGoogle($atual);
                }

                return $atual;
            });
        } catch (QueryException $erro) {
            throw $this->traduzirSobreposicao($erro);
        }
    }

    /**
     * Cancela o agendamento e libera o horário. O cliente recebe um e-mail avisando.
     *
     * @param  bool  $peloNegocio  true quando quem cancela é o dono, pelo painel
     * @param  bool  $semSinal  true quando a reserva venceu sem o pagamento do sinal
     *
     * @throws AgendamentoNaoPodeSerAlterado se já foi cancelado ou já aconteceu
     */
    public function cancelar(Agendamento $agendamento, bool $peloNegocio = false, bool $semSinal = false): Agendamento
    {
        return DB::transaction(function () use ($agendamento, $peloNegocio, $semSinal) {
            $atual = $this->travarAgendamento($agendamento);
            $atual->update(['status' => StatusAgendamento::Cancelado]);

            $pagamento = Pagamento::query()->where('agendamento_id', $atual->id)->lockForUpdate()->first();

            if ($pagamento?->status === StatusPagamento::Aguardando) {
                $pagamento->update(['status' => $semSinal ? StatusPagamento::Expirado : StatusPagamento::Cancelado]);
            } elseif ($pagamento?->status === StatusPagamento::Aprovado) {
                // Quem cancela dentro do prazo (ou é cancelado pelo negócio) recebe o sinal de volta
                ReembolsarSinal::dispatch($pagamento->id);
            }

            Mail::to($this->emailDoCliente($atual))->send(new AgendamentoCancelado($atual, $peloNegocio, $semSinal));
            $this->sincronizarGoogle($atual);

            return $atual;
        });
    }

    /**
     * O sinal foi aprovado: o agendamento pendente vira confirmado, e só agora o cliente
     * recebe a confirmação por e-mail e o evento vai para o Google.
     *
     * Retorna false se o agendamento não está mais pendente (foi cancelado ou a reserva
     * venceu antes do pagamento chegar).
     */
    public function confirmarPagamento(Agendamento $agendamento): bool
    {
        return DB::transaction(function () use ($agendamento) {
            $atual = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)
                ->whereKey($agendamento->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($atual->status !== StatusAgendamento::Pendente) {
                return $atual->status === StatusAgendamento::Confirmado;
            }

            $atual->update(['status' => StatusAgendamento::Confirmado]);

            Mail::to($this->emailDoCliente($atual))->send(new AgendamentoConfirmado($atual));
            $this->sincronizarGoogle($atual);

            return true;
        });
    }

    /**
     * Leva a mudança para o Google Calendar (pela fila, depois da transação), se o
     * profissional tiver conta conectada ou o agendamento já tiver um evento lá.
     */
    private function sincronizarGoogle(Agendamento $agendamento): void
    {
        if ($agendamento->google_evento_id !== null || ContaGoogle::doProfissional($agendamento->profissional_id)) {
            SincronizarEventoGoogle::dispatch($agendamento->id);
        }
    }

    /**
     * Lembretes cuja hora já passou quando o horário foi marcado ficam como enviados:
     * quem marca para daqui a 3 horas não recebe o "lembrete de 24 horas" logo em seguida.
     *
     * @return array{lembrete_24h_enviado_em: CarbonImmutable|null, lembrete_2h_enviado_em: CarbonImmutable|null}
     */
    private function lembretesJaPassados(CarbonImmutable $inicio): array
    {
        $agora = CarbonImmutable::now();

        return [
            'lembrete_24h_enviado_em' => $inicio->lte($agora->addHours(24)) ? $agora : null,
            'lembrete_2h_enviado_em' => $inicio->lte($agora->addHours(2)) ? $agora : null,
        ];
    }

    /**
     * Trava o agendamento até o fim da transação e confere se ele ainda pode mudar
     * (dois cliques ao mesmo tempo não cancelam ou remarcam duas vezes).
     */
    private function travarAgendamento(Agendamento $agendamento): Agendamento
    {
        $atual = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)
            ->whereKey($agendamento->id)
            ->lockForUpdate()
            ->firstOrFail();

        if (! $atual->status->podeSerAlterado()) {
            throw new AgendamentoNaoPodeSerAlterado;
        }

        return $atual;
    }

    private function emailDoCliente(Agendamento $agendamento): string
    {
        return Cliente::withoutGlobalScope(EscopoDoNegocio::class)->findOrFail($agendamento->cliente_id)->email;
    }

    /**
     * A restrição de exclusão do PostgreSQL vira o mesmo erro de "horário ocupado".
     */
    private function traduzirSobreposicao(QueryException $erro): \Throwable
    {
        return $erro->getCode() === self::VIOLACAO_DE_EXCLUSAO ? new HorarioIndisponivel : $erro;
    }

    /**
     * Com um profissional escolhido: trava a agenda dele e confere se o horário continua livre.
     */
    private function confirmarProfissional(Servico|SelecaoServicos $servico, Profissional $profissional, CarbonImmutable $inicio, ?int $ignorarAgendamento = null): int
    {
        $this->travarAgendaDe(
            Profissional::withoutGlobalScope(EscopoDoNegocio::class)->whereKey($profissional->id),
        );

        $livres = $this->horariosLivres->doProfissional($profissional, $servico, $inicio->format('Y-m-d'), $ignorarAgendamento);

        foreach ($livres as $livre) {
            if ($livre->equalTo($inicio)) {
                return $profissional->id;
            }
        }

        throw new HorarioIndisponivel;
    }

    /**
     * "Qualquer profissional": trava a agenda de todos que fazem o serviço e escolhe
     * o primeiro livre no horário (pela ordem de cadastro).
     */
    private function escolherProfissional(Negocio $negocio, Servico|SelecaoServicos $servico, CarbonImmutable $inicio, ?int $ignorarAgendamento = null): int
    {
        $this->travarAgendaDe(
            Profissional::withoutGlobalScope(EscopoDoNegocio::class)
                ->where('negocio_id', $negocio->id)
                ->whereIn('id', SelecaoServicos::profissionais($servico)),
        );

        foreach ($this->horariosLivres->deQualquerProfissional($servico, $inicio->format('Y-m-d'), $ignorarAgendamento) as $horario) {
            if ($horario->inicio->equalTo($inicio) && $horario->profissionais !== []) {
                return $horario->profissionais[0];
            }
        }

        throw new HorarioIndisponivel;
    }

    /**
     * Trava as linhas dos profissionais até o fim da transação. Sempre na mesma ordem (por id),
     * para dois pedidos ao mesmo tempo não travarem um ao outro.
     *
     * @param  Builder<Profissional>  $profissionais
     */
    private function travarAgendaDe(Builder $profissionais): void
    {
        $profissionais->orderBy('id')->lockForUpdate()->get(['id']);
    }
}

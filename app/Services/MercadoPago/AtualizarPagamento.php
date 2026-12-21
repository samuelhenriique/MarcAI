<?php

namespace App\Services\MercadoPago;

use App\Enums\StatusAgendamento;
use App\Enums\StatusPagamento;
use App\Jobs\ReembolsarSinal;
use App\Models\Agendamento;
use App\Models\Pagamento;
use App\Models\Scopes\EscopoDoNegocio;
use App\Services\AgendarHorario;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;

/**
 * Aplica ao sinal e ao agendamento o que a API do Mercado Pago diz sobre um pagamento.
 * Chamado pela notificação (webhook), pela volta do checkout e antes de a reserva vencer.
 */
final class AtualizarPagamento
{
    public function __construct(
        private readonly MercadoPago $mercadoPago,
        private readonly AgendarHorario $agendarHorario,
    ) {}

    /**
     * @param  array<string, mixed>  $dados  o pagamento como a API do Mercado Pago devolve
     * @return Pagamento|null o sinal a que o pagamento se refere, ou null se não for nosso
     */
    public function aplicar(array $dados): ?Pagamento
    {
        $referencia = $dados['external_reference'] ?? null;

        if (! is_string($referencia) || preg_match('/^marcai-(\d+)$/', $referencia, $partes) !== 1) {
            return null;
        }

        $agendamentoId = Pagamento::query()->whereKey((int) $partes[1])->value('agendamento_id');

        if ($agendamentoId === null) {
            return null;
        }

        // Pagamento e reserva mudam juntos, na mesma transação. As travas seguem a ordem do
        // cancelamento (agendamento, depois pagamento), para os dois nunca se esperarem.
        return DB::transaction(function () use ($dados, $partes, $agendamentoId) {
            $agendamento = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->whereKey($agendamentoId)->lockForUpdate()->firstOrFail();
            $pagamento = Pagamento::query()->whereKey((int) $partes[1])->lockForUpdate()->firstOrFail();

            $status = $dados['status'] ?? null;
            $acabouDeAprovar = false;

            if ($status === 'approved' && $this->valorConfere($dados, $pagamento)
                && in_array($pagamento->status, [StatusPagamento::Aguardando, StatusPagamento::Expirado, StatusPagamento::Cancelado], true)) {
                $pagamento->update([
                    'status' => StatusPagamento::Aprovado,
                    'mp_pagamento_id' => (string) $dados['id'],
                    // A hora em que o cliente pagou, não a em que o aviso chegou
                    'pago_em' => $this->horaDaAprovacao($dados),
                ]);
                $acabouDeAprovar = true;
            } elseif (in_array($status, ['refunded', 'charged_back'], true) && $pagamento->status === StatusPagamento::Aprovado) {
                // Devolvido fora do MarcAI (pelo painel do Mercado Pago, ou contestação)
                $pagamento->update(['status' => StatusPagamento::Reembolsado, 'reembolsado_em' => now()]);
            }

            $this->acertarReserva($agendamento, $pagamento, $acabouDeAprovar);

            return $pagamento->refresh();
        });
    }

    /**
     * Confere de novo um sinal aprovado cuja reserva ficou pendente (o processo parou no meio,
     * antes desta correção ou por uma falha do banco). Usado pelo comando pagamentos:expirar.
     */
    public function acertar(Pagamento $pagamento): void
    {
        DB::transaction(function () use ($pagamento) {
            $agendamento = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->whereKey($pagamento->agendamento_id)->lockForUpdate()->firstOrFail();
            $atual = Pagamento::query()->whereKey($pagamento->id)->lockForUpdate()->firstOrFail();

            $this->acertarReserva($agendamento, $atual, false);
        });
    }

    /**
     * Com o sinal aprovado, a reserva pendente é confirmada se o pagamento saiu até o fim do
     * prazo (inclusive); depois disso, ela é cancelada e o sinal volta. Se a reserva já
     * tinha sido cancelada quando o pagamento chegou, o sinal também volta.
     */
    private function acertarReserva(Agendamento $agendamento, Pagamento $pagamento, bool $acabouDeAprovar): void
    {
        if ($pagamento->status !== StatusPagamento::Aprovado) {
            return;
        }

        if ($agendamento->status === StatusAgendamento::Pendente) {
            $noPrazo = ($pagamento->pago_em ?? now())->lte($pagamento->expira_em);

            if ($noPrazo) {
                $this->agendarHorario->confirmarPagamento($agendamento);
            } else {
                // Cancela a reserva; com o sinal aprovado, o cancelamento já manda devolver
                $this->agendarHorario->cancelar($agendamento, semSinal: true);
            }

            return;
        }

        if ($acabouDeAprovar && $agendamento->status !== StatusAgendamento::Confirmado) {
            ReembolsarSinal::dispatch($pagamento->id);
        }
    }

    /**
     * A data de aprovação que o Mercado Pago informa. Sem ela, ou se vier no futuro
     * (relógio errado), vale a hora em que o aviso chegou.
     *
     * @param  array<string, mixed>  $dados
     */
    private function horaDaAprovacao(array $dados): CarbonImmutable
    {
        $agora = CarbonImmutable::now();
        $data = $dados['date_approved'] ?? null;

        if (! is_string($data) || $data === '') {
            return $agora;
        }

        try {
            $aprovado = CarbonImmutable::parse($data);
        } catch (InvalidFormatException) {
            return $agora;
        }

        return $aprovado->gt($agora) ? $agora : $aprovado;
    }

    /**
     * Consulta o Mercado Pago pelo último pagamento deste sinal, para quando a notificação não chegou.
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    public function conferir(Pagamento $pagamento): Pagamento
    {
        $dados = $this->mercadoPago->ultimoPagamentoDe($pagamento);

        return ($dados ? $this->aplicar($dados) : null) ?? $pagamento->refresh();
    }

    /**
     * A reserva venceu: confere uma última vez no Mercado Pago e, sem pagamento aprovado,
     * cancela o agendamento e libera o horário.
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    public function expirar(Pagamento $pagamento): void
    {
        $this->expirarSemConferir($this->conferir($pagamento));
    }

    /**
     * Cancela a reserva vencida sem perguntar ao Mercado Pago (quando ele não responde).
     */
    public function expirarSemConferir(Pagamento $pagamento): void
    {
        if ($pagamento->refresh()->status !== StatusPagamento::Aguardando) {
            return;
        }

        $agendamento = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->findOrFail($pagamento->agendamento_id);

        if ($agendamento->status === StatusAgendamento::Pendente) {
            $this->agendarHorario->cancelar($agendamento, semSinal: true);
        } else {
            $pagamento->update(['status' => StatusPagamento::Expirado]);
        }
    }

    /**
     * O valor pago precisa ser o do sinal, em reais.
     *
     * @param  array<string, mixed>  $dados
     */
    private function valorConfere(array $dados, Pagamento $pagamento): bool
    {
        $valor = $dados['transaction_amount'] ?? null;

        return ($dados['currency_id'] ?? 'BRL') === 'BRL'
            && is_numeric($valor)
            && (int) round((float) $valor * 100) >= $pagamento->valor_centavos;
    }
}

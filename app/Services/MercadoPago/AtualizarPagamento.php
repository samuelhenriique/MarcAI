<?php

namespace App\Services\MercadoPago;

use App\Enums\StatusAgendamento;
use App\Enums\StatusPagamento;
use App\Jobs\ReembolsarSinal;
use App\Models\Agendamento;
use App\Models\Pagamento;
use App\Models\Scopes\EscopoDoNegocio;
use App\Services\AgendarHorario;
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

        $confirmar = false;

        $pagamento = DB::transaction(function () use ($dados, $partes, &$confirmar) {
            $pagamento = Pagamento::query()->whereKey((int) $partes[1])->lockForUpdate()->first();

            if (! $pagamento) {
                return null;
            }

            $status = $dados['status'] ?? null;

            if ($status === 'approved' && $this->valorConfere($dados, $pagamento)
                && in_array($pagamento->status, [StatusPagamento::Aguardando, StatusPagamento::Expirado, StatusPagamento::Cancelado], true)) {
                $pagamento->update([
                    'status' => StatusPagamento::Aprovado,
                    'mp_pagamento_id' => (string) $dados['id'],
                    'pago_em' => now(),
                ]);
                $confirmar = true;
            } elseif (in_array($status, ['refunded', 'charged_back'], true) && $pagamento->status === StatusPagamento::Aprovado) {
                // Devolvido fora do MarcAI (pelo painel do Mercado Pago, ou contestação)
                $pagamento->update(['status' => StatusPagamento::Reembolsado, 'reembolsado_em' => now()]);
            }

            return $pagamento;
        });

        if ($pagamento && $confirmar) {
            $agendamento = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->findOrFail($pagamento->agendamento_id);

            // Pagou depois de a reserva vencer (ou de cancelar): o horário pode já ser de outro, então devolve
            if (! $this->agendarHorario->confirmarPagamento($agendamento)) {
                ReembolsarSinal::dispatch($pagamento->id);
            }
        }

        return $pagamento?->refresh();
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

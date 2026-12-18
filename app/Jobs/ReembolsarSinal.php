<?php

namespace App\Jobs;

use App\Enums\StatusPagamento;
use App\Models\Pagamento;
use App\Services\MercadoPago\MercadoPago;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;

/**
 * Devolve o sinal pelo Mercado Pago (agendamento cancelado depois de pago, ou pagamento
 * que chegou depois de a reserva vencer).
 */
class ReembolsarSinal implements ShouldQueue
{
    use Queueable;

    /** Tenta de novo se o Mercado Pago estiver fora do ar, com 1, 5 e 30 minutos de espera. */
    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 300, 1800];

    public function __construct(public readonly int $pagamentoId)
    {
        $this->afterCommit();
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("sinal-{$this->pagamentoId}"))->releaseAfter(10)->expireAfter(120)];
    }

    public function handle(MercadoPago $mercadoPago): void
    {
        DB::transaction(function () use ($mercadoPago) {
            $pagamento = Pagamento::query()->whereKey($this->pagamentoId)->lockForUpdate()->first();

            if ($pagamento?->status !== StatusPagamento::Aprovado || $pagamento->mp_pagamento_id === null) {
                return;
            }

            // A chave de idempotência evita devolver duas vezes se este job rodar de novo
            $mercadoPago->reembolsar($pagamento->mp_pagamento_id);

            $pagamento->update(['status' => StatusPagamento::Reembolsado, 'reembolsado_em' => now()]);
        });
    }
}

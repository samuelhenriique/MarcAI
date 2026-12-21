<?php

namespace App\Console\Commands;

use App\Enums\StatusAgendamento;
use App\Enums\StatusPagamento;
use App\Models\Agendamento;
use App\Models\Pagamento;
use App\Models\Scopes\EscopoDoNegocio;
use App\Services\MercadoPago\AtualizarPagamento;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

#[Signature('pagamentos:expirar')]
#[Description('Cancela os agendamentos cujo sinal não foi pago no prazo e libera os horários')]
class ExpirarReservas extends Command
{
    /**
     * Se o Mercado Pago não responder, espera até este tanto depois do prazo antes de cancelar
     * sem conferir (um pagamento aprovado que chegar depois é devolvido).
     */
    private const TOLERANCIA_MINUTOS = 10;

    public function handle(AtualizarPagamento $atualizar): int
    {
        $vencidos = Pagamento::query()
            ->where('status', StatusPagamento::Aguardando)
            ->where('expira_em', '<=', now())
            ->orderBy('expira_em')
            ->get();

        $cancelados = 0;

        foreach ($vencidos as $pagamento) {
            try {
                $atualizar->expirar($pagamento);
            } catch (ConnectionException|RequestException $erro) {
                report($erro);

                if ($pagamento->expira_em->gt(now()->subMinutes(self::TOLERANCIA_MINUTOS))) {
                    continue;
                }

                $atualizar->expirarSemConferir($pagamento);
            }

            if ($pagamento->refresh()->status === StatusPagamento::Expirado) {
                $cancelados++;
            }
        }

        // Sinal aprovado com a reserva ainda pendente (o processo parou no meio): acerta
        $presos = Pagamento::query()
            ->where('status', StatusPagamento::Aprovado)
            ->whereIn('agendamento_id', Agendamento::withoutGlobalScope(EscopoDoNegocio::class)
                ->where('status', StatusAgendamento::Pendente)
                ->select('id'))
            ->get();

        foreach ($presos as $pagamento) {
            $atualizar->acertar($pagamento);
        }

        $this->info("Reservas canceladas por falta de sinal: {$cancelados}.");

        if ($presos->isNotEmpty()) {
            $this->info("Sinais aprovados com a reserva pendente, acertados: {$presos->count()}.");
        }

        return self::SUCCESS;
    }
}

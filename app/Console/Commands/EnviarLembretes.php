<?php

namespace App\Console\Commands;

use App\Enums\StatusAgendamento;
use App\Jobs\EnviarLembrete;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Scopes\EscopoDoNegocio;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Roda a cada 5 minutos pelo agendador (routes/console.php). Coloca na fila os lembretes
 * que chegaram na hora:
 *
 * - 24 horas antes, com os botões de confirmar presença e cancelar;
 * - 2 horas antes, só o aviso.
 *
 * Cada lembrete é marcado como enviado (de forma atômica) antes de entrar na fila, então
 * duas execuções ao mesmo tempo não mandam o mesmo lembrete duas vezes. Agendamentos
 * marcados em cima da hora já nascem com o lembrete marcado (ver AgendarHorario).
 */
#[Signature('lembretes:enviar')]
#[Description('Coloca na fila os lembretes de 24 e 2 horas antes pelo Telegram')]
class EnviarLembretes extends Command
{
    public function handle(): int
    {
        $agora = now()->utc();

        $de24h = $this->separar('lembrete_24h_enviado_em', $agora->addHours(2), $agora->addHours(24), EnviarLembrete::DE_24H);
        $de2h = $this->separar('lembrete_2h_enviado_em', $agora, $agora->addHours(2), EnviarLembrete::DE_2H);

        $this->info("Lembretes na fila: {$de24h} de 24 horas e {$de2h} de 2 horas.");

        return self::SUCCESS;
    }

    /**
     * Agendamentos ativos de clientes com Telegram, com início em (depois, ate], ainda sem esse lembrete.
     */
    private function separar(string $coluna, \DateTimeInterface $depoisDe, \DateTimeInterface $ate, string $tipo): int
    {
        $ids = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)
            ->whereIn('status', [StatusAgendamento::Pendente, StatusAgendamento::Confirmado])
            ->whereNull($coluna)
            ->where('inicio', '>', $depoisDe)
            ->where('inicio', '<=', $ate)
            ->whereIn('cliente_id', Cliente::withoutGlobalScope(EscopoDoNegocio::class)->whereNotNull('telegram_chat_id')->select('id'))
            ->pluck('id');

        $naFila = 0;

        foreach ($ids as $id) {
            // Só quem conseguir marcar coloca na fila
            $marcou = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)
                ->whereKey($id)
                ->whereNull($coluna)
                ->update([$coluna => now()]);

            if ($marcou === 1) {
                EnviarLembrete::dispatch((int) $id, $tipo);
                $naFila++;
            }
        }

        return $naFila;
    }
}

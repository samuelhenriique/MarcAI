<?php

namespace App\Jobs;

use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Scopes\EscopoDoNegocio;
use App\Services\Telegram\Mensagens;
use App\Services\Telegram\Telegram;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Envia um lembrete pelo Telegram. O comando lembretes:enviar já marcou o lembrete como
 * enviado antes de colocar este job na fila, então ele nunca sai duas vezes.
 */
class EnviarLembrete implements ShouldQueue
{
    use Queueable;

    public const DE_24H = '24h';

    public const DE_2H = '2h';

    /** Tenta de novo se o Telegram estiver fora do ar, com 1 e 5 minutos de espera. */
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(
        public readonly int $agendamentoId,
        public readonly string $tipo,
    ) {}

    public function handle(Telegram $telegram): void
    {
        $agendamento = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->find($this->agendamentoId)?->carregarDetalhes();

        // Cancelado ou desvinculado depois de entrar na fila: não manda nada
        if (! $agendamento || ! $agendamento->status->podeSerAlterado() || ! $agendamento->cliente->temTelegram()) {
            return;
        }

        /** @var string $chatId */
        $chatId = $agendamento->cliente->telegram_chat_id;

        $resposta = $this->tipo === self::DE_24H
            ? $telegram->enviarMensagem($chatId, Mensagens::lembrete24h($agendamento), Mensagens::botoesDoLembrete($agendamento))
            : $telegram->enviarMensagem($chatId, Mensagens::lembrete2h($agendamento));

        // O cliente bloqueou o bot: desvincula, para não tentar de novo nos próximos
        if ($resposta->status() === Telegram::BLOQUEADO) {
            Cliente::withoutGlobalScope(EscopoDoNegocio::class)
                ->whereKey($agendamento->cliente_id)
                ->update(['telegram_chat_id' => null, 'telegram_vinculado_em' => null]);

            return;
        }

        $resposta->throw();
    }
}

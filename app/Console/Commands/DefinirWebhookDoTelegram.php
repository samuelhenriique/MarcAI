<?php

namespace App\Console\Commands;

use App\Services\Telegram\Telegram;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Em produção: diz ao Telegram para mandar as mensagens do bot para /telegram/webhook,
 * com o segredo de TELEGRAM_WEBHOOK_SECRET.
 */
#[Signature('telegram:webhook {--remover : Desliga o webhook}')]
#[Description('Liga (ou desliga) o webhook do bot do Telegram neste endereço (APP_URL)')]
class DefinirWebhookDoTelegram extends Command
{
    public function handle(Telegram $telegram): int
    {
        if (! $telegram->configurado()) {
            $this->error('Configure TELEGRAM_BOT_TOKEN e TELEGRAM_BOT_USERNAME no .env.');

            return self::FAILURE;
        }

        if ($this->option('remover')) {
            $telegram->removerWebhook();
            $this->info('Webhook removido.');

            return self::SUCCESS;
        }

        $segredo = config('services.telegram.webhook_secret');

        if (! is_string($segredo) || ! preg_match('/^[A-Za-z0-9_-]{16,256}$/', $segredo)) {
            $this->error('Configure TELEGRAM_WEBHOOK_SECRET no .env (16 a 256 letras, números, _ ou -).');

            return self::FAILURE;
        }

        $url = route('telegram.webhook');

        if (! str_starts_with($url, 'https://')) {
            $this->error("O Telegram só aceita webhook em https. Endereço atual: {$url}. Localmente, use php artisan telegram:ouvir.");

            return self::FAILURE;
        }

        $telegram->definirWebhook($url, $segredo);
        $this->info("Webhook ligado em {$url}.");

        return self::SUCCESS;
    }
}

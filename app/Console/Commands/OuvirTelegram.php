<?php

namespace App\Console\Commands;

use App\Services\Telegram\ProcessarAtualizacao;
use App\Services\Telegram\Telegram;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Para o ambiente local, onde o Telegram não alcança o webhook: busca as mensagens do bot
 * (long polling) e trata cada uma como o webhook trataria. Pare com Ctrl+C.
 */
#[Signature('telegram:ouvir {--uma-vez : Busca uma vez e para (para testes)}')]
#[Description('Recebe as mensagens do bot do Telegram sem webhook (ambiente local)')]
class OuvirTelegram extends Command
{
    public function handle(Telegram $telegram, ProcessarAtualizacao $processar): int
    {
        if (! $telegram->configurado()) {
            $this->error('Configure TELEGRAM_BOT_TOKEN e TELEGRAM_BOT_USERNAME no .env.');

            return self::FAILURE;
        }

        // Com um webhook ativo, o Telegram não entrega as mensagens por aqui
        $telegram->removerWebhook();
        $this->info('Ouvindo o bot do Telegram. Pare com Ctrl+C.');

        $proxima = 0;

        do {
            try {
                $atualizacoes = $telegram->buscarAtualizacoes($proxima, $this->option('uma-vez') ? 0 : 25);
            } catch (Throwable $erro) {
                $this->warn('Falha ao falar com o Telegram: '.$erro->getMessage());
                sleep(5);

                continue;
            }

            foreach ($atualizacoes as $atualizacao) {
                $proxima = (int) ($atualizacao['update_id'] ?? 0) + 1;

                try {
                    $processar->executar($atualizacao);
                    $this->line('Mensagem '.$atualizacao['update_id'].' tratada.');
                } catch (Throwable $erro) {
                    report($erro);
                    $this->warn('Erro ao tratar a mensagem '.$atualizacao['update_id'].': '.$erro->getMessage());
                }
            }
        } while (! $this->option('uma-vez'));

        return self::SUCCESS;
    }
}

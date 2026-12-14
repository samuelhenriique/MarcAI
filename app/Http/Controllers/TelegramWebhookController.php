<?php

namespace App\Http\Controllers;

use App\Services\Telegram\ProcessarAtualizacao;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Recebe as mensagens do bot quando o webhook está ativo (php artisan telegram:webhook).
 *
 * O Telegram manda o segredo no cabeçalho X-Telegram-Bot-Api-Secret-Token; sem ele certo,
 * a requisição é recusada, para ninguém se passar pelo Telegram.
 */
class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, ProcessarAtualizacao $processar): Response
    {
        $segredo = config('services.telegram.webhook_secret');
        $recebido = $request->header('X-Telegram-Bot-Api-Secret-Token');

        abort_unless(is_string($segredo) && $segredo !== '' && is_string($recebido) && hash_equals($segredo, $recebido), 403);

        /** @var array<string, mixed> $atualizacao */
        $atualizacao = $request->json()->all();

        $processar->executar($atualizacao);

        // O Telegram só precisa de um 200; qualquer outra resposta faz ele tentar de novo
        return response()->noContent(200);
    }
}

<?php

namespace App\Services\Telegram;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Chamadas à API de bots do Telegram (https://core.telegram.org/bots/api).
 *
 * Um bot só do MarcAI para todos os negócios; o token fica em config('services.telegram.token').
 */
class Telegram
{
    /** Código que a API devolve quando o cliente bloqueou o bot ou apagou a conversa. */
    public const BLOQUEADO = 403;

    public function configurado(): bool
    {
        return filled(config('services.telegram.token')) && filled(config('services.telegram.bot_username'));
    }

    /**
     * Link que abre o bot já com o código do agendamento: ao tocar em "Iniciar",
     * o Telegram envia "/start {codigo}" para o bot. Null se o bot não estiver configurado.
     */
    public function linkParaVincular(string $codigo): ?string
    {
        if (! $this->configurado()) {
            return null;
        }

        return 'https://t.me/'.config('services.telegram.bot_username').'?start='.$codigo;
    }

    /**
     * @param  list<list<array{text: string, callback_data: string}>>  $botoes  linhas de botões
     */
    public function enviarMensagem(string $chatId, string $texto, array $botoes = []): Response
    {
        return $this->api()->post('sendMessage', array_filter([
            'chat_id' => $chatId,
            'text' => $texto,
            'parse_mode' => 'HTML',
            'reply_markup' => $botoes ? ['inline_keyboard' => $botoes] : null,
        ]));
    }

    /**
     * Troca o texto (e os botões) de uma mensagem já enviada, como depois de tocar num botão.
     *
     * @param  list<list<array{text: string, callback_data: string}>>  $botoes
     */
    public function editarMensagem(string $chatId, int $mensagemId, string $texto, array $botoes = []): Response
    {
        return $this->api()->post('editMessageText', [
            'chat_id' => $chatId,
            'message_id' => $mensagemId,
            'text' => $texto,
            'parse_mode' => 'HTML',
            'reply_markup' => ['inline_keyboard' => $botoes],
        ]);
    }

    /**
     * Tira o "carregando" do botão que o cliente tocou, com um aviso curto opcional.
     */
    public function responderBotao(string $callbackId, ?string $aviso = null): Response
    {
        return $this->api()->post('answerCallbackQuery', array_filter([
            'callback_query_id' => $callbackId,
            'text' => $aviso,
        ]));
    }

    /**
     * Mensagens novas, para o modo local sem webhook (long polling).
     *
     * @return list<array<string, mixed>>
     */
    public function buscarAtualizacoes(int $aPartirDe, int $esperarSegundos = 25): array
    {
        $resposta = $this->api()
            ->timeout($esperarSegundos + 10)
            ->post('getUpdates', ['offset' => $aPartirDe, 'timeout' => $esperarSegundos])
            ->throw();

        $resultado = $resposta->json('result');

        /** @var list<array<string, mixed>> */
        return is_array($resultado) && array_is_list($resultado)
            ? array_values(array_filter($resultado, is_array(...)))
            : [];
    }

    public function definirWebhook(string $url, string $segredo): Response
    {
        return $this->api()->post('setWebhook', [
            'url' => $url,
            'secret_token' => $segredo,
            'allowed_updates' => ['message', 'callback_query'],
        ])->throw();
    }

    public function removerWebhook(): Response
    {
        return $this->api()->post('deleteWebhook')->throw();
    }

    private function api(): PendingRequest
    {
        return Http::baseUrl('https://api.telegram.org/bot'.config('services.telegram.token').'/')
            ->acceptJson()
            ->asJson()
            ->timeout(10);
    }
}

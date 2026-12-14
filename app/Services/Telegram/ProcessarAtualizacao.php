<?php

namespace App\Services\Telegram;

use App\Exceptions\AgendamentoNaoPodeSerAlterado;
use App\Jobs\SincronizarEventoGoogle;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Scopes\EscopoDoNegocio;
use App\Services\AgendarHorario;

/**
 * Trata o que chega do Telegram, pelo webhook ou pelo comando local (telegram:ouvir):
 *
 * - "/start {token}": vincula o chat ao cliente do agendamento;
 * - botões dos lembretes: confirmar presença, cancelar (pede confirmação) e desistir.
 *
 * Só quem está vinculado ao cliente do agendamento mexe nele: o id do agendamento vem
 * no botão, e o chat precisa ser o do cliente.
 */
final class ProcessarAtualizacao
{
    public function __construct(
        private readonly Telegram $telegram,
        private readonly AgendarHorario $agendarHorario,
    ) {}

    /**
     * @param  array<string, mixed>  $atualizacao  o "Update" da API do Telegram
     */
    public function executar(array $atualizacao): void
    {
        if (isset($atualizacao['callback_query']) && is_array($atualizacao['callback_query'])) {
            $this->tratarBotao($atualizacao['callback_query']);

            return;
        }

        if (isset($atualizacao['message']) && is_array($atualizacao['message'])) {
            $this->tratarMensagem($atualizacao['message']);
        }
    }

    /**
     * @param  array<string, mixed>  $mensagem
     */
    private function tratarMensagem(array $mensagem): void
    {
        $chatId = $this->chatId($mensagem['chat'] ?? null);
        $texto = is_string($mensagem['text'] ?? null) ? trim($mensagem['text']) : '';

        // Só conversas privadas; o bot não é para grupos
        if ($chatId === null || data_get($mensagem, 'chat.type') !== 'private' || ! str_starts_with($texto, '/start')) {
            return;
        }

        $codigo = trim(substr($texto, strlen('/start')));

        if ($codigo === '') {
            $this->telegram->enviarMensagem($chatId, Mensagens::semCodigo());

            return;
        }

        $agendamento = $this->agendamentoPeloToken($codigo);

        if (! $agendamento) {
            $this->telegram->enviarMensagem($chatId, Mensagens::codigoInvalido());

            return;
        }

        Cliente::withoutGlobalScope(EscopoDoNegocio::class)
            ->whereKey($agendamento->cliente_id)
            ->update(['telegram_chat_id' => $chatId, 'telegram_vinculado_em' => now()]);

        $this->telegram->enviarMensagem($chatId, Mensagens::vinculado($agendamento));
    }

    /**
     * @param  array<string, mixed>  $botao
     */
    private function tratarBotao(array $botao): void
    {
        $callbackId = is_string($botao['id'] ?? null) ? $botao['id'] : null;
        $chatId = $this->chatId(data_get($botao, 'message.chat'));
        $mensagemId = data_get($botao, 'message.message_id');
        $dados = is_string($botao['data'] ?? null) ? $botao['data'] : '';

        if ($callbackId === null || $chatId === null || ! is_int($mensagemId) || ! str_contains($dados, ':')) {
            return;
        }

        [$acao, $id] = explode(':', $dados, 2);
        $agendamento = ctype_digit($id) ? $this->agendamentoDoChat((int) $id, $chatId) : null;

        if (! $agendamento) {
            $this->telegram->responderBotao($callbackId, 'Agendamento não encontrado.');

            return;
        }

        if (! $agendamento->podeSerAlteradoPeloCliente($agendamento->negocio)) {
            $this->telegram->responderBotao($callbackId);
            $this->telegram->editarMensagem($chatId, $mensagemId, Mensagens::naoPodeMaisAlterar($agendamento));

            return;
        }

        match ($acao) {
            Mensagens::CONFIRMAR => $this->confirmarPresenca($agendamento, $callbackId, $chatId, $mensagemId),
            Mensagens::CANCELAR => $this->perguntarSeCancela($agendamento, $callbackId, $chatId, $mensagemId),
            Mensagens::CANCELAR_SIM => $this->cancelar($agendamento, $callbackId, $chatId, $mensagemId),
            Mensagens::CANCELAR_NAO => $this->voltarAoLembrete($agendamento, $callbackId, $chatId, $mensagemId),
            default => $this->telegram->responderBotao($callbackId),
        };
    }

    private function confirmarPresenca(Agendamento $agendamento, string $callbackId, string $chatId, int $mensagemId): void
    {
        if ($agendamento->presenca_confirmada_em === null) {
            $agendamento->update(['presenca_confirmada_em' => now()]);

            if ($agendamento->google_evento_id !== null) {
                SincronizarEventoGoogle::dispatch($agendamento->id);
            }
        }

        $this->telegram->responderBotao($callbackId, 'Presença confirmada!');
        $this->telegram->editarMensagem($chatId, $mensagemId, Mensagens::presencaConfirmada($agendamento));
    }

    private function perguntarSeCancela(Agendamento $agendamento, string $callbackId, string $chatId, int $mensagemId): void
    {
        $this->telegram->responderBotao($callbackId);
        $this->telegram->editarMensagem($chatId, $mensagemId, Mensagens::perguntaCancelar($agendamento), Mensagens::botoesDeCancelar($agendamento));
    }

    private function cancelar(Agendamento $agendamento, string $callbackId, string $chatId, int $mensagemId): void
    {
        try {
            $this->agendarHorario->cancelar($agendamento);
        } catch (AgendamentoNaoPodeSerAlterado) {
            // Outro clique ou o link do e-mail cancelou antes
        }

        $this->telegram->responderBotao($callbackId, 'Agendamento cancelado.');
        $this->telegram->editarMensagem($chatId, $mensagemId, Mensagens::cancelado($agendamento));
    }

    private function voltarAoLembrete(Agendamento $agendamento, string $callbackId, string $chatId, int $mensagemId): void
    {
        $this->telegram->responderBotao($callbackId);
        $this->telegram->editarMensagem($chatId, $mensagemId, Mensagens::lembrete24h($agendamento), Mensagens::botoesDoLembrete($agendamento));
    }

    private function agendamentoPeloToken(string $token): ?Agendamento
    {
        if (! preg_match('/^[A-Za-z0-9]{48}$/', $token)) {
            return null;
        }

        return Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->where('token', $token)->first()?->carregarDetalhes();
    }

    /**
     * O agendamento, se ele for de um cliente vinculado a este chat.
     */
    private function agendamentoDoChat(int $id, string $chatId): ?Agendamento
    {
        return Agendamento::withoutGlobalScope(EscopoDoNegocio::class)
            ->whereKey($id)
            ->whereIn('cliente_id', Cliente::withoutGlobalScope(EscopoDoNegocio::class)->where('telegram_chat_id', $chatId)->select('id'))
            ->first()
            ?->carregarDetalhes();
    }

    private function chatId(mixed $chat): ?string
    {
        $id = is_array($chat) ? ($chat['id'] ?? null) : null;

        return is_int($id) || (is_string($id) && $id !== '') ? (string) $id : null;
    }
}

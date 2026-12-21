<?php

namespace App\Services\Telegram;

use App\Mail\AtivarLembretesTelegram;
use App\Models\Cliente;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Manda para o e-mail do cliente o link que liga o Telegram (pedido na confirmação ou
 * na página do agendamento). Até 3 por hora por cliente, para ninguém encher a caixa de outra pessoa.
 */
final class EnviarLinkDeAtivacao
{
    public const POR_HORA = 3;

    public function __construct(private readonly Telegram $telegram) {}

    /**
     * @throws ValidationException
     */
    public function executar(Cliente $cliente): void
    {
        abort_unless($this->telegram->configurado(), 404);

        $enviado = RateLimiter::attempt(
            "telegram-ativacao:{$cliente->id}",
            self::POR_HORA,
            fn () => Mail::to($cliente->email)->send(new AtivarLembretesTelegram($cliente)),
            3600,
        );

        if (! $enviado) {
            throw ValidationException::withMessages(['telegram' => 'Já enviamos o link. Confira seu e-mail, inclusive o spam.']);
        }
    }
}

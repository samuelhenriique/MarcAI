<?php

namespace App\Mail;

use App\Models\Cliente;
use App\Models\Negocio;
use App\Services\Telegram\Telegram;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Link para ligar o Telegram, pedido na confirmação ou na página do agendamento.
 * Vai para o e-mail do cadastro: só quem recebe consegue ligar o chat ao cliente.
 */
class AtivarLembretesTelegram extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Cliente $cliente) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Lembretes no Telegram de {$this->negocio()->nome}");
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.ativar-lembretes-telegram',
            with: [
                'negocio' => $this->negocio(),
                'link' => app(Telegram::class)->linkParaVincular($this->cliente),
                'dias' => Telegram::DIAS_DE_VALIDADE_DO_CODIGO,
            ],
        );
    }

    private function negocio(): Negocio
    {
        return Negocio::query()->findOrFail($this->cliente->negocio_id);
    }
}

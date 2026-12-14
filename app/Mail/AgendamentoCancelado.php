<?php

namespace App\Mail;

use App\Models\Agendamento;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Enviado ao cliente quando o agendamento é cancelado, por ele ou pelo negócio.
 */
class AgendamentoCancelado extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Agendamento $agendamento,
        public bool $peloNegocio = false,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Agendamento cancelado em {$this->agendamento->negocio->nome}",
        );
    }

    public function content(): Content
    {
        $negocio = $this->agendamento->carregarDetalhes()->negocio;
        $inicio = $this->agendamento->inicio->setTimezone($negocio->fuso_horario);

        return new Content(
            markdown: 'mail.agendamento-cancelado',
            with: [
                'negocio' => $negocio,
                'peloNegocio' => $this->peloNegocio,
                'cliente' => $this->agendamento->cliente->nome,
                'servico' => $this->agendamento->servico->nome,
                'quando' => $inicio->translatedFormat('l, d \d\e F \à\s H:i'),
                'linkParaAgendar' => route('publico.show', $negocio),
            ],
        );
    }
}

<?php

namespace App\Mail;

use App\Enums\StatusPagamento;
use App\Models\Agendamento;
use App\Models\Pagamento;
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
        public bool $semSinal = false,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: ($this->semSinal ? 'Reserva cancelada em ' : 'Agendamento cancelado em ').$this->agendamento->negocio->nome,
        );
    }

    public function content(): Content
    {
        $negocio = $this->agendamento->carregarDetalhes()->negocio;
        $inicio = $this->agendamento->inicio->setTimezone($negocio->fuso_horario);
        $pagamento = Pagamento::query()->where('agendamento_id', $this->agendamento->id)->first();

        return new Content(
            markdown: 'mail.agendamento-cancelado',
            with: [
                'negocio' => $negocio,
                'peloNegocio' => $this->peloNegocio,
                'semSinal' => $this->semSinal,
                // O sinal pago volta para o cliente (o reembolso vai pela fila)
                'sinalDevolvido' => in_array($pagamento?->status, [StatusPagamento::Aprovado, StatusPagamento::Reembolsado], true)
                    ? 'R$ '.number_format($pagamento->valor_centavos / 100, 2, ',', '.')
                    : null,
                'cliente' => $this->agendamento->nomeDoCliente(),
                'servico' => $this->agendamento->servicosReservados()->nome,
                'quando' => $inicio->translatedFormat('l, d \d\e F \à\s H:i'),
                'linkParaAgendar' => route('publico.show', $negocio),
            ],
        );
    }
}

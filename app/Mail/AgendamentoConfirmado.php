<?php

namespace App\Mail;

use App\Models\Agendamento;
use App\Services\Telegram\Telegram;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Enviado ao cliente quando ele agenda ou reagenda, com o link de gerenciamento.
 * Vai pela fila, depois que a transação do agendamento é gravada.
 */
class AgendamentoConfirmado extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Agendamento $agendamento,
        public bool $reagendado = false,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        $negocio = $this->agendamento->negocio;

        return new Envelope(
            subject: $this->reagendado
                ? "Agendamento remarcado em {$negocio->nome}"
                : "Agendamento confirmado em {$negocio->nome}",
        );
    }

    public function content(): Content
    {
        $negocio = $this->agendamento->carregarDetalhes()->negocio;
        $inicio = $this->agendamento->inicio->setTimezone($negocio->fuso_horario);

        return new Content(
            markdown: 'mail.agendamento-confirmado',
            with: [
                'negocio' => $negocio,
                'reagendado' => $this->reagendado,
                'cliente' => $this->agendamento->nomeDoCliente(),
                'servico' => $this->agendamento->servicosReservados()->nome,
                'profissional' => $this->agendamento->profissional->nome,
                'quando' => $inicio->translatedFormat('l, d \d\e F \à\s H:i'),
                'link' => route('gerenciar.show', $this->agendamento->token),
                'prazo' => DescricaoDoPrazo::para($negocio->prazo_alteracao_minutos),
                // Só aparece se o bot estiver configurado e o cliente ainda não tiver ligado o Telegram
                'linkTelegram' => $this->agendamento->cliente->temTelegram()
                    ? null
                    : app(Telegram::class)->linkParaVincular($this->agendamento->cliente),
            ],
        );
    }
}

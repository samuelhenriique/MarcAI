<?php

namespace App\Enums;

enum StatusPagamento: string
{
    /** O horário está reservado, esperando o cliente pagar o sinal. */
    case Aguardando = 'aguardando';

    /** O Mercado Pago aprovou o pagamento. */
    case Aprovado = 'aprovado';

    /** O sinal foi devolvido ao cliente. */
    case Reembolsado = 'reembolsado';

    /** O prazo para pagar acabou e o agendamento foi cancelado. */
    case Expirado = 'expirado';

    /** O agendamento foi cancelado antes do pagamento. */
    case Cancelado = 'cancelado';

    public function rotulo(): string
    {
        return match ($this) {
            self::Aguardando => 'Aguardando sinal',
            self::Aprovado => 'Sinal pago',
            self::Reembolsado => 'Sinal devolvido',
            self::Expirado => 'Sinal não pago',
            self::Cancelado => 'Sinal não pago',
        };
    }
}

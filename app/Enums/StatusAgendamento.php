<?php

namespace App\Enums;

/**
 * Situação de um agendamento.
 *
 * Só "cancelado" libera o horário. Os outros status ocupam a agenda do profissional.
 * Os status ainda podem mudar quando a página de agendamento for feita (#6).
 */
enum StatusAgendamento: string
{
    /** Agendado, aguardando confirmação. */
    case Pendente = 'pendente';

    /** Confirmado pelo cliente ou pelo negócio. */
    case Confirmado = 'confirmado';

    /** Cancelado: o horário volta a ficar livre. */
    case Cancelado = 'cancelado';

    /** Atendimento realizado. */
    case Concluido = 'concluido';

    /** O cliente não compareceu. */
    case Faltou = 'faltou';

    /**
     * Se o agendamento ocupa o horário do profissional.
     */
    public function ocupaHorario(): bool
    {
        return $this !== self::Cancelado;
    }

    /**
     * Se ainda dá para cancelar ou reagendar (o atendimento não aconteceu nem foi cancelado).
     */
    public function podeSerAlterado(): bool
    {
        return $this === self::Pendente || $this === self::Confirmado;
    }

    public function rotulo(): string
    {
        return match ($this) {
            self::Pendente => 'Pendente',
            self::Confirmado => 'Confirmado',
            self::Cancelado => 'Cancelado',
            self::Concluido => 'Concluído',
            self::Faltou => 'Faltou',
        };
    }
}

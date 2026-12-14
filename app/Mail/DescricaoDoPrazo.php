<?php

namespace App\Mail;

/**
 * O prazo para cancelar ou reagendar em palavras: 1440 vira "até 24 horas antes do horário".
 */
final class DescricaoDoPrazo
{
    public static function para(int $minutos): string
    {
        if ($minutos === 0) {
            return 'até a hora do atendimento';
        }

        $horas = intdiv($minutos, 60);

        return $horas === 1 ? 'até 1 hora antes do horário' : "até {$horas} horas antes do horário";
    }
}

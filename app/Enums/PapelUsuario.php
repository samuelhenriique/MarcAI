<?php

namespace App\Enums;

/**
 * Papel do usuário dentro do negócio.
 */
enum PapelUsuario: string
{
    /** Gerencia o negócio: configurações, serviços, profissionais e horários. */
    case Dono = 'dono';

    /** Atende os clientes e vê a própria agenda. */
    case Profissional = 'profissional';

    public function rotulo(): string
    {
        return match ($this) {
            self::Dono => 'Dono',
            self::Profissional => 'Profissional',
        };
    }
}

<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * O horário escolhido não está (ou deixou de estar) livre.
 */
class HorarioIndisponivel extends RuntimeException
{
    public function __construct(string $message = 'Esse horário não está mais disponível. Escolha outro.')
    {
        parent::__construct($message);
    }
}

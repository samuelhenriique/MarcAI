<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * O agendamento já foi cancelado, já aconteceu ou passou do prazo para mudanças.
 */
class AgendamentoNaoPodeSerAlterado extends RuntimeException
{
    public function __construct(string $message = 'Este agendamento não pode mais ser alterado.')
    {
        parent::__construct($message);
    }
}

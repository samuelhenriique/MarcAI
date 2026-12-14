<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * O usuário tirou o acesso do MarcAI na conta Google (ou o token expirou de vez).
 * A conexão é apagada; para voltar, ele conecta de novo.
 */
class ContaGoogleRevogada extends RuntimeException
{
    public function __construct(string $message = 'O acesso ao Google Calendar foi revogado. Conecte a conta de novo.')
    {
        parent::__construct($message);
    }
}

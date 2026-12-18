<?php

namespace App\Services\Assistente;

/**
 * O modelo não respondeu (sem chave, fora do ar, limite de uso). O cliente continua
 * podendo agendar pelo formulário.
 */
class AssistenteIndisponivel extends \RuntimeException {}

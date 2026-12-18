<?php

namespace App\Services\Assistente;

/**
 * O modelo chamou uma ferramenta com dados que não servem. A mensagem volta para ele
 * corrigir (e pode ser repassada ao cliente).
 */
class EntradaInvalida extends \InvalidArgumentException {}

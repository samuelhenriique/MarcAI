<?php

namespace App\Services\Assistente;

use App\Models\Agendamento;
use App\Models\Negocio;

/**
 * Onde a conversa acontece: na página pública do negócio (só agenda) ou no link de
 * um agendamento (também cancela e remarca, e só aquele agendamento).
 */
final readonly class Contexto
{
    public function __construct(
        public Negocio $negocio,
        public ?Agendamento $agendamento = null,
    ) {}

    public function peloLink(): bool
    {
        return $this->agendamento !== null;
    }

    /**
     * Cada página tem a própria conversa, guardada na sessão do visitante.
     */
    public function chaveDaSessao(): string
    {
        return $this->agendamento
            ? "assistente.agendamento-{$this->agendamento->id}"
            : "assistente.negocio-{$this->negocio->id}";
    }
}

<?php

namespace App\Services\Assistente;

final readonly class RespostaDoModelo
{
    /**
     * @param  string|null  $motivoDeParada  "end_turn", "tool_use", "max_tokens", "refusal"...
     * @param  list<array<string, mixed>>  $blocos  o conteúdo da resposta, pronto para voltar ao histórico
     */
    public function __construct(
        public ?string $motivoDeParada,
        public array $blocos,
    ) {}

    /**
     * @return list<array{id: string, name: string, input: array<string, mixed>}>
     */
    public function chamadasDeFerramenta(): array
    {
        $chamadas = [];

        foreach ($this->blocos as $bloco) {
            if (($bloco['type'] ?? null) === 'tool_use') {
                $chamadas[] = [
                    'id' => (string) $bloco['id'],
                    'name' => (string) $bloco['name'],
                    'input' => is_array($bloco['input'] ?? null) ? $bloco['input'] : [],
                ];
            }
        }

        return $chamadas;
    }

    public function texto(): string
    {
        return trim(implode("\n\n", array_map(
            fn (array $bloco) => $bloco['text'],
            array_filter($this->blocos, fn (array $bloco) => $bloco['type'] === 'text'),
        )));
    }
}

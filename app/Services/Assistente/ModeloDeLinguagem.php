<?php

namespace App\Services\Assistente;

/**
 * O modelo que conversa com o cliente. Os testes trocam a implementação por uma
 * simulada, então nada aqui depende do SDK.
 *
 * Mensagens e blocos usam o formato do SDK em arrays (chaves em camelCase, como
 * "toolUseID"): ['role' => 'user'|'assistant', 'content' => string|list<array>].
 */
interface ModeloDeLinguagem
{
    public function configurado(): bool;

    /**
     * @param  list<array{role: string, content: string|list<array<string, mixed>>}>  $mensagens
     * @param  list<array{name: string, description: string, parametros: array<string, mixed>, obrigatorios: list<string>}>  $ferramentas
     *
     * @throws AssistenteIndisponivel
     */
    public function responder(string $instrucoes, array $mensagens, array $ferramentas): RespostaDoModelo;
}

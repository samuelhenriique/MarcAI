<?php

namespace App\Services\Assistente;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * O assistente por uma API compatível com a da OpenAI (chat completions com ferramentas).
 * Usado com o Groq, que tem cota gratuita, para testar sem custo.
 *
 * O histórico continua no formato do Claude (blocos "text", "tool_use" e "tool_result"):
 * a conversão para o formato da OpenAI acontece só aqui, na ida e na volta.
 */
class CompativelComOpenAI implements ModeloDeLinguagem
{
    /** De "finish_reason" para os motivos de parada que o assistente entende. */
    private const MOTIVOS = [
        'stop' => 'end_turn',
        'tool_calls' => 'tool_use',
        'length' => 'max_tokens',
        'content_filter' => 'refusal',
    ];

    /** Quantas vezes pede de novo quando o modelo erra a chamada de ferramenta. */
    private const TENTATIVAS = 3;

    public function __construct(private readonly string $provedor = 'groq') {}

    public function configurado(): bool
    {
        return filled($this->config('api_key')) && filled($this->config('url')) && filled($this->config('modelo'));
    }

    public function responder(string $instrucoes, array $mensagens, array $ferramentas): RespostaDoModelo
    {
        if (! $this->configurado()) {
            throw new AssistenteIndisponivel('O assistente não está configurado.');
        }

        $pedido = [
            'model' => $this->config('modelo'),
            'max_tokens' => 2000,
            'temperature' => 0.3,
            'messages' => [['role' => 'system', 'content' => $instrucoes], ...$this->mensagens($mensagens)],
            'tools' => array_map($this->ferramenta(...), $ferramentas),
            'tool_choice' => 'auto',
        ];

        for ($tentativa = 1; ; $tentativa++) {
            try {
                $resposta = Http::withToken($this->config('api_key'))
                    ->acceptJson()
                    // O cliente espera na tela: melhor desistir logo do que travar
                    ->timeout(30)
                    ->post(rtrim($this->config('url'), '/').'/chat/completions', $pedido)
                    ->throw();

                break;
            } catch (RequestException $erro) {
                // O modelo chamou uma ferramenta que não existe ou com argumentos inválidos
                // (o Groq confere e recusa com "tool_use_failed"): costuma acertar de novo
                if ($erro->response->json('error.code') === 'tool_use_failed' && $tentativa < self::TENTATIVAS) {
                    continue;
                }

                report($erro);

                throw new AssistenteIndisponivel('O assistente não respondeu.', previous: $erro);
            } catch (ConnectionException $erro) {
                report($erro);

                throw new AssistenteIndisponivel('O assistente não respondeu.', previous: $erro);
            }
        }

        $escolha = $resposta->json('choices.0');

        if (! is_array($escolha) || ! is_array($escolha['message'] ?? null)) {
            throw new AssistenteIndisponivel('O assistente respondeu de um jeito inesperado.');
        }

        $mensagem = $escolha['message'];
        $blocos = [];

        if (is_string($mensagem['content'] ?? null) && trim($mensagem['content']) !== '') {
            $blocos[] = ['type' => 'text', 'text' => $mensagem['content']];
        }

        foreach (is_array($mensagem['tool_calls'] ?? null) ? $mensagem['tool_calls'] : [] as $chamada) {
            $argumentos = json_decode((string) data_get($chamada, 'function.arguments', '{}'), true);

            $blocos[] = [
                'type' => 'tool_use',
                'id' => (string) data_get($chamada, 'id'),
                'name' => (string) data_get($chamada, 'function.name'),
                'input' => is_array($argumentos) ? $argumentos : [],
            ];
        }

        $motivo = is_string($escolha['finish_reason'] ?? null) ? $escolha['finish_reason'] : null;
        // Alguns modelos chamam ferramentas e respondem "stop": o que vale é ter chamadas
        $temChamadas = array_filter($blocos, fn (array $bloco) => $bloco['type'] === 'tool_use') !== [];

        return new RespostaDoModelo($temChamadas ? 'tool_use' : (self::MOTIVOS[$motivo] ?? $motivo), $blocos);
    }

    /**
     * Do formato do Claude para o da OpenAI: os resultados de ferramenta viram mensagens
     * "tool", e as chamadas vão em "tool_calls" da mensagem do assistente.
     *
     * @param  list<array{role: string, content: string|list<array<string, mixed>>}>  $mensagens
     * @return list<array<string, mixed>>
     */
    private function mensagens(array $mensagens): array
    {
        $convertidas = [];

        foreach ($mensagens as $mensagem) {
            if (is_string($mensagem['content'])) {
                $convertidas[] = ['role' => $mensagem['role'], 'content' => $mensagem['content']];

                continue;
            }

            $textos = [];
            $chamadas = [];

            foreach ($mensagem['content'] as $bloco) {
                $texto = fn (string $chave): string => is_scalar($bloco[$chave] ?? null) ? (string) $bloco[$chave] : '';

                switch ($bloco['type'] ?? null) {
                    case 'text':
                        $textos[] = $texto('text');
                        break;
                    case 'tool_use':
                        $chamadas[] = [
                            'id' => $texto('id'),
                            'type' => 'function',
                            'function' => [
                                'name' => $texto('name'),
                                // Objeto JSON mesmo sem argumentos ("{}", não "[]")
                                'arguments' => (string) json_encode((object) (is_array($bloco['input'] ?? null) ? $bloco['input'] : []), JSON_UNESCAPED_UNICODE),
                            ],
                        ];
                        break;
                    case 'tool_result':
                        $convertidas[] = ['role' => 'tool', 'tool_call_id' => $texto('toolUseID'), 'content' => $texto('content')];
                        break;
                        // O raciocínio do Claude ("thinking") não tem equivalente aqui
                }
            }

            if ($mensagem['role'] === 'assistant') {
                $convertidas[] = array_filter([
                    'role' => 'assistant',
                    'content' => $textos === [] ? null : implode("\n\n", $textos),
                    'tool_calls' => $chamadas === [] ? null : $chamadas,
                ], fn ($valor) => $valor !== null) + ['content' => ''];
            } elseif ($textos !== []) {
                $convertidas[] = ['role' => 'user', 'content' => implode("\n\n", $textos)];
            }
        }

        return $convertidas;
    }

    /**
     * @param  array{name: string, description: string, parametros: array<string, mixed>, obrigatorios: list<string>}  $ferramenta
     * @return array<string, mixed>
     */
    private function ferramenta(array $ferramenta): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => $ferramenta['name'],
                'description' => $ferramenta['description'],
                'parameters' => [
                    'type' => 'object',
                    // Sem parâmetros, um objeto vazio (um array vazio viraria [] no JSON)
                    'properties' => (object) $ferramenta['parametros'],
                    'required' => $ferramenta['obrigatorios'],
                ],
            ],
        ];
    }

    private function config(string $chave): string
    {
        $valor = config("services.{$this->provedor}.{$chave}");

        return is_scalar($valor) ? (string) $valor : '';
    }
}

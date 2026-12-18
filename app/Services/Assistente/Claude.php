<?php

namespace App\Services\Assistente;

use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use Anthropic\Messages\AssistantMessageParam;
use Anthropic\Messages\RedactedThinkingBlock;
use Anthropic\Messages\RedactedThinkingBlockParam;
use Anthropic\Messages\TextBlock;
use Anthropic\Messages\TextBlockParam;
use Anthropic\Messages\ThinkingBlock;
use Anthropic\Messages\ThinkingBlockParam;
use Anthropic\Messages\Tool;
use Anthropic\Messages\Tool\InputSchema;
use Anthropic\Messages\ToolResultBlockParam;
use Anthropic\Messages\ToolUseBlock;
use Anthropic\Messages\ToolUseBlockParam;
use Anthropic\Messages\UserMessageParam;
use Psr\Http\Client\ClientInterface;

/**
 * O assistente de agendamento pela API do Claude (SDK oficial em PHP).
 */
class Claude implements ModeloDeLinguagem
{
    /**
     * @param  ClientInterface|null  $transporter  só nos testes, para ver a requisição sem chamar a API
     */
    public function __construct(private readonly ?ClientInterface $transporter = null) {}

    public function configurado(): bool
    {
        return filled(config('services.anthropic.api_key'));
    }

    public function responder(string $instrucoes, array $mensagens, array $ferramentas): RespostaDoModelo
    {
        if (! $this->configurado()) {
            throw new AssistenteIndisponivel('O assistente não está configurado.');
        }

        try {
            $resposta = $this->cliente()->messages->create(
                model: (string) config('services.anthropic.modelo'),
                maxTokens: 8000,
                system: $instrucoes,
                messages: array_map($this->mensagem(...), $mensagens),
                tools: array_map($this->ferramenta(...), $ferramentas),
                // Conversa curta de agendamento: pouco raciocínio, respostas rápidas
                outputConfig: ['effort' => 'low'],
            );
        } catch (AnthropicException $erro) {
            report($erro);

            throw new AssistenteIndisponivel('O assistente não respondeu.', previous: $erro);
        }

        $blocos = [];

        // Os blocos voltam ao histórico do jeito que vieram (o raciocínio, com a assinatura)
        foreach ($resposta->content as $bloco) {
            $convertido = match (true) {
                $bloco instanceof TextBlock => ['type' => 'text', 'text' => $bloco->text],
                $bloco instanceof ToolUseBlock => ['type' => 'tool_use', 'id' => $bloco->id, 'name' => $bloco->name, 'input' => $bloco->input],
                $bloco instanceof ThinkingBlock => ['type' => 'thinking', 'thinking' => $bloco->thinking, 'signature' => $bloco->signature],
                $bloco instanceof RedactedThinkingBlock => ['type' => 'redacted_thinking', 'data' => $bloco->data],
                default => null,
            };

            if ($convertido !== null) {
                $blocos[] = $convertido;
            }
        }

        return new RespostaDoModelo($resposta->stopReason, $blocos);
    }

    /**
     * @param  array{role: string, content: string|list<array<string, mixed>>}  $mensagem
     */
    private function mensagem(array $mensagem): UserMessageParam|AssistantMessageParam
    {
        $conteudo = is_string($mensagem['content'])
            ? $mensagem['content']
            : array_values(array_filter(array_map($this->bloco(...), $mensagem['content'])));

        return $mensagem['role'] === 'assistant'
            ? AssistantMessageParam::with(content: $conteudo)
            : UserMessageParam::with(content: $conteudo);
    }

    /**
     * @param  array<string, mixed>  $bloco
     */
    private function bloco(array $bloco): TextBlockParam|ToolUseBlockParam|ThinkingBlockParam|RedactedThinkingBlockParam|ToolResultBlockParam|null
    {
        $texto = fn (string $chave): string => is_scalar($bloco[$chave] ?? null) ? (string) $bloco[$chave] : '';

        return match ($bloco['type'] ?? null) {
            'text' => TextBlockParam::with(text: $texto('text')),
            'tool_use' => ToolUseBlockParam::with(id: $texto('id'), input: self::objeto($bloco['input'] ?? []), name: $texto('name')),
            'thinking' => ThinkingBlockParam::with(signature: $texto('signature'), thinking: $texto('thinking')),
            'redacted_thinking' => RedactedThinkingBlockParam::with(data: $texto('data')),
            'tool_result' => ToolResultBlockParam::with(toolUseID: $texto('toolUseID'), content: $texto('content'), isError: (bool) ($bloco['isError'] ?? false)),
            default => null,
        };
    }

    /**
     * @param  array{name: string, description: string, parametros: array<string, mixed>, obrigatorios: list<string>}  $ferramenta
     */
    private function ferramenta(array $ferramenta): Tool
    {
        return Tool::with(
            // Sem parâmetros, o esquema vai sem "properties" (um array vazio viraria [] no JSON)
            inputSchema: InputSchema::with(properties: $ferramenta['parametros'] ?: null, required: $ferramenta['obrigatorios'] ?: null),
            name: $ferramenta['name'],
            description: $ferramenta['description'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function objeto(mixed $valor): array
    {
        $objeto = [];

        foreach (is_array($valor) ? $valor : [] as $chave => $item) {
            $objeto[(string) $chave] = $item;
        }

        return $objeto;
    }

    private function cliente(): Client
    {
        return new Client(
            apiKey: (string) config('services.anthropic.api_key'),
            // O cliente espera na tela: melhor desistir logo do que travar
            requestOptions: $this->transporter ? ['transporter' => $this->transporter] : ['timeout' => 30],
        );
    }
}

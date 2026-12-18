<?php

use App\Services\Assistente\AssistenteIndisponivel;
use App\Services\Assistente\Claude;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

/*
 * O Claude de verdade, com o HTTP simulado: confere o que vai para a API e como a
 * resposta volta, sem sair da máquina.
 */
beforeEach(function () {
    config(['services.anthropic.api_key' => 'chave-de-teste', 'services.anthropic.modelo' => 'claude-haiku-5-5']);
    $this->enviadas = new ArrayObject;
});

function claudeRespondendo(int $status, array $corpo): Claude
{
    $pilha = HandlerStack::create(new MockHandler([new Response($status, ['Content-Type' => 'application/json'], json_encode($corpo))]));
    $pilha->push(Middleware::history(test()->enviadas));

    return new Claude(new Guzzle(['handler' => $pilha]));
}

test('monta a requisição com o histórico, as ferramentas e pouco esforço', function () {
    $claude = claudeRespondendo(200, [
        'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-haiku-5-5',
        'stop_reason' => 'tool_use', 'stop_sequence' => null,
        'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        'content' => [
            ['type' => 'thinking', 'thinking' => '', 'signature' => 'sig-2'],
            ['type' => 'text', 'text' => 'Vou ver.'],
            ['type' => 'tool_use', 'id' => 'toolu_2', 'name' => 'ver_horarios', 'input' => ['servico_id' => 1, 'data' => '2026-12-14']],
        ],
    ]);

    $resposta = $claude->responder('Instruções', [
        ['role' => 'user', 'content' => 'Oi'],
        ['role' => 'assistant', 'content' => [
            ['type' => 'thinking', 'thinking' => '', 'signature' => 'sig-1'],
            ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'ver_servicos', 'input' => []],
        ]],
        ['role' => 'user', 'content' => [['type' => 'tool_result', 'toolUseID' => 'toolu_1', 'content' => '[]', 'isError' => false]]],
    ], [
        ['name' => 'ver_servicos', 'description' => 'Lista.', 'parametros' => [], 'obrigatorios' => []],
        ['name' => 'ver_horarios', 'description' => 'Horários.', 'parametros' => ['data' => ['type' => 'string']], 'obrigatorios' => ['data']],
    ]);

    $requisicao = $this->enviadas[0]['request'];
    $corpo = json_decode((string) $requisicao->getBody(), true);

    expect((string) $requisicao->getUri())->toEndWith('/v1/messages')
        ->and($requisicao->getHeaderLine('Authorization'))->toBe('Bearer chave-de-teste')
        ->and($corpo)->toMatchArray([
            'model' => 'claude-haiku-5-5',
            'max_tokens' => 8000,
            'system' => 'Instruções',
            'output_config' => ['effort' => 'low'],
        ])
        ->and($corpo['messages'][0])->toBe(['role' => 'user', 'content' => 'Oi'])
        ->and($corpo['messages'][1]['content'][0])->toMatchArray(['type' => 'thinking', 'signature' => 'sig-1'])
        ->and($corpo['messages'][2]['content'][0])->toMatchArray(['type' => 'tool_result', 'tool_use_id' => 'toolu_1', 'content' => '[]'])
        ->and($corpo['tools'][0])->toMatchArray(['name' => 'ver_servicos', 'input_schema' => ['type' => 'object']])
        ->and($corpo['tools'][1]['input_schema'])->toBe(['type' => 'object', 'properties' => ['data' => ['type' => 'string']], 'required' => ['data']]);

    expect($resposta->motivoDeParada)->toBe('tool_use')
        ->and($resposta->texto())->toBe('Vou ver.')
        ->and($resposta->blocos[0])->toBe(['type' => 'thinking', 'thinking' => '', 'signature' => 'sig-2'])
        ->and($resposta->chamadasDeFerramenta())->toBe([
            ['id' => 'toolu_2', 'name' => 'ver_horarios', 'input' => ['servico_id' => 1, 'data' => '2026-12-14']],
        ]);
});

test('erro da API vira assistente indisponível', function () {
    $claude = claudeRespondendo(401, ['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']]);

    expect(fn () => $claude->responder('x', [['role' => 'user', 'content' => 'Oi']], []))
        ->toThrow(AssistenteIndisponivel::class);
});

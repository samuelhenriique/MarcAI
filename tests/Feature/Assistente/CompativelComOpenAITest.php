<?php

use App\Services\Assistente\AssistenteIndisponivel;
use App\Services\Assistente\Claude;
use App\Services\Assistente\CompativelComOpenAI;
use App\Services\Assistente\ModeloDeLinguagem;
use Illuminate\Support\Facades\Http;

/*
 * O adaptador do Groq (API compatível com a da OpenAI), com o HTTP simulado: confere o
 * que vai para a API e como a resposta volta para o formato do assistente.
 */
beforeEach(function () {
    config([
        'services.groq.api_key' => 'chave-de-teste',
        'services.groq.modelo' => 'openai/gpt-oss-120b',
        'services.groq.url' => 'https://api.groq.com/openai/v1',
    ]);
});

function respostaDoGroq(array $mensagem, string $motivo): array
{
    return ['id' => 'chatcmpl-1', 'object' => 'chat.completion', 'choices' => [
        ['index' => 0, 'message' => ['role' => 'assistant', ...$mensagem], 'finish_reason' => $motivo],
    ]];
}

test('converte o histórico e as ferramentas para o formato da OpenAI', function () {
    Http::fake(['api.groq.com/*' => Http::response(respostaDoGroq([
        'content' => null,
        'tool_calls' => [['id' => 'call_2', 'type' => 'function', 'function' => ['name' => 'ver_horarios', 'arguments' => '{"servico_id":1,"data":"2026-12-14"}']]],
    ], 'tool_calls'))]);

    $resposta = (new CompativelComOpenAI)->responder('Instruções', [
        ['role' => 'user', 'content' => 'Oi'],
        ['role' => 'assistant', 'content' => [
            ['type' => 'thinking', 'thinking' => '', 'signature' => 'sig-1'],
            ['type' => 'text', 'text' => 'Vou ver.'],
            ['type' => 'tool_use', 'id' => 'call_1', 'name' => 'ver_servicos', 'input' => []],
        ]],
        ['role' => 'user', 'content' => [['type' => 'tool_result', 'toolUseID' => 'call_1', 'content' => '[]', 'isError' => false]]],
    ], [
        ['name' => 'ver_servicos', 'description' => 'Lista.', 'parametros' => [], 'obrigatorios' => []],
        ['name' => 'ver_horarios', 'description' => 'Horários.', 'parametros' => ['data' => ['type' => 'string']], 'obrigatorios' => ['data']],
    ]);

    [$requisicao] = Http::recorded()->first();
    $corpo = json_decode($requisicao->body());

    expect($requisicao->url())->toBe('https://api.groq.com/openai/v1/chat/completions')
        ->and($requisicao->header('Authorization'))->toBe(['Bearer chave-de-teste'])
        ->and($requisicao['model'])->toBe('openai/gpt-oss-120b')
        ->and($requisicao['tool_choice'])->toBe('auto')
        ->and($requisicao['messages'])->toBe([
            ['role' => 'system', 'content' => 'Instruções'],
            ['role' => 'user', 'content' => 'Oi'],
            ['role' => 'assistant', 'content' => 'Vou ver.', 'tool_calls' => [
                ['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'ver_servicos', 'arguments' => '{}']],
            ]],
            ['role' => 'tool', 'tool_call_id' => 'call_1', 'content' => '[]'],
        ])
        // Sem parâmetros, "properties" vai como objeto
        ->and($corpo->tools[0]->function->parameters->properties)->toEqual(new stdClass)
        ->and(json_decode($requisicao->body(), true)['tools'][1]['function']['parameters'])->toBe(['type' => 'object', 'properties' => ['data' => ['type' => 'string']], 'required' => ['data']]);

    expect($resposta->motivoDeParada)->toBe('tool_use')
        ->and($resposta->chamadasDeFerramenta())->toBe([
            ['id' => 'call_2', 'name' => 'ver_horarios', 'input' => ['servico_id' => 1, 'data' => '2026-12-14']],
        ]);
});

test('texto final vira "end_turn", e corte por tamanho vira "max_tokens"', function (string $motivo, string $esperado) {
    Http::fake(['api.groq.com/*' => Http::response(respostaDoGroq(['content' => 'Tem sim!'], $motivo))]);

    $resposta = (new CompativelComOpenAI)->responder('Instruções', [['role' => 'user', 'content' => 'Oi']], []);

    expect($resposta->motivoDeParada)->toBe($esperado)
        ->and($resposta->texto())->toBe('Tem sim!');
})->with([
    'stop' => ['stop', 'end_turn'],
    'length' => ['length', 'max_tokens'],
    'content_filter' => ['content_filter', 'refusal'],
]);

test('chamada de ferramenta com "stop" ainda conta como chamada', function () {
    Http::fake(['api.groq.com/*' => Http::response(respostaDoGroq([
        'content' => '',
        'tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'ver_servicos', 'arguments' => '']]],
    ], 'stop'))]);

    $resposta = (new CompativelComOpenAI)->responder('Instruções', [['role' => 'user', 'content' => 'Oi']], []);

    expect($resposta->motivoDeParada)->toBe('tool_use')
        ->and($resposta->chamadasDeFerramenta())->toBe([['id' => 'call_1', 'name' => 'ver_servicos', 'input' => []]]);
});

test('erro da API, falha de rede ou resposta estranha deixam o assistente indisponível', function (Closure $simular) {
    $simular();

    expect(fn () => (new CompativelComOpenAI)->responder('Instruções', [['role' => 'user', 'content' => 'Oi']], []))
        ->toThrow(AssistenteIndisponivel::class);
})->with([
    'limite da cota' => [fn () => Http::fake(['api.groq.com/*' => Http::response(['error' => ['message' => 'Rate limit']], 429)])],
    'sem conexão' => [fn () => Http::fake(['api.groq.com/*' => Http::failedConnection()])],
    'resposta sem escolhas' => [fn () => Http::fake(['api.groq.com/*' => Http::response(['choices' => []])])],
]);

test('sem chave, não está configurado e não chama a API', function () {
    config(['services.groq.api_key' => null]);
    Http::fake();

    expect((new CompativelComOpenAI)->configurado())->toBeFalse()
        ->and(fn () => (new CompativelComOpenAI)->responder('Instruções', [], []))->toThrow(AssistenteIndisponivel::class);

    Http::assertNothingSent();
});

test('o provedor vem do .env: groq ou claude', function () {
    config(['services.assistente.provedor' => 'groq']);
    expect(app(ModeloDeLinguagem::class))->toBeInstanceOf(CompativelComOpenAI::class);

    config(['services.assistente.provedor' => 'claude']);
    expect(app(ModeloDeLinguagem::class))->toBeInstanceOf(Claude::class);
});

test('quando o modelo erra o nome da ferramenta, pede de novo', function () {
    $recusa = Http::response(['error' => ['message' => "attempted to call tool 'ver_servicios'", 'type' => 'invalid_request_error', 'code' => 'tool_use_failed']], 400);

    Http::fake(['api.groq.com/*' => Http::sequence()->pushResponse($recusa)->push(respostaDoGroq(['content' => 'Fazemos corte e barba.'], 'stop'))]);

    $resposta = (new CompativelComOpenAI)->responder('Instruções', [['role' => 'user', 'content' => 'Oi']], []);

    expect($resposta->texto())->toBe('Fazemos corte e barba.');
    Http::assertSentCount(2);
});

test('se o modelo errar a ferramenta 3 vezes seguidas, o assistente fica indisponível', function () {
    $recusa = Http::response(['error' => ['message' => 'tool call validation failed', 'code' => 'tool_use_failed']], 400);

    Http::fake(['api.groq.com/*' => Http::sequence()->pushResponse($recusa)->pushResponse($recusa)->pushResponse($recusa)]);

    expect(fn () => (new CompativelComOpenAI)->responder('Instruções', [['role' => 'user', 'content' => 'Oi']], []))
        ->toThrow(AssistenteIndisponivel::class);
    Http::assertSentCount(3);
});

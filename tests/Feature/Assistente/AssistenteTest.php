<?php

use App\Enums\StatusAgendamento;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\HorarioAtendimento;
use App\Models\Negocio;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Servico;
use App\Services\Assistente\AssistenteDeAgendamento;
use App\Services\Assistente\AssistenteIndisponivel;
use App\Services\Assistente\Claude;
use App\Services\Assistente\ModeloDeLinguagem;
use Carbon\CarbonImmutable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ModeloRoteirizado;

/*
 * "Hoje" é domingo, 13/12/2026, 12:00 em São Paulo. A Ana atende na segunda (14/12) das
 * 09:00 às 12:00; o corte custa R$ 50,00. O Claude é simulado: $this->modelo responde o
 * roteiro de cada teste, e nada sai para a API.
 */
beforeEach(function () {
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-13 12:00', 'America/Sao_Paulo'));

    $this->negocio = Negocio::factory()->create([
        'nome' => 'Barbearia do Zé',
        'slug' => 'barbearia',
        'antecedencia_minima_minutos' => 0,
        'intervalo_horarios_minutos' => 30,
        'prazo_alteracao_minutos' => 120,
    ]);
    $this->corte = Servico::factory()->doNegocio($this->negocio)->create([
        'nome' => 'Corte', 'duracao_minutos' => 30, 'preco_centavos' => 5000,
    ]);
    $this->ana = Profissional::factory()->doNegocio($this->negocio)->create(['nome' => 'Ana']);
    $this->ana->servicos()->attach($this->corte->id);
    HorarioAtendimento::factory()->doProfissional($this->ana)->noDia(1, '09:00', '12:00')->create();

    $this->modelo = new ModeloRoteirizado;
    app()->instance(ModeloDeLinguagem::class, $this->modelo);
});

function dizerAoAssistente(string $mensagem, ?string $token = null): TestResponse
{
    return test()->postJson($token
        ? route('gerenciar.assistente.enviar', $token)
        : route('publico.assistente.enviar', 'barbearia'), ['mensagem' => $mensagem]);
}

/**
 * @return array<string, mixed>
 */
function pedidoDeCorte(array $mudancas = []): array
{
    return [
        'servico_id' => test()->corte->id,
        'data' => '2026-12-14',
        'hora' => '10:00',
        'nome' => 'Maria Silva',
        'email' => 'maria@example.com',
        'telefone' => '(11) 99999-0000',
        ...$mudancas,
    ];
}

function agendamentoParaOChat(string $hora = '10:00'): Agendamento
{
    return Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->create([
        'negocio_id' => test()->negocio->id,
        'servico_id' => test()->corte->id,
        'profissional_id' => test()->ana->id,
        'cliente_id' => Cliente::factory()->create(['negocio_id' => test()->negocio->id, 'nome' => 'Maria Silva'])->id,
        'inicio' => CarbonImmutable::parse("2026-12-14 {$hora}", 'America/Sao_Paulo')->utc(),
        'fim' => CarbonImmutable::parse("2026-12-14 {$hora}", 'America/Sao_Paulo')->addMinutes(30)->utc(),
        'status' => StatusAgendamento::Confirmado,
    ]);
}

// --- Disponibilidade -------------------------------------------------------

test('sem a chave da API o chat não aparece e não responde', function () {
    app()->forgetInstance(ModeloDeLinguagem::class);
    app()->bind(ModeloDeLinguagem::class, Claude::class);

    $this->get(route('publico.show', 'barbearia'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('assistente', null));

    dizerAoAssistente('oi')->assertNotFound();
});

test('com a chave, a página pública traz a conversa vazia', function () {
    $this->get(route('publico.show', 'barbearia'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('assistente.mensagens', [])
            ->where('assistente.proposta', null)
            ->where('assistente.limiteAtingido', false));
});

test('o Claude sem chave não chama a API', function () {
    config(['services.anthropic.api_key' => '']);

    expect(fn () => (new Claude)->responder('x', [['role' => 'user', 'content' => 'oi']], []))
        ->toThrow(AssistenteIndisponivel::class);
});

// --- Conversa ---------------------------------------------------------------

test('responde e guarda a conversa na sessão', function () {
    $this->modelo->texto('Oi! Qual serviço você quer?');

    dizerAoAssistente('Oi')
        ->assertOk()
        ->assertJson([
            'mensagens' => [
                ['autor' => 'cliente', 'texto' => 'Oi'],
                ['autor' => 'assistente', 'texto' => 'Oi! Qual serviço você quer?'],
            ],
            'proposta' => null,
        ]);

    $instrucoes = $this->modelo->chamadas[0]['instrucoes'];
    expect($instrucoes)->toContain('Barbearia do Zé')->toContain('13/12/2026')->toContain('Só o botão confirma');

    // Ao recarregar a página, a conversa continua
    $this->get(route('publico.show', 'barbearia'))
        ->assertInertia(fn (Assert $pagina) => $pagina->has('assistente.mensagens', 2));
});

test('o histórico vai inteiro e sem mudanças para o modelo, raciocínio incluído', function () {
    $this->modelo->ferramenta('ver_servicos')->texto('Temos corte.')->texto('Ótimo!');

    dizerAoAssistente('O que vocês fazem?');
    dizerAoAssistente('Quero corte');

    $mensagens = $this->modelo->chamadas[2]['mensagens'];
    expect($mensagens)->toHaveCount(5)
        ->and($mensagens[1]['content'][0])->toBe(['type' => 'thinking', 'thinking' => '', 'signature' => 'assinatura-chamada-1'])
        ->and($mensagens[2]['content'][0])->toMatchArray(['type' => 'tool_result', 'toolUseID' => 'chamada-1'])
        ->and($mensagens[4])->toBe(['role' => 'user', 'content' => 'Quero corte']);
});

test('ver_servicos lista os serviços com preço e profissionais', function () {
    $this->modelo->ferramenta('ver_servicos')->texto('Temos corte por R$ 50,00.');

    dizerAoAssistente('Quanto custa?')->assertOk();

    $resultado = $this->modelo->ultimoResultado();
    expect($resultado['isError'])->toBeFalse()
        ->and(json_decode($resultado['content'], true))->toBe([[
            'id' => $this->corte->id,
            'nome' => 'Corte',
            'descricao' => $this->corte->descricao,
            'duracao_minutos' => 30,
            'preco' => 'R$ 50,00',
            'sinal' => null,
            'profissionais' => [['id' => $this->ana->id, 'nome' => 'Ana']],
        ]]);
});

test('ver_horarios mostra só os horários livres', function () {
    agendamentoParaOChat('10:00');
    $this->modelo->ferramenta('ver_horarios', ['servico_id' => $this->corte->id, 'data' => '2026-12-14'])->texto('Tem 09:00.');

    dizerAoAssistente('Tem horário segunda?');

    expect(json_decode($this->modelo->ultimoResultado()['content'], true)['horarios_livres'])
        ->toBe(['09:00', '09:30', '10:30', '11:00', '11:30']);
});

test('ver_horarios recusa datas fora do limite', function (string $data) {
    $this->modelo->ferramenta('ver_horarios', ['servico_id' => $this->corte->id, 'data' => $data])->texto('Não dá.');

    dizerAoAssistente('E nesse dia?');

    expect($this->modelo->ultimoResultado())->toMatchArray(['isError' => true]);
})->with(['ontem' => '2026-12-12', 'longe demais' => '2027-06-01', 'inválida' => 'segunda']);

test('não mostra serviços de outro negócio', function () {
    $outro = Servico::factory()->doNegocio(Negocio::factory()->create())->create();
    $this->modelo->ferramenta('ver_horarios', ['servico_id' => $outro->id, 'data' => '2026-12-14'])->texto('Não achei.');

    dizerAoAssistente('E esse serviço?');

    expect($this->modelo->ultimoResultado())->toMatchArray(['isError' => true]);
});

// --- Proposta e confirmação ------------------------------------------------

test('propor um agendamento mostra o resumo e não agenda nada', function () {
    $this->modelo->ferramenta('propor_agendamento', pedidoDeCorte())->texto('Confira e toque em confirmar.');

    dizerAoAssistente('Pode marcar segunda às 10h')
        ->assertOk()
        ->assertJsonPath('proposta.tipo', 'agendar')
        ->assertJsonPath('proposta.resumo.0', 'Corte · R$ 50,00')
        ->assertJsonPath('proposta.resumo.1', 'Segunda-feira, 14/12 às 10:00');

    expect(Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->count())->toBe(0);
});

test('não propõe horário ocupado nem dados inválidos', function (array $mudancas) {
    agendamentoParaOChat('10:00');
    $this->modelo->ferramenta('propor_agendamento', pedidoDeCorte($mudancas))->texto('Não deu.');

    dizerAoAssistente('Marca')->assertJsonPath('proposta', null);

    expect($this->modelo->ultimoResultado())->toMatchArray(['isError' => true]);
})->with([
    'horário ocupado' => [[]],
    'fora do expediente' => [['hora' => '15:00', 'data' => '2026-12-15']],
    'e-mail inválido' => [['hora' => '09:00', 'email' => 'maria']],
]);

test('confirmar agenda pelas regras de sempre e leva à confirmação', function () {
    $this->modelo->ferramenta('propor_agendamento', pedidoDeCorte())->texto('Confirme.');
    dizerAoAssistente('Marca segunda 10h');

    $this->postJson(route('publico.assistente.confirmar', 'barbearia'))
        ->assertOk()
        ->assertJson(['redirecionar' => route('publico.confirmacao', 'barbearia')]);

    $agendamento = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->sole();
    expect($agendamento->status)->toBe(StatusAgendamento::Confirmado)
        ->and($agendamento->inicio->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i'))->toBe('2026-12-14 10:00');

    // A conversa recomeça e a página de confirmação mostra o agendamento
    $this->get(route('publico.confirmacao', 'barbearia'))->assertOk();
    $this->get(route('publico.show', 'barbearia'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('assistente.mensagens', []));
});

test('com sinal, confirmar leva ao link para pagar', function () {
    config(['services.mercadopago.access_token' => 'TEST-123']);
    $this->corte->update(['sinal_centavos' => 2000]);
    $this->modelo->ferramenta('propor_agendamento', pedidoDeCorte())->texto('Confirme.');
    dizerAoAssistente('Marca segunda 10h')->assertJsonPath('proposta.resumo.4', 'Sinal de R$ 20,00 pelo Mercado Pago, em até 30 minutos');

    $resposta = $this->postJson(route('publico.assistente.confirmar', 'barbearia'))->assertOk();

    $agendamento = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->sole();
    expect($agendamento->status)->toBe(StatusAgendamento::Pendente)
        ->and($resposta->json('redirecionar'))->toBe(route('gerenciar.show', $agendamento->token));
});

test('confirmar sem proposta não faz nada', function () {
    $this->postJson(route('publico.assistente.confirmar', 'barbearia'))->assertUnprocessable();

    expect(Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->count())->toBe(0);
});

test('se o horário foi tomado antes de confirmar, avisa e não agenda', function () {
    $this->modelo->ferramenta('propor_agendamento', pedidoDeCorte())->texto('Confirme.');
    dizerAoAssistente('Marca segunda 10h');
    agendamentoParaOChat('10:00');

    $this->postJson(route('publico.assistente.confirmar', 'barbearia'))
        ->assertUnprocessable()
        ->assertJsonStructure(['erro']);

    expect(Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->count())->toBe(1);
});

test('uma mensagem nova descarta a proposta anterior', function () {
    $this->modelo->ferramenta('propor_agendamento', pedidoDeCorte())->texto('Confirme.')->texto('Qual outro horário?');
    dizerAoAssistente('Marca segunda 10h');

    dizerAoAssistente('Na verdade, outro horário')->assertJsonPath('proposta', null);
    $this->postJson(route('publico.assistente.confirmar', 'barbearia'))->assertUnprocessable();
});

test('cada negócio tem a própria conversa', function () {
    $outro = Negocio::factory()->create(['slug' => 'outro']);
    $this->modelo->texto('Oi!');
    dizerAoAssistente('Oi');

    $this->get(route('publico.show', $outro->slug))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('assistente.mensagens', []));
});

test('recomeçar apaga a conversa', function () {
    $this->modelo->texto('Oi!');
    dizerAoAssistente('Oi');

    $this->postJson(route('publico.assistente.recomecar', 'barbearia'))->assertOk()->assertJson(['mensagens' => []]);
    $this->get(route('publico.show', 'barbearia'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('assistente.mensagens', []));
});

// --- Limites e falhas ------------------------------------------------------

test('mensagem vazia ou longa demais é recusada', function (string $mensagem) {
    dizerAoAssistente($mensagem)->assertUnprocessable();

    expect($this->modelo->chamadas)->toBe([]);
})->with(['vazia' => '', 'longa' => str_repeat('a', 1001)]);

test('depois do limite de mensagens o modelo não é chamado', function () {
    // O limite por minuto (20 mensagens) é outra proteção
    $this->withoutMiddleware(ThrottleRequests::class);

    foreach (range(1, AssistenteDeAgendamento::LIMITE_DE_MENSAGENS) as $i) {
        $this->modelo->texto("Resposta {$i}");
        dizerAoAssistente("Mensagem {$i}");
    }

    dizerAoAssistente('Mais uma')->assertOk()->assertJsonPath('limiteAtingido', true);

    expect($this->modelo->chamadas)->toHaveCount(AssistenteDeAgendamento::LIMITE_DE_MENSAGENS);
});

test('uma recusa do modelo vira uma resposta educada', function () {
    $this->modelo->recusa();

    dizerAoAssistente('Algo fora do assunto')
        ->assertOk()
        ->assertJsonPath('mensagens.1.texto', 'Desculpe, não posso ajudar com isso. Posso ajudar a agendar um horário?');
});

test('se o modelo cai, o cliente é avisado e a mensagem não entra no histórico', function () {
    $this->modelo->foraDoAr();

    dizerAoAssistente('Oi')->assertStatus(503)->assertJsonStructure(['erro']);

    $this->get(route('publico.show', 'barbearia'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('assistente.mensagens', []));
});

test('o modelo para depois de muitas consultas seguidas', function () {
    foreach (range(1, 6) as $i) {
        $this->modelo->ferramenta('ver_servicos', [], "chamada-{$i}");
    }

    dizerAoAssistente('Oi')->assertOk()->assertJsonPath('mensagens.1.autor', 'assistente');

    expect($this->modelo->chamadas)->toHaveCount(6);
});

// --- Pelo link do agendamento ----------------------------------------------

test('pelo link, o assistente só remarca e cancela aquele agendamento', function () {
    $agendamento = agendamentoParaOChat();
    $this->modelo->texto('Oi, Maria!');

    dizerAoAssistente('Oi', $agendamento->token)->assertOk();

    $chamada = $this->modelo->chamadas[0];
    expect(array_column($chamada['ferramentas'], 'name'))->toBe(['ver_horarios', 'propor_remarcacao', 'propor_cancelamento'])
        ->and($chamada['instrucoes'])->toContain('Maria Silva')->toContain('segunda-feira, 14/12/2026 às 10:00');

    $this->get(route('gerenciar.show', $agendamento->token))
        ->assertInertia(fn (Assert $pagina) => $pagina->has('assistente.mensagens', 2));
    $this->get(route('publico.show', 'barbearia'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('assistente.mensagens', []));
});

test('pelo link, cancela depois do botão', function () {
    $agendamento = agendamentoParaOChat();
    $this->modelo->ferramenta('propor_cancelamento')->texto('Confirme o cancelamento.');

    dizerAoAssistente('Quero cancelar', $agendamento->token)->assertJsonPath('proposta.tipo', 'cancelar');
    expect($agendamento->fresh()->status)->toBe(StatusAgendamento::Confirmado);

    $this->postJson(route('gerenciar.assistente.confirmar', $agendamento->token))
        ->assertOk()
        ->assertJson(['redirecionar' => route('gerenciar.show', $agendamento->token)]);

    expect($agendamento->fresh()->status)->toBe(StatusAgendamento::Cancelado);
});

test('pelo link, remarca para um horário livre depois do botão', function () {
    $agendamento = agendamentoParaOChat();
    $this->modelo->ferramenta('propor_remarcacao', ['data' => '2026-12-14', 'hora' => '11:00'])->texto('Confirme.');

    dizerAoAssistente('Passa para as 11h', $agendamento->token)->assertJsonPath('proposta.tipo', 'remarcar');
    $this->postJson(route('gerenciar.assistente.confirmar', $agendamento->token))->assertOk();

    expect($agendamento->fresh()->inicio->setTimezone('America/Sao_Paulo')->format('H:i'))->toBe('11:00');
});

test('pelo link, fora do prazo não propõe nem confirma', function () {
    $agendamento = agendamentoParaOChat();
    $this->modelo->ferramenta('propor_cancelamento')->texto('Confirme.')->ferramenta('propor_cancelamento')->texto('Não dá.');
    dizerAoAssistente('Quero cancelar', $agendamento->token);

    // Passa do prazo de 2 horas antes
    $this->travelTo(CarbonImmutable::parse('2026-12-14 08:30', 'America/Sao_Paulo'));

    $this->postJson(route('gerenciar.assistente.confirmar', $agendamento->token))->assertUnprocessable();
    dizerAoAssistente('Quero cancelar', $agendamento->token)->assertJsonPath('proposta', null);

    expect($this->modelo->ultimoResultado())->toMatchArray(['isError' => true])
        ->and($agendamento->fresh()->status)->toBe(StatusAgendamento::Confirmado);
});

test('link inexistente não tem chat', function () {
    dizerAoAssistente('Oi', 'token-que-nao-existe')->assertNotFound();
});

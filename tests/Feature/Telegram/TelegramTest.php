<?php

use App\Enums\StatusAgendamento;
use App\Jobs\EnviarLembrete;
use App\Mail\AgendamentoCancelado;
use App\Mail\AgendamentoConfirmado;
use App\Mail\AtivarLembretesTelegram;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\HorarioAtendimento;
use App\Models\Negocio;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Servico;
use App\Models\Usuario;
use App\Services\AgendarHorario;
use App\Services\Telegram\EnviarLinkDeAtivacao;
use App\Services\Telegram\Telegram;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/*
 * "Hoje" é domingo, 13/12/2026, 12:00 em São Paulo. A Ana atende na segunda (14/12) das
 * 09:00 às 12:00. O agendamento da Maria é segunda às 10:00 (22 horas daqui), com prazo
 * de 2 horas para alterar. A API do Telegram é simulada.
 */
const CHAT_DA_MARIA = '5550001';

const SEGREDO = 'segredo-do-webhook-de-teste';

beforeEach(function () {
    Mail::fake();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 77]])]);
    config([
        'services.telegram.token' => 'TOKEN-DE-TESTE',
        'services.telegram.bot_username' => 'MarcAIBot',
        'services.telegram.webhook_secret' => SEGREDO,
    ]);
    $this->travelTo(CarbonImmutable::parse('2026-12-13 12:00', 'America/Sao_Paulo'));

    $this->negocio = Negocio::factory()->create([
        'nome' => 'Barbearia do Zé',
        'slug' => 'barbearia',
        'telefone' => '(48) 3333-0000',
        'antecedencia_minima_minutos' => 0,
        'intervalo_horarios_minutos' => 30,
        'prazo_alteracao_minutos' => 120,
    ]);
    $this->corte = Servico::factory()->doNegocio($this->negocio)->create(['nome' => 'Corte', 'duracao_minutos' => 30]);
    $this->ana = Profissional::factory()->doNegocio($this->negocio)->create(['nome' => 'Ana']);
    $this->ana->servicos()->attach($this->corte);
    HorarioAtendimento::factory()->doProfissional($this->ana)->noDia(1, '09:00', '12:00')->create();

    $this->maria = Cliente::factory()->doNegocio($this->negocio)->create(['nome' => 'Maria', 'email' => 'maria@example.com']);
    $this->agendamento = Agendamento::factory()
        ->de($this->ana, $this->corte, CarbonImmutable::parse('2026-12-14 10:00', 'America/Sao_Paulo')->utc())
        ->create(['cliente_id' => $this->maria->id, 'status' => StatusAgendamento::Confirmado]);
});

/**
 * Descarta a API simulada do beforeEach, para o teste montar outras respostas.
 */
function novoTelegramSimulado(): void
{
    Http::swap(new HttpFactory);
}

function vincularMaria(): void
{
    test()->maria->update(['telegram_chat_id' => CHAT_DA_MARIA, 'telegram_vinculado_em' => now()]);
}

/**
 * O código de ativação do link que vai por e-mail para a Maria.
 */
function codigoDaMaria(): string
{
    return Str::after((string) app(Telegram::class)->linkParaVincular(test()->maria->fresh()), 'start=');
}

function doTelegram(array $atualizacao)
{
    return test()->postJson(route('telegram.webhook'), $atualizacao, ['X-Telegram-Bot-Api-Secret-Token' => SEGREDO]);
}

function mensagem(string $texto, string $chatId = CHAT_DA_MARIA, string $tipo = 'private'): array
{
    return ['update_id' => 1, 'message' => ['message_id' => 10, 'chat' => ['id' => (int) $chatId, 'type' => $tipo], 'text' => $texto]];
}

function botao(string $dados, string $chatId = CHAT_DA_MARIA): array
{
    return ['update_id' => 2, 'callback_query' => [
        'id' => 'cb-1',
        'data' => $dados,
        'message' => ['message_id' => 77, 'chat' => ['id' => (int) $chatId, 'type' => 'private']],
    ]];
}

function agendamentoDaMaria(): Agendamento
{
    return Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->findOrFail(test()->agendamento->id);
}

/**
 * As chamadas feitas à API do Telegram, como [método, dados].
 *
 * @return list<array{0: string, 1: array<string, mixed>}>
 */
function chamadasAoTelegram(): array
{
    return Http::recorded()
        ->map(fn ($par) => [basename($par[0]->url()), $par[0]->data()])
        ->values()
        ->all();
}

describe('vínculo', function () {
    test('a confirmação e a página do link pedem o link por e-mail, sem mostrar o do bot', function () {
        $this->get(route('gerenciar.show', $this->agendamento->token))
            ->assertInertia(fn ($page) => $page->where('telegram', ['enviar' => route('gerenciar.telegram', $this->agendamento->token)]))
            ->assertDontSee('t.me/');

        $this->withSession(['agendamento_recem_criado' => $this->agendamento->id])
            ->get(route('publico.confirmacao', 'barbearia'))
            ->assertInertia(fn ($page) => $page->where('telegram', ['enviar' => route('publico.telegram', 'barbearia')]))
            ->assertDontSee('t.me/');
    });

    test('sem o bot configurado, o botão não aparece', function () {
        config(['services.telegram.token' => null]);

        $this->get(route('gerenciar.show', $this->agendamento->token))
            ->assertInertia(fn ($page) => $page->where('telegram', null));

        $this->post(route('gerenciar.telegram', $this->agendamento->token))->assertNotFound();
    });

    test('pedir o link manda o e-mail para o cadastro, até 3 vezes por hora', function () {
        foreach (range(1, EnviarLinkDeAtivacao::POR_HORA) as $vez) {
            $this->post(route('gerenciar.telegram', $this->agendamento->token))->assertSessionHasNoErrors();
        }

        $this->post(route('gerenciar.telegram', $this->agendamento->token))->assertSessionHasErrors('telegram');

        Mail::assertQueued(AtivarLembretesTelegram::class, EnviarLinkDeAtivacao::POR_HORA);
        Mail::assertQueued(AtivarLembretesTelegram::class, fn ($email) => $email->hasTo('maria@example.com')
            && str_contains($email->render(), 'https://t.me/MarcAIBot?start='));
    });

    test('na confirmação, o link vai para o e-mail do agendamento recém-feito', function () {
        $this->withSession(['agendamento_recem_criado' => $this->agendamento->id])
            ->post(route('publico.telegram', 'barbearia'))
            ->assertSessionHasNoErrors();

        Mail::assertQueued(AtivarLembretesTelegram::class, fn ($email) => $email->hasTo('maria@example.com'));

        // Sem agendamento na sessão, nada
        $this->flushSession();
        $this->post(route('publico.telegram', 'barbearia'))->assertNotFound();
    });

    test('quem agenda com o e-mail de outra pessoa não liga o próprio Telegram nem muda o cadastro dela', function () {
        $this->post(route('publico.agendar', 'barbearia'), [
            'servico_id' => $this->corte->id,
            'profissional_id' => $this->ana->id,
            'inicio' => '2026-12-14 11:00',
            'nome' => 'Outra Pessoa',
            'email' => 'maria@example.com',
            'telefone' => '(48) 90000-0000',
        ])->assertSessionHasNoErrors();

        $doIntruso = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->latest('id')->firstOrFail();

        // A confirmação não entrega o link do bot, e o token do agendamento não liga nada
        $this->get(route('publico.confirmacao', 'barbearia'))->assertDontSee('t.me/');
        doTelegram(mensagem('/start '.$doIntruso->token, '999'))->assertOk();

        expect($this->maria->fresh())
            ->telegram_chat_id->toBeNull()
            ->nome->toBe('Maria')
            ->and($doIntruso->nomeDoCliente())->toBe('Outra Pessoa');
    });

    test('o e-mail de confirmação traz o link do Telegram até o cliente ligar', function () {
        $link = 'https://t.me/MarcAIBot?start=';

        expect((new AgendamentoConfirmado($this->agendamento->fresh()))->render())->toContain($link);

        vincularMaria();

        expect((new AgendamentoConfirmado($this->agendamento->fresh()))->render())->not->toContain($link);
    });

    test('/start com o código liga o chat ao cliente e confirma', function () {
        doTelegram(mensagem('/start '.codigoDaMaria()))->assertOk();

        expect($this->maria->fresh())
            ->telegram_chat_id->toBe(CHAT_DA_MARIA)
            ->telegram_vinculado_em->not->toBeNull();

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/sendMessage')
            && $request['chat_id'] === CHAT_DA_MARIA
            && str_contains($request['text'], 'Barbearia do Zé'));
    });

    test('o código só serve uma vez', function () {
        $codigo = codigoDaMaria();

        doTelegram(mensagem('/start '.$codigo))->assertOk();
        $this->travel(5)->seconds();
        doTelegram(mensagem('/start '.$codigo, '999'))->assertOk();

        expect($this->maria->fresh()->telegram_chat_id)->toBe(CHAT_DA_MARIA);
        Http::assertSent(fn (Request $request) => $request['chat_id'] === '999' && str_contains($request['text'], 'venceu ou já foi usado'));
    });

    test('o código vence', function () {
        $codigo = codigoDaMaria();

        $this->travel(Telegram::DIAS_DE_VALIDADE_DO_CODIGO + 1)->days();
        doTelegram(mensagem('/start '.$codigo))->assertOk();

        expect($this->maria->fresh()->telegram_chat_id)->toBeNull();
    });

    test('/start sem código ou com código errado explica o que fazer', function (string $texto, string $trecho) {
        doTelegram(mensagem($texto))->assertOk();

        expect($this->maria->fresh()->telegram_chat_id)->toBeNull();
        Http::assertSent(fn (Request $request) => str_contains($request['text'], $trecho));
    })->with([
        'sem código' => ['/start', 'Para ativar'],
        'token do agendamento' => fn () => ['/start '.test()->agendamento->token, 'venceu ou já foi usado'],
        'assinatura errada' => fn () => ['/start '.substr(codigoDaMaria(), 0, -4).'0000', 'venceu ou já foi usado'],
        'código com formato errado' => ['/start abc', 'venceu ou já foi usado'],
    ]);

    test('mensagens de grupo e outros textos são ignorados', function (array $atualizacao) {
        doTelegram($atualizacao)->assertOk();

        Http::assertNothingSent();
    })->with([
        'grupo' => fn () => mensagem('/start '.test()->agendamento->token, '-100', 'group'),
        'outro texto' => fn () => mensagem('oi'),
        'sem mensagem' => [['update_id' => 3]],
    ]);

    test('o webhook recusa quem não manda o segredo certo', function (?string $segredo) {
        $cabecalhos = $segredo === null ? [] : ['X-Telegram-Bot-Api-Secret-Token' => $segredo];

        $this->postJson(route('telegram.webhook'), mensagem('/start '.$this->agendamento->token), $cabecalhos)
            ->assertForbidden();

        expect($this->maria->fresh()->telegram_chat_id)->toBeNull();
    })->with([
        'sem segredo' => [null],
        'segredo errado' => ['outro-segredo'],
    ]);

    test('sem segredo configurado, o webhook fica fechado', function () {
        config(['services.telegram.webhook_secret' => '']);

        $this->postJson(route('telegram.webhook'), mensagem('/start'), ['X-Telegram-Bot-Api-Secret-Token' => ''])
            ->assertForbidden();
    });
});

describe('botões do lembrete', function () {
    beforeEach(fn () => vincularMaria());

    test('confirmar presença marca o agendamento e aparece na agenda', function () {
        doTelegram(botao('confirmar:'.$this->agendamento->id))->assertOk();

        expect(agendamentoDaMaria()->presenca_confirmada_em)->not->toBeNull();

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/answerCallbackQuery') && $request['text'] === 'Presença confirmada!');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/editMessageText')
            && $request['message_id'] === 77
            && str_contains($request['text'], 'Presença confirmada'));

        $dono = Usuario::factory()->create(['negocio_id' => $this->negocio->id]);
        $this->actingAs($dono)
            ->get(route('agenda.index', ['data' => '2026-12-14']))
            ->assertInertia(fn ($page) => $page->where('agendamentos.0.presenca_confirmada', true));
    });

    test('cancelar pede confirmação antes', function () {
        doTelegram(botao('cancelar:'.$this->agendamento->id))->assertOk();

        expect(agendamentoDaMaria()->status)->toBe(StatusAgendamento::Confirmado);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/editMessageText')
            && data_get($request->data(), 'reply_markup.inline_keyboard.0.0.callback_data') === 'cancelar_sim:'.$this->agendamento->id);
    });

    test('"sim, cancelar" cancela, libera o horário e avisa por e-mail', function () {
        doTelegram(botao('cancelar_sim:'.$this->agendamento->id))->assertOk();

        expect(agendamentoDaMaria()->status)->toBe(StatusAgendamento::Cancelado);
        Mail::assertQueued(AgendamentoCancelado::class, fn ($email) => $email->hasTo('maria@example.com'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/editMessageText')
            && str_contains($request['text'], 'Agendamento cancelado'));
    });

    test('"não, voltar" mostra o lembrete de novo, com os botões', function () {
        doTelegram(botao('cancelar_nao:'.$this->agendamento->id))->assertOk();

        expect(agendamentoDaMaria()->status)->toBe(StatusAgendamento::Confirmado);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/editMessageText')
            && data_get($request->data(), 'reply_markup.inline_keyboard.0.0.callback_data') === 'confirmar:'.$this->agendamento->id);
    });

    test('o botão só vale para o chat do próprio cliente', function () {
        doTelegram(botao('cancelar_sim:'.$this->agendamento->id, '999'))->assertOk();

        expect(agendamentoDaMaria()->status)->toBe(StatusAgendamento::Confirmado);
        Http::assertSent(fn (Request $request) => $request['text'] === 'Agendamento não encontrado.');
    });

    test('depois do prazo, o bot explica e não muda nada', function () {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:30', 'America/Sao_Paulo'));

        doTelegram(botao('cancelar_sim:'.$this->agendamento->id))->assertOk();

        expect(agendamentoDaMaria()->status)->toBe(StatusAgendamento::Confirmado);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/editMessageText')
            && str_contains($request['text'], 'prazo para cancelar por aqui já passou')
            && str_contains($request['text'], '(48) 3333-0000'));
    });

    test('agendamento já cancelado não muda', function () {
        $this->agendamento->update(['status' => StatusAgendamento::Cancelado]);

        doTelegram(botao('confirmar:'.$this->agendamento->id))->assertOk();

        expect(agendamentoDaMaria()->presenca_confirmada_em)->toBeNull();
        Http::assertSent(fn (Request $request) => str_contains($request['text'] ?? '', 'não pode mais ser alterado'));
    });
});

describe('lembretes', function () {
    beforeEach(fn () => vincularMaria());

    test('o de 24 horas sai com os botões, uma vez só', function () {
        $this->artisan('lembretes:enviar')->expectsOutputToContain('1 de 24 horas e 0 de 2 horas')->assertSuccessful();

        expect(agendamentoDaMaria()->lembrete_24h_enviado_em)->not->toBeNull();
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/sendMessage')
            && $request['chat_id'] === CHAT_DA_MARIA
            && str_contains($request['text'], 'Lembrete do seu horário')
            && data_get($request->data(), 'reply_markup.inline_keyboard.0.0.callback_data') === 'confirmar:'.$this->agendamento->id);

        $this->artisan('lembretes:enviar')->expectsOutputToContain('0 de 24 horas e 0 de 2 horas');
        expect(chamadasAoTelegram())->toHaveCount(1);
    });

    test('o de 2 horas sai perto do horário, sem botões', function () {
        $this->agendamento->update(['lembrete_24h_enviado_em' => now()]);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:30', 'America/Sao_Paulo'));

        $this->artisan('lembretes:enviar')->expectsOutputToContain('0 de 24 horas e 1 de 2 horas');

        expect(agendamentoDaMaria()->lembrete_2h_enviado_em)->not->toBeNull();
        Http::assertSent(fn (Request $request) => str_contains($request['text'], 'Daqui a pouco')
            && ! isset($request['reply_markup']));
    });

    test('fora da janela, sem Telegram ou cancelado, não sai lembrete', function (string $caso) {
        match ($caso) {
            'longe' => $this->travelTo(CarbonImmutable::parse('2026-12-12 12:00', 'America/Sao_Paulo')),
            'passou' => $this->travelTo(CarbonImmutable::parse('2026-12-14 10:05', 'America/Sao_Paulo')),
            'sem telegram' => $this->maria->update(['telegram_chat_id' => null]),
            'cancelado' => $this->agendamento->update(['status' => StatusAgendamento::Cancelado]),
        };

        $this->artisan('lembretes:enviar')->expectsOutputToContain('0 de 24 horas e 0 de 2 horas');
        Http::assertNothingSent();
    })->with(['longe', 'passou', 'sem telegram', 'cancelado']);

    test('quem marca em cima da hora não recebe o lembrete de 24 horas', function () {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 06:00', 'America/Sao_Paulo'));

        $novo = app(AgendarHorario::class)->executar($this->corte, $this->ana, CarbonImmutable::parse('2026-12-14 11:00', 'America/Sao_Paulo'), [
            'nome' => 'Maria', 'email' => 'maria@example.com', 'telefone' => '(48) 99999-0000',
        ]);

        expect($novo->lembrete_24h_enviado_em)->not->toBeNull()
            ->and($novo->lembrete_2h_enviado_em)->toBeNull();
    });

    test('remarcar faz os lembretes e a presença valerem de novo', function () {
        $this->agendamento->update(['lembrete_24h_enviado_em' => now(), 'presenca_confirmada_em' => now()]);

        app(AgendarHorario::class)->reagendar($this->agendamento, $this->ana, CarbonImmutable::parse('2026-12-21 10:00', 'America/Sao_Paulo'));

        expect(agendamentoDaMaria())
            ->lembrete_24h_enviado_em->toBeNull()
            ->lembrete_2h_enviado_em->toBeNull()
            ->presenca_confirmada_em->toBeNull();
    });

    test('se o cliente bloqueou o bot, ele é desvinculado', function () {
        novoTelegramSimulado();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Forbidden: bot was blocked by the user'], 403)]);

        (new EnviarLembrete($this->agendamento->id, EnviarLembrete::DE_24H))->handle(app(Telegram::class));

        expect($this->maria->fresh()->telegram_chat_id)->toBeNull();
    });

    test('lembrete de agendamento cancelado depois de entrar na fila não sai', function () {
        $this->agendamento->update(['status' => StatusAgendamento::Cancelado]);

        (new EnviarLembrete($this->agendamento->id, EnviarLembrete::DE_24H))->handle(app(Telegram::class));

        Http::assertNothingSent();
    });

    test('o agendador roda os lembretes a cada 5 minutos', function () {
        $evento = collect(app(Schedule::class)->events())
            ->first(fn ($evento) => str_contains($evento->command ?? '', 'lembretes:enviar'));

        expect($evento)->not->toBeNull()
            ->and($evento->expression)->toBe('*/5 * * * *');
    });
});

describe('comandos', function () {
    test('telegram:ouvir trata as mensagens sem webhook', function () {
        novoTelegramSimulado();
        Http::fake([
            'api.telegram.org/*/deleteWebhook' => Http::response(['ok' => true, 'result' => true]),
            'api.telegram.org/*/getUpdates' => Http::response(['ok' => true, 'result' => [
                [...mensagem('/start '.codigoDaMaria()), 'update_id' => 900],
            ]]),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->artisan('telegram:ouvir', ['--uma-vez' => true])->assertSuccessful();

        expect($this->maria->fresh()->telegram_chat_id)->toBe(CHAT_DA_MARIA);
    });

    test('telegram:webhook exige https e o segredo', function () {
        config(['app.url' => 'http://localhost']);
        url()->forceRootUrl('http://localhost');

        $this->artisan('telegram:webhook')->expectsOutputToContain('só aceita webhook em https')->assertFailed();

        url()->forceScheme('https');
        url()->forceRootUrl('https://marcai.example.com');
        $this->artisan('telegram:webhook')->expectsOutputToContain('Webhook ligado em https://marcai.example.com/telegram/webhook')->assertSuccessful();

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/setWebhook')
            && $request['secret_token'] === SEGREDO);
    });

    test('sem o bot configurado, os comandos avisam', function (string $comando) {
        config(['services.telegram.token' => null]);

        $this->artisan($comando, $comando === 'telegram:ouvir' ? ['--uma-vez' => true] : [])
            ->expectsOutputToContain('TELEGRAM_BOT_TOKEN')
            ->assertFailed();
    })->with(['telegram:ouvir', 'telegram:webhook']);
});

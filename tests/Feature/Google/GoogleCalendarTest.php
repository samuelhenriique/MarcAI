<?php

use App\Enums\StatusAgendamento;
use App\Exceptions\HorarioIndisponivel;
use App\Jobs\SincronizarEventoGoogle;
use App\Models\Agendamento;
use App\Models\ContaGoogle;
use App\Models\HorarioAtendimento;
use App\Models\Negocio;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Servico;
use App\Models\Usuario;
use App\Services\AgendarHorario;
use App\Services\Google\GoogleCalendar;
use App\Services\HorariosLivres;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/*
 * "Hoje" é domingo, 13/12/2026, 12:00 em São Paulo. A Ana (usuária do painel) e o Beto
 * atendem na segunda (14/12) das 09:00 às 12:00; o corte dura 30 minutos. A API do
 * Google é simulada: $this->google guarda o que ela vai responder.
 */
beforeEach(function () {
    Mail::fake();
    config(['services.google.client_id' => 'id-de-teste', 'services.google.client_secret' => 'segredo-de-teste']);
    $this->travelTo(CarbonImmutable::parse('2026-12-13 12:00', 'America/Sao_Paulo'));

    $this->negocio = Negocio::factory()->create([
        'nome' => 'Barbearia do Zé',
        'antecedencia_minima_minutos' => 0,
        'intervalo_horarios_minutos' => 30,
        'prazo_alteracao_minutos' => 120,
    ]);
    $this->usuaria = Usuario::factory()->create(['negocio_id' => $this->negocio->id]);
    $this->corte = Servico::factory()->doNegocio($this->negocio)->create(['nome' => 'Corte', 'duracao_minutos' => 30]);
    $this->ana = Profissional::factory()->doNegocio($this->negocio)->create(['nome' => 'Ana', 'usuario_id' => $this->usuaria->id]);
    $this->beto = Profissional::factory()->doNegocio($this->negocio)->create(['nome' => 'Beto']);

    foreach ([$this->ana, $this->beto] as $profissional) {
        $profissional->servicos()->attach($this->corte);
        HorarioAtendimento::factory()->doProfissional($profissional)->noDia(1, '09:00', '12:00')->create();
    }

    // Respostas da API simulada
    $this->google = ['eventos' => [], 'status' => 200, 'patch' => 200, 'token' => 200];
    Http::fake(function (Request $request) {
        $url = $request->url();

        return match (true) {
            str_starts_with($url, 'https://oauth2.googleapis.com/token') => $this->google['token'] === 200
                ? Http::response(['access_token' => 'ya29.novo', 'refresh_token' => '1//refresh', 'expires_in' => 3599])
                : Http::response(['error' => 'invalid_grant'], $this->google['token']),
            str_starts_with($url, 'https://oauth2.googleapis.com/revoke') => Http::response([], 200),
            str_starts_with($url, 'https://openidconnect.googleapis.com') => Http::response(['email' => 'ana@gmail.com']),
            $this->google['status'] !== 200 => Http::response(['error' => 'falhou'], $this->google['status']),
            $request->method() === 'GET' => Http::response(['items' => $this->google['eventos']]),
            $request->method() === 'POST' => Http::response(['id' => 'evento-1', 'status' => 'confirmed']),
            $request->method() === 'PATCH' => Http::response(['id' => 'evento-1', 'status' => 'confirmed'], $this->google['patch']),
            $request->method() === 'DELETE' => Http::response(null, 204),
        };
    });
});

function conectarAna(array $atributos = []): ContaGoogle
{
    return ContaGoogle::factory()->create(['usuario_id' => test()->usuaria->id, ...$atributos]);
}

function agendarNaSegunda(Profissional $profissional, string $hora = '10:00'): Agendamento
{
    return app(AgendarHorario::class)->executar(test()->corte, $profissional, CarbonImmutable::parse("2026-12-14 {$hora}", 'America/Sao_Paulo'), [
        'nome' => 'Maria', 'email' => 'maria@example.com', 'telefone' => '(48) 99999-0000',
    ]);
}

function recarregar(Agendamento $agendamento): Agendamento
{
    return Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->findOrFail($agendamento->id);
}

function chamadasAoCalendar(?string $metodo = null): array
{
    return Http::recorded()
        ->map(fn ($par) => $par[0])
        ->filter(fn (Request $request) => str_contains($request->url(), 'googleapis.com/calendar') && ($metodo === null || $request->method() === $metodo))
        ->values()
        ->all();
}

function horasLivres(Profissional $profissional): array
{
    return array_map(fn ($inicio) => $inicio->format('H:i'), app(HorariosLivres::class)->doProfissional($profissional, test()->corte, '2026-12-14'));
}

describe('conexão', function () {
    test('a tela mostra se o Google está configurado e conectado', function () {
        $this->actingAs($this->usuaria)
            ->get(route('google-calendar.edit'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('settings/google-calendar')
                ->where('configurado', true)
                ->where('conta', null)
                ->where('profissional', 'Ana')
                ->where('enderecoDeRetorno', route('google-calendar.retorno')));

        conectarAna(['email' => 'ana@gmail.com']);

        $this->actingAs($this->usuaria->fresh())
            ->get(route('google-calendar.edit'))
            ->assertInertia(fn ($page) => $page->where('conta.email', 'ana@gmail.com')->missing('conta.access_token'));
    });

    test('conectar manda para o Google pedindo acesso offline aos eventos', function () {
        $resposta = $this->actingAs($this->usuaria)->post(route('google-calendar.conectar'));

        $destino = $resposta->headers->get('Location');
        parse_str((string) parse_url($destino, PHP_URL_QUERY), $parametros);

        expect($destino)->toStartWith('https://accounts.google.com/o/oauth2/v2/auth')
            ->and($parametros)
            ->client_id->toBe('id-de-teste')
            ->redirect_uri->toBe(route('google-calendar.retorno'))
            ->access_type->toBe('offline')
            ->prompt->toBe('consent')
            ->state->toBe(session('google_oauth_estado'))
            ->and($parametros['scope'])->toContain('https://www.googleapis.com/auth/calendar.events');
    });

    test('o retorno do Google guarda a conta, com os tokens criptografados, e leva os agendamentos futuros', function () {
        $futuro = Agendamento::factory()
            ->de($this->ana, $this->corte, CarbonImmutable::parse('2026-12-14 10:00', 'America/Sao_Paulo')->utc())
            ->create(['status' => StatusAgendamento::Confirmado]);
        Agendamento::factory()
            ->de($this->ana, $this->corte, CarbonImmutable::parse('2026-12-14 11:00', 'America/Sao_Paulo')->utc())
            ->cancelado()
            ->create();

        $this->actingAs($this->usuaria)
            ->withSession(['google_oauth_estado' => 'estado-certo'])
            ->get(route('google-calendar.retorno', ['state' => 'estado-certo', 'code' => 'codigo-do-google']))
            ->assertRedirect(route('google-calendar.edit'));

        $conta = $this->usuaria->contaGoogle()->firstOrFail();

        expect($conta)
            ->email->toBe('ana@gmail.com')
            ->access_token->toBe('ya29.novo')
            ->refresh_token->toBe('1//refresh')
            ->and(DB::table('contas_google')->value('refresh_token'))->not->toBe('1//refresh');

        // Só o agendamento ativo foi para o Google
        expect(chamadasAoCalendar('POST'))->toHaveCount(1)
            ->and(recarregar($futuro)->google_evento_id)->toBe('evento-1');
    });

    test('retorno com state errado ou recusado não conecta', function (array $parametros) {
        $this->actingAs($this->usuaria)
            ->withSession(['google_oauth_estado' => 'estado-certo'])
            ->get(route('google-calendar.retorno', $parametros))
            ->assertRedirect(route('google-calendar.edit'));

        expect(ContaGoogle::count())->toBe(0);
    })->with([
        'state errado' => [['state' => 'outro', 'code' => 'codigo']],
        'sem state' => [['code' => 'codigo']],
        'recusado no Google' => [['state' => 'estado-certo', 'error' => 'access_denied']],
    ]);

    test('desconectar tira o acesso no Google e apaga a conta', function () {
        conectarAna();

        $this->actingAs($this->usuaria)
            ->delete(route('google-calendar.desconectar'))
            ->assertRedirect(route('google-calendar.edit'));

        expect(ContaGoogle::count())->toBe(0);
        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://oauth2.googleapis.com/revoke'));
    });

    test('sem o Google configurado, não dá para conectar', function () {
        config(['services.google.client_id' => null]);

        $this->actingAs($this->usuaria)->get(route('google-calendar.edit'))
            ->assertInertia(fn ($page) => $page->where('configurado', false));
        $this->actingAs($this->usuaria)->post(route('google-calendar.conectar'))->assertNotFound();
    });

    test('precisa estar logado', function () {
        $this->get(route('google-calendar.edit'))->assertRedirect(route('login'));
    });
});

describe('eventos', function () {
    test('agendar cria o evento na agenda da profissional', function () {
        $conta = conectarAna();

        $agendamento = recarregar(agendarNaSegunda($this->ana));

        expect($agendamento)
            ->google_evento_id->toBe('evento-1')
            ->conta_google_id->toBe($conta->id);

        [$criacao] = chamadasAoCalendar('POST');

        expect($criacao->url())->toBe('https://www.googleapis.com/calendar/v3/calendars/primary/events')
            ->and($criacao['summary'])->toBe('Corte · Maria')
            ->and($criacao['start'])->toBe(['dateTime' => '2026-12-14T13:00:00+00:00', 'timeZone' => 'America/Sao_Paulo'])
            ->and($criacao['end']['dateTime'])->toBe('2026-12-14T13:30:00+00:00')
            ->and($criacao['description'])->toContain('(48) 99999-0000')
            ->and($criacao['extendedProperties']['private']['marcai_agendamento_id'])->toBe((string) $agendamento->id);
    });

    test('sem conta conectada, nada vai para o Google', function () {
        agendarNaSegunda($this->beto);

        expect(chamadasAoCalendar())->toBe([]);
    });

    test('remarcar atualiza o mesmo evento', function () {
        conectarAna();
        $agendamento = agendarNaSegunda($this->ana);

        app(AgendarHorario::class)->reagendar(recarregar($agendamento), $this->ana, CarbonImmutable::parse('2026-12-14 11:00', 'America/Sao_Paulo'));

        [$atualizacao] = chamadasAoCalendar('PATCH');
        expect($atualizacao->url())->toEndWith('/events/evento-1')
            ->and($atualizacao['start']['dateTime'])->toBe('2026-12-14T14:00:00+00:00')
            ->and(chamadasAoCalendar('POST'))->toHaveCount(1);
    });

    test('remarcar para um profissional sem Google apaga o evento da conta antiga', function () {
        conectarAna();
        $agendamento = agendarNaSegunda($this->ana);

        app(AgendarHorario::class)->reagendar(recarregar($agendamento), $this->beto, CarbonImmutable::parse('2026-12-14 11:00', 'America/Sao_Paulo'));

        expect(chamadasAoCalendar('DELETE'))->toHaveCount(1)
            ->and(recarregar($agendamento))
            ->google_evento_id->toBeNull()
            ->conta_google_id->toBeNull();
    });

    test('cancelar apaga o evento', function () {
        conectarAna();
        $agendamento = agendarNaSegunda($this->ana);

        app(AgendarHorario::class)->cancelar(recarregar($agendamento), peloNegocio: true);

        [$exclusao] = chamadasAoCalendar('DELETE');
        expect($exclusao->url())->toEndWith('/events/evento-1')
            ->and(recarregar($agendamento)->google_evento_id)->toBeNull();
    });

    test('se o evento foi apagado no Google, ele é criado de novo', function () {
        conectarAna();
        $agendamento = agendarNaSegunda($this->ana);
        $this->google['patch'] = 404;

        (new SincronizarEventoGoogle($agendamento->id))->handle(app(GoogleCalendar::class));

        expect(chamadasAoCalendar('POST'))->toHaveCount(2);
    });

    test('token vencido é renovado antes de chamar o Google', function () {
        $conta = conectarAna(['expira_em' => now()->subMinute(), 'access_token' => 'ya29.velho']);

        agendarNaSegunda($this->ana);

        [$criacao] = chamadasAoCalendar('POST');
        expect($criacao->header('Authorization'))->toBe(['Bearer ya29.novo'])
            ->and($conta->fresh()->access_token)->toBe('ya29.novo');
    });

    test('acesso revogado no Google apaga a conexão sem quebrar o agendamento', function () {
        conectarAna(['expira_em' => now()->subMinute()]);
        $this->google['token'] = 400;

        $agendamento = agendarNaSegunda($this->ana);

        expect(ContaGoogle::count())->toBe(0)
            ->and(recarregar($agendamento)->status)->toBe(StatusAgendamento::Confirmado)
            ->and(chamadasAoCalendar())->toBe([]);
    });

    test('com o Google fora do ar, o job falha para tentar de novo', function () {
        conectarAna();
        $agendamento = Agendamento::factory()
            ->de($this->ana, $this->corte, CarbonImmutable::parse('2026-12-14 10:00', 'America/Sao_Paulo')->utc())
            ->create(['status' => StatusAgendamento::Confirmado]);
        $this->google['status'] = 503;

        expect(fn () => (new SincronizarEventoGoogle($agendamento->id))->handle(app(GoogleCalendar::class)))
            ->toThrow(RequestException::class);
    });
});

describe('horários ocupados no Google', function () {
    test('eventos ocupados tiram os horários; os do MarcAI, os "disponível" e os cancelados não', function () {
        conectarAna();
        $this->google['eventos'] = [
            ['id' => 'reuniao', 'start' => ['dateTime' => '2026-12-14T10:00:00-03:00'], 'end' => ['dateTime' => '2026-12-14T11:00:00-03:00']],
            ['id' => 'do-marcai', 'start' => ['dateTime' => '2026-12-14T09:00:00-03:00'], 'end' => ['dateTime' => '2026-12-14T09:30:00-03:00'],
                'extendedProperties' => ['private' => ['marcai_agendamento_id' => '99']]],
            ['id' => 'livre', 'transparency' => 'transparent', 'start' => ['dateTime' => '2026-12-14T11:00:00-03:00'], 'end' => ['dateTime' => '2026-12-14T11:30:00-03:00']],
            ['id' => 'cancelado', 'status' => 'cancelled', 'start' => ['dateTime' => '2026-12-14T11:30:00-03:00'], 'end' => ['dateTime' => '2026-12-14T12:00:00-03:00']],
        ];

        expect(horasLivres($this->ana))->toBe(['09:00', '09:30', '11:00', '11:30'])
            ->and(horasLivres($this->beto))->toHaveCount(6);
    });

    test('evento de dia inteiro ocupa o dia todo', function () {
        conectarAna();
        $this->google['eventos'] = [
            ['id' => 'folga', 'start' => ['date' => '2026-12-14'], 'end' => ['date' => '2026-12-15']],
        ];

        expect(horasLivres($this->ana))->toBe([]);
    });

    test('com o Google fora do ar, a página continua com a agenda do MarcAI', function () {
        conectarAna();
        $this->google['status'] = 500;

        expect(horasLivres($this->ana))->toHaveCount(6);
    });

    test('a consulta ao Google fica 2 minutos em cache', function () {
        conectarAna();

        horasLivres($this->ana);
        horasLivres($this->ana);
        expect(chamadasAoCalendar('GET'))->toHaveCount(1);

        $this->travel(3)->minutes();
        horasLivres($this->ana);
        expect(chamadasAoCalendar('GET'))->toHaveCount(2);
    });

    test('quem não conectou não consulta o Google', function () {
        horasLivres($this->ana);

        expect(chamadasAoCalendar())->toBe([]);
    });

    test('um horário ocupado no Google é recusado ao agendar', function () {
        conectarAna();
        $this->google['eventos'] = [
            ['id' => 'reuniao', 'start' => ['dateTime' => '2026-12-14T10:00:00-03:00'], 'end' => ['dateTime' => '2026-12-14T11:00:00-03:00']],
        ];

        expect(fn () => agendarNaSegunda($this->ana, '10:00'))->toThrow(HorarioIndisponivel::class);
    });
});

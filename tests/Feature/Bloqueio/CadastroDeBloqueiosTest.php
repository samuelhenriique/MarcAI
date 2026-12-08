<?php

use App\Models\Bloqueio;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Usuario;
use Illuminate\Support\Carbon;

function dadosValidosDoBloqueio(array $alteracoes = []): array
{
    return [
        'profissional_id' => null,
        'data_inicio' => '2026-12-25',
        'data_fim' => '2026-12-25',
        'dia_inteiro' => true,
        'motivo' => 'Natal',
        ...$alteracoes,
    ];
}

beforeEach(function () {
    // 10/12/2026 às 15:00 em São Paulo (18:00 UTC)
    $this->travelTo(Carbon::parse('2026-12-10 18:00:00', 'UTC'));

    $this->dono = Usuario::factory()->create();
    $this->negocio = $this->dono->negocio;
    $this->negocio->update(['fuso_horario' => 'America/Sao_Paulo']);
});

describe('cadastro', function () {
    test('um feriado de dia inteiro vale para o negócio e vai de 00:00 a 00:00 no fuso do negócio', function () {
        $this->actingAs($this->dono)
            ->post(route('bloqueios.store'), dadosValidosDoBloqueio())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('bloqueios.index'));

        $bloqueio = Bloqueio::withoutGlobalScope(EscopoDoNegocio::class)->sole();

        expect($bloqueio->negocio_id)->toBe($this->negocio->id)
            ->and($bloqueio->profissional_id)->toBeNull()
            ->and($bloqueio->motivo)->toBe('Natal')
            // São Paulo é UTC-3: 00:00 local = 03:00 UTC
            ->and($bloqueio->inicio->utc()->toDateTimeString())->toBe('2026-12-25 03:00:00')
            ->and($bloqueio->fim->utc()->toDateTimeString())->toBe('2026-12-26 03:00:00');
    });

    test('vários dias inteiros terminam à meia-noite depois do último dia', function () {
        $this->actingAs($this->dono)
            ->post(route('bloqueios.store'), dadosValidosDoBloqueio(['data_inicio' => '2026-12-24', 'data_fim' => '2026-12-26']))
            ->assertSessionHasNoErrors();

        expect(Bloqueio::sole()->fim->utc()->toDateTimeString())->toBe('2026-12-27 03:00:00');
    });

    test('uma folga de algumas horas vale só para o profissional', function () {
        $profissional = Profissional::factory()->doNegocio($this->negocio)->create();

        $this->actingAs($this->dono)
            ->post(route('bloqueios.store'), dadosValidosDoBloqueio([
                'profissional_id' => $profissional->id,
                'data_inicio' => '2026-12-15',
                'data_fim' => '2026-12-15',
                'dia_inteiro' => false,
                'hora_inicio' => '14:00',
                'hora_fim' => '16:30',
                'motivo' => '',
            ]))
            ->assertSessionHasNoErrors();

        $bloqueio = Bloqueio::sole();

        expect($bloqueio->profissional_id)->toBe($profissional->id)
            ->and($bloqueio->motivo)->toBeNull()
            ->and($bloqueio->inicio->utc()->toDateTimeString())->toBe('2026-12-15 17:00:00')
            ->and($bloqueio->fim->utc()->toDateTimeString())->toBe('2026-12-15 19:30:00');
    });

    test('com dia inteiro marcado, as horas são ignoradas', function () {
        $this->actingAs($this->dono)
            ->post(route('bloqueios.store'), dadosValidosDoBloqueio(['hora_inicio' => 'lixo', 'hora_fim' => '']))
            ->assertSessionHasNoErrors();
    });

    test('sem dia inteiro, as horas são obrigatórias', function () {
        $this->actingAs($this->dono)
            ->post(route('bloqueios.store'), dadosValidosDoBloqueio(['dia_inteiro' => false]))
            ->assertSessionHasErrors(['hora_inicio', 'hora_fim']);
    });

    test('o fim precisa ser depois do início', function () {
        $this->actingAs($this->dono)
            ->post(route('bloqueios.store'), dadosValidosDoBloqueio([
                'dia_inteiro' => false,
                'hora_inicio' => '16:00',
                'hora_fim' => '14:00',
            ]))
            ->assertSessionHasErrors(['hora_fim' => 'O fim deve ser depois do início.']);

        expect(Bloqueio::count())->toBe(0);
    });

    test('a data de fim não pode ser antes da data de início', function () {
        $this->actingAs($this->dono)
            ->post(route('bloqueios.store'), dadosValidosDoBloqueio(['data_inicio' => '2026-12-26', 'data_fim' => '2026-12-25']))
            ->assertSessionHasErrors('data_fim');
    });

    test('um período que já passou é recusado', function () {
        $this->actingAs($this->dono)
            ->post(route('bloqueios.store'), dadosValidosDoBloqueio(['data_inicio' => '2026-12-01', 'data_fim' => '2026-12-01']))
            ->assertSessionHasErrors(['data_fim' => 'Este período já passou.']);
    });

    test('um período que já começou, mas não terminou, é aceito', function () {
        $this->actingAs($this->dono)
            ->post(route('bloqueios.store'), dadosValidosDoBloqueio(['data_inicio' => '2026-12-10', 'data_fim' => '2026-12-10']))
            ->assertSessionHasNoErrors();
    });

    test('não dá para bloquear profissional de outro negócio', function () {
        $deOutro = Profissional::factory()->create();

        $this->actingAs($this->dono)
            ->post(route('bloqueios.store'), dadosValidosDoBloqueio(['profissional_id' => $deOutro->id]))
            ->assertSessionHasErrors('profissional_id');
    });

    test('o motivo pode ter até 100 caracteres', function () {
        $this->actingAs($this->dono)
            ->post(route('bloqueios.store'), dadosValidosDoBloqueio(['motivo' => str_repeat('a', 101)]))
            ->assertSessionHasErrors('motivo');
    });

    test('o formulário traz os profissionais do negócio e a data de hoje no fuso do negócio', function () {
        Profissional::factory()->doNegocio($this->negocio)->create(['nome' => 'João']);
        Profissional::factory()->create(['nome' => 'De outro negócio']);

        $this->actingAs($this->dono)
            ->get(route('bloqueios.create'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('bloqueios/formulario')
                ->has('profissionais', 1)
                ->where('profissionais.0.nome', 'João')
                ->where('hoje', '2026-12-10'));
    });
});

describe('listagem', function () {
    test('mostra só os bloqueios vigentes, em ordem, com o período no fuso do negócio', function () {
        $joao = Profissional::factory()->doNegocio($this->negocio)->create(['nome' => 'João']);

        Bloqueio::factory()->doNegocio($this->negocio)->create([
            'inicio' => Carbon::parse('2026-12-25 03:00', 'UTC'),
            'fim' => Carbon::parse('2026-12-26 03:00', 'UTC'),
            'motivo' => 'Natal',
        ]);
        Bloqueio::factory()->doProfissional($joao)->create([
            'inicio' => Carbon::parse('2026-12-15 17:00', 'UTC'),
            'fim' => Carbon::parse('2026-12-15 19:30', 'UTC'),
            'motivo' => null,
        ]);
        Bloqueio::factory()->doNegocio($this->negocio)->passado()->create();
        Bloqueio::factory()->create();

        $this->actingAs($this->dono)
            ->get(route('bloqueios.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('bloqueios/index')
                ->has('bloqueios', 2)
                ->where('bloqueios.0.periodo', '15/12/2026, das 14:00 às 16:30')
                ->where('bloqueios.0.profissional', 'João')
                ->where('bloqueios.1.periodo', '25/12/2026 (dia inteiro)')
                ->where('bloqueios.1.profissional', null)
                ->where('bloqueios.1.motivo', 'Natal')
                ->where('podeGerenciar', true));
    });

    test('um bloqueio que já começou aparece como em andamento', function () {
        Bloqueio::factory()->doNegocio($this->negocio)->create([
            'inicio' => now()->subHour(),
            'fim' => now()->addHour(),
        ]);

        $this->actingAs($this->dono)
            ->get(route('bloqueios.index'))
            ->assertInertia(fn ($page) => $page->where('bloqueios.0.em_andamento', true));
    });
});

describe('período por extenso', function () {
    test('descreve o período no fuso informado', function (string $inicio, string $fim, string $esperado) {
        $bloqueio = new Bloqueio([
            'inicio' => Carbon::parse($inicio, 'America/Sao_Paulo')->utc(),
            'fim' => Carbon::parse($fim, 'America/Sao_Paulo')->utc(),
        ]);

        expect($bloqueio->periodoPorExtenso('America/Sao_Paulo'))->toBe($esperado);
    })->with([
        'um dia' => ['2026-12-25 00:00', '2026-12-26 00:00', '25/12/2026 (dia inteiro)'],
        'vários dias' => ['2026-12-24 00:00', '2026-12-27 00:00', '24/12/2026 a 26/12/2026 (dias inteiros)'],
        'algumas horas' => ['2026-12-15 14:00', '2026-12-15 16:30', '15/12/2026, das 14:00 às 16:30'],
        'atravessa a noite' => ['2026-12-15 22:00', '2026-12-16 02:00', '15/12/2026 às 22:00 até 16/12/2026 às 02:00'],
    ]);
});

describe('remoção', function () {
    test('o dono remove um bloqueio', function () {
        $bloqueio = Bloqueio::factory()->doNegocio($this->negocio)->create();

        $this->actingAs($this->dono)
            ->delete(route('bloqueios.destroy', $bloqueio))
            ->assertRedirect(route('bloqueios.index'));

        expect(Bloqueio::count())->toBe(0);
    });
});

describe('escopos', function () {
    test('"queValemPara" traz os do profissional e os do negócio inteiro', function () {
        $joao = Profissional::factory()->doNegocio($this->negocio)->create();
        $maria = Profissional::factory()->doNegocio($this->negocio)->create();

        $feriado = Bloqueio::factory()->doNegocio($this->negocio)->create();
        $folgaDoJoao = Bloqueio::factory()->doProfissional($joao)->create();
        Bloqueio::factory()->doProfissional($maria)->create();

        $this->actingAs($this->dono);

        expect(Bloqueio::queValemPara($joao)->pluck('id')->sort()->values()->all())
            ->toBe([$feriado->id, $folgaDoJoao->id]);
    });
});

describe('permissões', function () {
    test('o profissional do painel vê os bloqueios, mas não gerencia', function () {
        $usuario = Usuario::factory()->profissional()->doNegocio($this->negocio)->create();
        $bloqueio = Bloqueio::factory()->doNegocio($this->negocio)->create();

        $this->actingAs($usuario)
            ->get(route('bloqueios.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('bloqueios', 1)->where('podeGerenciar', false));

        $this->actingAs($usuario)->get(route('bloqueios.create'))->assertForbidden();
        $this->actingAs($usuario)->post(route('bloqueios.store'), dadosValidosDoBloqueio())->assertForbidden();
        $this->actingAs($usuario)->delete(route('bloqueios.destroy', $bloqueio))->assertForbidden();

        expect(Bloqueio::count())->toBe(1);
    });

    test('bloqueio de outro negócio não é encontrado', function () {
        $deOutro = Bloqueio::factory()->create();

        $this->actingAs($this->dono)->delete(route('bloqueios.destroy', $deOutro))->assertNotFound();

        expect(Bloqueio::withoutGlobalScope(EscopoDoNegocio::class)->find($deOutro->id))->not->toBeNull();
    });
});

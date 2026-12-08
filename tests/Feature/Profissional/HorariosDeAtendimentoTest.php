<?php

use App\Models\HorarioAtendimento;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Usuario;

beforeEach(function () {
    $this->dono = Usuario::factory()->create();
    $this->negocio = $this->dono->negocio;
    $this->profissional = Profissional::factory()->doNegocio($this->negocio)->create();
});

function salvarHorarios(array $intervalos)
{
    return test()->actingAs(test()->dono)
        ->put(route('profissionais.horarios.update', test()->profissional), ['intervalos' => $intervalos]);
}

function intervalosSalvos(): array
{
    return test()->profissional->horarios()
        ->orderBy('dia_semana')
        ->orderBy('inicio')
        ->get()
        ->map(fn (HorarioAtendimento $h) => [$h->dia_semana, $h->inicioCurto(), $h->fimCurto()])
        ->all();
}

describe('tela', function () {
    test('o dono vê a semana do profissional, com horas no formato HH:MM', function () {
        HorarioAtendimento::factory()->doProfissional($this->profissional)->noDia(1, '13:00', '18:00')->create();
        HorarioAtendimento::factory()->doProfissional($this->profissional)->noDia(1, '09:00', '12:00')->create();

        $this->actingAs($this->dono)
            ->get(route('profissionais.horarios.edit', $this->profissional))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('profissionais/horarios')
                ->where('profissional.id', $this->profissional->id)
                ->where('intervalos', [
                    ['dia_semana' => 1, 'inicio' => '09:00', 'fim' => '12:00'],
                    ['dia_semana' => 1, 'inicio' => '13:00', 'fim' => '18:00'],
                ])
                ->has('diasDaSemana', 7));
    });

    test('a lista de profissionais avisa quem ainda não tem horários', function () {
        $comHorario = Profissional::factory()->doNegocio($this->negocio)->create(['nome' => 'B com horário']);
        HorarioAtendimento::factory()->doProfissional($comHorario)->create();
        $this->profissional->update(['nome' => 'A sem horário']);

        $this->actingAs($this->dono)
            ->get(route('profissionais.index'))
            ->assertInertia(fn ($page) => $page
                ->where('profissionais.0.tem_horarios', false)
                ->where('profissionais.1.tem_horarios', true));
    });
});

describe('salvar a semana', function () {
    test('o dono salva vários intervalos no mesmo dia', function () {
        salvarHorarios([
            ['dia_semana' => 1, 'inicio' => '13:00', 'fim' => '18:00'],
            ['dia_semana' => 1, 'inicio' => '09:00', 'fim' => '12:00'],
            ['dia_semana' => 6, 'inicio' => '08:00', 'fim' => '12:00'],
        ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profissionais.index'));

        expect(intervalosSalvos())->toBe([
            [1, '09:00', '12:00'],
            [1, '13:00', '18:00'],
            [6, '08:00', '12:00'],
        ]);
    });

    test('a lista enviada substitui a semana anterior', function () {
        HorarioAtendimento::factory()->doProfissional($this->profissional)->noDia(2, '09:00', '18:00')->create();

        salvarHorarios([['dia_semana' => 3, 'inicio' => '10:00', 'fim' => '16:00']])->assertSessionHasNoErrors();

        expect(intervalosSalvos())->toBe([[3, '10:00', '16:00']]);
    });

    test('lista vazia deixa o profissional sem horários', function () {
        HorarioAtendimento::factory()->doProfissional($this->profissional)->create();

        salvarHorarios([])->assertSessionHasNoErrors();

        expect(intervalosSalvos())->toBe([]);
    });

    test('intervalos que só encostam são aceitos', function () {
        salvarHorarios([
            ['dia_semana' => 1, 'inicio' => '09:00', 'fim' => '12:00'],
            ['dia_semana' => 1, 'inicio' => '12:00', 'fim' => '13:00'],
        ])->assertSessionHasNoErrors();
    });

    test('o mesmo horário em dias diferentes não é sobreposição', function () {
        salvarHorarios([
            ['dia_semana' => 1, 'inicio' => '09:00', 'fim' => '18:00'],
            ['dia_semana' => 2, 'inicio' => '09:00', 'fim' => '18:00'],
        ])->assertSessionHasNoErrors();
    });

    test('os intervalos ficam no negócio do profissional', function () {
        salvarHorarios([['dia_semana' => 1, 'inicio' => '09:00', 'fim' => '18:00']]);

        expect(HorarioAtendimento::withoutGlobalScope(EscopoDoNegocio::class)->sole()->negocio_id)
            ->toBe($this->negocio->id);
    });
});

describe('validação', function () {
    test('intervalos sobrepostos no mesmo dia são recusados', function () {
        salvarHorarios([
            ['dia_semana' => 1, 'inicio' => '09:00', 'fim' => '12:00'],
            ['dia_semana' => 1, 'inicio' => '11:00', 'fim' => '14:00'],
        ])->assertSessionHasErrors(['intervalos.1.inicio' => 'Este intervalo se sobrepõe a outro na segunda.']);

        expect(intervalosSalvos())->toBe([]);
    });

    test('um intervalo dentro de outro é sobreposição', function () {
        salvarHorarios([
            ['dia_semana' => 1, 'inicio' => '08:00', 'fim' => '18:00'],
            ['dia_semana' => 1, 'inicio' => '10:00', 'fim' => '11:00'],
        ])->assertSessionHasErrors('intervalos.1.inicio');
    });

    test('a sobreposição é encontrada mesmo fora de ordem', function () {
        salvarHorarios([
            ['dia_semana' => 1, 'inicio' => '13:00', 'fim' => '18:00'],
            ['dia_semana' => 1, 'inicio' => '09:00', 'fim' => '13:30'],
        ])->assertSessionHasErrors('intervalos.0.inicio');
    });

    test('o fim precisa ser depois do início', function (string $inicio, string $fim) {
        salvarHorarios([['dia_semana' => 1, 'inicio' => $inicio, 'fim' => $fim]])
            ->assertSessionHasErrors(['intervalos.0.fim' => 'O fim deve ser depois do início.']);
    })->with([
        'invertido' => ['18:00', '09:00'],
        'igual' => ['09:00', '09:00'],
    ]);

    test('os horários andam de 5 em 5 minutos', function () {
        salvarHorarios([['dia_semana' => 1, 'inicio' => '09:03', 'fim' => '12:00']])
            ->assertSessionHasErrors('intervalos.0.inicio');
    });

    test('dados inválidos são recusados', function (array $intervalo, string $campo) {
        salvarHorarios([[...['dia_semana' => 1, 'inicio' => '09:00', 'fim' => '18:00'], ...$intervalo]])
            ->assertSessionHasErrors("intervalos.0.{$campo}");
    })->with([
        'dia 7' => [['dia_semana' => 7], 'dia_semana'],
        'dia negativo' => [['dia_semana' => -1], 'dia_semana'],
        'hora sem formato' => [['inicio' => '9h'], 'inicio'],
        'hora 25' => [['fim' => '25:00'], 'fim'],
        'sem fim' => [['fim' => ''], 'fim'],
    ]);

    test('no máximo 6 intervalos por dia', function () {
        $intervalos = collect(range(0, 6))->map(fn (int $i) => [
            'dia_semana' => 1,
            'inicio' => sprintf('%02d:00', 8 + $i),
            'fim' => sprintf('%02d:30', 8 + $i),
        ])->all();

        salvarHorarios($intervalos)->assertSessionHasErrors('intervalos.0.inicio');
    });

    test('a lista de intervalos precisa ser enviada', function () {
        $this->actingAs($this->dono)
            ->put(route('profissionais.horarios.update', $this->profissional), [])
            ->assertSessionHasErrors('intervalos');
    });
});

describe('permissões', function () {
    test('o profissional do painel não edita horários', function () {
        $usuario = Usuario::factory()->profissional()->doNegocio($this->negocio)->create();

        $this->actingAs($usuario)->get(route('profissionais.horarios.edit', $this->profissional))->assertForbidden();
        $this->actingAs($usuario)
            ->put(route('profissionais.horarios.update', $this->profissional), ['intervalos' => []])
            ->assertForbidden();
    });

    test('horários de profissional de outro negócio não são encontrados', function () {
        $deOutro = Profissional::factory()->create();
        HorarioAtendimento::factory()->doProfissional($deOutro)->create();

        $this->actingAs($this->dono)->get(route('profissionais.horarios.edit', $deOutro))->assertNotFound();
        $this->actingAs($this->dono)
            ->put(route('profissionais.horarios.update', $deOutro), ['intervalos' => []])
            ->assertNotFound();

        expect(HorarioAtendimento::withoutGlobalScope(EscopoDoNegocio::class)->where('profissional_id', $deOutro->id)->count())
            ->toBe(1);
    });
});

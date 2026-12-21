<?php

use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Profissional;
use App\Models\Servico;
use App\Models\Usuario;
use Carbon\CarbonImmutable;

/*
 * "Hoje" é segunda, 14/12/2026, em São Paulo. A semana vai de 14/12 a 20/12.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', 'America/Sao_Paulo'));

    $this->dono = Usuario::factory()->create();
    $this->negocio = $this->dono->negocio;
    $this->servico = Servico::factory()->doNegocio($this->negocio)->create(['duracao_minutos' => 30]);
    $this->ana = Profissional::factory()->doNegocio($this->negocio)->create(['nome' => 'Ana']);
    $this->bruno = Profissional::factory()->doNegocio($this->negocio)->create(['nome' => 'Bruno']);
});

function agendarNoPainel(Profissional $profissional, string $quando, array $atributos = []): Agendamento
{
    return Agendamento::factory()
        ->de($profissional, test()->servico, CarbonImmutable::parse($quando, 'America/Sao_Paulo')->utc())
        ->create($atributos);
}

test('o dono vê os agendamentos do dia de todos, em ordem', function () {
    agendarNoPainel($this->bruno, '2026-12-14 15:00');
    agendarNoPainel($this->ana, '2026-12-14 09:00', [
        'cliente_id' => Cliente::factory()->doNegocio($this->negocio)->create(['nome' => 'Maria'])->id,
    ]);
    agendarNoPainel($this->ana, '2026-12-15 09:00'); // outro dia
    Agendamento::factory()->create(); // outro negócio

    $this->actingAs($this->dono)
        ->get(route('agenda.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('agenda/index')
            ->where('visao', 'dia')
            ->where('data', '2026-12-14')
            ->where('anterior', '2026-12-07')
            ->where('proximo', '2026-12-21')
            ->has('dias', 7)
            ->where('dias.6', '2026-12-20')
            ->where('podeFiltrar', true)
            ->has('agendamentos', 2)
            ->where('agendamentos.0.hora', '09:00')
            ->where('agendamentos.0.fim', '09:30')
            ->where('agendamentos.0.profissional', 'Ana')
            ->where('agendamentos.0.cliente.nome', 'Maria')
            ->where('agendamentos.1.profissional', 'Bruno')
            ->where('urlPublica', route('publico.show', $this->negocio)));
});

test('destaca apenas reservas confirmadas do horário atual até o instante final', function () {
    agendarNoPainel($this->ana, '2026-12-14 07:30');
    agendarNoPainel($this->bruno, '2026-12-14 07:45', ['status' => 'pendente']);
    agendarNoPainel($this->ana, '2026-12-14 08:00', ['status' => 'confirmado']);

    $this->actingAs($this->dono)->get(route('agenda.index'))
        ->assertInertia(fn ($page) => $page
            ->where('horaAtual', '08:00')
            ->where('agendamentos.0.emCurso', false)
            ->where('agendamentos.1.emCurso', false)
            ->where('agendamentos.2.emCurso', true));
});

test('a visão da semana vai de segunda a domingo', function () {
    agendarNoPainel($this->ana, '2026-12-13 10:00'); // domingo anterior
    agendarNoPainel($this->ana, '2026-12-16 10:00');
    agendarNoPainel($this->ana, '2026-12-20 23:00');
    agendarNoPainel($this->ana, '2026-12-21 09:00'); // segunda seguinte

    $this->actingAs($this->dono)
        ->get(route('agenda.index', ['visao' => 'semana', 'data' => '2026-12-17']))
        ->assertInertia(fn ($page) => $page
            ->where('visao', 'semana')
            ->where('dias', ['2026-12-14', '2026-12-15', '2026-12-16', '2026-12-17', '2026-12-18', '2026-12-19', '2026-12-20'])
            ->where('anterior', '2026-12-10')
            ->has('agendamentos', 2)
            ->where('agendamentos.0.dia', '2026-12-16')
            ->where('agendamentos.1.dia', '2026-12-20'));
});

test('o dono filtra por profissional', function () {
    agendarNoPainel($this->ana, '2026-12-14 09:00');
    agendarNoPainel($this->bruno, '2026-12-14 10:00');

    $this->actingAs($this->dono)
        ->get(route('agenda.index', ['profissional' => $this->bruno->id]))
        ->assertInertia(fn ($page) => $page
            ->where('profissionalSelecionado', $this->bruno->id)
            ->has('agendamentos', 1)
            ->where('agendamentos.0.profissional', 'Bruno'));
});

test('o profissional do painel vê só a própria agenda', function () {
    $usuario = Usuario::factory()->profissional()->doNegocio($this->negocio)->create();
    $this->ana->update(['usuario_id' => $usuario->id]);

    agendarNoPainel($this->ana, '2026-12-14 09:00');
    agendarNoPainel($this->bruno, '2026-12-14 10:00');

    $this->actingAs($usuario)
        ->get(route('agenda.index', ['profissional' => $this->bruno->id]))
        ->assertInertia(fn ($page) => $page
            ->where('podeFiltrar', false)
            ->where('profissionais', [])
            ->has('agendamentos', 1)
            ->where('agendamentos.0.profissional', 'Ana'));
});

test('profissional do painel sem cadastro de profissional não vê nenhum agendamento', function () {
    $usuario = Usuario::factory()->profissional()->doNegocio($this->negocio)->create();

    agendarNoPainel($this->ana, '2026-12-14 09:00');

    $this->actingAs($usuario)
        ->get(route('agenda.index'))
        ->assertInertia(fn ($page) => $page->has('agendamentos', 0));
});

test('mostra o status de cada agendamento, inclusive os cancelados', function () {
    agendarNoPainel($this->ana, '2026-12-14 09:00')->forceFill(['status' => 'cancelado'])->save();

    $this->actingAs($this->dono)
        ->get(route('agenda.index'))
        ->assertInertia(fn ($page) => $page
            ->where('agendamentos.0.status', 'cancelado')
            ->where('agendamentos.0.status_rotulo', 'Cancelado'));
});

test('data inválida na URL mostra o dia de hoje', function () {
    $this->actingAs($this->dono)
        ->get(route('agenda.index', ['data' => 'amanha']))
        ->assertInertia(fn ($page) => $page->where('data', '2026-12-14'));
});

test('visitante sem login é mandado para o login', function () {
    $this->get(route('agenda.index'))->assertRedirect(route('login'));
});

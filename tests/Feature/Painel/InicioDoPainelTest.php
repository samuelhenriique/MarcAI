<?php

use App\Enums\StatusAgendamento;
use App\Enums\StatusPagamento;
use App\Models\Agendamento;
use App\Models\HorarioAtendimento;
use App\Models\Negocio;
use App\Models\Pagamento;
use App\Models\Profissional;
use App\Models\Servico;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * "Agora" é quarta, 16/12/2026, 10:00 em São Paulo. A semana vai até domingo, 20/12.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00', 'America/Sao_Paulo'));

    $this->negocio = Negocio::factory()->create(['slug' => 'barbearia']);
    $this->dono = Usuario::factory()->doNegocio($this->negocio)->create(['nome' => 'Zé da Silva']);
    $this->corte = Servico::factory()->doNegocio($this->negocio)->create(['nome' => 'Corte', 'duracao_minutos' => 30]);
    $this->ana = Profissional::factory()->doNegocio($this->negocio)->create(['nome' => 'Ana']);
    $this->bia = Profissional::factory()->doNegocio($this->negocio)->create(['nome' => 'Bia']);
});

function atendimentoEm(string $quando, ?Profissional $profissional = null): Agendamento
{
    return Agendamento::factory()
        ->de($profissional ?? test()->ana, test()->corte, CarbonImmutable::parse($quando, 'America/Sao_Paulo')->utc())
        ->create(['status' => StatusAgendamento::Confirmado]);
}

test('mostra hoje, os próximos dias e o resumo da semana', function () {
    atendimentoEm('2026-12-16 14:00');
    atendimentoEm('2026-12-16 09:00');
    atendimentoEm('2026-12-16 15:00')->update(['status' => StatusAgendamento::Cancelado]);
    atendimentoEm('2026-12-18 11:00');
    atendimentoEm('2026-12-21 09:00');
    atendimentoEm('2026-12-15 09:00');

    $this->actingAs($this->dono)->get(route('dashboard'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('dashboard')
            ->where('agora', '2026-12-16 10:00')
            ->has('hoje', 2)
            ->where('hoje.0.hora', '09:00')
            ->where('hoje.0.passou', true)
            ->where('hoje.1.hora', '14:00')
            ->where('hoje.1.passou', false)
            ->has('proximos', 2)
            ->where('proximos.0.dia', '2026-12-18')
            ->where('proximos.1.dia', '2026-12-21')
            ->where('resumo.restoDaSemana', 1)
            ->where('resumo.aguardandoSinal', 0)
            ->where('urlPublica', route('publico.show', 'barbearia')));
});

test('estima a agenda pelo preço atual e separa sinais e devoluções por dia local', function () {
    $this->corte->update(['preco_centavos' => 4500]);
    $reserva = atendimentoEm('2026-12-15 23:15');
    $reserva->update(['status' => StatusAgendamento::Concluido]);
    atendimentoEm('2026-12-16 09:00')->update(['status' => StatusAgendamento::Cancelado]);
    atendimentoEm('2026-12-16 09:30')->update(['status' => StatusAgendamento::Faltou]);
    atendimentoEm('2026-12-16 09:45', $this->bia);
    atendimentoEm('2026-12-16 12:00')->update(['status' => StatusAgendamento::Pendente]);
    Pagamento::factory()->create([
        'agendamento_id' => $reserva->id,
        'status' => StatusPagamento::Reembolsado,
        'valor_centavos' => 1200,
        'pago_em' => '2026-12-16 01:00:00',
        'reembolsado_em' => '2026-12-16 12:00:00',
    ]);

    $this->actingAs($this->dono)->get(route('dashboard'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->has('desempenho', 30)
            ->where('desempenho.0.valor', 0)
            ->where('desempenho.28.dia', '2026-12-15')
            ->where('desempenho.28.sinais', 1200)
            ->where('desempenho.28.valor', 4500)
            ->where('desempenho.29.devolucoes', 1200)
            ->where('desempenho.29.sinais', 0)
            ->where('desempenho.29.reservas', 1)
            ->where('desempenho.29.servicos.Corte', 1)
            ->where('hoje.1.emCurso', true));
});

test('conta as reservas esperando o sinal', function () {
    $reserva = atendimentoEm('2026-12-17 09:00');
    $reserva->update(['status' => StatusAgendamento::Pendente]);
    Pagamento::factory()->create(['agendamento_id' => $reserva->id]);

    $this->actingAs($this->dono)->get(route('dashboard'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('resumo.aguardandoSinal', 1)
            ->where('proximos.0.status_rotulo', 'Aguardando sinal'));
});

test('não mostra agendamentos de outro negócio', function () {
    $outro = Negocio::factory()->create();
    $servico = Servico::factory()->doNegocio($outro)->create();
    $profissional = Profissional::factory()->doNegocio($outro)->create();
    $externo = Agendamento::factory()->de($profissional, $servico, CarbonImmutable::parse('2026-12-16 15:00', 'America/Sao_Paulo'))->create(['status' => StatusAgendamento::Confirmado]);
    Pagamento::factory()->aprovado()->create(['agendamento_id' => $externo->id]);

    $this->actingAs($this->dono)->get(route('dashboard'))
        ->assertInertia(fn (Assert $pagina) => $pagina->has('hoje', 0)->has('proximos', 0)
            ->where('desempenho.29.sinais', 0)->where('desempenho.29.reservas', 0));
});

test('o profissional vê só os próprios atendimentos e não vê os primeiros passos', function () {
    $usuaria = Usuario::factory()->profissional()->doNegocio($this->negocio)->create();
    $this->bia->update(['usuario_id' => $usuaria->id]);
    atendimentoEm('2026-12-16 14:00');
    atendimentoEm('2026-12-16 15:00', $this->bia);

    $this->actingAs($usuaria)->get(route('dashboard'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('ehDono', false)
            ->where('desempenho', null)
            ->has('hoje', 1)
            ->where('hoje.0.profissional', 'Bia')
            ->where('configuracao', null));
});

test('mostra ao dono o que falta configurar', function () {
    $this->actingAs($this->dono)->get(route('dashboard'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('configuracao', [
            'servicos' => true,
            'profissionais' => false,
            'horarios' => false,
        ]));

    $this->ana->servicos()->attach($this->corte);
    HorarioAtendimento::factory()->doProfissional($this->ana)->noDia(1, '09:00', '12:00')->create();

    $this->actingAs($this->dono)->get(route('dashboard'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('configuracao', [
            'servicos' => true,
            'profissionais' => true,
            'horarios' => true,
        ]));
});

test('a página inicial mostra o link de exemplo só se a barbearia do seed existir', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina->component('welcome')->where('exemplo', null));

    Negocio::factory()->create(['slug' => 'barbearia-exemplo']);

    $this->get(route('home'))
        ->assertInertia(fn (Assert $pagina) => $pagina->where('exemplo', 'barbearia-exemplo'));
});

test('a página inicial traz do servidor a prévia para quem compartilha o link', function () {
    $this->get(route('home'))
        ->assertSee('<meta name="description"', false)
        ->assertSee('<meta property="og:image" content="'.asset('images/compartilhar.jpg').'">', false);

    expect(public_path('images/compartilhar.jpg'))->toBeFile();

    // As outras páginas não levam a prévia da página inicial
    $this->get(route('login'))->assertDontSee('og:image', false);
});

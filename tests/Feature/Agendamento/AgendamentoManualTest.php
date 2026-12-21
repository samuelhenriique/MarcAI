<?php

use App\Mail\AgendamentoConfirmado;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\HorarioAtendimento;
use App\Models\Profissional;
use App\Models\Servico;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    config(['services.mercadopago.access_token' => 'TEST-123']);
    $this->travelTo(CarbonImmutable::parse('2026-12-13 08:00', 'America/Sao_Paulo'));
    $this->dono = Usuario::factory()->create();
    $negocio = $this->dono->negocio;
    $this->ana = Profissional::factory()->doNegocio($negocio)->create();
    $this->corte = Servico::factory()->doNegocio($negocio)->create(['duracao_minutos' => 30, 'preco_centavos' => 5000, 'sinal_centavos' => 1500]);
    $this->ana->servicos()->attach($this->corte);
    HorarioAtendimento::factory()->doProfissional($this->ana)->noDia(1, '09:00', '12:00')->create();
    $this->dados = ['servico_id' => $this->corte->id, 'profissional_id' => $this->ana->id, 'inicio' => '2026-12-14 09:00', 'cliente_id' => null, 'nome' => 'Maria', 'email' => 'Maria@example.com', 'telefone' => '(11) 98765-4321', 'sinal' => 0];
});

test('dono cadastra e confirma sem sinal sem alterar o serviço e sem duplicar horários', function () {
    $this->actingAs($this->dono)->getJson(route('agenda.horarios', ['servico_id' => $this->corte->id, 'profissional_id' => $this->ana->id, 'data' => '2026-12-14']))->assertOk()->assertJsonPath('0', '09:00');
    $this->post(route('agenda.store'), $this->dados)->assertSessionHasNoErrors()->assertRedirect(route('agenda.index', ['data' => '2026-12-14']));
    $this->assertDatabaseHas('agendamentos', ['status' => 'confirmado']);
    $this->assertDatabaseCount('pagamentos', 0);
    expect($this->corte->fresh()->cobraSinal())->toBeTrue();
    Mail::assertQueued(AgendamentoConfirmado::class);
    $this->post(route('agenda.store'), [...$this->dados, 'email' => 'outro@example.com'])->assertSessionHasErrors('inicio');
    $this->assertDatabaseCount('clientes', 1);
    $this->getJson(route('agenda.clientes', ['q' => '1198765']))->assertJsonPath('0.nome', 'Maria');
    $this->post(route('agenda.store'), [...$this->dados, 'inicio' => '2026-12-14 10:00'])->assertSessionHasErrors('email');
});

test('reserva com sinal reutiliza cliente e disponibiliza link privado ao dono', function () {
    $cliente = Cliente::factory()->doNegocio($this->dono->negocio)->create(['nome' => 'Raul']);
    $this->actingAs($this->dono)->post(route('agenda.store'), [...$this->dados, 'cliente_id' => $cliente->id, 'sinal' => 1500])->assertSessionHasNoErrors();
    expect($cliente->fresh()->nome)->toBe('Raul');
    $this->assertDatabaseHas('agendamentos', ['status' => 'pendente', 'cliente_id' => $cliente->id]);
    $this->assertDatabaseHas('pagamentos', ['valor_centavos' => 1500]);
    Mail::assertNothingQueued();
    $reserva = Agendamento::sole();
    $this->get(route('agenda.index', ['data' => '2026-12-14']))->assertInertia(fn ($page) => $page
        ->where('agendamentos.0.sinal.link', route('gerenciar.show', $reserva->token))
        ->where('manual.servicos.0.sinal', 1500)
        ->where('manual.servicos.0.profissionais.0.id', $this->ana->id));
});

test('impede sinal inválido, cadastro incompleto e acesso a outro negócio', function () {
    $outro = Cliente::factory()->create();
    $this->actingAs($this->dono)->getJson(route('agenda.clientes'))->assertExactJson([]);
    $this->post(route('agenda.store'), [...$this->dados, 'cliente_id' => $outro->id])->assertSessionHasErrors('cliente_id');
    $this->post(route('agenda.store'), [...$this->dados, 'email' => ''])->assertSessionHasErrors('email');
    $this->post(route('agenda.store'), [...$this->dados, 'sinal' => 1])->assertSessionHasErrors('sinal');
    config(['services.mercadopago.access_token' => null]);
    $this->post(route('agenda.store'), [...$this->dados, 'sinal' => 1500])->assertSessionHasErrors('sinal');
    $this->assertDatabaseCount('agendamentos', 0);
});

test('profissional não pode consultar clientes, horários manuais ou criar reservas', function () {
    $this->actingAs(Usuario::factory()->profissional()->doNegocio($this->dono->negocio)->create());
    $this->getJson(route('agenda.clientes'))->assertForbidden();
    $this->getJson(route('agenda.horarios'))->assertForbidden();
    $this->post(route('agenda.store'), $this->dados)->assertForbidden();
    $this->get(route('agenda.index'))->assertInertia(fn ($page) => $page->where('manual', null));
});

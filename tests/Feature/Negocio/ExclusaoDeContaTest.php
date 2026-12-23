<?php

use App\Enums\StatusAgendamento;
use App\Enums\StatusPagamento;
use App\Models\Agendamento;
use App\Models\Pagamento;
use App\Models\Profissional;
use App\Models\Usuario;

test('quando o dono exclui a conta, o negócio e os usuários dele são excluídos', function () {
    $dono = Usuario::factory()->create();
    $profissional = Usuario::factory()->profissional()->doNegocio($dono->negocio)->create();
    $negocio = $dono->negocio;

    $this->actingAs($dono)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertRedirect(route('home'));

    expect($negocio->fresh())->toBeNull()
        ->and($dono->fresh())->toBeNull()
        ->and($profissional->fresh())->toBeNull();
});

test('quando um profissional exclui a conta, o negócio continua', function () {
    $dono = Usuario::factory()->create();
    $profissional = Usuario::factory()->profissional()->doNegocio($dono->negocio)->create();

    $this->actingAs($profissional)
        ->delete(route('profile.destroy'), ['password' => 'password']);

    expect($profissional->fresh())->toBeNull()
        ->and($dono->negocio->fresh())->not->toBeNull();
});

describe('exclusão do negócio pelo dono', function () {
    beforeEach(function () {
        $this->dono = Usuario::factory()->create();
        $this->negocio = $this->dono->negocio;
        $this->profissional = Profissional::factory()->create(['negocio_id' => $this->negocio->id]);
        $this->reserva = fn (array $dados) => Agendamento::factory()->create(['profissional_id' => $this->profissional->id, ...$dados]);
        $this->excluir = fn () => $this->actingAs($this->dono)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), ['password' => 'password']);
    });

    test('é recusada com reservas por vir, e o dono continua no painel', function (StatusAgendamento $status) {
        ($this->reserva)(['status' => $status]);

        ($this->excluir)()->assertRedirect(route('profile.edit'))->assertSessionHasErrors('negocio');

        $this->assertAuthenticatedAs($this->dono);
        expect($this->negocio->fresh())->not->toBeNull();
    })->with([StatusAgendamento::Pendente, StatusAgendamento::Confirmado]);

    test('é recusada enquanto o sinal de uma reserva cancelada não foi devolvido', function () {
        $pagamento = Pagamento::factory()->create([
            'agendamento_id' => ($this->reserva)(['status' => StatusAgendamento::Cancelado])->id,
            'status' => StatusPagamento::Aprovado,
        ]);

        ($this->excluir)()->assertSessionHasErrors('negocio');
        expect($this->negocio->fresh())->not->toBeNull();

        $pagamento->update(['status' => StatusPagamento::Reembolsado]);

        ($this->excluir)()->assertRedirect(route('home'));
        expect($this->negocio->fresh())->toBeNull();
    });

    test('é permitida com reservas passadas, canceladas ou de outro negócio', function () {
        ($this->reserva)(['status' => StatusAgendamento::Confirmado, 'inicio' => now()->subDay(), 'fim' => now()->subDay()->addMinutes(30)]);
        ($this->reserva)(['status' => StatusAgendamento::Cancelado]);
        $deOutro = Agendamento::factory()->create();

        ($this->excluir)()->assertSessionHasNoErrors()->assertRedirect(route('home'));

        $this->assertGuest();
        expect($this->negocio->fresh())->toBeNull()
            ->and(Agendamento::withoutGlobalScopes()->pluck('id')->all())->toBe([$deOutro->id]);
    });

    test('a tela do dono mostra o que será apagado e o que impede', function () {
        Usuario::factory()->profissional()->doNegocio($this->negocio)->create();
        ($this->reserva)([]);
        Agendamento::factory()->create();

        $this->actingAs($this->dono)->get(route('profile.edit'))->assertInertia(fn ($page) => $page->where('exclusao', [
            'negocio' => $this->negocio->nome,
            'dados' => ['usuarios' => 1, 'profissionais' => 1, 'clientes' => 1, 'agendamentos' => 1],
            'pendencias' => ['reservas' => 1, 'reembolsos' => 0],
        ]));
    });

    test('o profissional não vê os dados do negócio e pode sair mesmo com reservas', function () {
        $usuario = Usuario::factory()->profissional()->doNegocio($this->negocio)->create();
        ($this->reserva)([]);

        $this->actingAs($usuario)->get(route('profile.edit'))
            ->assertInertia(fn ($page) => $page->where('exclusao', null));
        $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect(route('home'));

        expect($usuario->fresh())->toBeNull()
            ->and($this->negocio->fresh())->not->toBeNull();
    });
});

<?php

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

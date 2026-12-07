<?php

use App\Models\Negocio;
use App\Models\Usuario;

function dadosValidosDoNegocio(array $alteracoes = []): array
{
    return [
        'nome' => 'Studio Bella',
        'slug' => 'studio-bella',
        'telefone' => '(48) 99999-0000',
        'fuso_horario' => 'America/Sao_Paulo',
        ...$alteracoes,
    ];
}

test('a página do negócio aparece para o dono', function () {
    $dono = Usuario::factory()->create();

    $this->actingAs($dono)
        ->get(route('negocio.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/negocio')
            ->where('negocio.slug', $dono->negocio->slug)
            ->where('podeEditar', true));
});

test('o dono atualiza os dados do negócio', function () {
    $dono = Usuario::factory()->create();

    $this->actingAs($dono)
        ->patch(route('negocio.update'), dadosValidosDoNegocio())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('negocio.edit'));

    expect($dono->negocio->fresh())
        ->nome->toBe('Studio Bella')
        ->slug->toBe('studio-bella')
        ->telefone->toBe('(48) 99999-0000');
});

test('o profissional vê os dados mas não pode alterar', function () {
    $dono = Usuario::factory()->create();
    $profissional = Usuario::factory()->profissional()->doNegocio($dono->negocio)->create();

    $this->actingAs($profissional)
        ->get(route('negocio.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('podeEditar', false));

    $this->actingAs($profissional)
        ->patch(route('negocio.update'), dadosValidosDoNegocio())
        ->assertForbidden();

    expect($dono->negocio->fresh()->nome)->not->toBe('Studio Bella');
});

test('a alteração vale só para o negócio do usuário logado', function () {
    $dono = Usuario::factory()->create();
    $outro = Negocio::factory()->create(['nome' => 'Outro negócio']);

    $this->actingAs($dono)->patch(route('negocio.update'), dadosValidosDoNegocio());

    expect($outro->fresh()->nome)->toBe('Outro negócio');
});

test('o endereço não pode repetir o de outro negócio', function () {
    Negocio::factory()->create(['slug' => 'studio-bella']);
    $dono = Usuario::factory()->create();

    $this->actingAs($dono)
        ->patch(route('negocio.update'), dadosValidosDoNegocio())
        ->assertSessionHasErrors('slug');
});

test('o dono pode salvar mantendo o próprio endereço', function () {
    $dono = Usuario::factory()->create();

    $this->actingAs($dono)
        ->patch(route('negocio.update'), dadosValidosDoNegocio(['slug' => $dono->negocio->slug]))
        ->assertSessionHasNoErrors();
});

test('o endereço é normalizado para minúsculas e hífens', function () {
    $dono = Usuario::factory()->create();

    $this->actingAs($dono)
        ->patch(route('negocio.update'), dadosValidosDoNegocio(['slug' => 'Studio Bélla Centro']))
        ->assertSessionHasNoErrors();

    expect($dono->negocio->fresh()->slug)->toBe('studio-bella-centro');
});

test('fuso horário fora do Brasil é recusado', function () {
    $dono = Usuario::factory()->create();

    $this->actingAs($dono)
        ->patch(route('negocio.update'), dadosValidosDoNegocio(['fuso_horario' => 'Europe/Lisbon']))
        ->assertSessionHasErrors('fuso_horario');
});

test('visitante sem login é mandado para o login', function () {
    $this->get(route('negocio.edit'))->assertRedirect(route('login'));
});

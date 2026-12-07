<?php

use App\Enums\PapelUsuario;
use App\Models\Negocio;
use App\Models\Usuario;

function dadosDeCadastro(array $alteracoes = []): array
{
    return [
        'nome_negocio' => 'Barbearia do João',
        'nome' => 'João Silva',
        'email' => 'joao@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        ...$alteracoes,
    ];
}

test('o cadastro cria o negócio e o usuário vira dono dele', function () {
    $this->post(route('register.store'), dadosDeCadastro())
        ->assertRedirect(route('dashboard', absolute: false));

    $usuario = Usuario::where('email', 'joao@example.com')->firstOrFail();

    expect($usuario->papel)->toBe(PapelUsuario::Dono)
        ->and($usuario->negocio->nome)->toBe('Barbearia do João')
        ->and($usuario->negocio->slug)->toBe('barbearia-do-joao')
        ->and($usuario->negocio->fuso_horario)->toBe('America/Sao_Paulo');
});

test('negócios com o mesmo nome recebem endereços diferentes', function () {
    Negocio::factory()->create(['slug' => 'barbearia-do-joao']);

    $this->post(route('register.store'), dadosDeCadastro());

    expect(Usuario::where('email', 'joao@example.com')->first()->negocio->slug)
        ->toBe('barbearia-do-joao-2');
});

test('o nome do negócio é obrigatório', function () {
    $this->post(route('register.store'), dadosDeCadastro(['nome_negocio' => '']))
        ->assertSessionHasErrors('nome_negocio');

    $this->assertGuest();
    expect(Negocio::count())->toBe(0);
});

test('se o usuário não puder ser criado, o negócio também não fica salvo', function () {
    Usuario::factory()->create(['email' => 'joao@example.com']);
    $antes = Negocio::count();

    $this->post(route('register.store'), dadosDeCadastro())
        ->assertSessionHasErrors('email');

    expect(Negocio::count())->toBe($antes);
});

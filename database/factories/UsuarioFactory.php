<?php

namespace Database\Factories;

use App\Enums\PapelUsuario;
use App\Models\Negocio;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<Usuario>
 */
class UsuarioFactory extends Factory
{
    /**
     * A senha usada pelos usuários criados pela factory.
     */
    protected static ?string $senha;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'negocio_id' => Negocio::factory(),
            'papel' => PapelUsuario::Dono,
            'nome' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verificado_em' => now(),
            'senha' => static::$senha ??= Hash::make('password'),
            'token_lembrar' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ];
    }

    /**
     * Usuário com papel de profissional (não é dono do negócio).
     */
    public function profissional(): static
    {
        return $this->state(fn (array $attributes) => [
            'papel' => PapelUsuario::Profissional,
        ]);
    }

    /**
     * Usuário de um negócio que já existe.
     */
    public function doNegocio(Negocio $negocio): static
    {
        return $this->state(fn (array $attributes) => [
            'negocio_id' => $negocio->id,
        ]);
    }

    /**
     * Usuário com o e-mail ainda não verificado.
     */
    public function naoVerificado(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verificado_em' => null,
        ]);
    }

    /**
     * Usuário com a autenticação em dois fatores configurada.
     */
    public function comDoisFatores(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}

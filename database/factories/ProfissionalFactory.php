<?php

namespace Database\Factories;

use App\Models\Negocio;
use App\Models\Profissional;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Profissional>
 */
class ProfissionalFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'negocio_id' => Negocio::factory(),
            'usuario_id' => null,
            'nome' => fake()->firstName(),
            'foto_caminho' => null,
            'ativo' => true,
        ];
    }

    /**
     * Profissional de um negócio que já existe.
     */
    public function doNegocio(Negocio $negocio): static
    {
        return $this->state(fn (array $attributes) => [
            'negocio_id' => $negocio->id,
        ]);
    }

    /**
     * Profissional ligado a um usuário do painel (do mesmo negócio).
     */
    public function doUsuario(Usuario $usuario): static
    {
        return $this->state(fn (array $attributes) => [
            'negocio_id' => $usuario->negocio_id,
            'usuario_id' => $usuario->id,
            'nome' => $usuario->nome,
        ]);
    }

    /**
     * Profissional desativado.
     */
    public function inativo(): static
    {
        return $this->state(fn (array $attributes) => [
            'ativo' => false,
        ]);
    }
}

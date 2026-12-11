<?php

namespace Database\Factories;

use App\Models\Cliente;
use App\Models\Negocio;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cliente>
 */
class ClienteFactory extends Factory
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
            'nome' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'telefone' => fake()->numerify('(48) 9####-####'),
        ];
    }

    /**
     * Cliente de um negócio que já existe.
     */
    public function doNegocio(Negocio $negocio): static
    {
        return $this->state(fn (array $attributes) => [
            'negocio_id' => $negocio->id,
        ]);
    }
}

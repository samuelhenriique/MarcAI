<?php

namespace Database\Factories;

use App\Models\Negocio;
use App\Models\Servico;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Servico>
 */
class ServicoFactory extends Factory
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
            'nome' => fake()->randomElement(['Corte', 'Barba', 'Escova', 'Manicure', 'Limpeza de pele']).' '.fake()->unique()->numberBetween(1, 9999),
            'descricao' => null,
            'duracao_minutos' => fake()->randomElement([15, 30, 45, 60, 90]),
            'preco_centavos' => fake()->numberBetween(10, 300) * 100,
            'ativo' => true,
        ];
    }

    /**
     * Serviço de um negócio que já existe.
     */
    public function doNegocio(Negocio $negocio): static
    {
        return $this->state(fn (array $attributes) => [
            'negocio_id' => $negocio->id,
        ]);
    }

    /**
     * Serviço desativado.
     */
    public function inativo(): static
    {
        return $this->state(fn (array $attributes) => [
            'ativo' => false,
        ]);
    }
}

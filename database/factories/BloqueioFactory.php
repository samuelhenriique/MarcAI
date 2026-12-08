<?php

namespace Database\Factories;

use App\Models\Bloqueio;
use App\Models\Negocio;
use App\Models\Profissional;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Bloqueio>
 */
class BloqueioFactory extends Factory
{
    /**
     * Define the model's default state: um dia inteiro, daqui a uma semana, no negócio inteiro.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $inicio = now()->addWeek()->startOfDay();

        return [
            'negocio_id' => Negocio::factory(),
            'profissional_id' => null,
            'inicio' => $inicio,
            'fim' => $inicio->addDay(),
            'motivo' => 'Feriado',
        ];
    }

    /**
     * Bloqueio do negócio inteiro.
     */
    public function doNegocio(Negocio $negocio): static
    {
        return $this->state(fn (array $attributes) => [
            'negocio_id' => $negocio->id,
            'profissional_id' => null,
        ]);
    }

    /**
     * Folga de um profissional.
     */
    public function doProfissional(Profissional $profissional): static
    {
        return $this->state(fn (array $attributes) => [
            'negocio_id' => $profissional->negocio_id,
            'profissional_id' => $profissional->id,
            'motivo' => 'Folga',
        ]);
    }

    /**
     * Bloqueio que já terminou.
     */
    public function passado(): static
    {
        return $this->state(fn (array $attributes) => [
            'inicio' => now()->subWeek()->startOfDay(),
            'fim' => now()->subWeek()->startOfDay()->addDay(),
        ]);
    }
}

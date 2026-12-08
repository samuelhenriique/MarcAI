<?php

namespace Database\Factories;

use App\Models\HorarioAtendimento;
use App\Models\Profissional;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HorarioAtendimento>
 */
class HorarioAtendimentoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'profissional_id' => Profissional::factory(),
            'negocio_id' => fn (array $attributes) => Profissional::withoutGlobalScopes()->findOrFail((int) $attributes['profissional_id'])->negocio_id,
            'dia_semana' => 1,
            'inicio' => '09:00',
            'fim' => '18:00',
        ];
    }

    /**
     * Intervalo de um profissional que já existe.
     */
    public function doProfissional(Profissional $profissional): static
    {
        return $this->state(fn (array $attributes) => [
            'profissional_id' => $profissional->id,
            'negocio_id' => $profissional->negocio_id,
        ]);
    }

    /**
     * Intervalo num dia e horário específicos, como noDia(1, '09:00', '12:00').
     */
    public function noDia(int $diaSemana, string $inicio, string $fim): static
    {
        return $this->state(fn (array $attributes) => [
            'dia_semana' => $diaSemana,
            'inicio' => $inicio,
            'fim' => $fim,
        ]);
    }
}

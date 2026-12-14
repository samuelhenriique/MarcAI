<?php

namespace Database\Factories;

use App\Enums\StatusAgendamento;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Profissional;
use App\Models\Servico;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Agendamento>
 */
class AgendamentoFactory extends Factory
{
    /**
     * Define the model's default state: amanhã às 10:00 (UTC), por 30 minutos.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $inicio = CarbonImmutable::now()->addDay()->setTime(10, 0);

        return [
            'profissional_id' => Profissional::factory(),
            'negocio_id' => fn (array $attributes) => Profissional::withoutGlobalScopes()->findOrFail((int) $attributes['profissional_id'])->negocio_id,
            'servico_id' => fn (array $attributes) => Servico::factory()->state(['negocio_id' => $attributes['negocio_id']]),
            'cliente_id' => fn (array $attributes) => Cliente::factory()->state(['negocio_id' => $attributes['negocio_id']]),
            'inicio' => $inicio,
            'fim' => $inicio->addMinutes(30),
            'status' => StatusAgendamento::Pendente,
            'token' => Str::random(48),
        ];
    }

    /**
     * Agendamento de um profissional e serviço que já existem, com o fim calculado pela duração.
     */
    public function de(Profissional $profissional, Servico $servico, CarbonInterface $inicio): static
    {
        $inicio = CarbonImmutable::instance($inicio);

        return $this->state(fn (array $attributes) => [
            'negocio_id' => $profissional->negocio_id,
            'profissional_id' => $profissional->id,
            'servico_id' => $servico->id,
            'inicio' => $inicio,
            'fim' => $inicio->addMinutes($servico->duracao_minutos),
        ]);
    }

    /**
     * Agendamento cancelado (não ocupa o horário).
     */
    public function cancelado(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => StatusAgendamento::Cancelado,
        ]);
    }
}

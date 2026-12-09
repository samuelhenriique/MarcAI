<?php

namespace Database\Factories;

use App\Models\Negocio;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Negocio>
 */
class NegocioFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $nome = fake()->unique()->company();

        return [
            'nome' => $nome,
            'slug' => Str::slug($nome).'-'.Str::lower(Str::random(4)),
            'telefone' => fake()->numerify('(48) 9####-####'),
            'fuso_horario' => 'America/Sao_Paulo',
            'configuracoes' => null,
        ];
    }
}

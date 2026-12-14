<?php

namespace Database\Factories;

use App\Models\ContaGoogle;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ContaGoogle>
 */
class ContaGoogleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'usuario_id' => Usuario::factory(),
            'email' => fake()->unique()->safeEmail(),
            'access_token' => 'ya29.'.Str::random(40),
            'refresh_token' => '1//'.Str::random(40),
            'expira_em' => now()->addHour(),
            'calendario_id' => 'primary',
        ];
    }

    public function vencida(): static
    {
        return $this->state(['expira_em' => now()->subMinute()]);
    }
}

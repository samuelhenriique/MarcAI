<?php

namespace Database\Seeders;

use App\Models\Negocio;
use App\Models\Usuario;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Dados de exemplo para desenvolvimento.
     * Login do dono: dono@example.com / password
     * Login do profissional: profissional@example.com / password
     */
    public function run(): void
    {
        $negocio = Negocio::factory()->create([
            'nome' => 'Barbearia Exemplo',
            'slug' => 'barbearia-exemplo',
        ]);

        Usuario::factory()->doNegocio($negocio)->create([
            'nome' => 'Dono Exemplo',
            'email' => 'dono@example.com',
        ]);

        Usuario::factory()->doNegocio($negocio)->profissional()->create([
            'nome' => 'Profissional Exemplo',
            'email' => 'profissional@example.com',
        ]);
    }
}

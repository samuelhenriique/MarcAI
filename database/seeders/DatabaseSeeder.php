<?php

namespace Database\Seeders;

use App\Models\Negocio;
use App\Models\Servico;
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

        foreach ([
            ['nome' => 'Corte masculino', 'duracao_minutos' => 30, 'preco_centavos' => 4000],
            ['nome' => 'Barba', 'duracao_minutos' => 20, 'preco_centavos' => 2500],
            ['nome' => 'Corte e barba', 'duracao_minutos' => 50, 'preco_centavos' => 6000],
            ['nome' => 'Avaliação de calvície', 'duracao_minutos' => 15, 'preco_centavos' => 0],
        ] as $servico) {
            Servico::factory()->doNegocio($negocio)->create($servico);
        }

        Servico::factory()->doNegocio($negocio)->inativo()->create([
            'nome' => 'Pigmentação (pausado)',
            'duracao_minutos' => 60,
            'preco_centavos' => 8000,
        ]);
    }
}

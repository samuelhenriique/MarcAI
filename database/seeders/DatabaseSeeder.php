<?php

namespace Database\Seeders;

use App\Models\Negocio;
use App\Models\Profissional;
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

        $dono = Usuario::factory()->doNegocio($negocio)->create([
            'nome' => 'Dono Exemplo',
            'email' => 'dono@example.com',
        ]);

        $usuarioProfissional = Usuario::factory()->doNegocio($negocio)->profissional()->create([
            'nome' => 'Profissional Exemplo',
            'email' => 'profissional@example.com',
        ]);

        $servicos = [];

        foreach ([
            ['nome' => 'Corte masculino', 'duracao_minutos' => 30, 'preco_centavos' => 4000],
            ['nome' => 'Barba', 'duracao_minutos' => 20, 'preco_centavos' => 2500],
            ['nome' => 'Corte e barba', 'duracao_minutos' => 50, 'preco_centavos' => 6000],
            ['nome' => 'Avaliação de calvície', 'duracao_minutos' => 15, 'preco_centavos' => 0],
        ] as $servico) {
            $servicos[$servico['nome']] = Servico::factory()->doNegocio($negocio)->create($servico);
        }

        Servico::factory()->doNegocio($negocio)->inativo()->create([
            'nome' => 'Pigmentação (pausado)',
            'duracao_minutos' => 60,
            'preco_centavos' => 8000,
        ]);

        // O dono também atende; o segundo entra no painel; Carlos não tem login.
        Profissional::factory()->doUsuario($dono)->create()
            ->servicos()->attach(collect($servicos)->pluck('id'));

        Profissional::factory()->doUsuario($usuarioProfissional)->create()
            ->servicos()->attach([$servicos['Corte masculino']->id, $servicos['Barba']->id]);

        Profissional::factory()->doNegocio($negocio)->create(['nome' => 'Carlos'])
            ->servicos()->attach([$servicos['Barba']->id]);

        Profissional::factory()->doNegocio($negocio)->inativo()->create(['nome' => 'Rafael (de férias)']);
    }
}

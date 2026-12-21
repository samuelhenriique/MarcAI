<?php

namespace Database\Seeders;

use App\Enums\StatusAgendamento;
use App\Models\Agendamento;
use App\Models\Bloqueio;
use App\Models\Cliente;
use App\Models\HorarioAtendimento;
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
            ['categoria' => 'Cabelo', 'destaque' => true, 'nome' => 'Corte masculino', 'duracao_minutos' => 30, 'preco_centavos' => 4000],
            ['categoria' => 'Barba', 'destaque' => true, 'nome' => 'Barba', 'duracao_minutos' => 20, 'preco_centavos' => 2500],
            ['categoria' => 'Combos', 'nome' => 'Corte e barba', 'duracao_minutos' => 50, 'preco_centavos' => 6000],
            ['categoria' => 'Cuidados', 'nome' => 'Avaliação de calvície', 'duracao_minutos' => 15, 'preco_centavos' => 0],
        ] as $servico) {
            $servicos[$servico['nome']] = Servico::factory()->doNegocio($negocio)->create($servico);
        }

        $servicos['Corte e barba']->update(['componentes' => [$servicos['Corte masculino']->id, $servicos['Barba']->id]]);

        Servico::factory()->doNegocio($negocio)->inativo()->create([
            'nome' => 'Pigmentação (pausado)',
            'duracao_minutos' => 60,
            'preco_centavos' => 8000,
        ]);

        // O dono também atende; o segundo entra no painel; Carlos não tem login.
        $profissionalDono = Profissional::factory()->doUsuario($dono)->create();
        $profissionalDono->servicos()->attach(collect($servicos)->pluck('id'));

        $profissionalDoPainel = Profissional::factory()->doUsuario($usuarioProfissional)->create();
        $profissionalDoPainel->servicos()->attach([$servicos['Corte masculino']->id, $servicos['Barba']->id]);

        $carlos = Profissional::factory()->doNegocio($negocio)->create(['nome' => 'Carlos']);
        $carlos->servicos()->attach([$servicos['Barba']->id]);

        Profissional::factory()->doNegocio($negocio)->inativo()->create(['nome' => 'Rafael (de férias)']);

        // Semana: o dono fecha para o almoço; os outros trabalham direto
        $this->semana($profissionalDono, [1, 2, 3, 4, 5], [['09:00', '12:00'], ['13:00', '18:00']]);
        $this->semana($profissionalDono, [6], [['08:00', '12:00']]);
        $this->semana($profissionalDoPainel, [2, 3, 4, 5, 6], [['10:00', '19:00']]);
        $this->semana($carlos, [1, 2, 3, 4, 5], [['09:00', '18:00']]);

        // Um feriado do negócio inteiro e uma folga do Carlos, sempre no futuro
        $fuso = $negocio->fuso_horario;
        $feriado = now($fuso)->addWeeks(2)->startOfDay();

        Bloqueio::factory()->doNegocio($negocio)->create([
            'inicio' => $feriado->utc(),
            'fim' => $feriado->addDay()->utc(),
            'motivo' => 'Feriado',
        ]);

        $folga = now($fuso)->addWeek()->startOfDay()->setTime(14, 0);

        Bloqueio::factory()->doProfissional($carlos)->create([
            'inicio' => $folga->utc(),
            'fim' => $folga->addHours(3)->utc(),
            'motivo' => 'Consulta médica',
        ]);

        // Alguns agendamentos no próximo dia útil, para a agenda do painel não começar vazia
        $diaUtil = now($fuso)->addDay()->startOfDay();

        while ($diaUtil->isWeekend()) {
            $diaUtil = $diaUtil->addDay();
        }

        foreach ([
            [$profissionalDono, 'Corte masculino', '09:00', 'Maria Souza', StatusAgendamento::Confirmado],
            [$profissionalDono, 'Corte e barba', '14:00', 'João Lima', StatusAgendamento::Confirmado],
            [$carlos, 'Barba', '10:00', 'Pedro Alves', StatusAgendamento::Confirmado],
            [$carlos, 'Barba', '11:00', 'Lucas Rocha', StatusAgendamento::Cancelado],
        ] as [$profissional, $servico, $hora, $cliente, $status]) {
            Agendamento::factory()
                ->de($profissional, $servicos[$servico], $diaUtil->setTimeFromTimeString($hora)->utc())
                ->create([
                    'cliente_id' => Cliente::factory()->doNegocio($negocio)->create(['nome' => $cliente])->id,
                    'status' => $status,
                ]);
        }
    }

    /**
     * Cria os mesmos intervalos em vários dias da semana.
     *
     * @param  list<int>  $dias
     * @param  list<array{0: string, 1: string}>  $intervalos
     */
    private function semana(Profissional $profissional, array $dias, array $intervalos): void
    {
        foreach ($dias as $dia) {
            foreach ($intervalos as [$inicio, $fim]) {
                HorarioAtendimento::factory()->doProfissional($profissional)->noDia($dia, $inicio, $fim)->create();
            }
        }
    }
}

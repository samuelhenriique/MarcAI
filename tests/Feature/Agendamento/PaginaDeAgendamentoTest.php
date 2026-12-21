<?php

use App\Enums\StatusAgendamento;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\HorarioAtendimento;
use App\Models\Negocio;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Servico;
use App\Models\Usuario;
use App\Services\AgendarHorario;
use App\Services\SelecaoServicos;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

/*
 * "Hoje" é domingo, 13/12/2026, 12:00 em São Paulo. A Ana atende na segunda (14/12)
 * das 09:00 às 11:00, e o corte dura 30 minutos: 09:00, 09:30, 10:00 e 10:30.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-13 12:00', 'America/Sao_Paulo'));

    $this->negocio = Negocio::factory()->create([
        'slug' => 'barbearia',
        'antecedencia_minima_minutos' => 0,
        'intervalo_horarios_minutos' => 30,
    ]);
    $this->corte = Servico::factory()->doNegocio($this->negocio)->create(['nome' => 'Corte', 'duracao_minutos' => 30]);
    $this->ana = profissionalDaSegunda($this->negocio, $this->corte, 'Ana', '09:00', '11:00');
});

function profissionalDaSegunda(Negocio $negocio, Servico $servico, string $nome, string $inicio, string $fim): Profissional
{
    $profissional = Profissional::factory()->doNegocio($negocio)->create(['nome' => $nome]);
    $profissional->servicos()->attach($servico);
    HorarioAtendimento::factory()->doProfissional($profissional)->noDia(1, $inicio, $fim)->create();

    return $profissional;
}

function pedidoDeAgendamento(array $alteracoes = []): array
{
    return [
        'servico_id' => test()->corte->id,
        'profissional_id' => test()->ana->id,
        'inicio' => '2026-12-14 09:30',
        'nome' => 'Maria Souza',
        'email' => 'maria@example.com',
        'telefone' => '(48) 99999-0000',
        ...$alteracoes,
    ];
}

function agendamentosDoTeste()
{
    return Agendamento::withoutGlobalScope(EscopoDoNegocio::class);
}

describe('página pública', function () {
    test('mostra só os serviços ativos que algum profissional ativo faz', function () {
        Servico::factory()->doNegocio($this->negocio)->inativo()->create(['nome' => 'Pausado'])
            ->profissionais()->attach($this->ana);
        Servico::factory()->doNegocio($this->negocio)->create(['nome' => 'Sem profissional']);
        $soDeInativo = Servico::factory()->doNegocio($this->negocio)->create(['nome' => 'Só de inativo']);
        Profissional::factory()->doNegocio($this->negocio)->inativo()->create()->servicos()->attach($soDeInativo);
        Servico::factory()->create(['nome' => 'De outro negócio']);

        $this->get(route('publico.show', 'barbearia'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('publico/agendar')
                ->where('negocio.nome', $this->negocio->nome)
                ->has('servicos', 1)
                ->where('servicos.0.nome', 'Corte')
                ->where('selecao.servico', $this->corte->id)
                ->where('selecao.data', '2026-12-13')
                ->where('profissionais.0.nome', 'Ana')
                ->where('horarios', []));
    });

    test('ao abrir sem filtros já traz os horários de hoje do primeiro serviço', function () {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', 'America/Sao_Paulo'));

        $this->get(route('publico.show', 'barbearia'))
            ->assertInertia(fn ($page) => $page
                ->where('selecao.data', '2026-12-14')
                ->where('selecao.profissional', null)
                ->where('horarios.0.hora', '09:00'));
    });

    test('sem serviços ativos abre sem seleção nem horários', function () {
        $this->corte->profissionais()->detach();

        $this->get(route('publico.show', 'barbearia'))
            ->assertInertia(fn ($page) => $page
                ->where('selecao.servico', null)
                ->where('profissionais', [])
                ->where('horarios', []));
    });

    test('endereço que não existe dá 404', function () {
        $this->get('/b/nao-existe')->assertNotFound();
    });

    test('ao escolher serviço e dia, mostra os profissionais e os horários livres', function () {
        profissionalDaSegunda($this->negocio, $this->corte, 'Bruno', '10:00', '11:00');
        Profissional::factory()->doNegocio($this->negocio)->create(['nome' => 'Não faz corte']);

        $this->get(route('publico.show', ['negocio' => 'barbearia', 'servico' => $this->corte->id, 'data' => '2026-12-14']))
            ->assertInertia(fn ($page) => $page
                ->where('selecao.servico', $this->corte->id)
                ->where('selecao.profissional', null)
                ->where('selecao.data', '2026-12-14')
                ->where('profissionais', fn ($profissionais) => collect($profissionais)->pluck('nome')->all() === ['Ana', 'Bruno'])
                ->where('horarios', fn ($horarios) => collect($horarios)->pluck('hora')->all() === ['09:00', '09:30', '10:00', '10:30']));
    });

    test('com um profissional escolhido, mostra só os horários dele', function () {
        profissionalDaSegunda($this->negocio, $this->corte, 'Bruno', '14:00', '15:00');

        $this->get(route('publico.show', ['negocio' => 'barbearia', 'servico' => $this->corte->id, 'profissional' => $this->ana->id, 'data' => '2026-12-14']))
            ->assertInertia(fn ($page) => $page
                ->where('selecao.profissional', $this->ana->id)
                ->where('horarios', fn ($horarios) => collect($horarios)->pluck('valor')->all() === [
                    '2026-12-14 09:00', '2026-12-14 09:30', '2026-12-14 10:00', '2026-12-14 10:30',
                ]));
    });

    test('data no passado ou depois do limite é ignorada', function (string $data) {
        $this->get(route('publico.show', ['negocio' => 'barbearia', 'servico' => $this->corte->id, 'data' => $data]))
            ->assertInertia(fn ($page) => $page
                ->where('selecao.data', null)
                ->where('horarios', []));
    })->with(['ontem' => '2026-12-12', 'depois do limite' => '2027-03-01', 'inválida' => '2026-02-30']);

    test('quem está logado em outro negócio vê os dados do negócio da página', function () {
        $this->actingAs(Usuario::factory()->create());

        $this->get(route('publico.show', ['negocio' => 'barbearia', 'servico' => $this->corte->id, 'data' => '2026-12-14']))
            ->assertInertia(fn ($page) => $page
                ->has('servicos', 1)
                ->has('profissionais', 1)
                ->has('horarios', 4));
    });
});

describe('agendar', function () {
    test('o cliente agenda, vê a confirmação e o horário some da lista', function () {
        $this->post(route('publico.agendar', 'barbearia'), pedidoDeAgendamento())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('publico.confirmacao', 'barbearia'));

        $agendamento = agendamentosDoTeste()->sole();

        expect($agendamento)
            ->negocio_id->toBe($this->negocio->id)
            ->profissional_id->toBe($this->ana->id)
            ->servico_id->toBe($this->corte->id)
            ->status->toBe(StatusAgendamento::Confirmado)
            ->and($agendamento->inicio->format('Y-m-d H:i'))->toBe('2026-12-14 12:30') // UTC
            ->and($agendamento->fim->format('Y-m-d H:i'))->toBe('2026-12-14 13:00')
            ->and($agendamento->cliente->nome)->toBe('Maria Souza');

        $this->get(route('publico.confirmacao', 'barbearia'))
            ->assertInertia(fn ($page) => $page
                ->component('publico/confirmacao')
                ->where('agendamento.servico', 'Corte')
                ->where('agendamento.profissional', 'Ana')
                ->where('agendamento.data', '2026-12-14')
                ->where('agendamento.hora', '09:30'));

        $this->get(route('publico.show', ['negocio' => 'barbearia', 'servico' => $this->corte->id, 'data' => '2026-12-14']))
            ->assertInertia(fn ($page) => $page
                ->where('horarios', fn ($horarios) => collect($horarios)->pluck('hora')->all() === ['09:00', '10:00', '10:30']));
    });

    test('o agendamento aparece na agenda do painel', function () {
        $dono = Usuario::factory()->doNegocio($this->negocio)->create();

        $this->post(route('publico.agendar', 'barbearia'), pedidoDeAgendamento());

        $this->actingAs($dono)
            ->get(route('agenda.index', ['data' => '2026-12-14']))
            ->assertInertia(fn ($page) => $page
                ->has('agendamentos', 1)
                ->where('agendamentos.0.hora', '09:30')
                ->where('agendamentos.0.cliente.nome', 'Maria Souza')
                ->where('agendamentos.0.status', 'confirmado'));
    });

    test('com "qualquer profissional", fica com quem está livre', function () {
        $bruno = profissionalDaSegunda($this->negocio, $this->corte, 'Bruno', '09:00', '11:00');
        Agendamento::factory()->de($this->ana, $this->corte, CarbonImmutable::parse('2026-12-14 09:30', 'America/Sao_Paulo')->utc())->create();

        $this->post(route('publico.agendar', 'barbearia'), pedidoDeAgendamento(['profissional_id' => null]))
            ->assertSessionHasNoErrors();

        expect(agendamentosDoTeste()->latest('id')->first()->profissional_id)->toBe($bruno->id);
    });

    test('o cliente é reaproveitado pelo e-mail, e o que foi digitado fica só no agendamento', function () {
        $this->post(route('publico.agendar', 'barbearia'), pedidoDeAgendamento());
        $this->post(route('publico.agendar', 'barbearia'), pedidoDeAgendamento([
            'inicio' => '2026-12-14 10:00',
            'nome' => 'Maria S. Lima',
            'email' => ' MARIA@Example.com ',
            'telefone' => '(48) 98888-1111',
        ]))->assertSessionHasNoErrors();

        $cliente = Cliente::withoutGlobalScope(EscopoDoNegocio::class)->sole();

        // Quem agenda não comprova o e-mail: o cadastro não muda
        expect($cliente)
            ->email->toBe('maria@example.com')
            ->nome->toBe('Maria Souza')
            ->telefone->toBe('(48) 99999-0000');

        $agendamentos = $cliente->agendamentos()->withoutGlobalScope(EscopoDoNegocio::class)->orderBy('inicio')->get();

        expect($agendamentos)->toHaveCount(2)
            ->and($agendamentos[0]->nomeDoCliente())->toBe('Maria Souza')
            ->and($agendamentos[1]->nomeDoCliente())->toBe('Maria S. Lima')
            ->and($agendamentos[1]->telefoneDoCliente())->toBe('(48) 98888-1111');
    });

    test('o mesmo e-mail em outro negócio é outro cliente', function () {
        Cliente::factory()->create(['email' => 'maria@example.com', 'nome' => 'Maria de outro negócio']);

        $this->post(route('publico.agendar', 'barbearia'), pedidoDeAgendamento());

        expect(Cliente::withoutGlobalScope(EscopoDoNegocio::class)->where('email', 'maria@example.com')->count())->toBe(2);
    });

    test('horário já ocupado é recusado', function () {
        $this->post(route('publico.agendar', 'barbearia'), pedidoDeAgendamento());

        $this->post(route('publico.agendar', 'barbearia'), pedidoDeAgendamento(['email' => 'outra@example.com']))
            ->assertSessionHasErrors('inicio');

        expect(agendamentosDoTeste()->count())->toBe(1);
    });

    test('horário que não é oferecido é recusado', function (string $inicio) {
        $this->post(route('publico.agendar', 'barbearia'), pedidoDeAgendamento(['inicio' => $inicio]))
            ->assertSessionHasErrors('inicio');

        expect(agendamentosDoTeste()->count())->toBe(0);
    })->with([
        'fora do expediente' => '2026-12-14 15:00',
        'não cabe no fim' => '2026-12-14 10:45',
        'fora do intervalo de 30 min' => '2026-12-14 09:10',
        'no passado' => '2026-12-13 09:00',
        'formato errado' => '14/12/2026 09:30',
    ]);

    test('serviço ou profissional de outro negócio, ou desativado, é recusado', function (string $caso) {
        $campo = match ($caso) {
            'serviço de outro negócio' => ['servico_id' => Servico::factory()->create()->id],
            'serviço desativado' => ['servico_id' => tap($this->corte)->update(['ativo' => false])->id],
            'profissional de outro negócio' => ['profissional_id' => Profissional::factory()->create()->id],
            'profissional desativado' => ['profissional_id' => tap($this->ana)->update(['ativo' => false])->id],
        };

        $this->post(route('publico.agendar', 'barbearia'), pedidoDeAgendamento($campo))
            ->assertSessionHasErrors(array_key_first($campo));

        expect(agendamentosDoTeste()->count())->toBe(0);
    })->with(['serviço de outro negócio', 'serviço desativado', 'profissional de outro negócio', 'profissional desativado']);

    test('profissional que não faz o serviço é recusado', function () {
        $barba = Servico::factory()->doNegocio($this->negocio)->create();

        $this->post(route('publico.agendar', 'barbearia'), pedidoDeAgendamento(['servico_id' => $barba->id]))
            ->assertSessionHasErrors('inicio');
    });

    test('os dados do cliente são obrigatórios e validados', function (string $campo, string $valor) {
        $this->post(route('publico.agendar', 'barbearia'), pedidoDeAgendamento([$campo => $valor]))
            ->assertSessionHasErrors($campo);
    })->with([
        'sem nome' => ['nome', ''],
        'e-mail inválido' => ['email', 'maria@'],
        'sem telefone' => ['telefone', ''],
        'telefone com letras' => ['telefone', 'liga pra mim'],
    ]);

    test('quem está logado em outro negócio agenda no negócio da página', function () {
        $this->actingAs(Usuario::factory()->create())
            ->post(route('publico.agendar', 'barbearia'), pedidoDeAgendamento())
            ->assertSessionHasNoErrors();

        expect(agendamentosDoTeste()->sole()->negocio_id)->toBe($this->negocio->id);
    });

    test('a confirmação sem um agendamento recém-feito volta para a página', function () {
        Agendamento::factory()->de($this->ana, $this->corte, now()->addDay())->create();

        $this->get(route('publico.confirmacao', 'barbearia'))
            ->assertRedirect(route('publico.show', 'barbearia'));
    });
});

test('seleção múltipla exige um profissional comum e um intervalo contínuo', function () {
    Mail::fake();
    $barba = Servico::factory()->doNegocio($this->negocio)->create(['nome' => 'Barba', 'duracao_minutos' => 30, 'preco_centavos' => 2500]);
    $this->ana->servicos()->attach($barba);
    $outro = profissionalDaSegunda($this->negocio, $this->corte, 'Outro', '09:00', '12:00');
    $this->get(route('publico.show', ['negocio' => 'barbearia', 'servicos' => [$this->corte->id, $barba->id], 'data' => '2026-12-14']))
        ->assertInertia(fn ($page) => $page->has('profissionais', 1)->has('horarios', 3)->where('horarios.2.hora', '10:00'));
    $pedido = pedidoDeAgendamento(['adicionais' => [$barba->id]]);
    $this->post(route('publico.agendar', 'barbearia'), [...$pedido, 'inicio' => '2026-12-14 10:30'])->assertSessionHasErrors('inicio');
    $this->post(route('publico.agendar', 'barbearia'), [...$pedido, 'profissional_id' => $outro->id])->assertSessionHasErrors('inicio');
    $this->post(route('publico.agendar', 'barbearia'), [...$pedido, 'profissional_id' => null])->assertSessionHasNoErrors();
    $a = agendamentosDoTeste()->sole();
    expect($a->servicosReservados()->nome)->toBe('Corte + Barba')
        ->and($a->servicosReservados()->preco_centavos)->toBe($this->corte->preco_centavos + 2500)
        ->and($a->fim->equalTo($a->inicio->copy()->addHour()))->toBeTrue();
    $barba->update(['duracao_minutos' => 10]);
    $novo = app(AgendarHorario::class)->reagendar($a, null, CarbonImmutable::parse('2026-12-14 10:00', 'America/Sao_Paulo'));
    expect($novo->fim->equalTo($novo->inicio->copy()->addHour()))->toBeTrue();
});

test('recusa itens externos, repetidos ou já presentes em um combo', function () {
    $combo = Servico::factory()->doNegocio($this->negocio)->create(['componentes' => [$this->corte->id, 99]]);
    $this->ana->servicos()->attach($combo);
    foreach ([$combo->id, $this->corte->id, Servico::factory()->create()->id] as $id) {
        $this->post(route('publico.agendar', 'barbearia'), pedidoDeAgendamento(['adicionais' => [$id]]))->assertSessionHasErrors();
    }
    $this->assertDatabaseCount('agendamentos', 0);
});

test('soma os sinais no servidor em um único pagamento', function () {
    config(['services.mercadopago.access_token' => 'TEST-123']);
    $this->corte->update(['sinal_centavos' => 1000]);
    $barba = Servico::factory()->doNegocio($this->negocio)->create(['sinal_centavos' => 500, 'duracao_minutos' => 20]);
    $this->ana->servicos()->attach($barba);
    $this->post(route('publico.agendar', 'barbearia'), pedidoDeAgendamento(['adicionais' => [$barba->id], 'sinal_centavos' => 1]))->assertSessionHasNoErrors();
    $this->assertDatabaseCount('pagamentos', 1);
    $this->assertDatabaseHas('pagamentos', ['valor_centavos' => 1500]);
});

test('sem um profissional que faça todos os serviços escolhidos, não oferece horários', function () {
    // A barba só o Beto faz; o corte só a Ana
    $barba = Servico::factory()->doNegocio($this->negocio)->create(['nome' => 'Barba', 'duracao_minutos' => 30]);
    profissionalDaSegunda($this->negocio, $barba, 'Beto', '09:00', '11:00');

    $this->get(route('publico.show', ['negocio' => 'barbearia', 'servicos' => [$this->corte->id, $barba->id], 'data' => '2026-12-14']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('profissionais', 0)->has('horarios', 0));

    $this->post(route('publico.agendar', 'barbearia'), pedidoDeAgendamento(['adicionais' => [$barba->id], 'profissional_id' => null]))
        ->assertSessionHasErrors('inicio');
    $this->assertDatabaseCount('agendamentos', 0);
});

test('limita quantos serviços cabem numa reserva', function () {
    $extras = Servico::factory()->doNegocio($this->negocio)->count(SelecaoServicos::MAXIMO)->create(['duracao_minutos' => 5]);
    $this->ana->servicos()->attach($extras);

    $this->post(route('publico.agendar', 'barbearia'), pedidoDeAgendamento(['adicionais' => $extras->pluck('id')->all()]))
        ->assertSessionHasErrors('adicionais');
    $this->get(route('publico.show', ['negocio' => 'barbearia', 'servicos' => [$this->corte->id, ...$extras->pluck('id')]]))
        ->assertSessionHasErrors('servicos');
    $this->assertDatabaseCount('agendamentos', 0);
});

test('informa os dias da semana em que alguém atende, para o calendário', function () {
    // A Ana atende na segunda; o Beto, na segunda e na quarta
    $beto = profissionalDaSegunda($this->negocio, $this->corte, 'Beto', '09:00', '11:00');
    HorarioAtendimento::factory()->doProfissional($beto)->noDia(3, '09:00', '11:00')->create();

    $this->get(route('publico.show', 'barbearia'))
        ->assertInertia(fn ($page) => $page->where('diasDeAtendimento', [1, 3]));
    $this->get(route('publico.show', ['negocio' => 'barbearia', 'profissional' => $this->ana->id]))
        ->assertInertia(fn ($page) => $page->where('diasDeAtendimento', [1]));
});

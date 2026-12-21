<?php

use App\Enums\StatusAgendamento;
use App\Mail\AgendamentoCancelado;
use App\Mail\AgendamentoConfirmado;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\HorarioAtendimento;
use App\Models\Negocio;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Servico;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

/*
 * "Hoje" é domingo, 13/12/2026, 12:00 em São Paulo. A Ana e o Beto atendem na segunda (14/12)
 * das 09:00 às 11:00; o corte dura 30 minutos. O prazo para alterar pelo link é de 2 horas.
 * O agendamento da Maria é segunda às 09:30, com a Ana.
 */
beforeEach(function () {
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-13 12:00', 'America/Sao_Paulo'));

    $this->negocio = Negocio::factory()->create([
        'nome' => 'Barbearia do Zé',
        'slug' => 'barbearia',
        'antecedencia_minima_minutos' => 0,
        'intervalo_horarios_minutos' => 30,
        'prazo_alteracao_minutos' => 120,
    ]);
    $this->corte = Servico::factory()->doNegocio($this->negocio)->create(['nome' => 'Corte', 'duracao_minutos' => 30]);
    $this->ana = atendeNaSegunda($this->negocio, $this->corte, 'Ana');
    $this->beto = atendeNaSegunda($this->negocio, $this->corte, 'Beto');

    $this->maria = Cliente::factory()->doNegocio($this->negocio)->create(['nome' => 'Maria', 'email' => 'maria@example.com']);
    $this->agendamento = Agendamento::factory()
        ->de($this->ana, $this->corte, naSegunda('09:30'))
        ->create(['cliente_id' => $this->maria->id, 'status' => StatusAgendamento::Confirmado]);
});

function atendeNaSegunda(Negocio $negocio, Servico $servico, string $nome): Profissional
{
    $profissional = Profissional::factory()->doNegocio($negocio)->create(['nome' => $nome]);
    $profissional->servicos()->attach($servico);
    HorarioAtendimento::factory()->doProfissional($profissional)->noDia(1, '09:00', '11:00')->create();

    return $profissional;
}

/** Horário de segunda (14/12) em São Paulo, convertido para UTC, como o banco guarda. */
function naSegunda(string $hora): CarbonImmutable
{
    return CarbonImmutable::parse("2026-12-14 {$hora}", 'America/Sao_Paulo')->utc();
}

function agendamentoAtual(): Agendamento
{
    return Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->findOrFail(test()->agendamento->id);
}

describe('e-mail de confirmação', function () {
    test('agendar pela página pública envia o e-mail com o link', function () {
        $this->post(route('publico.agendar', 'barbearia'), [
            'servico_id' => $this->corte->id,
            'profissional_id' => $this->beto->id,
            'inicio' => '2026-12-14 10:00',
            'nome' => 'João',
            'email' => 'joao@example.com',
            'telefone' => '(48) 99999-0000',
        ])->assertRedirect(route('publico.confirmacao', 'barbearia'));

        $novo = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->latest('id')->firstOrFail();

        expect($novo->token)->toHaveLength(48)->not->toBe($this->agendamento->token);

        Mail::assertQueued(AgendamentoConfirmado::class, fn (AgendamentoConfirmado $email) => $email->hasTo('joao@example.com')
            && $email->agendamento->is($novo)
            && ! $email->reagendado);

        $this->get(route('publico.confirmacao', 'barbearia'))
            ->assertInertia(fn ($page) => $page->where('linkDeGerenciamento', route('gerenciar.show', $novo->token)));
    });

    test('o e-mail traz os dados, o link e o prazo', function () {
        $this->negocio->update(['prazo_alteracao_minutos' => 1440, 'telefone' => '(48) 3333-0000']);

        $html = (new AgendamentoConfirmado($this->agendamento->fresh()))->render();
        $texto = html_entity_decode(strip_tags($html));

        expect($html)->toContain('href="'.route('gerenciar.show', $this->agendamento->token).'"');

        expect($texto)
            ->toContain('Agendamento confirmado')
            ->toContain('Maria')
            ->toContain('Corte')
            ->toContain('Ana')
            ->toContain('Segunda-feira, 14 de dezembro às 09:30')
            ->toContain('até 24 horas antes do horário')
            ->toContain('(48) 3333-0000')
            ->toContain('Todos os direitos reservados.');
    });

    test('o token não aparece nos dados do agendamento', function () {
        expect($this->agendamento->toArray())->not->toHaveKey('token');
    });
});

describe('página do link', function () {
    test('mostra o agendamento sem login', function () {
        $this->get(route('gerenciar.show', $this->agendamento->token))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('publico/gerenciar')
                ->where('negocio.nome', 'Barbearia do Zé')
                ->where('agendamento.servico', 'Corte')
                ->where('agendamento.profissional', 'Ana')
                ->where('agendamento.data', '2026-12-14')
                ->where('agendamento.hora', '09:30')
                ->where('agendamento.status', 'confirmado')
                ->where('podeAlterar', true)
                ->where('prazo', 'até 2 horas antes do horário')
                ->missing('agendamento.email'));
    });

    test('token que não existe ou com formato errado dá 404', function (string $token) {
        $this->get("/a/{$token}")->assertNotFound();
    })->with([
        'não existe' => [str_repeat('a', 48)],
        'curto' => ['abc'],
    ]);

    test('quem está logado em outro negócio vê o agendamento do link', function () {
        $this->actingAs(Usuario::factory()->create())
            ->get(route('gerenciar.show', $this->agendamento->token))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('agendamento.profissional', 'Ana'));
    });

    test('depois do prazo não dá mais para alterar', function () {
        $this->negocio->update(['prazo_alteracao_minutos' => 1440]);

        $this->get(route('gerenciar.show', $this->agendamento->token))
            ->assertInertia(fn ($page) => $page->where('podeAlterar', false)->where('prazo', 'até 24 horas antes do horário'));
    });
});

describe('cancelar pelo link', function () {
    test('cancela, libera o horário e avisa por e-mail', function () {
        $this->post(route('gerenciar.cancelar', $this->agendamento->token))
            ->assertRedirect(route('gerenciar.show', $this->agendamento->token));

        expect(agendamentoAtual()->status)->toBe(StatusAgendamento::Cancelado);

        Mail::assertQueued(AgendamentoCancelado::class, fn (AgendamentoCancelado $email) => $email->hasTo('maria@example.com')
            && ! $email->peloNegocio);

        $this->get(route('gerenciar.show', $this->agendamento->token))
            ->assertInertia(fn ($page) => $page
                ->where('agendamento.status', 'cancelado')
                ->where('podeAlterar', false)
                ->where('aviso', 'cancelado'));

        // O horário volta a aparecer na página pública
        $this->get(route('publico.show', ['negocio' => 'barbearia', 'servico' => $this->corte->id, 'profissional' => $this->ana->id, 'data' => '2026-12-14']))
            ->assertInertia(fn ($page) => $page->where('horarios.1.hora', '09:30'));
    });

    test('depois do prazo é recusado', function () {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', 'America/Sao_Paulo'));

        $this->post(route('gerenciar.cancelar', $this->agendamento->token))
            ->assertSessionHasErrors('agendamento');

        expect(agendamentoAtual()->status)->toBe(StatusAgendamento::Confirmado);
        Mail::assertNothingQueued();
    });

    test('agendamento já cancelado ou concluído não muda', function (StatusAgendamento $status) {
        $this->agendamento->update(['status' => $status]);

        $this->post(route('gerenciar.cancelar', $this->agendamento->token))
            ->assertSessionHasErrors('agendamento');

        expect(agendamentoAtual()->status)->toBe($status);
        Mail::assertNothingQueued();
    })->with([
        'cancelado' => [StatusAgendamento::Cancelado],
        'concluído' => [StatusAgendamento::Concluido],
        'faltou' => [StatusAgendamento::Faltou],
    ]);
});

describe('remarcar pelo link', function () {
    test('mostra os horários livres, contando o horário atual como livre', function () {
        $this->get(route('gerenciar.remarcar', ['token' => $this->agendamento->token, 'profissional' => $this->ana->id, 'data' => '2026-12-14']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('publico/remarcar')
                ->where('agendamento.servico', 'Corte')
                ->where('agendamento.hora', '09:30')
                ->has('profissionais', 2)
                ->where('selecao.profissional', $this->ana->id)
                ->where('horarios', [
                    ['hora' => '09:00', 'valor' => '2026-12-14 09:00'],
                    ['hora' => '09:30', 'valor' => '2026-12-14 09:30'],
                    ['hora' => '10:00', 'valor' => '2026-12-14 10:00'],
                    ['hora' => '10:30', 'valor' => '2026-12-14 10:30'],
                ]));
    });

    test('remarca para outro horário e outro profissional, com o mesmo link', function () {
        $token = $this->agendamento->token;

        $this->post(route('gerenciar.salvarRemarcacao', $token), [
            'profissional_id' => $this->beto->id,
            'inicio' => '2026-12-14 10:30',
        ])->assertRedirect(route('gerenciar.show', $token));

        $atual = agendamentoAtual();

        expect($atual)
            ->profissional_id->toBe($this->beto->id)
            ->status->toBe(StatusAgendamento::Confirmado)
            ->token->toBe($token)
            ->and($atual->inicio->toIso8601String())->toBe('2026-12-14T13:30:00+00:00')
            ->and($atual->fim->toIso8601String())->toBe('2026-12-14T14:00:00+00:00');

        Mail::assertQueued(AgendamentoConfirmado::class, fn (AgendamentoConfirmado $email) => $email->hasTo('maria@example.com')
            && $email->reagendado);

        $this->get(route('gerenciar.show', $token))
            ->assertInertia(fn ($page) => $page->where('aviso', 'remarcado')->where('agendamento.profissional', 'Beto'));
    });

    test('com "qualquer profissional", fica com quem está livre', function () {
        // A Ana já tem outro cliente às 10:00
        Agendamento::factory()->de($this->ana, $this->corte, naSegunda('10:00'))->create();

        $this->post(route('gerenciar.salvarRemarcacao', $this->agendamento->token), [
            'profissional_id' => '',
            'inicio' => '2026-12-14 10:00',
        ])->assertSessionHasNoErrors();

        expect(agendamentoAtual()->profissional_id)->toBe($this->beto->id);
    });

    test('pode ir para um horário que encosta no atual', function () {
        $this->post(route('gerenciar.salvarRemarcacao', $this->agendamento->token), [
            'profissional_id' => $this->ana->id,
            'inicio' => '2026-12-14 09:00',
        ])->assertSessionHasNoErrors();

        expect(agendamentoAtual()->inicio->setTimezone('America/Sao_Paulo')->format('H:i'))->toBe('09:00');
    });

    test('horário ocupado é recusado e nada muda', function () {
        Agendamento::factory()->de($this->beto, $this->corte, naSegunda('10:00'))->create();

        $this->post(route('gerenciar.salvarRemarcacao', $this->agendamento->token), [
            'profissional_id' => $this->beto->id,
            'inicio' => '2026-12-14 10:00',
        ])->assertSessionHasErrors('inicio');

        expect(agendamentoAtual())
            ->profissional_id->toBe($this->ana->id)
            ->status->toBe(StatusAgendamento::Confirmado);
        Mail::assertNothingQueued();
    });

    test('profissional de outro negócio é recusado', function () {
        $outro = Profissional::factory()->create();

        $this->post(route('gerenciar.salvarRemarcacao', $this->agendamento->token), [
            'profissional_id' => $outro->id,
            'inicio' => '2026-12-14 10:00',
        ])->assertSessionHasErrors('profissional_id');
    });

    test('depois do prazo é recusado', function () {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', 'America/Sao_Paulo'));

        $this->get(route('gerenciar.remarcar', $this->agendamento->token))
            ->assertRedirect(route('gerenciar.show', $this->agendamento->token));

        $this->post(route('gerenciar.salvarRemarcacao', $this->agendamento->token), [
            'profissional_id' => $this->ana->id,
            'inicio' => '2026-12-14 10:30',
        ])->assertSessionHasErrors('agendamento');

        expect(agendamentoAtual()->inicio->setTimezone('America/Sao_Paulo')->format('H:i'))->toBe('09:30');
    });

    test('agendamento cancelado não pode ser remarcado', function () {
        $this->agendamento->update(['status' => StatusAgendamento::Cancelado]);

        $this->post(route('gerenciar.salvarRemarcacao', $this->agendamento->token), [
            'profissional_id' => $this->ana->id,
            'inicio' => '2026-12-14 10:30',
        ])->assertSessionHasErrors('agendamento');

        expect(agendamentoAtual()->status)->toBe(StatusAgendamento::Cancelado);
    });
});

describe('cancelar pelo painel', function () {
    beforeEach(function () {
        $this->dono = Usuario::factory()->create(['negocio_id' => $this->negocio->id]);
    });

    test('o dono cancela e o cliente recebe um e-mail', function () {
        $this->actingAs($this->dono)
            ->get(route('agenda.index', ['data' => '2026-12-14']))
            ->assertInertia(fn ($page) => $page->where('agendamentos.0.pode_cancelar', true));

        $this->actingAs($this->dono)
            ->from(route('agenda.index', ['data' => '2026-12-14']))
            ->post(route('agenda.cancelar', $this->agendamento))
            ->assertRedirect(route('agenda.index', ['data' => '2026-12-14']));

        expect(agendamentoAtual()->status)->toBe(StatusAgendamento::Cancelado);
        Mail::assertQueued(AgendamentoCancelado::class, fn (AgendamentoCancelado $email) => $email->hasTo('maria@example.com')
            && $email->peloNegocio);
    });

    test('o dono pode cancelar mesmo depois do prazo do cliente', function () {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 09:00', 'America/Sao_Paulo'));

        $this->actingAs($this->dono)
            ->post(route('agenda.cancelar', $this->agendamento))
            ->assertSessionHasNoErrors();

        expect(agendamentoAtual()->status)->toBe(StatusAgendamento::Cancelado);
    });

    test('agendamento que já passou não pode ser cancelado', function () {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'America/Sao_Paulo'));

        $this->actingAs($this->dono)
            ->get(route('agenda.index', ['data' => '2026-12-14']))
            ->assertInertia(fn ($page) => $page->where('agendamentos.0.pode_cancelar', false));

        $this->actingAs($this->dono)
            ->post(route('agenda.cancelar', $this->agendamento))
            ->assertSessionHasErrors('agendamento');

        expect(agendamentoAtual()->status)->toBe(StatusAgendamento::Confirmado);
    });

    test('o profissional do painel não cancela', function () {
        $profissional = Usuario::factory()->profissional()->doNegocio($this->negocio)->create();

        $this->actingAs($profissional)
            ->get(route('agenda.index', ['data' => '2026-12-14']))
            ->assertInertia(fn ($page) => $page->where('agendamentos', []));

        $this->actingAs($profissional)
            ->post(route('agenda.cancelar', $this->agendamento))
            ->assertForbidden();

        expect(agendamentoAtual()->status)->toBe(StatusAgendamento::Confirmado);
    });

    test('agendamento de outro negócio dá 404', function () {
        $this->actingAs(Usuario::factory()->create())
            ->post(route('agenda.cancelar', $this->agendamento))
            ->assertNotFound();

        expect(agendamentoAtual()->status)->toBe(StatusAgendamento::Confirmado);
    });
});

describe('remarcar uma reserva com vários serviços', function () {
    beforeEach(function () {
        // Corte + barba (60 min), às 09:30 com a Ana. Só a Ana faz a barba.
        $this->barba = Servico::factory()->doNegocio($this->negocio)->create(['nome' => 'Barba', 'duracao_minutos' => 30, 'preco_centavos' => 2500]);
        $this->ana->servicos()->attach($this->barba);
        $this->agendamento->update([
            'fim' => naSegunda('10:30'),
            'itens' => [
                ['id' => $this->corte->id, 'nome' => 'Corte', 'duracao_minutos' => 30, 'preco_centavos' => $this->corte->preco_centavos, 'sinal_centavos' => 0],
                ['id' => $this->barba->id, 'nome' => 'Barba', 'duracao_minutos' => 30, 'preco_centavos' => 2500, 'sinal_centavos' => 0],
            ],
        ]);
    });

    test('mostra só quem faz todos os serviços, com horários que comportam a soma', function () {
        $this->get(route('gerenciar.remarcar', ['token' => $this->agendamento->token, 'profissional' => $this->ana->id, 'data' => '2026-12-14']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('agendamento.servico', 'Corte + Barba')
                ->where('agendamento.duracao_minutos', 60)
                ->has('profissionais', 1)
                ->where('profissionais.0.nome', 'Ana')
                ->where('horarios', [
                    ['hora' => '09:00', 'valor' => '2026-12-14 09:00'],
                    ['hora' => '09:30', 'valor' => '2026-12-14 09:30'],
                    ['hora' => '10:00', 'valor' => '2026-12-14 10:00'],
                ]));
    });

    test('remarca mantendo os serviços e a duração total', function () {
        $token = $this->agendamento->token;

        $this->post(route('gerenciar.salvarRemarcacao', $token), [
            'profissional_id' => $this->ana->id,
            'inicio' => '2026-12-14 10:00',
        ])->assertRedirect(route('gerenciar.show', $token));

        $atual = agendamentoAtual();
        expect($atual->servicosReservados()->nome)->toBe('Corte + Barba')
            ->and($atual->inicio->toIso8601String())->toBe('2026-12-14T13:00:00+00:00')
            ->and($atual->fim->toIso8601String())->toBe('2026-12-14T14:00:00+00:00');
    });

    test('o Beto, que não faz a barba, não pode receber a reserva', function () {
        $this->post(route('gerenciar.salvarRemarcacao', $this->agendamento->token), [
            'profissional_id' => $this->beto->id,
            'inicio' => '2026-12-14 09:00',
        ])->assertSessionHasErrors();

        expect(agendamentoAtual()->profissional_id)->toBe($this->ana->id);
    });
});

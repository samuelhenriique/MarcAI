<?php

use App\Enums\StatusAgendamento;
use App\Enums\StatusPagamento;
use App\Jobs\ReembolsarSinal;
use App\Mail\AgendamentoCancelado;
use App\Mail\AgendamentoConfirmado;
use App\Models\Agendamento;
use App\Models\HorarioAtendimento;
use App\Models\Negocio;
use App\Models\Pagamento;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Servico;
use App\Models\Usuario;
use App\Services\HorariosLivres;
use App\Services\MercadoPago\AtualizarPagamento;
use App\Services\MercadoPago\MercadoPago;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

/*
 * "Hoje" é domingo, 13/12/2026, 12:00 em São Paulo. A Ana atende na segunda (14/12) das
 * 09:00 às 12:00. O corte custa R$ 50,00, com sinal de R$ 20,00; a barba não cobra sinal.
 * A API do Mercado Pago é simulada: $this->mp guarda o que ela vai responder.
 */
beforeEach(function () {
    Mail::fake();
    config(['services.mercadopago.access_token' => 'TEST-123', 'services.mercadopago.webhook_secret' => 'segredo-do-webhook']);
    $this->travelTo(CarbonImmutable::parse('2026-12-13 12:00', 'America/Sao_Paulo'));

    $this->negocio = Negocio::factory()->create([
        'nome' => 'Barbearia do Zé',
        'slug' => 'barbearia',
        'antecedencia_minima_minutos' => 0,
        'intervalo_horarios_minutos' => 30,
        'prazo_alteracao_minutos' => 120,
    ]);
    $this->dono = Usuario::factory()->create(['negocio_id' => $this->negocio->id]);
    $this->corte = Servico::factory()->doNegocio($this->negocio)->create([
        'nome' => 'Corte', 'duracao_minutos' => 30, 'preco_centavos' => 5000, 'sinal_centavos' => 2000,
    ]);
    $this->barba = Servico::factory()->doNegocio($this->negocio)->create([
        'nome' => 'Barba', 'duracao_minutos' => 30, 'preco_centavos' => 3000, 'sinal_centavos' => 0,
    ]);
    $this->ana = Profissional::factory()->doNegocio($this->negocio)->create(['nome' => 'Ana']);
    $this->ana->servicos()->attach([$this->corte->id, $this->barba->id]);
    HorarioAtendimento::factory()->doProfissional($this->ana)->noDia(1, '09:00', '12:00')->create();

    // Respostas da API simulada: pagamentos por id, e o que a busca por referência devolve
    $this->mp = ['pagamentos' => [], 'busca' => [], 'status' => 200];
    Http::fake(function (Request $request) {
        $caminho = (string) parse_url($request->url(), PHP_URL_PATH);

        return match (true) {
            $this->mp['status'] !== 200 => Http::response(['message' => 'falhou'], $this->mp['status']),
            $caminho === '/checkout/preferences' => Http::response([
                'id' => 'pref-1',
                'init_point' => 'https://www.mercadopago.com.br/checkout/v1/redirect?pref_id=pref-1',
                'sandbox_init_point' => 'https://sandbox.mercadopago.com.br/checkout/v1/redirect?pref_id=pref-1',
            ], 201),
            $caminho === '/v1/payments/search' => Http::response(['results' => $this->mp['busca']]),
            str_ends_with($caminho, '/refunds') => Http::response(['id' => 99, 'status' => 'approved'], 201),
            str_starts_with($caminho, '/v1/payments/') => isset($this->mp['pagamentos'][basename($caminho)])
                ? Http::response($this->mp['pagamentos'][basename($caminho)])
                : Http::response(['message' => 'Payment not found'], 404),
        };
    });
});

function reservarCorte(string $hora = '10:00', ?Servico $servico = null): Agendamento
{
    test()->post(route('publico.agendar', 'barbearia'), [
        'servico_id' => ($servico ?? test()->corte)->id,
        'profissional_id' => test()->ana->id,
        'inicio' => "2026-12-14 {$hora}",
        'nome' => 'Maria',
        'email' => 'maria@example.com',
        'telefone' => '(48) 99999-0000',
    ])->assertSessionHasNoErrors();

    return Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->latest('id')->firstOrFail();
}

function sinalDe(Agendamento $agendamento): Pagamento
{
    return Pagamento::query()->where('agendamento_id', $agendamento->id)->firstOrFail();
}

/**
 * Um pagamento como a API do Mercado Pago devolve, registrado na API simulada.
 */
function pagamentoNoMercadoPago(Pagamento $pagamento, string $status = 'approved', array $extra = []): array
{
    $dados = [
        'id' => 123456789,
        'status' => $status,
        'external_reference' => MercadoPago::referencia($pagamento),
        'transaction_amount' => $pagamento->valor_centavos / 100,
        'currency_id' => 'BRL',
        // Como o Mercado Pago informa: a hora da aprovação, com o fuso
        'date_approved' => $status === 'approved' ? now()->setTimezone('America/Manaus')->format('Y-m-d\TH:i:s.vP') : null,
        ...$extra,
    ];
    $mp = test()->mp;
    $mp['pagamentos'][(string) $dados['id']] = $dados;
    test()->mp = $mp;

    return $dados;
}

/**
 * Manda uma notificação de pagamento como o Mercado Pago, com a assinatura x-signature.
 */
function notificarPagamento(string $id, ?string $segredo = 'segredo-do-webhook'): TestResponse
{
    $ts = '1765630800';
    $requestId = 'req-abc';
    $assinatura = hash_hmac('sha256', "id:{$id};request-id:{$requestId};ts:{$ts};", (string) $segredo);

    return test()->withHeaders(['x-signature' => "ts={$ts},v1={$assinatura}", 'x-request-id' => $requestId])
        ->postJson("/mercadopago/webhook?data.id={$id}&type=payment", [
            'action' => 'payment.updated', 'type' => 'payment', 'data' => ['id' => $id],
        ]);
}

function chamadasAoMercadoPago(string $trecho, string $metodo = 'POST'): array
{
    return Http::recorded()
        ->map(fn ($par) => $par[0])
        ->filter(fn (Request $request) => str_contains($request->url(), $trecho) && $request->method() === $metodo)
        ->values()
        ->all();
}

describe('sinal no serviço', function () {
    test('o dono define o sinal, que não pode passar do preço nem ser menor que R$ 1,00', function () {
        $dados = ['nome' => 'Luzes', 'duracao_minutos' => 60, 'preco' => '120'];

        $this->actingAs($this->dono)->post(route('servicos.store'), [...$dados, 'sinal' => '30,50'])->assertSessionHasNoErrors();
        expect(Servico::query()->where('nome', 'Luzes')->sole()->sinal_centavos)->toBe(3050);

        $this->actingAs($this->dono)->post(route('servicos.store'), [...$dados, 'sinal' => '120,01'])
            ->assertSessionHasErrors(['sinal' => 'O sinal não pode ser maior que o preço.']);
        $this->actingAs($this->dono)->post(route('servicos.store'), [...$dados, 'sinal' => '0,50'])
            ->assertSessionHasErrors('sinal');
    });

    test('sinal em branco não cobra nada', function () {
        $this->actingAs($this->dono)
            ->put(route('servicos.update', $this->corte), ['nome' => 'Corte', 'duracao_minutos' => 30, 'preco' => '50', 'sinal' => ''])
            ->assertSessionHasNoErrors();

        expect($this->corte->fresh()->sinal_centavos)->toBe(0);
    });

    test('o formulário mostra o sinal e se o Mercado Pago está configurado', function () {
        $this->actingAs($this->dono)
            ->get(route('servicos.edit', $this->corte))
            ->assertInertia(fn ($page) => $page->where('servico.sinal', '20,00')->where('mercadoPagoConfigurado', true));
    });

    test('a página pública mostra o sinal, só com o Mercado Pago configurado', function () {
        $this->get(route('publico.show', 'barbearia'))
            ->assertInertia(fn ($page) => $page
                ->where('servicos.0.nome', 'Barba')->where('servicos.0.sinal_centavos', 0)
                ->where('servicos.1.nome', 'Corte')->where('servicos.1.sinal_centavos', 2000));

        config(['services.mercadopago.access_token' => null]);

        $this->get(route('publico.show', 'barbearia'))
            ->assertInertia(fn ($page) => $page->where('servicos.1.sinal_centavos', 0));
    });
});

describe('reserva', function () {
    test('com sinal, o horário fica reservado por 30 minutos e o cliente vai para o link', function () {
        $resposta = $this->post(route('publico.agendar', 'barbearia'), [
            'servico_id' => $this->corte->id, 'profissional_id' => $this->ana->id, 'inicio' => '2026-12-14 10:00',
            'nome' => 'Maria', 'email' => 'maria@example.com', 'telefone' => '(48) 99999-0000',
        ]);

        $agendamento = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->sole();
        $resposta->assertRedirect(route('gerenciar.show', $agendamento->token))->assertSessionHas('aviso', 'reservado');

        expect($agendamento->status)->toBe(StatusAgendamento::Pendente)
            ->and(sinalDe($agendamento))
            ->valor_centavos->toBe(2000)
            ->status->toBe(StatusPagamento::Aguardando)
            ->expira_em->toEqual(now()->addMinutes(30));

        // A confirmação só sai quando o sinal for pago; o horário já fica ocupado
        Mail::assertNotQueued(AgendamentoConfirmado::class);
        expect(app(HorariosLivres::class)->doProfissional($this->ana, $this->corte, '2026-12-14'))->toHaveCount(5);
    });

    test('o link mostra o botão de pagar e até quando a reserva vale', function () {
        $agendamento = reservarCorte();

        $this->get(route('gerenciar.show', $agendamento->token))
            ->assertInertia(fn ($page) => $page
                ->component('publico/gerenciar')
                ->where('agendamento.status_rotulo', 'Aguardando sinal')
                ->where('sinal', ['valor_centavos' => 2000, 'status' => 'aguardando', 'pode_pagar' => true, 'expira_as' => '12:30']));
    });

    test('serviço sem sinal, ou sem o Mercado Pago configurado, confirma na hora', function () {
        $barba = reservarCorte('09:00', $this->barba);

        config(['services.mercadopago.access_token' => null]);
        $corte = reservarCorte('10:00');

        expect($barba->status)->toBe(StatusAgendamento::Confirmado)
            ->and($corte->status)->toBe(StatusAgendamento::Confirmado)
            ->and(Pagamento::count())->toBe(0);
        Mail::assertQueued(AgendamentoConfirmado::class, 2);
    });
});

describe('checkout', function () {
    test('pagar cria o checkout do sinal e manda o cliente para o Mercado Pago', function () {
        $agendamento = reservarCorte();

        $this->post(route('gerenciar.pagar', $agendamento->token))
            ->assertRedirect('https://sandbox.mercadopago.com.br/checkout/v1/redirect?pref_id=pref-1');

        [$criacao] = chamadasAoMercadoPago('/checkout/preferences');
        $pagamento = sinalDe($agendamento);

        expect($criacao->header('Authorization'))->toBe(['Bearer TEST-123'])
            ->and($criacao['items'][0])->toMatchArray(['unit_price' => 20, 'quantity' => 1, 'currency_id' => 'BRL', 'title' => 'Sinal: Corte em Barbearia do Zé'])
            ->and($criacao['external_reference'])->toBe("marcai-{$pagamento->id}")
            ->and($criacao['back_urls']['success'])->toBe(route('gerenciar.pagamento', $agendamento->token))
            ->and($criacao['expiration_date_to'])->toBe('2026-12-13T12:30:00.000-03:00')
            ->and($criacao['payment_methods']['excluded_payment_types'])->toBe([['id' => 'ticket']])
            // Em http (ambiente local) o Mercado Pago não aceita o endereço de notificação
            ->and($criacao->data())->not->toHaveKey('notification_url')
            ->and($pagamento->mp_preferencia_id)->toBe('pref-1');
    });

    test('o checkout é reaproveitado se o cliente clicar de novo', function () {
        $agendamento = reservarCorte();

        $this->post(route('gerenciar.pagar', $agendamento->token));
        $this->post(route('gerenciar.pagar', $agendamento->token))->assertRedirectContains('pref_id=pref-1');

        expect(chamadasAoMercadoPago('/checkout/preferences'))->toHaveCount(1);
    });

    test('com credenciais de produção, usa o link normal do checkout', function () {
        config(['services.mercadopago.access_token' => 'APP_USR-123']);
        $agendamento = reservarCorte();

        $this->post(route('gerenciar.pagar', $agendamento->token))
            ->assertRedirect('https://www.mercadopago.com.br/checkout/v1/redirect?pref_id=pref-1');
    });

    test('depois do prazo, não dá mais para pagar', function () {
        $agendamento = reservarCorte();
        $this->travel(31)->minutes();

        $this->post(route('gerenciar.pagar', $agendamento->token))->assertRedirect(route('gerenciar.show', $agendamento->token));
        expect(chamadasAoMercadoPago('/checkout/preferences'))->toBe([]);
    });

    test('se o Mercado Pago falhar, o cliente vê um aviso para tentar de novo', function () {
        $agendamento = reservarCorte();
        $this->mp['status'] = 500;

        $this->post(route('gerenciar.pagar', $agendamento->token))
            ->assertRedirect(route('gerenciar.show', $agendamento->token))
            ->assertSessionHas('aviso', 'erro_no_pagamento');
    });
});

describe('aprovação', function () {
    test('a notificação de pagamento aprovado confirma o agendamento', function () {
        $agendamento = reservarCorte();
        $dados = pagamentoNoMercadoPago(sinalDe($agendamento));

        notificarPagamento((string) $dados['id'])->assertOk();

        expect($agendamento->fresh()->status)->toBe(StatusAgendamento::Confirmado)
            ->and(sinalDe($agendamento))
            ->status->toBe(StatusPagamento::Aprovado)
            ->mp_pagamento_id->toBe('123456789')
            ->pago_em->not->toBeNull();
        Mail::assertQueued(AgendamentoConfirmado::class, 1);
    });

    test('a mesma notificação repetida não confirma duas vezes', function () {
        $agendamento = reservarCorte();
        $dados = pagamentoNoMercadoPago(sinalDe($agendamento));

        notificarPagamento((string) $dados['id']);
        notificarPagamento((string) $dados['id']);

        Mail::assertQueued(AgendamentoConfirmado::class, 1);
    });

    test('notificação com assinatura errada é recusada', function () {
        $agendamento = reservarCorte();
        $dados = pagamentoNoMercadoPago(sinalDe($agendamento));

        notificarPagamento((string) $dados['id'], 'outro-segredo')->assertUnauthorized();

        expect($agendamento->fresh()->status)->toBe(StatusAgendamento::Pendente)
            ->and(chamadasAoMercadoPago('/v1/payments/', 'GET'))->toBe([]);
    });

    test('sem a chave do webhook configurada, nenhuma notificação é aceita', function () {
        config(['services.mercadopago.webhook_secret' => null]);

        notificarPagamento('123', null)->assertUnauthorized();
    });

    test('notificações que não são de pagamento são ignoradas', function () {
        $this->postJson('/mercadopago/webhook?data.id=1&type=merchant_order', [])->assertOk();

        expect(Http::recorded())->toHaveCount(0);
    });

    test('pagamento recusado ou com valor menor não confirma', function (string $status, float $valor) {
        $agendamento = reservarCorte();
        $dados = pagamentoNoMercadoPago(sinalDe($agendamento), $status, ['transaction_amount' => $valor]);

        notificarPagamento((string) $dados['id'])->assertOk();

        expect($agendamento->fresh()->status)->toBe(StatusAgendamento::Pendente)
            ->and(sinalDe($agendamento)->status)->toBe(StatusPagamento::Aguardando);
    })->with([
        'recusado' => ['rejected', 20.0],
        'valor menor' => ['approved', 1.0],
    ]);

    test('pagamento de outra loja (referência que não é do MarcAI) é ignorado', function () {
        $agendamento = reservarCorte();
        $this->mp['pagamentos']['555'] = ['id' => 555, 'status' => 'approved', 'external_reference' => 'pedido-42', 'transaction_amount' => 20];

        notificarPagamento('555')->assertOk();

        expect($agendamento->fresh()->status)->toBe(StatusAgendamento::Pendente);
    });

    test('pagamento aprovado depois de a reserva vencer é devolvido', function () {
        $agendamento = reservarCorte();
        $pagamento = sinalDe($agendamento);
        $this->travel(31)->minutes();
        $this->artisan('pagamentos:expirar')->assertSuccessful();

        $dados = pagamentoNoMercadoPago($pagamento);
        notificarPagamento((string) $dados['id'])->assertOk();

        [$reembolso] = chamadasAoMercadoPago('/refunds');
        expect($reembolso->url())->toEndWith('/v1/payments/123456789/refunds')
            ->and($reembolso->header('X-Idempotency-Key'))->toBe(['reembolso-123456789'])
            ->and($agendamento->fresh()->status)->toBe(StatusAgendamento::Cancelado)
            ->and($pagamento->fresh()->status)->toBe(StatusPagamento::Reembolsado);
    });
});

describe('volta do checkout', function () {
    test('o pagamento é conferido na API e o agendamento é confirmado', function () {
        $agendamento = reservarCorte();
        $dados = pagamentoNoMercadoPago(sinalDe($agendamento));

        $this->get(route('gerenciar.pagamento', [$agendamento->token, 'payment_id' => $dados['id'], 'status' => 'approved']))
            ->assertRedirect(route('gerenciar.show', $agendamento->token))
            ->assertSessionHas('aviso', 'pago');

        expect($agendamento->fresh()->status)->toBe(StatusAgendamento::Confirmado);
    });

    test('o status que vem na URL não vale: só o que a API diz', function () {
        $agendamento = reservarCorte();
        $dados = pagamentoNoMercadoPago(sinalDe($agendamento), 'pending');

        $this->get(route('gerenciar.pagamento', [$agendamento->token, 'payment_id' => $dados['id'], 'status' => 'approved']))
            ->assertSessionHas('aviso', 'pagamento_pendente');

        expect($agendamento->fresh()->status)->toBe(StatusAgendamento::Pendente);
    });

    test('sem o id na URL, procura o pagamento pela referência do sinal', function () {
        $agendamento = reservarCorte();
        $this->mp['busca'] = [pagamentoNoMercadoPago(sinalDe($agendamento))];

        $this->get(route('gerenciar.pagamento', $agendamento->token))->assertSessionHas('aviso', 'pago');

        [$busca] = chamadasAoMercadoPago('/v1/payments/search', 'GET');
        expect($busca->data()['external_reference'])->toBe('marcai-'.sinalDe($agendamento)->id);
    });
});

describe('expiração', function () {
    test('sem pagamento em 30 minutos, a reserva é cancelada e o horário volta', function () {
        $agendamento = reservarCorte();

        $this->travel(29)->minutes();
        $this->artisan('pagamentos:expirar')->assertSuccessful();
        expect($agendamento->fresh()->status)->toBe(StatusAgendamento::Pendente);

        $this->travel(2)->minutes();
        $this->artisan('pagamentos:expirar')->expectsOutputToContain('canceladas por falta de sinal: 1')->assertSuccessful();

        expect($agendamento->fresh()->status)->toBe(StatusAgendamento::Cancelado)
            ->and(sinalDe($agendamento)->status)->toBe(StatusPagamento::Expirado)
            ->and(app(HorariosLivres::class)->doProfissional($this->ana, $this->corte, '2026-12-14'))->toHaveCount(6);
        Mail::assertQueued(AgendamentoCancelado::class, fn ($mail) => $mail->semSinal);
    });

    test('se o pagamento foi aprovado e a notificação não chegou, confirma em vez de cancelar', function () {
        $agendamento = reservarCorte();
        $this->mp['busca'] = [pagamentoNoMercadoPago(sinalDe($agendamento))];
        $this->travel(31)->minutes();

        $this->artisan('pagamentos:expirar')->assertSuccessful();

        expect($agendamento->fresh()->status)->toBe(StatusAgendamento::Confirmado);
    });

    test('vale a hora em que o cliente pagou: até o fim do prazo confirma, depois devolve', function (int $minutosDoPrazo, StatusAgendamento $esperado, bool $devolve) {
        $agendamento = reservarCorte();
        $sinal = sinalDe($agendamento);
        $pagouEm = $sinal->expira_em->copy()->addMinutes($minutosDoPrazo);

        // O aviso chega 2 minutos depois do prazo, antes de o comando rodar
        $this->travelTo($sinal->expira_em->copy()->addMinutes(2));
        app(AtualizarPagamento::class)->aplicar(pagamentoNoMercadoPago($sinal, extra: ['date_approved' => $pagouEm->toIso8601String()]));

        expect($agendamento->fresh()->status)->toBe($esperado);
        expect(chamadasAoMercadoPago('/refunds'))->toHaveCount($devolve ? 1 : 0);
    })->with([
        'um minuto antes' => [-1, StatusAgendamento::Confirmado, false],
        'exatamente no fim do prazo' => [0, StatusAgendamento::Confirmado, false],
        'um minuto depois' => [1, StatusAgendamento::Cancelado, true],
    ]);

    test('sem a data da aprovação, vale a hora em que o aviso chegou', function () {
        $agendamento = reservarCorte();
        $sinal = sinalDe($agendamento);

        $this->travel(10)->minutes();
        app(AtualizarPagamento::class)->aplicar(pagamentoNoMercadoPago($sinal, extra: ['date_approved' => null]));
        expect($agendamento->fresh()->status)->toBe(StatusAgendamento::Confirmado);

        $outro = reservarCorte('11:00');
        $this->travel(31)->minutes();
        app(AtualizarPagamento::class)->aplicar(pagamentoNoMercadoPago(sinalDe($outro), extra: ['id' => 987, 'date_approved' => 'data-quebrada']));
        expect($outro->fresh()->status)->toBe(StatusAgendamento::Cancelado);
    });

    test('pagamento aprovado com a reserva pendente é acertado: pela notificação repetida e pelo comando', function () {
        // Como ficava se o processo parasse entre gravar o pagamento e confirmar a reserva
        $agendamento = reservarCorte();
        $sinal = sinalDe($agendamento);
        $sinal->update(['status' => StatusPagamento::Aprovado, 'mp_pagamento_id' => '123456789', 'pago_em' => now()]);

        // A notificação repetida acerta
        app(AtualizarPagamento::class)->aplicar(pagamentoNoMercadoPago($sinal));
        expect($agendamento->fresh()->status)->toBe(StatusAgendamento::Confirmado);
        Mail::assertQueued(AgendamentoConfirmado::class, 1);

        // E o comando acerta os que nenhuma notificação trouxe de volta
        $outro = reservarCorte('11:00');
        sinalDe($outro)->update(['status' => StatusPagamento::Aprovado, 'pago_em' => now()]);

        $this->artisan('pagamentos:expirar')->assertSuccessful();

        expect($outro->fresh()->status)->toBe(StatusAgendamento::Confirmado);
        Mail::assertQueued(AgendamentoConfirmado::class, 2);
    });

    test('se o banco falhar no meio, nem o pagamento nem a reserva mudam', function () {
        $agendamento = reservarCorte();
        $sinal = sinalDe($agendamento);
        Agendamento::updating(fn () => throw new RuntimeException('falha no meio'));

        expect(fn () => app(AtualizarPagamento::class)->aplicar(pagamentoNoMercadoPago($sinal)))->toThrow(RuntimeException::class);

        expect($sinal->fresh()->status)->toBe(StatusPagamento::Aguardando)
            ->and($agendamento->fresh()->status)->toBe(StatusAgendamento::Pendente);
    });

    test('com o Mercado Pago fora do ar, espera um pouco antes de cancelar sem conferir', function () {
        $agendamento = reservarCorte();
        $this->mp['status'] = 503;

        $this->travel(35)->minutes();
        $this->artisan('pagamentos:expirar')->assertSuccessful();
        expect($agendamento->fresh()->status)->toBe(StatusAgendamento::Pendente);

        $this->travel(10)->minutes();
        $this->artisan('pagamentos:expirar')->assertSuccessful();
        expect($agendamento->fresh()->status)->toBe(StatusAgendamento::Cancelado);
    });

    test('pendentes de sinal não recebem lembrete do Telegram', function () {
        $agendamento = reservarCorte();
        $agendamento->cliente()->withoutGlobalScope(EscopoDoNegocio::class)->update(['telegram_chat_id' => '42']);
        config(['services.telegram.token' => 'token']);

        $this->artisan('lembretes:enviar')->expectsOutputToContain('0 de 24 horas e 0 de 2 horas');
    });
});

describe('cancelamento e reembolso', function () {
    function corteComSinalPago(): Agendamento
    {
        $agendamento = reservarCorte();
        notificarPagamento((string) pagamentoNoMercadoPago(sinalDe($agendamento))['id']);

        return $agendamento->fresh();
    }

    test('o cliente cancela pelo link dentro do prazo e recebe o sinal de volta', function () {
        $agendamento = corteComSinalPago();

        $this->post(route('gerenciar.cancelar', $agendamento->token))->assertSessionHasNoErrors();

        expect(chamadasAoMercadoPago('/v1/payments/123456789/refunds'))->toHaveCount(1)
            ->and(sinalDe($agendamento))
            ->status->toBe(StatusPagamento::Reembolsado)
            ->reembolsado_em->not->toBeNull();

        Mail::assertQueued(AgendamentoCancelado::class, function (AgendamentoCancelado $mail) {
            return str_contains($mail->render(), 'O sinal de R$ 20,00 será devolvido');
        });
    });

    test('o dono cancela pelo painel e o sinal é devolvido', function () {
        $agendamento = corteComSinalPago();

        $this->actingAs($this->dono)->post(route('agenda.cancelar', $agendamento))->assertSessionHasNoErrors();

        expect(sinalDe($agendamento)->status)->toBe(StatusPagamento::Reembolsado);
    });

    test('cancelar antes de pagar não chama o Mercado Pago', function () {
        $agendamento = reservarCorte();

        $this->post(route('gerenciar.cancelar', $agendamento->token))->assertSessionHasNoErrors();

        expect(sinalDe($agendamento)->status)->toBe(StatusPagamento::Cancelado)
            ->and(chamadasAoMercadoPago('/refunds'))->toBe([]);
    });

    test('se o Mercado Pago falhar no reembolso, o job tenta de novo', function () {
        $agendamento = corteComSinalPago();
        $this->mp['status'] = 500;
        $job = new ReembolsarSinal(sinalDe($agendamento)->id);

        expect(fn () => $job->handle(app(MercadoPago::class)))->toThrow(RequestException::class)
            ->and($job->tries)->toBeGreaterThan(1)
            ->and(sinalDe($agendamento)->status)->toBe(StatusPagamento::Aprovado);
    });

    test('devolução feita direto no Mercado Pago aparece no MarcAI', function () {
        $agendamento = corteComSinalPago();
        pagamentoNoMercadoPago(sinalDe($agendamento), 'refunded');

        notificarPagamento('123456789')->assertOk();

        expect(sinalDe($agendamento)->status)->toBe(StatusPagamento::Reembolsado);
    });

    test('a agenda do painel mostra a situação do sinal', function () {
        corteComSinalPago();
        reservarCorte('11:00');

        $this->actingAs($this->dono)
            ->get(route('agenda.index', ['data' => '2026-12-14']))
            ->assertInertia(fn ($page) => $page
                ->where('agendamentos.0.sinal.rotulo', 'Sinal pago')
                ->where('agendamentos.1.sinal.rotulo', 'Aguardando sinal'));
    });
});

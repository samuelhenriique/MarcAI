<?php

use App\Models\Negocio;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Servico;
use App\Models\Usuario;
use Illuminate\Support\Facades\Route;

function dadosValidosDoServico(array $alteracoes = []): array
{
    return [
        'nome' => 'Corte masculino',
        'descricao' => 'Com lavagem',
        'duracao_minutos' => 30,
        'preco' => '35,50',
        ...$alteracoes,
    ];
}

beforeEach(function () {
    $this->dono = Usuario::factory()->create();
    $this->negocio = $this->dono->negocio;
});

describe('listagem', function () {
    test('o dono vê só os serviços do próprio negócio', function () {
        Servico::factory()->doNegocio($this->negocio)->create(['nome' => 'Meu serviço']);
        Servico::factory()->create(['nome' => 'Serviço de outro negócio']);

        $this->actingAs($this->dono)
            ->get(route('servicos.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('servicos/index')
                ->has('servicos', 1)
                ->where('servicos.0.nome', 'Meu serviço')
                ->where('podeGerenciar', true));
    });

    test('os ativos aparecem antes dos desativados, em ordem alfabética', function () {
        Servico::factory()->doNegocio($this->negocio)->inativo()->create(['nome' => 'A desativado']);
        Servico::factory()->doNegocio($this->negocio)->create(['nome' => 'Corte']);
        Servico::factory()->doNegocio($this->negocio)->create(['nome' => 'Barba']);

        $this->actingAs($this->dono)
            ->get(route('servicos.index'))
            ->assertInertia(fn ($page) => $page
                ->where('servicos.0.nome', 'Barba')
                ->where('servicos.1.nome', 'Corte')
                ->where('servicos.2.nome', 'A desativado'));
    });

    test('visitante sem login é mandado para o login', function () {
        $this->get(route('servicos.index'))->assertRedirect(route('login'));
    });
});

describe('cadastro', function () {
    test('o dono cadastra um serviço, com o preço guardado em centavos', function () {
        $this->actingAs($this->dono)
            ->post(route('servicos.store'), dadosValidosDoServico())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('servicos.index'));

        $servico = Servico::withoutGlobalScope(EscopoDoNegocio::class)->sole();

        expect($servico)
            ->negocio_id->toBe($this->negocio->id)
            ->nome->toBe('Corte masculino')
            ->descricao->toBe('Com lavagem')
            ->duracao_minutos->toBe(30)
            ->preco_centavos->toBe(3550)
            ->ativo->toBeTrue();
    });

    test('o preço é convertido para centavos', function (string $digitado, int $centavos) {
        $this->actingAs($this->dono)
            ->post(route('servicos.store'), dadosValidosDoServico(['preco' => $digitado]))
            ->assertSessionHasNoErrors();

        expect(Servico::sole()->preco_centavos)->toBe($centavos);
    })->with([
        'inteiro' => ['35', 3500],
        'com vírgula' => ['35,50', 3550],
        'com ponto' => ['35.50', 3550],
        'uma casa decimal' => ['35,5', 3550],
        'centavos' => ['0,99', 99],
        'gratuito' => ['0', 0],
        'máximo' => ['999999,99', 99999999],
    ]);

    test('preço inválido é recusado', function (string $preco) {
        $this->actingAs($this->dono)
            ->post(route('servicos.store'), dadosValidosDoServico(['preco' => $preco]))
            ->assertSessionHasErrors('preco');

        expect(Servico::count())->toBe(0);
    })->with([
        'negativo' => ['-10'],
        'texto' => ['dez reais'],
        'três casas decimais' => ['10,999'],
        'vazio' => [''],
        'acima do máximo' => ['1000000'],
    ]);

    test('a duração aceita de 5 a 480 minutos, de 5 em 5', function (int $minutos) {
        $this->actingAs($this->dono)
            ->post(route('servicos.store'), dadosValidosDoServico(['duracao_minutos' => $minutos]))
            ->assertSessionHasNoErrors();
    })->with([5, 30, 45, 480]);

    test('duração fora das regras é recusada', function (int $minutos) {
        $this->actingAs($this->dono)
            ->post(route('servicos.store'), dadosValidosDoServico(['duracao_minutos' => $minutos]))
            ->assertSessionHasErrors('duracao_minutos');
    })->with([
        'zero' => [0],
        'negativa' => [-30],
        'abaixo do mínimo' => [3],
        'não é múltiplo de 5' => [32],
        'acima de 8 horas' => [485],
    ]);

    test('o nome é obrigatório', function () {
        $this->actingAs($this->dono)
            ->post(route('servicos.store'), dadosValidosDoServico(['nome' => '']))
            ->assertSessionHasErrors('nome');
    });

    test('a descrição é opcional', function () {
        $this->actingAs($this->dono)
            ->post(route('servicos.store'), dadosValidosDoServico(['descricao' => '']))
            ->assertSessionHasNoErrors();

        expect(Servico::sole()->descricao)->toBeNull();
    });

    test('não dá para escolher o negócio pelo formulário', function () {
        $outro = Negocio::factory()->create();

        $this->actingAs($this->dono)
            ->post(route('servicos.store'), dadosValidosDoServico(['negocio_id' => $outro->id]));

        expect(Servico::withoutGlobalScope(EscopoDoNegocio::class)->sole()->negocio_id)
            ->toBe($this->negocio->id);
    });
});

describe('edição', function () {
    test('o formulário de edição traz o preço em reais', function () {
        $servico = Servico::factory()->doNegocio($this->negocio)->create(['preco_centavos' => 3505]);

        $this->actingAs($this->dono)
            ->get(route('servicos.edit', $servico))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('servicos/formulario')
                ->where('servico.preco', '35,05'));
    });

    test('o dono edita um serviço', function () {
        $servico = Servico::factory()->doNegocio($this->negocio)->create();

        $this->actingAs($this->dono)
            ->patch(route('servicos.update', $servico), dadosValidosDoServico(['nome' => 'Corte infantil', 'preco' => '0']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('servicos.index'));

        expect($servico->fresh())
            ->nome->toBe('Corte infantil')
            ->preco_centavos->toBe(0);
    });
});

describe('desativação', function () {
    test('o dono desativa e reativa um serviço', function () {
        $servico = Servico::factory()->doNegocio($this->negocio)->create();

        $this->actingAs($this->dono)
            ->patch(route('servicos.desativar', $servico))
            ->assertRedirect(route('servicos.index'));

        expect($servico->fresh()->ativo)->toBeFalse();

        $this->actingAs($this->dono)
            ->patch(route('servicos.reativar', $servico))
            ->assertRedirect(route('servicos.index'));

        expect($servico->fresh()->ativo)->toBeTrue();
    });

    test('desativar não apaga o serviço', function () {
        $servico = Servico::factory()->doNegocio($this->negocio)->create();

        $this->actingAs($this->dono)->patch(route('servicos.desativar', $servico));

        expect(Servico::find($servico->id))->not->toBeNull();
    });

    test('não existe rota para excluir serviço', function () {
        expect(Route::has('servicos.destroy'))->toBeFalse();
    });

    test('o escopo "ativos" deixa de fora os desativados', function () {
        Servico::factory()->doNegocio($this->negocio)->create(['nome' => 'Ativo']);
        Servico::factory()->doNegocio($this->negocio)->inativo()->create();

        expect(Servico::ativos()->pluck('nome')->all())->toBe(['Ativo']);
    });
});

describe('permissões', function () {
    test('o profissional vê a lista, mas não pode gerenciar', function () {
        $profissional = Usuario::factory()->profissional()->doNegocio($this->negocio)->create();
        $servico = Servico::factory()->doNegocio($this->negocio)->create();

        $this->actingAs($profissional)
            ->get(route('servicos.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('servicos', 1)->where('podeGerenciar', false));

        $this->actingAs($profissional)->get(route('servicos.create'))->assertForbidden();
        $this->actingAs($profissional)->post(route('servicos.store'), dadosValidosDoServico())->assertForbidden();
        $this->actingAs($profissional)->get(route('servicos.edit', $servico))->assertForbidden();
        $this->actingAs($profissional)->patch(route('servicos.update', $servico), dadosValidosDoServico())->assertForbidden();
        $this->actingAs($profissional)->patch(route('servicos.desativar', $servico))->assertForbidden();

        expect($servico->fresh()->ativo)->toBeTrue()
            ->and(Servico::count())->toBe(1);
    });

    test('serviço de outro negócio não é encontrado', function () {
        $deOutro = Servico::factory()->create(['nome' => 'Intocado']);

        $this->actingAs($this->dono)->get(route('servicos.edit', $deOutro))->assertNotFound();
        $this->actingAs($this->dono)->patch(route('servicos.update', $deOutro), dadosValidosDoServico())->assertNotFound();
        $this->actingAs($this->dono)->patch(route('servicos.desativar', $deOutro))->assertNotFound();
        $this->actingAs($this->dono)->patch(route('servicos.reativar', $deOutro))->assertNotFound();

        $deOutro = Servico::withoutGlobalScope(EscopoDoNegocio::class)->find($deOutro->id);

        expect($deOutro->nome)->toBe('Intocado')
            ->and($deOutro->ativo)->toBeTrue();
    });
});

describe('combos', function () {
    beforeEach(function () {
        $this->corte = Servico::factory()->doNegocio($this->negocio)->create(['nome' => 'Corte']);
        $this->barba = Servico::factory()->doNegocio($this->negocio)->create(['nome' => 'Barba']);
    });

    test('o dono cadastra um combo com serviços avulsos e ativos', function () {
        $this->actingAs($this->dono)
            ->post(route('servicos.store'), dadosValidosDoServico([
                'nome' => 'Corte e barba', 'categoria' => 'Combos', 'componentes' => [$this->corte->id, $this->barba->id],
            ]))
            ->assertSessionHasNoErrors();

        $combo = Servico::query()->where('nome', 'Corte e barba')->sole();
        expect($combo->componentes)->toBe([$this->corte->id, $this->barba->id])
            ->and($combo->categoria)->toBe('Combos');
    });

    test('recusa combo com outro combo, serviço desativado, de outro negócio ou um só serviço', function (Closure $componentes) {
        $this->actingAs($this->dono)
            ->post(route('servicos.store'), dadosValidosDoServico(['nome' => 'Combo', 'componentes' => $componentes()]))
            ->assertSessionHasErrors('componentes');

        expect(Servico::query()->where('nome', 'Combo')->exists())->toBeFalse();
    })->with([
        'outro combo' => [fn () => [test()->corte->id, Servico::factory()->doNegocio(test()->negocio)->create(['componentes' => [test()->corte->id, test()->barba->id]])->id]],
        'desativado' => [fn () => [test()->corte->id, Servico::factory()->doNegocio(test()->negocio)->inativo()->create()->id]],
        'de outro negócio' => [fn () => [test()->corte->id, Servico::factory()->create()->id]],
        'um só serviço' => [fn () => [test()->corte->id]],
    ]);

    test('um serviço que já faz parte de um combo não vira combo', function () {
        Servico::factory()->doNegocio($this->negocio)->create(['componentes' => [$this->corte->id, $this->barba->id]]);
        $outro = Servico::factory()->doNegocio($this->negocio)->create();

        $this->actingAs($this->dono)
            ->patch(route('servicos.update', $this->corte), dadosValidosDoServico(['componentes' => [$this->barba->id, $outro->id]]))
            ->assertSessionHasErrors('componentes');

        expect($this->corte->fresh()->componentes)->toBeNull();
    });
});

<?php

use App\Models\Bloqueio;
use App\Models\HorarioAtendimento;
use App\Models\Negocio;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Servico;
use App\Models\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

function dadosValidosDoProfissional(array $alteracoes = []): array
{
    return [
        'nome' => 'João',
        'usuario_id' => null,
        'servicos' => [],
        ...$alteracoes,
    ];
}

beforeEach(function () {
    Storage::fake(Profissional::DISCO_DAS_FOTOS);

    $this->dono = Usuario::factory()->create();
    $this->negocio = $this->dono->negocio;
});

describe('listagem', function () {
    test('o dono vê só os profissionais do próprio negócio, com os serviços de cada um', function () {
        $corte = Servico::factory()->doNegocio($this->negocio)->create(['nome' => 'Corte']);
        Profissional::factory()->doNegocio($this->negocio)->create(['nome' => 'João'])->servicos()->attach($corte);
        Profissional::factory()->create(['nome' => 'De outro negócio']);

        $this->actingAs($this->dono)
            ->get(route('profissionais.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('profissionais/index')
                ->has('profissionais', 1)
                ->where('profissionais.0.nome', 'João')
                ->where('profissionais.0.servicos.0.nome', 'Corte')
                ->where('profissionais.0.usuario', null)
                ->where('podeGerenciar', true));
    });

    test('os ativos aparecem antes dos desativados, em ordem alfabética', function () {
        Profissional::factory()->doNegocio($this->negocio)->inativo()->create(['nome' => 'Ana']);
        Profissional::factory()->doNegocio($this->negocio)->create(['nome' => 'Pedro']);
        Profissional::factory()->doNegocio($this->negocio)->create(['nome' => 'Bruno']);

        $this->actingAs($this->dono)
            ->get(route('profissionais.index'))
            ->assertInertia(fn ($page) => $page
                ->where('profissionais.0.nome', 'Bruno')
                ->where('profissionais.1.nome', 'Pedro')
                ->where('profissionais.2.nome', 'Ana'));
    });

    test('visitante sem login é mandado para o login', function () {
        $this->get(route('profissionais.index'))->assertRedirect(route('login'));
    });
});

describe('cadastro', function () {
    test('o dono cadastra um profissional sem acesso ao painel', function () {
        $this->actingAs($this->dono)
            ->post(route('profissionais.store'), dadosValidosDoProfissional())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profissionais.index'));

        expect(Profissional::withoutGlobalScope(EscopoDoNegocio::class)->sole())
            ->negocio_id->toBe($this->negocio->id)
            ->nome->toBe('João')
            ->usuario_id->toBeNull()
            ->foto_caminho->toBeNull()
            ->ativo->toBeTrue();
    });

    test('o dono escolhe os serviços que o profissional faz', function () {
        [$corte, $barba, $escova] = Servico::factory()->doNegocio($this->negocio)->count(3)->create();

        $this->actingAs($this->dono)
            ->post(route('profissionais.store'), dadosValidosDoProfissional(['servicos' => [$corte->id, $barba->id]]))
            ->assertSessionHasNoErrors();

        expect(Profissional::sole()->servicos->pluck('id')->sort()->values()->all())
            ->toBe([$corte->id, $barba->id])
            ->and($escova->profissionais()->count())->toBe(0);
    });

    test('o dono pode ligar o profissional à própria conta, porque também atende', function () {
        $this->actingAs($this->dono)
            ->post(route('profissionais.store'), dadosValidosDoProfissional(['usuario_id' => $this->dono->id]))
            ->assertSessionHasNoErrors();

        expect(Profissional::sole()->usuario_id)->toBe($this->dono->id)
            ->and($this->dono->fresh()->profissional)->not->toBeNull();
    });

    test('o profissional pode ser ligado a um usuário profissional do negócio', function () {
        $usuario = Usuario::factory()->profissional()->doNegocio($this->negocio)->create();

        $this->actingAs($this->dono)
            ->post(route('profissionais.store'), dadosValidosDoProfissional(['usuario_id' => $usuario->id]))
            ->assertSessionHasNoErrors();

        expect(Profissional::sole()->usuario_id)->toBe($usuario->id);
    });

    test('não dá para ligar a um usuário de outro negócio', function () {
        $deOutro = Usuario::factory()->create();

        $this->actingAs($this->dono)
            ->post(route('profissionais.store'), dadosValidosDoProfissional(['usuario_id' => $deOutro->id]))
            ->assertSessionHasErrors('usuario_id');

        expect(Profissional::count())->toBe(0);
    });

    test('um usuário não pode ser dois profissionais', function () {
        Profissional::factory()->doUsuario($this->dono)->create();

        $this->actingAs($this->dono)
            ->post(route('profissionais.store'), dadosValidosDoProfissional(['usuario_id' => $this->dono->id]))
            ->assertSessionHasErrors('usuario_id');
    });

    test('não dá para escolher serviço de outro negócio', function () {
        $deOutro = Servico::factory()->create();

        $this->actingAs($this->dono)
            ->post(route('profissionais.store'), dadosValidosDoProfissional(['servicos' => [$deOutro->id]]))
            ->assertSessionHasErrors('servicos.0');

        expect(Profissional::count())->toBe(0);
    });

    test('o nome é obrigatório', function () {
        $this->actingAs($this->dono)
            ->post(route('profissionais.store'), dadosValidosDoProfissional(['nome' => '']))
            ->assertSessionHasErrors('nome');
    });

    test('não dá para escolher o negócio pelo formulário', function () {
        $outro = Negocio::factory()->create();

        $this->actingAs($this->dono)
            ->post(route('profissionais.store'), dadosValidosDoProfissional(['negocio_id' => $outro->id]));

        expect(Profissional::withoutGlobalScope(EscopoDoNegocio::class)->sole()->negocio_id)
            ->toBe($this->negocio->id);
    });

    test('o formulário oferece os serviços do negócio e os usuários que ainda não são profissionais', function () {
        Servico::factory()->doNegocio($this->negocio)->create(['nome' => 'Corte']);
        Servico::factory()->create(['nome' => 'De outro negócio']);
        $livre = Usuario::factory()->profissional()->doNegocio($this->negocio)->create(['nome' => 'Livre']);
        $ocupado = Usuario::factory()->profissional()->doNegocio($this->negocio)->create(['nome' => 'Ocupado']);
        Profissional::factory()->doUsuario($ocupado)->create();
        Usuario::factory()->create(['nome' => 'De outro negócio']);

        $this->actingAs($this->dono)
            ->get(route('profissionais.create'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('profissionais/formulario')
                ->where('profissional', null)
                ->has('servicos', 1)
                ->where('servicos.0.nome', 'Corte')
                ->has('usuarios', 2)
                ->where('usuarios', fn ($usuarios) => collect($usuarios)->pluck('id')->sort()->values()->all()
                    === collect([$this->dono->id, $livre->id])->sort()->values()->all()));
    });
});

describe('foto', function () {
    test('a foto é opcional e fica guardada no disco público', function () {
        $this->actingAs($this->dono)
            ->post(route('profissionais.store'), dadosValidosDoProfissional([
                'foto' => UploadedFile::fake()->image('joao.jpg', 200, 200),
            ]))
            ->assertSessionHasNoErrors();

        $profissional = Profissional::sole();

        expect($profissional->foto_caminho)->toStartWith('profissionais/')
            ->and($profissional->urlDaFoto())->not->toBeNull();
        Storage::disk(Profissional::DISCO_DAS_FOTOS)->assertExists($profissional->foto_caminho);
    });

    test('foto que não é imagem é recusada', function () {
        $this->actingAs($this->dono)
            ->post(route('profissionais.store'), dadosValidosDoProfissional([
                'foto' => UploadedFile::fake()->create('curriculo.pdf', 100, 'application/pdf'),
            ]))
            ->assertSessionHasErrors('foto');
    });

    test('foto acima de 2 MB é recusada', function () {
        $this->actingAs($this->dono)
            ->post(route('profissionais.store'), dadosValidosDoProfissional([
                'foto' => UploadedFile::fake()->image('grande.jpg')->size(3000),
            ]))
            ->assertSessionHasErrors('foto');
    });

    test('trocar a foto apaga a antiga', function () {
        $antiga = UploadedFile::fake()->image('antiga.jpg')->store('profissionais', Profissional::DISCO_DAS_FOTOS);
        $profissional = Profissional::factory()->doNegocio($this->negocio)->create(['foto_caminho' => $antiga]);

        $this->actingAs($this->dono)
            ->put(route('profissionais.update', $profissional), dadosValidosDoProfissional([
                'foto' => UploadedFile::fake()->image('nova.jpg'),
            ]))
            ->assertSessionHasNoErrors();

        expect($profissional->fresh()->foto_caminho)->not->toBe($antiga);
        Storage::disk(Profissional::DISCO_DAS_FOTOS)->assertMissing($antiga);
        Storage::disk(Profissional::DISCO_DAS_FOTOS)->assertExists($profissional->fresh()->foto_caminho);
    });

    test('o dono pode remover a foto', function () {
        $antiga = UploadedFile::fake()->image('antiga.jpg')->store('profissionais', Profissional::DISCO_DAS_FOTOS);
        $profissional = Profissional::factory()->doNegocio($this->negocio)->create(['foto_caminho' => $antiga]);

        $this->actingAs($this->dono)
            ->put(route('profissionais.update', $profissional), dadosValidosDoProfissional(['remover_foto' => '1']))
            ->assertSessionHasNoErrors();

        expect($profissional->fresh()->foto_caminho)->toBeNull();
        Storage::disk(Profissional::DISCO_DAS_FOTOS)->assertMissing($antiga);
    });

    test('editar sem enviar foto mantém a atual', function () {
        $atual = UploadedFile::fake()->image('atual.jpg')->store('profissionais', Profissional::DISCO_DAS_FOTOS);
        $profissional = Profissional::factory()->doNegocio($this->negocio)->create(['foto_caminho' => $atual]);

        $this->actingAs($this->dono)
            ->put(route('profissionais.update', $profissional), dadosValidosDoProfissional(['nome' => 'Outro nome']))
            ->assertSessionHasNoErrors();

        expect($profissional->fresh()->foto_caminho)->toBe($atual);
        Storage::disk(Profissional::DISCO_DAS_FOTOS)->assertExists($atual);
    });
});

describe('edição', function () {
    test('o formulário de edição traz os serviços marcados', function () {
        $corte = Servico::factory()->doNegocio($this->negocio)->create();
        $profissional = Profissional::factory()->doNegocio($this->negocio)->create();
        $profissional->servicos()->attach($corte);

        $this->actingAs($this->dono)
            ->get(route('profissionais.edit', $profissional))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('profissionais/formulario')
                ->where('profissional.servicos', [$corte->id]));
    });

    test('o próprio usuário ligado continua disponível ao editar', function () {
        $profissional = Profissional::factory()->doUsuario($this->dono)->create();

        $this->actingAs($this->dono)
            ->get(route('profissionais.edit', $profissional))
            ->assertInertia(fn ($page) => $page
                ->where('profissional.usuario_id', $this->dono->id)
                ->where('usuarios.0.id', $this->dono->id));

        $this->actingAs($this->dono)
            ->put(route('profissionais.update', $profissional), dadosValidosDoProfissional(['usuario_id' => $this->dono->id]))
            ->assertSessionHasNoErrors();
    });

    test('o dono troca os serviços e desliga o usuário', function () {
        [$corte, $barba] = Servico::factory()->doNegocio($this->negocio)->count(2)->create();
        $profissional = Profissional::factory()->doUsuario($this->dono)->create();
        $profissional->servicos()->attach($corte);

        $this->actingAs($this->dono)
            ->put(route('profissionais.update', $profissional), dadosValidosDoProfissional([
                'nome' => 'Novo nome',
                'servicos' => [$barba->id],
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profissionais.index'));

        $profissional->refresh();

        expect($profissional->nome)->toBe('Novo nome')
            ->and($profissional->usuario_id)->toBeNull()
            ->and($profissional->servicos->pluck('id')->all())->toBe([$barba->id]);
    });

    test('desmarcar todos os serviços deixa o profissional sem serviços', function () {
        $corte = Servico::factory()->doNegocio($this->negocio)->create();
        $profissional = Profissional::factory()->doNegocio($this->negocio)->create();
        $profissional->servicos()->attach($corte);

        $this->actingAs($this->dono)
            ->put(route('profissionais.update', $profissional), ['nome' => $profissional->nome])
            ->assertSessionHasNoErrors();

        expect($profissional->servicos()->count())->toBe(0);
    });
});

describe('desativação', function () {
    test('o dono desativa e reativa um profissional', function () {
        $profissional = Profissional::factory()->doNegocio($this->negocio)->create();

        $this->actingAs($this->dono)
            ->patch(route('profissionais.desativar', $profissional))
            ->assertRedirect(route('profissionais.index'));

        expect($profissional->fresh()->ativo)->toBeFalse();

        $this->actingAs($this->dono)
            ->patch(route('profissionais.reativar', $profissional))
            ->assertRedirect(route('profissionais.index'));

        expect($profissional->fresh()->ativo)->toBeTrue();
    });

    test('desativar não apaga o profissional nem os serviços dele', function () {
        $corte = Servico::factory()->doNegocio($this->negocio)->create();
        $profissional = Profissional::factory()->doNegocio($this->negocio)->create();
        $profissional->servicos()->attach($corte);

        $this->actingAs($this->dono)->patch(route('profissionais.desativar', $profissional));

        expect(Profissional::find($profissional->id))->not->toBeNull()
            ->and($profissional->servicos()->count())->toBe(1);
    });

    test('não existe rota para excluir profissional', function () {
        expect(Route::has('profissionais.destroy'))->toBeFalse();
    });

    test('o escopo "ativos" deixa de fora os desativados', function () {
        Profissional::factory()->doNegocio($this->negocio)->create(['nome' => 'Ativo']);
        Profissional::factory()->doNegocio($this->negocio)->inativo()->create();

        expect(Profissional::ativos()->pluck('nome')->all())->toBe(['Ativo']);
    });

    test('quando o usuário exclui a conta, o profissional continua, sem acesso ao painel', function () {
        $usuario = Usuario::factory()->profissional()->doNegocio($this->negocio)->create();
        $profissional = Profissional::factory()->doUsuario($usuario)->create();

        $usuario->delete();

        expect($profissional->fresh())->not->toBeNull()
            ->usuario_id->toBeNull();
    });
});

describe('permissões', function () {
    test('o profissional vê a lista, mas não pode gerenciar', function () {
        $usuario = Usuario::factory()->profissional()->doNegocio($this->negocio)->create();
        $profissional = Profissional::factory()->doNegocio($this->negocio)->create();

        $this->actingAs($usuario)
            ->get(route('profissionais.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('profissionais', 1)->where('podeGerenciar', false));

        $this->actingAs($usuario)->get(route('profissionais.create'))->assertForbidden();
        $this->actingAs($usuario)->post(route('profissionais.store'), dadosValidosDoProfissional())->assertForbidden();
        $this->actingAs($usuario)->get(route('profissionais.edit', $profissional))->assertForbidden();
        $this->actingAs($usuario)->put(route('profissionais.update', $profissional), dadosValidosDoProfissional())->assertForbidden();
        $this->actingAs($usuario)->patch(route('profissionais.desativar', $profissional))->assertForbidden();

        expect($profissional->fresh()->ativo)->toBeTrue()
            ->and(Profissional::count())->toBe(1);
    });

    test('profissional de outro negócio não é encontrado', function () {
        $deOutro = Profissional::factory()->create(['nome' => 'Intocado']);

        $this->actingAs($this->dono)->get(route('profissionais.edit', $deOutro))->assertNotFound();
        $this->actingAs($this->dono)->put(route('profissionais.update', $deOutro), dadosValidosDoProfissional())->assertNotFound();
        $this->actingAs($this->dono)->patch(route('profissionais.desativar', $deOutro))->assertNotFound();
        $this->actingAs($this->dono)->patch(route('profissionais.reativar', $deOutro))->assertNotFound();

        $deOutro = Profissional::withoutGlobalScope(EscopoDoNegocio::class)->find($deOutro->id);

        expect($deOutro->nome)->toBe('Intocado')
            ->and($deOutro->ativo)->toBeTrue();
    });
});

test('o seeder de desenvolvimento cria profissionais com serviços', function () {
    $this->seed();

    $negocio = Negocio::where('slug', 'barbearia-exemplo')->sole();
    $profissionais = Profissional::withoutGlobalScope(EscopoDoNegocio::class)
        ->where('negocio_id', $negocio->id)
        ->withCount('servicos')
        ->get();

    expect($profissionais)->toHaveCount(4)
        ->and($profissionais->where('ativo', true))->toHaveCount(3)
        ->and($profissionais->whereNotNull('usuario_id'))->toHaveCount(2)
        ->and($profissionais->firstWhere('nome', 'Carlos')->servicos_count)->toBe(1)
        ->and(HorarioAtendimento::withoutGlobalScope(EscopoDoNegocio::class)->count())->toBe(21)
        ->and(Bloqueio::withoutGlobalScope(EscopoDoNegocio::class)->where('fim', '>', now())->count())->toBe(2);
});

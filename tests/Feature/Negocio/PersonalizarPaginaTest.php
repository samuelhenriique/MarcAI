<?php

use App\Models\Profissional;
use App\Models\Servico;
use App\Models\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->dono = Usuario::factory()->create();
    $this->negocio = $this->dono->negocio;
    $this->servico = Servico::factory()->doNegocio($this->negocio)->create();
    Profissional::factory()->doNegocio($this->negocio)->create()->servicos()->attach($this->servico);
    $this->actingAs($this->dono);
});

test('o marinho é o padrão e a página não expõe outras configurações', function () {
    $this->negocio->update(['configuracoes' => ['privada' => 'interno']]);
    $this->get(route('publico.show', $this->negocio))
        ->assertInertia(fn ($page) => $page
            ->where('negocio.cor', '#172846')
            ->where('negocio.capa', null)
            ->where('negocio.logo', null)
            ->where('servicos.0.imagem', null)
            ->missing('negocio.configuracoes'));
});

test('o dono publica imagens e cor e preserva as demais configurações', function () {
    $this->negocio->update(['configuracoes' => ['outra' => true]]);
    $chave = 'servico_'.$this->servico->id;
    $this->post(route('negocio.personalizar'), [
        'cor' => '#abc123',
        'imagens' => [
            'capa' => UploadedFile::fake()->image('capa.jpg'),
            'logo' => UploadedFile::fake()->image('logo.png'),
            $chave => UploadedFile::fake()->image('corte.jpg'),
        ],
    ])->assertSessionHasNoErrors()->assertRedirect(route('negocio.edit'));

    $config = $this->negocio->fresh()->configuracoes;
    expect($config['outra'])->toBeTrue();
    $fotos = $config['pagina_publica']['imagens'];
    $disco = Storage::disk('public');
    $disco->assertExists(array_values($fotos));

    // Simula a nova requisição do redirect, sem a relação carregada antes do POST.
    $this->actingAs($this->dono->fresh())->get(route('negocio.edit'))->assertInertia(fn ($page) => $page
        ->where('aparencia.cor', '#ABC123')
        ->where('aparencia.imagens.logo', $disco->url($fotos['logo']))
        ->where('servicos.0.id', $this->servico->id));

    $this->get(route('publico.show', $this->negocio))->assertInertia(fn ($page) => $page
        ->where('negocio.cor', '#ABC123')
        ->where('negocio.capa', $disco->url($fotos['capa']))
        ->where('negocio.logo', $disco->url($fotos['logo']))
        ->where('servicos.0.imagem', $disco->url($fotos[$chave])));

    $this->post(route('negocio.personalizar'), [
        'cor' => '#172846',
        'remover' => ['logo' => '1'],
        'imagens' => ['capa' => UploadedFile::fake()->image('nova.jpg')],
    ])->assertSessionHasNoErrors();
    $novas = $this->negocio->fresh()->configuracoes['pagina_publica']['imagens'];
    expect($novas)->not->toHaveKey('logo')
        ->and($novas[$chave])->toBe($fotos[$chave]);
    $disco->assertMissing([$fotos['logo'], $fotos['capa']]);
    $disco->assertExists(array_values($novas));

    $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect();
    $disco->assertMissing(array_values($novas));
});

test('salva posições independentes sem reenviar os arquivos e limpa o recorte ao trocar ou remover', function () {
    $chave = 'servico_'.$this->servico->id;
    $this->post(route('negocio.personalizar'), [
        'cor' => '#172846',
        'imagens' => [
            'capa' => UploadedFile::fake()->image('capa.jpg'),
            'logo' => UploadedFile::fake()->image('logo.png'),
            $chave => UploadedFile::fake()->image('servico.jpg'),
        ],
    ])->assertSessionHasNoErrors();
    $originais = $this->negocio->fresh()->configuracoes['pagina_publica']['imagens'];
    $desktop = ['x' => 0, 'y' => 70, 'zoom' => 125];
    $mobile = ['x' => 100, 'y' => 20, 'zoom' => 400];
    $this->post(route('negocio.personalizar'), [
        'cor' => '#172846',
        'recortes' => [
            'capa' => array_map('strval', $desktop),
            'capa_mobile' => $mobile,
            'logo' => $desktop,
            $chave => $mobile,
        ],
    ])->assertSessionHasNoErrors();
    expect($this->negocio->fresh()->configuracoes['pagina_publica']['imagens'])->toBe($originais);

    $this->get(route('publico.show', $this->negocio))->assertInertia(fn ($page) => $page
        ->where('negocio.recortes.capa', $desktop)
        ->where('negocio.recortes.capa_mobile', $mobile)
        ->where('negocio.recortes.logo', $desktop)
        ->where('servicos.0.recorte', $mobile));

    $this->post(route('negocio.personalizar'), [
        'cor' => '#153754',
        'imagens' => ['capa' => UploadedFile::fake()->image('outra.jpg')],
        'remover' => [$chave => '1'],
    ])->assertSessionHasNoErrors();
    expect($this->negocio->fresh()->configuracoes['pagina_publica']['recortes'])->toBe(['logo' => $desktop]);
});

test('recusa posições fora da moldura, zoom inválido e campos de outros serviços', function () {
    $this->post(route('negocio.personalizar'), [
        'cor' => '#172846',
        'recortes' => [
            'capa' => ['x' => -1, 'y' => 101, 'zoom' => 99],
            'capa_mobile' => ['zoom' => 401],
            'servico_'.Servico::factory()->create()->id => ['x' => 10, 'y' => 15, 'zoom' => 100],
        ],
    ])->assertSessionHasErrors(['recortes', 'recortes.capa.x', 'recortes.capa.y', 'recortes.capa.zoom', 'recortes.capa_mobile.zoom', 'recortes.capa_mobile.x']);
});

test('profissional não pode personalizar a página', function () {
    $this->actingAs(Usuario::factory()->profissional()->doNegocio($this->negocio)->create())
        ->post(route('negocio.personalizar'), ['cor' => '#AABBCC'])->assertForbidden();
});

test('rejeita imagens e remoções de serviços de outro estabelecimento', function () {
    $chave = 'servico_'.Servico::factory()->create()->id;
    $this->post(route('negocio.personalizar'), [
        'cor' => '#112233',
        'imagens' => [$chave => UploadedFile::fake()->image('outra.png')],
        'remover' => [$chave => true],
    ])->assertSessionHasErrors(['imagens', 'remover']);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('rejeita cor inválida, arquivo grande e conteúdo que não é imagem', function () {
    $this->post(route('negocio.personalizar'), [
        'cor' => 'red',
        'imagens' => [
            'capa' => UploadedFile::fake()->image('grande.png')->size(2050),
            'logo' => UploadedFile::fake()->create('marca.pdf', 1, 'application/pdf'),
        ],
    ])->assertSessionHasErrors(['cor', 'imagens.capa', 'imagens.logo']);
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

<?php

use App\Models\Negocio;
use App\Models\Usuario;

function dadosValidosDoNegocio(array $alteracoes = []): array
{
    return [
        'nome' => 'Studio Bella',
        'slug' => 'studio-bella',
        'telefone' => '(48) 99999-0000',
        'fuso_horario' => 'America/Sao_Paulo',
        'antecedencia_minima_minutos' => 240,
        'limite_dias_futuro' => 30,
        'intervalo_horarios_minutos' => 20,
        'prazo_alteracao_minutos' => 120,
        ...$alteracoes,
    ];
}

test('a página do negócio aparece para o dono', function () {
    $dono = Usuario::factory()->create();

    $this->actingAs($dono)
        ->get(route('negocio.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('settings/negocio')
            ->where('negocio.slug', $dono->negocio->slug)
            ->where('podeEditar', true));
});

test('publica e remove endereço e expediente sem expor ou apagar outras configurações', function () {
    $dono = Usuario::factory()->create();
    $config = ['privada' => 'interno', 'pagina_publica' => ['cor' => '#123456']];
    $dono->negocio->update(['configuracoes' => $config]);
    $info = ['endereco' => 'Rua Um, 45, Centro', 'horario_funcionamento' => "Seg a sex, 9h às 18h\nSábado, 9h às 12h"];
    $this->actingAs($dono)->patch(route('negocio.update'), dadosValidosDoNegocio($info))->assertSessionHasNoErrors();
    expect($dono->negocio->fresh()->informacoesPublicas())->toBe($info);
    $dono->unsetRelation('negocio');
    $this->get(route('negocio.edit'))->assertInertia(fn ($page) => $page
        ->where('negocio.endereco', $info['endereco'])
        ->where('negocio.horario_funcionamento', $info['horario_funcionamento']));
    $url = route('publico.show', 'studio-bella');
    $this->get($url)->assertInertia(fn ($page) => $page
        ->where('negocio.endereco', $info['endereco'])
        ->where('negocio.horario_funcionamento', $info['horario_funcionamento'])
        ->where('negocio.cor', '#123456')
        ->missing('negocio.configuracoes'));
    $this->patch(route('negocio.update'), dadosValidosDoNegocio(['endereco' => '', 'horario_funcionamento' => '']))->assertSessionHasNoErrors();
    $this->get($url)->assertInertia(fn ($page) => $page
        ->where('negocio.endereco', null)
        ->where('negocio.horario_funcionamento', null));
    expect($dono->negocio->fresh()->configuracoes)->toMatchArray($config);
});

test('o dono atualiza os dados do negócio', function () {
    $dono = Usuario::factory()->create();

    $this->actingAs($dono)
        ->patch(route('negocio.update'), dadosValidosDoNegocio())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('negocio.edit'));

    expect($dono->negocio->fresh())
        ->nome->toBe('Studio Bella')
        ->slug->toBe('studio-bella')
        ->telefone->toBe('(48) 99999-0000')
        ->antecedencia_minima_minutos->toBe(240)
        ->limite_dias_futuro->toBe(30)
        ->intervalo_horarios_minutos->toBe(20)
        ->prazo_alteracao_minutos->toBe(120);
});

test('negócio novo começa com as regras de agenda padrão', function () {
    $dono = Usuario::factory()->create();

    expect($dono->negocio->fresh())
        ->antecedencia_minima_minutos->toBe(120)
        ->limite_dias_futuro->toBe(60)
        ->intervalo_horarios_minutos->toBe(15)
        ->prazo_alteracao_minutos->toBe(1440);

    $this->actingAs($dono)
        ->get(route('negocio.edit'))
        ->assertInertia(fn ($page) => $page
            ->where('negocio.antecedencia_minima_minutos', 120)
            ->where('negocio.limite_dias_futuro', 60)
            ->where('negocio.intervalo_horarios_minutos', 15)
            ->where('negocio.prazo_alteracao_minutos', 1440)
            ->where('prazosDeAlteracao', Negocio::PRAZOS_DE_ALTERACAO)
            ->where('antecedenciasMinimas', Negocio::ANTECEDENCIAS_MINIMAS)
            ->where('intervalosDeHorarios', Negocio::INTERVALOS_DE_HORARIOS));
});

test('as regras de agenda só aceitam os valores permitidos', function (string $campo, mixed $valor) {
    $dono = Usuario::factory()->create();

    $this->actingAs($dono)
        ->patch(route('negocio.update'), dadosValidosDoNegocio([$campo => $valor]))
        ->assertSessionHasErrors($campo);
})->with([
    'antecedência fora da lista' => ['antecedencia_minima_minutos', 45],
    'antecedência vazia' => ['antecedencia_minima_minutos', ''],
    'limite zero' => ['limite_dias_futuro', 0],
    'limite acima de um ano' => ['limite_dias_futuro', 366],
    'limite com texto' => ['limite_dias_futuro', 'abc'],
    'intervalo fora da lista' => ['intervalo_horarios_minutos', 7],
    'prazo fora da lista' => ['prazo_alteracao_minutos', 90],
    'prazo vazio' => ['prazo_alteracao_minutos', ''],
    'endereço longo' => ['endereco', str_repeat('x', 256)],
    'expediente inválido' => ['horario_funcionamento', ['x']],
]);

test('o profissional vê os dados mas não pode alterar', function () {
    $dono = Usuario::factory()->create();
    $profissional = Usuario::factory()->profissional()->doNegocio($dono->negocio)->create();

    $this->actingAs($profissional)
        ->get(route('negocio.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('podeEditar', false));

    $this->actingAs($profissional)
        ->patch(route('negocio.update'), dadosValidosDoNegocio())
        ->assertForbidden();

    expect($dono->negocio->fresh()->nome)->not->toBe('Studio Bella');
});

test('a alteração vale só para o negócio do usuário logado', function () {
    $dono = Usuario::factory()->create();
    $outro = Negocio::factory()->create(['nome' => 'Outro negócio']);

    $this->actingAs($dono)->patch(route('negocio.update'), dadosValidosDoNegocio());

    expect($outro->fresh()->nome)->toBe('Outro negócio');
});

test('o endereço não pode repetir o de outro negócio', function () {
    Negocio::factory()->create(['slug' => 'studio-bella']);
    $dono = Usuario::factory()->create();

    $this->actingAs($dono)
        ->patch(route('negocio.update'), dadosValidosDoNegocio())
        ->assertSessionHasErrors('slug');
});

test('o dono pode salvar mantendo o próprio endereço', function () {
    $dono = Usuario::factory()->create();

    $this->actingAs($dono)
        ->patch(route('negocio.update'), dadosValidosDoNegocio(['slug' => $dono->negocio->slug]))
        ->assertSessionHasNoErrors();
});

test('o endereço é normalizado para minúsculas e hífens', function () {
    $dono = Usuario::factory()->create();

    $this->actingAs($dono)
        ->patch(route('negocio.update'), dadosValidosDoNegocio(['slug' => 'Studio Bélla Centro']))
        ->assertSessionHasNoErrors();

    expect($dono->negocio->fresh()->slug)->toBe('studio-bella-centro');
});

test('fuso horário fora do Brasil é recusado', function () {
    $dono = Usuario::factory()->create();

    $this->actingAs($dono)
        ->patch(route('negocio.update'), dadosValidosDoNegocio(['fuso_horario' => 'Europe/Lisbon']))
        ->assertSessionHasErrors('fuso_horario');
});

test('visitante sem login é mandado para o login', function () {
    $this->get(route('negocio.edit'))->assertRedirect(route('login'));
});

<?php

use App\Models\Negocio;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Usuario;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Nota;

beforeEach(function () {
    Schema::create('test_notas', function (Blueprint $table) {
        $table->id();
        $table->foreignId('negocio_id')->constrained('negocios')->cascadeOnDelete();
        $table->string('texto');
        $table->timestamp('criado_em')->nullable();
        $table->timestamp('atualizado_em')->nullable();
    });

    $this->negocioA = Negocio::factory()->create();
    $this->negocioB = Negocio::factory()->create();

    Nota::create(['negocio_id' => $this->negocioA->id, 'texto' => 'nota do A']);
    Nota::create(['negocio_id' => $this->negocioB->id, 'texto' => 'nota do B']);
});

test('o usuário logado só enxerga os registros do próprio negócio', function () {
    $this->actingAs(Usuario::factory()->doNegocio($this->negocioA)->create());

    expect(Nota::pluck('texto')->all())->toBe(['nota do A']);
});

test('buscar pelo id um registro de outro negócio não encontra nada', function () {
    $this->actingAs(Usuario::factory()->doNegocio($this->negocioA)->create());

    $doB = Nota::withoutGlobalScope(EscopoDoNegocio::class)->where('texto', 'nota do B')->first();

    expect(Nota::find($doB->id))->toBeNull();
});

test('ao criar um registro, ele vai para o negócio do usuário logado', function () {
    $this->actingAs(Usuario::factory()->doNegocio($this->negocioB)->create());

    $nota = Nota::create(['texto' => 'nova']);

    expect($nota->negocio_id)->toBe($this->negocioB->id)
        ->and($nota->negocio->is($this->negocioB))->toBeTrue();
});

test('sem usuário logado o filtro não é aplicado', function () {
    expect(Nota::count())->toBe(2);
});

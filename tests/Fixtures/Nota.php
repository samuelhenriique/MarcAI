<?php

namespace Tests\Fixtures;

use App\Models\Concerns\PertenceAoNegocio;
use Illuminate\Database\Eloquent\Model;

/**
 * Model usado só nos testes do PertenceAoNegocio, antes de existirem
 * os models reais (serviços, profissionais...).
 */
class Nota extends Model
{
    use PertenceAoNegocio;

    const CREATED_AT = 'criado_em';

    const UPDATED_AT = 'atualizado_em';

    protected $table = 'test_notas';

    protected $guarded = [];
}

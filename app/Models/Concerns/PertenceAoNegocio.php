<?php

namespace App\Models\Concerns;

use App\Models\Negocio;
use App\Models\Scopes\EscopoDoNegocio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Para models que pertencem a um negócio (serviços, profissionais, agendamentos...).
 *
 * - Com um usuário logado, toda consulta fica limitada ao negócio dele.
 * - Ao criar um registro sem negocio_id, ele é preenchido com o negócio do usuário logado.
 *
 * Sem usuário logado (filas, comandos), o filtro não é aplicado: nesses casos a consulta
 * deve filtrar o negócio de forma explícita.
 *
 * Atenção na página pública (/b/{slug}): o visitante pode ser o dono de outro negócio
 * logado no painel. Lá, use withoutGlobalScope(EscopoDoNegocio::class) e filtre pelo negócio da página.
 *
 * @mixin Model
 */
trait PertenceAoNegocio
{
    public static function bootPertenceAoNegocio(): void
    {
        static::addGlobalScope(new EscopoDoNegocio);

        static::creating(function (Model $model) {
            if (! $model->getAttribute('negocio_id') && Auth::hasUser()) {
                $model->setAttribute('negocio_id', Auth::user()->negocio_id);
            }
        });
    }

    /**
     * @return BelongsTo<Negocio, $this>
     */
    public function negocio(): BelongsTo
    {
        return $this->belongsTo(Negocio::class);
    }
}

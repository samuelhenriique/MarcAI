<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Limita as consultas ao negócio do usuário logado.
 *
 * @template TModel of Model
 *
 * @implements Scope<TModel>
 */
class EscopoDoNegocio implements Scope
{
    /**
     * @param  Builder<covariant TModel>  $builder
     * @param  TModel  $model
     */
    public function apply(Builder $builder, Model $model): void
    {
        if (Auth::hasUser()) {
            $builder->where($model->qualifyColumn('negocio_id'), Auth::user()->negocio_id);
        }
    }
}

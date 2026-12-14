<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AtualizarNegocioRequest;
use App\Models\Negocio;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class NegocioController extends Controller
{
    /**
     * Configurações do negócio do usuário logado.
     */
    public function edit(Request $request): Response
    {
        $negocio = $request->user()->negocio;

        Gate::authorize('view', $negocio);

        return Inertia::render('settings/negocio', [
            'negocio' => $negocio->only([
                'nome', 'slug', 'telefone', 'fuso_horario',
                'antecedencia_minima_minutos', 'limite_dias_futuro', 'intervalo_horarios_minutos',
                'prazo_alteracao_minutos',
            ]),
            'podeEditar' => $request->user()->can('update', $negocio),
            'urlPublicaBase' => url('/b').'/',
            'fusosHorarios' => DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, 'BR'),
            'antecedenciasMinimas' => Negocio::ANTECEDENCIAS_MINIMAS,
            'intervalosDeHorarios' => Negocio::INTERVALOS_DE_HORARIOS,
            'limiteDiasFuturoMaximo' => Negocio::LIMITE_DIAS_FUTURO_MAXIMO,
            'prazosDeAlteracao' => Negocio::PRAZOS_DE_ALTERACAO,
        ]);
    }

    /**
     * Atualiza as configurações do negócio. Só o dono pode (ver AtualizarNegocioRequest).
     */
    public function update(AtualizarNegocioRequest $request): RedirectResponse
    {
        $request->user()->negocio->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dados do negócio atualizados.']);

        return to_route('negocio.edit');
    }
}

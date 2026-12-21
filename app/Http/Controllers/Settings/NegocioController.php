<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AtualizarNegocioRequest;
use App\Http\Requests\Settings\PersonalizarPaginaRequest;
use App\Models\Negocio;
use App\Services\AparenciaPaginaPublica;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class NegocioController extends Controller
{
    /**
     * Configurações do negócio do usuário logado.
     */
    public function edit(Request $request, AparenciaPaginaPublica $aparencia): Response
    {
        $negocio = $request->user()->negocio;

        Gate::authorize('view', $negocio);

        return Inertia::render('settings/negocio', [
            'negocio' => $negocio->only([
                'nome', 'slug', 'telefone', 'fuso_horario',
                'antecedencia_minima_minutos', 'limite_dias_futuro', 'intervalo_horarios_minutos',
                'prazo_alteracao_minutos',
            ]) + $negocio->informacoesPublicas(),
            'podeEditar' => $request->user()->can('update', $negocio),
            'aparencia' => $aparencia->paraTela($negocio),
            'servicos' => $negocio->servicos()->orderByDesc('ativo')->orderBy('nome')->get(['id', 'nome', 'ativo']),
            'urlPublicaBase' => url('/b').'/',
            'fusosHorarios' => DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, 'BR'),
            'antecedenciasMinimas' => Negocio::ANTECEDENCIAS_MINIMAS,
            'intervalosDeHorarios' => Negocio::INTERVALOS_DE_HORARIOS,
            'limiteDiasFuturoMaximo' => Negocio::LIMITE_DIAS_FUTURO_MAXIMO,
            'prazosDeAlteracao' => Negocio::PRAZOS_DE_ALTERACAO,
        ]);
    }

    public function personalizar(PersonalizarPaginaRequest $request, AparenciaPaginaPublica $aparencia): RedirectResponse
    {
        $aparencia->salvar(
            $request->user()->negocio,
            $request->validated('cor'),
            $request->validated('imagens', []),
            $request->validated('remover', []),
            $request->validated('recortes', []),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Página pública atualizada.']);

        return to_route('negocio.edit');
    }

    public function update(AtualizarNegocioRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            // A personalização da página também grava neste JSON.
            $negocio = Negocio::query()->lockForUpdate()->findOrFail($request->user()->negocio_id);
            $campos = ['endereco', 'horario_funcionamento'];
            $dados = $request->safe()->except($campos);
            $publicos = $request->safe()->only($campos);
            if ($publicos !== []) {
                $dados['configuracoes'] = $publicos + ($negocio->configuracoes ?? []);
            }
            $negocio->update($dados);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dados do negócio atualizados.']);

        return to_route('negocio.edit');
    }
}

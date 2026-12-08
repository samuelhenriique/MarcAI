<?php

namespace App\Http\Controllers;

use App\Http\Requests\SalvarBloqueioRequest;
use App\Models\Bloqueio;
use App\Models\Profissional;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Folgas, feriados e outros períodos sem atendimento do negócio do usuário logado.
 */
class BloqueioController extends Controller
{
    /**
     * Só os bloqueios em andamento ou futuros. Os que já passaram não interessam mais.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Bloqueio::class);

        $fuso = $request->user()->negocio->fuso_horario;

        $bloqueios = Bloqueio::query()
            ->vigentes()
            ->with('profissional:id,nome')
            ->orderBy('inicio')
            ->get()
            ->map(fn (Bloqueio $bloqueio) => [
                'id' => $bloqueio->id,
                'periodo' => $bloqueio->periodoPorExtenso($fuso),
                'motivo' => $bloqueio->motivo,
                'profissional' => $bloqueio->profissional?->nome,
                'em_andamento' => $bloqueio->inicio->isPast(),
            ]);

        return Inertia::render('bloqueios/index', [
            'bloqueios' => $bloqueios,
            'podeGerenciar' => $request->user()->can('create', Bloqueio::class),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Bloqueio::class);

        return Inertia::render('bloqueios/formulario', [
            'profissionais' => Profissional::query()
                ->orderByDesc('ativo')
                ->orderBy('nome')
                ->get(['id', 'nome', 'ativo']),
            'hoje' => now($request->user()->negocio->fuso_horario)->toDateString(),
        ]);
    }

    public function store(SalvarBloqueioRequest $request): RedirectResponse
    {
        Bloqueio::create($request->dadosDoBloqueio());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bloqueio cadastrado.']);

        return to_route('bloqueios.index');
    }

    /**
     * Bloqueio pode ser removido de verdade: nenhum agendamento aponta para ele.
     */
    public function destroy(Bloqueio $bloqueio): RedirectResponse
    {
        Gate::authorize('delete', $bloqueio);

        $bloqueio->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bloqueio removido.']);

        return to_route('bloqueios.index');
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Requests\SalvarHorariosRequest;
use App\Models\HorarioAtendimento;
use App\Models\Profissional;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Semana de atendimento de um profissional. A tela edita a semana inteira de uma vez.
 */
class HorarioAtendimentoController extends Controller
{
    public function edit(Profissional $profissional): Response
    {
        Gate::authorize('update', $profissional);

        $intervalos = $profissional->horarios()
            ->orderBy('dia_semana')
            ->orderBy('inicio')
            ->get()
            ->map(fn (HorarioAtendimento $horario) => [
                'dia_semana' => $horario->dia_semana,
                'inicio' => $horario->inicioCurto(),
                'fim' => $horario->fimCurto(),
            ]);

        return Inertia::render('profissionais/horarios', [
            'profissional' => $profissional->only(['id', 'nome', 'ativo']),
            'intervalos' => $intervalos,
            'diasDaSemana' => HorarioAtendimento::DIAS_DA_SEMANA,
        ]);
    }

    public function update(SalvarHorariosRequest $request, Profissional $profissional): RedirectResponse
    {
        DB::transaction(function () use ($request, $profissional) {
            $profissional->horarios()->delete();
            $profissional->horarios()->createMany($request->intervalosOrdenados());
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "Horários de “{$profissional->nome}” salvos."]);

        return to_route('profissionais.index');
    }
}

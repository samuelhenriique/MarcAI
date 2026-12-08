<?php

namespace App\Http\Controllers;

use App\Http\Requests\SalvarProfissionalRequest;
use App\Models\Profissional;
use App\Models\Servico;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Profissionais do negócio do usuário logado, e os serviços que cada um faz.
 *
 * O escopo do negócio (PertenceAoNegocio) faz com que profissionais de outros negócios
 * nunca apareçam: nem na lista, nem pelo id na URL (dá 404).
 */
class ProfissionalController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Profissional::class);

        $profissionais = Profissional::query()
            ->with([
                'usuario:id,nome,email',
                'servicos' => fn ($query) => $query->orderBy('nome')->select('servicos.id', 'servicos.nome', 'servicos.ativo'),
            ])
            ->withExists('horarios')
            ->orderByDesc('ativo')
            ->orderBy('nome')
            ->get()
            ->map(fn (Profissional $profissional) => [
                ...$profissional->only(['id', 'nome', 'ativo']),
                'foto_url' => $profissional->urlDaFoto(),
                'usuario' => $profissional->usuario?->only(['nome', 'email']),
                'servicos' => $profissional->servicos->map->only(['id', 'nome', 'ativo'])->values(),
                'tem_horarios' => (bool) $profissional->getAttribute('horarios_exists'),
            ]);

        return Inertia::render('profissionais/index', [
            'profissionais' => $profissionais,
            'podeGerenciar' => $request->user()->can('create', Profissional::class),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Profissional::class);

        return Inertia::render('profissionais/formulario', [
            'profissional' => null,
            ...$this->opcoesDoFormulario(null),
        ]);
    }

    public function store(SalvarProfissionalRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $profissional = Profissional::create($request->dadosDoProfissional());
            $profissional->servicos()->sync($request->idsDosServicos());
            $this->salvarFoto($request, $profissional);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Profissional cadastrado.']);

        return to_route('profissionais.index');
    }

    public function edit(Profissional $profissional): Response
    {
        Gate::authorize('update', $profissional);

        return Inertia::render('profissionais/formulario', [
            'profissional' => [
                ...$profissional->only(['id', 'nome', 'usuario_id', 'ativo']),
                'foto_url' => $profissional->urlDaFoto(),
                'servicos' => $profissional->servicos()->pluck('servicos.id'),
            ],
            ...$this->opcoesDoFormulario($profissional),
        ]);
    }

    public function update(SalvarProfissionalRequest $request, Profissional $profissional): RedirectResponse
    {
        DB::transaction(function () use ($request, $profissional) {
            $profissional->update($request->dadosDoProfissional());
            $profissional->servicos()->sync($request->idsDosServicos());
            $this->salvarFoto($request, $profissional);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Profissional atualizado.']);

        return to_route('profissionais.index');
    }

    /**
     * Profissional nunca é excluído: ao desativar, some da página pública, mas os agendamentos antigos continuam com ele.
     */
    public function desativar(Profissional $profissional): RedirectResponse
    {
        Gate::authorize('update', $profissional);

        $profissional->update(['ativo' => false]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "“{$profissional->nome}” foi desativado."]);

        return to_route('profissionais.index');
    }

    public function reativar(Profissional $profissional): RedirectResponse
    {
        Gate::authorize('update', $profissional);

        $profissional->update(['ativo' => true]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "“{$profissional->nome}” foi reativado."]);

        return to_route('profissionais.index');
    }

    /**
     * Serviços do negócio e usuários que podem ser ligados ao profissional
     * (os que ainda não são outro profissional).
     *
     * @return array<string, mixed>
     */
    private function opcoesDoFormulario(?Profissional $profissional): array
    {
        $servicos = Servico::query()
            ->orderByDesc('ativo')
            ->orderBy('nome')
            ->get(['id', 'nome', 'ativo']);

        $usuarios = Usuario::query()
            ->where('negocio_id', auth()->user()->negocio_id)
            ->whereDoesntHave('profissional', fn ($query) => $query->when(
                $profissional,
                fn ($query) => $query->whereKeyNot($profissional->id),
            ))
            ->orderBy('nome')
            ->get(['id', 'nome', 'email']);

        return [
            'servicos' => $servicos,
            'usuarios' => $usuarios,
        ];
    }

    /**
     * Troca ou remove a foto. A antiga é apagada só depois que a nova foi salva.
     */
    private function salvarFoto(SalvarProfissionalRequest $request, Profissional $profissional): void
    {
        $fotoAntiga = $profissional->foto_caminho;

        if ($request->hasFile('foto')) {
            $profissional->update([
                'foto_caminho' => $request->file('foto')->store('profissionais', Profissional::DISCO_DAS_FOTOS),
            ]);
        } elseif ($request->boolean('remover_foto')) {
            $profissional->update(['foto_caminho' => null]);
        }

        if ($fotoAntiga && $fotoAntiga !== $profissional->foto_caminho) {
            DB::afterCommit(fn () => Storage::disk(Profissional::DISCO_DAS_FOTOS)->delete($fotoAntiga));
        }
    }
}

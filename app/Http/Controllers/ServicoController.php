<?php

namespace App\Http\Controllers;

use App\Http\Requests\SalvarServicoRequest;
use App\Models\Servico;
use App\Services\MercadoPago\MercadoPago;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Serviços do negócio do usuário logado.
 *
 * O escopo do negócio (PertenceAoNegocio) faz com que serviços de outros negócios
 * nunca apareçam: nem na lista, nem pelo id na URL (dá 404).
 */
class ServicoController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Servico::class);

        $servicos = Servico::query()
            ->orderByDesc('ativo')
            ->orderBy('nome')
            ->get()
            ->map(fn (Servico $servico) => $servico->only([
                'id', 'categoria', 'destaque', 'componentes', 'nome', 'descricao', 'duracao_minutos', 'preco_centavos', 'sinal_centavos', 'ativo',
            ]));

        return Inertia::render('servicos/index', [
            'servicos' => $servicos,
            'podeGerenciar' => $request->user()->can('create', Servico::class),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Servico::class);

        return Inertia::render('servicos/formulario', [
            'servico' => null,
            'opcoes' => Servico::query()->orderBy('nome')->get(['id', 'nome', 'categoria', 'componentes', 'ativo']),
            'mercadoPagoConfigurado' => app(MercadoPago::class)->configurado(),
        ]);
    }

    public function store(SalvarServicoRequest $request): RedirectResponse
    {
        Servico::create($request->dadosDoServico());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Serviço cadastrado.']);

        return to_route('servicos.index');
    }

    public function edit(Servico $servico): Response
    {
        Gate::authorize('update', $servico);

        return Inertia::render('servicos/formulario', [
            'opcoes' => Servico::query()->orderBy('nome')->get(['id', 'nome', 'categoria', 'componentes', 'ativo']),
            'mercadoPagoConfigurado' => app(MercadoPago::class)->configurado(),
            'servico' => [
                ...$servico->only(['id', 'categoria', 'destaque', 'componentes', 'nome', 'descricao', 'duracao_minutos', 'ativo']),
                'preco' => $servico->precoParaFormulario(),
                'sinal' => $servico->sinalParaFormulario(),
            ],
        ]);
    }

    public function update(SalvarServicoRequest $request, Servico $servico): RedirectResponse
    {
        $servico->update($request->dadosDoServico());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Serviço atualizado.']);

        return to_route('servicos.index');
    }

    /**
     * Serviço nunca é excluído: ao desativar, some da página pública, mas os agendamentos antigos continuam com ele.
     */
    public function desativar(Servico $servico): RedirectResponse
    {
        Gate::authorize('update', $servico);

        $servico->update(['ativo' => false]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "“{$servico->nome}” foi desativado."]);

        return to_route('servicos.index');
    }

    public function reativar(Servico $servico): RedirectResponse
    {
        Gate::authorize('update', $servico);

        $servico->update(['ativo' => true]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "“{$servico->nome}” foi reativado."]);

        return to_route('servicos.index');
    }
}

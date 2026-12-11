<?php

namespace App\Http\Controllers;

use App\Exceptions\HorarioIndisponivel;
use App\Http\Requests\AgendarRequest;
use App\Models\Agendamento;
use App\Models\Negocio;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Servico;
use App\Services\AgendarHorario;
use App\Services\HorarioLivre;
use App\Services\HorariosLivres;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Página pública do negócio (/b/{slug}), onde o cliente agenda sem criar conta.
 *
 * Atenção: o visitante pode estar logado no painel de outro negócio. Por isso todas as
 * consultas tiram o filtro automático (EscopoDoNegocio) e filtram pelo negócio do endereço.
 */
class PaginaDeAgendamentoController extends Controller
{
    /** Chave da sessão com o agendamento recém-criado, para a tela de confirmação. */
    private const SESSAO_AGENDAMENTO = 'agendamento_recem_criado';

    /**
     * Fluxo em uma página só. A escolha fica na URL (?servico=&profissional=&data=),
     * e a página recarrega só os horários quando ela muda.
     */
    public function show(Request $request, Negocio $negocio, HorariosLivres $horariosLivres): Response
    {
        $servicos = $this->servicosAgendaveis($negocio);
        $servico = $servicos->firstWhere('id', $request->integer('servico'));
        $profissionais = $servico ? $this->profissionaisQueFazem($servico) : collect();

        // "qualquer" ou vazio = qualquer profissional
        $profissional = $profissionais->firstWhere('id', $request->integer('profissional'));

        $hoje = CarbonImmutable::now($negocio->fuso_horario)->startOfDay();
        $ultimoDia = $hoje->addDays($negocio->limite_dias_futuro);
        $data = $this->dataValida($request->string('data')->toString(), $hoje, $ultimoDia);

        return Inertia::render('publico/agendar', [
            'negocio' => $negocio->only(['nome', 'slug', 'telefone']),
            'servicos' => $servicos->map(fn (Servico $servico) => [
                'id' => $servico->id,
                'nome' => $servico->nome,
                'descricao' => $servico->descricao,
                'duracao_minutos' => $servico->duracao_minutos,
                'preco_centavos' => $servico->preco_centavos,
            ])->values(),
            'profissionais' => $profissionais->map(fn (Profissional $profissional) => [
                'id' => $profissional->id,
                'nome' => $profissional->nome,
                'foto' => $profissional->urlDaFoto(),
            ])->values(),
            'selecao' => [
                'servico' => $servico?->id,
                'profissional' => $profissional?->id,
                'data' => $data?->toDateString(),
            ],
            'hoje' => $hoje->toDateString(),
            'ultimoDia' => $ultimoDia->toDateString(),
            'horarios' => $servico && $data
                ? $this->horariosParaTela($horariosLivres, $servico, $profissional, $data)
                : [],
        ]);
    }

    public function agendar(AgendarRequest $request, Negocio $negocio, AgendarHorario $agendarHorario): RedirectResponse
    {
        try {
            $agendamento = $agendarHorario->executar(
                $request->servico(),
                $request->profissional(),
                $request->inicio(),
                $request->dadosDoCliente(),
            );
        } catch (HorarioIndisponivel $erro) {
            throw ValidationException::withMessages(['inicio' => $erro->getMessage()]);
        }

        return to_route('publico.confirmacao', $negocio)
            ->with(self::SESSAO_AGENDAMENTO, $agendamento->id);
    }

    /**
     * Resumo do agendamento que acabou de ser feito. Só aparece logo depois de agendar
     * (o id vem da sessão, nunca da URL), para ninguém ver o agendamento de outra pessoa.
     */
    public function confirmacao(Request $request, Negocio $negocio): Response|RedirectResponse
    {
        $agendamentoId = $request->session()->get(self::SESSAO_AGENDAMENTO);

        if (! is_int($agendamentoId)) {
            return to_route('publico.show', $negocio);
        }

        $agendamento = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)
            ->where('negocio_id', $negocio->id)
            ->with([
                'servico' => fn ($query) => $query->withoutGlobalScope(EscopoDoNegocio::class),
                'profissional' => fn ($query) => $query->withoutGlobalScope(EscopoDoNegocio::class),
                'cliente' => fn ($query) => $query->withoutGlobalScope(EscopoDoNegocio::class),
            ])
            ->whereKey($agendamentoId)
            ->first();

        if (! $agendamento) {
            return to_route('publico.show', $negocio);
        }

        $inicio = $agendamento->inicio->setTimezone($negocio->fuso_horario);

        return Inertia::render('publico/confirmacao', [
            'negocio' => $negocio->only(['nome', 'slug', 'telefone']),
            'agendamento' => [
                'servico' => $agendamento->servico->nome,
                'profissional' => $agendamento->profissional->nome,
                'data' => $inicio->toDateString(),
                'hora' => $inicio->format('H:i'),
                'duracao_minutos' => $agendamento->servico->duracao_minutos,
                'preco_centavos' => $agendamento->servico->preco_centavos,
                'cliente' => $agendamento->cliente->nome,
            ],
        ]);
    }

    /**
     * Serviços ativos que têm pelo menos um profissional ativo para fazer.
     *
     * @return Collection<int, Servico>
     */
    private function servicosAgendaveis(Negocio $negocio)
    {
        return Servico::withoutGlobalScope(EscopoDoNegocio::class)
            ->where('negocio_id', $negocio->id)
            ->ativos()
            ->whereIn('id', DB::table('profissional_servico')
                ->join('profissionais', 'profissionais.id', '=', 'profissional_servico.profissional_id')
                ->where('profissionais.ativo', true)
                ->select('profissional_servico.servico_id'))
            ->orderBy('nome')
            ->get()
            ->toBase();
    }

    /**
     * @return Collection<int, Profissional>
     */
    private function profissionaisQueFazem(Servico $servico)
    {
        return Profissional::withoutGlobalScope(EscopoDoNegocio::class)
            ->where('negocio_id', $servico->negocio_id)
            ->ativos()
            ->whereIn('id', DB::table('profissional_servico')->where('servico_id', $servico->id)->select('profissional_id'))
            ->orderBy('nome')
            ->get()
            ->toBase();
    }

    /**
     * A data da URL, se for válida e estiver entre hoje e o último dia permitido.
     */
    private function dataValida(string $data, CarbonImmutable $hoje, CarbonImmutable $ultimoDia): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
            return null;
        }

        $dia = CarbonImmutable::createFromFormat('!Y-m-d', $data, $hoje->getTimezone());

        if (! $dia instanceof CarbonImmutable || $dia->format('Y-m-d') !== $data || $dia->lt($hoje) || $dia->gt($ultimoDia)) {
            return null;
        }

        return $dia;
    }

    /**
     * @return list<array{hora: string, valor: string}>
     */
    private function horariosParaTela(HorariosLivres $horariosLivres, Servico $servico, ?Profissional $profissional, CarbonImmutable $data): array
    {
        $inicios = $profissional
            ? $horariosLivres->doProfissional($profissional, $servico, $data->toDateString())
            : array_map(fn (HorarioLivre $horario) => $horario->inicio, $horariosLivres->deQualquerProfissional($servico, $data->toDateString()));

        return array_map(fn (CarbonImmutable $inicio) => [
            'hora' => $inicio->format('H:i'),
            'valor' => $inicio->format('Y-m-d H:i'),
        ], $inicios);
    }
}

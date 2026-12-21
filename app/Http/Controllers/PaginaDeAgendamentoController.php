<?php

namespace App\Http\Controllers;

use App\Enums\StatusAgendamento;
use App\Exceptions\HorarioIndisponivel;
use App\Http\Controllers\Concerns\MontaOpcoesDeAgendamento;
use App\Http\Requests\AgendarRequest;
use App\Models\Agendamento;
use App\Models\HorarioAtendimento;
use App\Models\Negocio;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Servico;
use App\Services\AgendarHorario;
use App\Services\AparenciaPaginaPublica;
use App\Services\Assistente\AssistenteDeAgendamento;
use App\Services\Assistente\Contexto;
use App\Services\HorariosLivres;
use App\Services\SelecaoServicos;
use App\Services\Telegram\EnviarLinkDeAtivacao;
use App\Services\Telegram\Telegram;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
    use MontaOpcoesDeAgendamento;

    /** Chave da sessão com o agendamento recém-criado, para a tela de confirmação. */
    public const SESSAO_AGENDAMENTO = 'agendamento_recem_criado';

    /**
     * Fluxo em uma página só. A escolha fica na URL (?servico=&profissional=&data=),
     * e a página recarrega só os horários quando ela muda.
     */
    public function show(Request $request, Negocio $negocio, HorariosLivres $horariosLivres, AssistenteDeAgendamento $assistente, AparenciaPaginaPublica $aparencia): Response
    {
        $servicos = $this->servicosAgendaveis($negocio);
        $servico = $request->has('servico')
            ? $servicos->firstWhere('id', $request->integer('servico'))
            : $servicos->first();
        $ids = $request->array('servicos');
        if ($ids !== []) {
            $request->validate(['servicos' => 'array|list|max:'.SelecaoServicos::MAXIMO, 'servicos.*' => 'integer|distinct']);
            $catalogo = $servicos->keyBy('id');
            $itens = [];
            foreach ($ids as $id) {
                $item = $catalogo->get((int) $id);
                if (! $item) {
                    throw ValidationException::withMessages(['servico_id' => 'Serviço indisponível. Atualize o catálogo.']);
                }
                $itens[] = $item;
            }
            $servico = SelecaoServicos::montar($itens);
        }
        $profissionais = $servico ? $this->profissionaisQueFazem($servico) : collect();

        // "qualquer" ou vazio = qualquer profissional
        $profissional = $profissionais->firstWhere('id', $request->integer('profissional'));

        $hoje = CarbonImmutable::now($negocio->fuso_horario)->startOfDay();
        $ultimoDia = $hoje->addDays($negocio->limite_dias_futuro);
        $data = $request->has('data')
            ? $this->dataValida($request->string('data')->toString(), $hoje, $ultimoDia)
            : $hoje;

        $contextoDoChat = new Contexto($negocio);
        $pagina = $aparencia->paraTela($negocio);

        return Inertia::render('publico/agendar', [
            // Chat com IA: só aparece com a chave da API configurada
            'assistente' => $assistente->disponivel() ? $assistente->conversaAtual($contextoDoChat) : null,
            'negocio' => [
                ...$negocio->only(['nome', 'slug', 'telefone']),
                ...$negocio->informacoesPublicas(),
                'cor' => $pagina['cor'],
                'capa' => $pagina['imagens']['capa'] ?? null,
                'logo' => $pagina['imagens']['logo'] ?? null,
                'recortes' => array_intersect_key($pagina['recortes'], array_flip(['capa', 'capa_mobile', 'logo'])),
            ],
            'servicos' => $servicos->map(fn (Servico $servico) => [
                'id' => $servico->id,
                'categoria' => $servico->categoria ?? 'Serviços',
                'destaque' => $servico->destaque,
                'componentes' => $servico->componentes ?? [],
                'imagem' => $pagina['imagens']["servico_{$servico->id}"] ?? null,
                'recorte' => $pagina['recortes']["servico_{$servico->id}"] ?? null,
                'nome' => $servico->nome,
                'descricao' => $servico->descricao,
                'duracao_minutos' => $servico->duracao_minutos,
                'preco_centavos' => $servico->preco_centavos,
                // 0 quando não cobra (ou o Mercado Pago não está configurado)
                'sinal_centavos' => $servico->cobraSinal() ? $servico->sinal_centavos : 0,
            ])->values(),
            'profissionais' => $profissionais->map(fn (Profissional $profissional) => [
                'id' => $profissional->id,
                'nome' => $profissional->nome,
                'foto' => $profissional->urlDaFoto(),
            ])->values(),
            'selecionados' => array_map('intval', $ids),
            'selecao' => [
                'servico' => $servico?->id,
                'profissional' => $profissional?->id,
                'data' => $data?->toDateString(),
            ],
            'hoje' => $hoje->toDateString(),
            'ultimoDia' => $ultimoDia->toDateString(),
            // Dias da semana (0 = domingo) em que alguém atende a seleção, para o calendário
            'diasDeAtendimento' => HorarioAtendimento::withoutGlobalScope(EscopoDoNegocio::class)
                ->whereIn('profissional_id', $profissional ? [$profissional->id] : $profissionais->pluck('id')->all())
                ->distinct()
                ->orderBy('dia_semana')
                ->pluck('dia_semana')
                ->all(),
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

        // Com sinal, o cliente vai para o link do agendamento, onde paga (e pode voltar depois)
        if ($agendamento->status === StatusAgendamento::Pendente) {
            return to_route('gerenciar.show', $agendamento->token)->with('aviso', 'reservado');
        }

        return to_route('publico.confirmacao', $negocio)
            ->with(self::SESSAO_AGENDAMENTO, $agendamento->id);
    }

    /**
     * Resumo do agendamento que acabou de ser feito. Só aparece logo depois de agendar
     * (o id vem da sessão, nunca da URL), para ninguém ver o agendamento de outra pessoa.
     */
    public function confirmacao(Request $request, Negocio $negocio, Telegram $telegram): Response|RedirectResponse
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
                'servico' => $agendamento->servicosReservados()->nome,
                'profissional' => $agendamento->profissional->nome,
                'data' => $inicio->toDateString(),
                'hora' => $inicio->format('H:i'),
                'duracao_minutos' => $agendamento->servicosReservados()->duracao_minutos,
                'preco_centavos' => $agendamento->servicosReservados()->preco_centavos,
                'cliente' => $agendamento->nomeDoCliente(),
            ],
            // O mesmo link do e-mail. Só aparece aqui, logo depois de agendar.
            'linkDeGerenciamento' => route('gerenciar.show', $agendamento->token),
            // O link do Telegram vai só por e-mail: quem agendou pode ter usado o e-mail de outra pessoa
            'telegram' => $telegram->configurado() ? ['enviar' => route('publico.telegram', $negocio)] : null,
        ]);
    }

    /**
     * Manda o link do Telegram para o e-mail do agendamento que acabou de ser feito (o da sessão).
     */
    public function enviarTelegram(Request $request, Negocio $negocio, EnviarLinkDeAtivacao $enviar): RedirectResponse
    {
        $agendamentoId = $request->session()->get(self::SESSAO_AGENDAMENTO);

        $agendamento = is_int($agendamentoId) ? Agendamento::withoutGlobalScope(EscopoDoNegocio::class)
            ->where('negocio_id', $negocio->id)
            ->whereKey($agendamentoId)
            ->first() : null;

        abort_unless($agendamento !== null, 404);

        $enviar->executar($agendamento->carregarDetalhes()->cliente);

        return back();
    }
}

<?php

namespace App\Http\Controllers;

use App\Enums\StatusAgendamento;
use App\Exceptions\AgendamentoNaoPodeSerAlterado;
use App\Models\Agendamento;
use App\Models\Pagamento;
use App\Models\Profissional;
use App\Models\Servico;
use App\Models\Usuario;
use App\Services\AgendarHorario;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Agenda do painel: os agendamentos de um dia ou de uma semana (segunda a domingo).
 *
 * O dono vê a de todos os profissionais e pode filtrar por um. O profissional do painel
 * vê só a própria agenda.
 */
class AgendaController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $negocio = $usuario->negocio;
        $fuso = $negocio->fuso_horario;

        $visao = $request->string('visao')->toString() === 'semana' ? 'semana' : 'dia';
        $dia = $this->diaDaUrl($request->string('data')->toString(), $fuso);
        $agora = CarbonImmutable::now($fuso);
        $segunda = $dia->startOfWeek(CarbonImmutable::MONDAY);
        $inicio = $visao === 'semana' ? $segunda : $dia;
        $fim = $visao === 'semana' ? $inicio->addWeek() : $inicio->addDay();

        // Dono: todos, ou o profissional do filtro. Profissional: só ele (sem cadastro, nada).
        $profissionalId = $usuario->ehDono()
            ? ($request->integer('profissional') ?: null)
            : ($usuario->profissional->id ?? 0);

        $agendamentos = Agendamento::query()
            ->with(['cliente:id,nome,email,telefone', 'servico:id,nome', 'profissional:id,nome', 'pagamento'])
            ->when($profissionalId !== null, fn (Builder $query) => $query->where('profissional_id', $profissionalId))
            ->where('inicio', '>=', $inicio->utc())
            ->where('inicio', '<', $fim->utc())
            ->orderBy('inicio')
            ->get()
            ->map(function (Agendamento $agendamento) use ($fuso, $usuario, $agora) {
                $inicio = $agendamento->inicio->setTimezone($fuso);

                return [
                    'id' => $agendamento->id,
                    'dia' => $inicio->toDateString(),
                    'hora' => $inicio->format('H:i'),
                    'fim' => $agendamento->fim->setTimezone($fuso)->format('H:i'),
                    'emCurso' => $agendamento->status === StatusAgendamento::Confirmado
                        && $inicio->lte($agora) && $agendamento->fim->gt($agora),
                    'status' => $agendamento->status->value,
                    'status_rotulo' => $agendamento->status->rotulo(),
                    'servico' => $agendamento->servicosReservados()->nome,
                    'profissional' => $agendamento->profissional->nome,
                    'cliente' => ['nome' => $agendamento->nomeDoCliente(), 'email' => $agendamento->cliente->email, 'telefone' => $agendamento->telefoneDoCliente()],
                    'presenca_confirmada' => $agendamento->presenca_confirmada_em !== null,
                    // "Aguardando sinal", "Sinal pago" ou "Sinal devolvido"; null sem sinal
                    'sinal' => $agendamento->pagamento ? [
                        'status' => $agendamento->pagamento->status->value,
                        'rotulo' => $agendamento->pagamento->status->rotulo(),
                        'link' => $usuario->ehDono() && $agendamento->status === StatusAgendamento::Pendente && $agendamento->pagamento->podeSerPago()
                            ? route('gerenciar.show', $agendamento->token) : null,
                        'prazo' => $agendamento->pagamento->expira_em->setTimezone($fuso)->format('d/m H:i'),
                    ] : null,
                    'pode_cancelar' => $usuario->ehDono() && $this->podeCancelar($agendamento),
                ];
            });

        return Inertia::render('agenda/index', [
            'visao' => $visao,
            'data' => $dia->toDateString(),
            'dias' => collect(range(0, 6))
                ->map(fn (int $i) => $segunda->addDays($i)->toDateString()),
            'hoje' => $agora->toDateString(),
            'horaAtual' => $agora->format('H:i'),
            'anterior' => $dia->subWeek()->toDateString(),
            'proximo' => $dia->addWeek()->toDateString(),
            'agendamentos' => $agendamentos,
            'reservaCriada' => $request->session()->get('reservaCriada'),
            'manual' => fn () => $usuario->ehDono() ? [
                'limite' => $agora->addDays($negocio->limite_dias_futuro)->toDateString(),
                'prazo' => Pagamento::MINUTOS_PARA_PAGAR,
                'servicos' => Servico::query()->ativos()->orderBy('nome')
                    ->with(['profissionais' => fn ($q) => $q->where('ativo', true)->orderBy('nome')->select('profissionais.id', 'nome')])
                    ->get()->map(fn (Servico $s) => [
                        'id' => $s->id, 'nome' => $s->nome, 'preco' => $s->preco_centavos, 'duracao' => $s->duracao_minutos,
                        'sinal' => $s->cobraSinal() ? $s->sinal_centavos : 0,
                        'profissionais' => $s->profissionais->map->only(['id', 'nome']),
                    ]),
            ] : null,
            'podeFiltrar' => $usuario->ehDono(),
            'profissionais' => $usuario->ehDono()
                ? Profissional::query()->orderByDesc('ativo')->orderBy('nome')->get(['id', 'nome'])
                : [],
            'profissionalSelecionado' => $usuario->ehDono() ? $profissionalId : null,
            'urlPublica' => route('publico.show', $negocio),
        ]);
    }

    /**
     * O dono cancela pelo painel, a qualquer momento antes do horário. O cliente recebe um e-mail.
     */
    public function cancelar(Request $request, Agendamento $agendamento, AgendarHorario $agendarHorario): RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        abort_unless($usuario->ehDono(), 403);

        if (! $this->podeCancelar($agendamento)) {
            throw ValidationException::withMessages(['agendamento' => 'Este agendamento não pode mais ser cancelado.']);
        }

        try {
            $agendarHorario->cancelar($agendamento, peloNegocio: true);
        } catch (AgendamentoNaoPodeSerAlterado $erro) {
            throw ValidationException::withMessages(['agendamento' => $erro->getMessage()]);
        }

        return back();
    }

    private function podeCancelar(Agendamento $agendamento): bool
    {
        return $agendamento->status->podeSerAlterado() && $agendamento->inicio->isFuture();
    }

    private function diaDaUrl(string $data, string $fuso): CarbonImmutable
    {
        $dia = preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)
            ? CarbonImmutable::createFromFormat('!Y-m-d', $data, $fuso)
            : null;

        return $dia instanceof CarbonImmutable && $dia->format('Y-m-d') === $data
            ? $dia
            : CarbonImmutable::now($fuso)->startOfDay();
    }
}

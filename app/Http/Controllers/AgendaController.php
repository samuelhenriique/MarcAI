<?php

namespace App\Http\Controllers;

use App\Exceptions\AgendamentoNaoPodeSerAlterado;
use App\Models\Agendamento;
use App\Models\Profissional;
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
        $inicio = $visao === 'semana' ? $dia->startOfWeek(CarbonImmutable::MONDAY) : $dia;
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
            ->map(function (Agendamento $agendamento) use ($fuso, $usuario) {
                $inicio = $agendamento->inicio->setTimezone($fuso);

                return [
                    'id' => $agendamento->id,
                    'dia' => $inicio->toDateString(),
                    'hora' => $inicio->format('H:i'),
                    'fim' => $agendamento->fim->setTimezone($fuso)->format('H:i'),
                    'status' => $agendamento->status->value,
                    'status_rotulo' => $agendamento->status->rotulo(),
                    'servico' => $agendamento->servico->nome,
                    'profissional' => $agendamento->profissional->nome,
                    'cliente' => $agendamento->cliente->only(['nome', 'email', 'telefone']),
                    'presenca_confirmada' => $agendamento->presenca_confirmada_em !== null,
                    // "Aguardando sinal", "Sinal pago" ou "Sinal devolvido"; null sem sinal
                    'sinal' => $agendamento->pagamento ? [
                        'status' => $agendamento->pagamento->status->value,
                        'rotulo' => $agendamento->pagamento->status->rotulo(),
                    ] : null,
                    'pode_cancelar' => $usuario->ehDono() && $this->podeCancelar($agendamento),
                ];
            });

        return Inertia::render('agenda/index', [
            'visao' => $visao,
            'data' => $dia->toDateString(),
            'dias' => collect(range(0, $visao === 'semana' ? 6 : 0))
                ->map(fn (int $i) => $inicio->addDays($i)->toDateString()),
            'hoje' => CarbonImmutable::now($fuso)->toDateString(),
            'anterior' => ($visao === 'semana' ? $dia->subWeek() : $dia->subDay())->toDateString(),
            'proximo' => ($visao === 'semana' ? $dia->addWeek() : $dia->addDay())->toDateString(),
            'agendamentos' => $agendamentos,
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

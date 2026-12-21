<?php

namespace App\Http\Controllers;

use App\Enums\StatusAgendamento;
use App\Models\Agendamento;
use App\Models\HorarioAtendimento;
use App\Models\Profissional;
use App\Models\Servico;
use App\Models\Usuario;
use App\Services\DesempenhoDoNegocio;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Página inicial do painel: o dia de hoje, o que vem pela frente e, para quem está
 * começando, o que falta configurar. O profissional vê só os próprios horários.
 */
class DashboardController extends Controller
{
    /** Quantos próximos atendimentos (depois de hoje) aparecem. */
    private const PROXIMOS = 5;

    public function __invoke(Request $request, DesempenhoDoNegocio $desempenho): Response
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $negocio = $usuario->negocio;
        $fuso = $negocio->fuso_horario;

        $agora = CarbonImmutable::now($fuso);
        $hoje = $agora->startOfDay();
        $amanha = $hoje->addDay();
        $fimDaSemana = $hoje->startOfWeek(CarbonImmutable::MONDAY)->addWeek();

        $profissionalId = $usuario->ehDono() ? null : ($usuario->profissional->id ?? 0);

        // Só o que ocupa horário: cancelados não aparecem
        $ativos = fn () => Agendamento::query()
            ->when($profissionalId !== null, fn (Builder $query) => $query->where('profissional_id', $profissionalId))
            ->where('status', '!=', StatusAgendamento::Cancelado);

        $paraTela = fn (Agendamento $agendamento) => [
            'id' => $agendamento->id,
            'dia' => $agendamento->inicio->setTimezone($fuso)->toDateString(),
            'hora' => $agendamento->inicio->setTimezone($fuso)->format('H:i'),
            'fim' => $agendamento->fim->setTimezone($fuso)->format('H:i'),
            'cliente' => $agendamento->nomeDoCliente(),
            'servico' => $agendamento->servicosReservados()->nome,
            'profissional' => $agendamento->profissional->nome,
            'profissional_id' => $agendamento->profissional_id,
            'emCurso' => $agendamento->inicio->lte($agora) && $agendamento->fim->gt($agora) && $agendamento->status === StatusAgendamento::Confirmado,
            'status' => $agendamento->status->value,
            'status_rotulo' => $agendamento->pagamento && $agendamento->status === StatusAgendamento::Pendente
                ? $agendamento->pagamento->status->rotulo()
                : $agendamento->status->rotulo(),
            'passou' => $agendamento->fim->lte($agora),
        ];

        $comDetalhes = ['cliente:id,nome', 'servico:id,nome', 'profissional:id,nome', 'pagamento'];

        return Inertia::render('dashboard', [
            'agora' => $agora->format('Y-m-d H:i'),
            'ehDono' => $usuario->ehDono(),
            'desempenho' => fn () => $usuario->ehDono() ? $desempenho->dias($negocio, $hoje) : null,
            'hoje' => $ativos()->with($comDetalhes)
                ->where('inicio', '>=', $hoje->utc())
                ->where('inicio', '<', $amanha->utc())
                ->orderBy('inicio')
                ->get()
                ->map($paraTela),
            'proximos' => $ativos()->with($comDetalhes)
                ->where('inicio', '>=', $amanha->utc())
                ->orderBy('inicio')
                ->limit(self::PROXIMOS)
                ->get()
                ->map($paraTela),
            'resumo' => [
                'restoDaSemana' => $ativos()
                    ->where('inicio', '>=', $amanha->utc())
                    ->where('inicio', '<', $fimDaSemana->utc())
                    ->count(),
                'aguardandoSinal' => $ativos()
                    ->where('status', StatusAgendamento::Pendente)
                    ->whereHas('pagamento')
                    ->where('inicio', '>=', $agora->utc())
                    ->count(),
            ],
            // Primeiros passos: só para o dono, enquanto falta algo para receber agendamentos
            'configuracao' => $usuario->ehDono() ? [
                'servicos' => Servico::query()->ativos()->exists(),
                'profissionais' => Profissional::query()->ativos()->whereHas('servicos')->exists(),
                'horarios' => HorarioAtendimento::query()->exists(),
            ] : null,
            'urlPublica' => route('publico.show', $negocio),
        ]);
    }
}

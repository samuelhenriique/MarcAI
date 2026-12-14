<?php

namespace App\Services;

use App\Models\Agendamento;
use App\Models\Bloqueio;
use App\Models\HorarioAtendimento;
use App\Models\Negocio;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Servico;
use App\Services\Google\OcupadosNoGoogle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Calcula os horários livres de um serviço numa data. É o coração da agenda.
 *
 * Um horário está livre quando (ver docs/regras-de-negocio.md, seção 8):
 * 1. está dentro do horário de atendimento do profissional;
 * 2. não cai em nenhum bloqueio (do profissional ou do negócio inteiro);
 * 3. não se sobrepõe a um agendamento que ocupa o horário;
 * 4. cabe a duração inteira do serviço;
 * 5. respeita a antecedência mínima e o limite de dias do negócio.
 *
 * As consultas ignoram o filtro automático do negócio logado, porque a página pública
 * pode ser aberta por qualquer pessoa. O negócio é sempre o do serviço.
 */
final class HorariosLivres
{
    public function __construct(private readonly OcupadosNoGoogle $ocupadosNoGoogle) {}

    /**
     * Horários de início livres com um profissional.
     *
     * @param  string  $data  dia no fuso do negócio, como "2026-12-14"
     * @param  int|null  $ignorarAgendamento  agendamento que não conta como ocupado (o que o cliente está remarcando)
     * @return list<CarbonImmutable> no fuso do negócio, em ordem
     */
    public function doProfissional(Profissional $profissional, Servico $servico, string $data, ?int $ignorarAgendamento = null): array
    {
        $negocio = $this->negocioDo($servico);
        $dia = $this->diaNoFusoDo($negocio, $data);

        if ($profissional->negocio_id !== $negocio->id || ! $this->podeAtender($profissional, $servico)) {
            return [];
        }

        return $this->calcular($negocio, $profissional, $servico, $dia, $ignorarAgendamento);
    }

    /**
     * Opção "qualquer profissional": junta os horários de todos os que fazem o serviço.
     *
     * @param  string  $data  dia no fuso do negócio, como "2026-12-14"
     * @param  int|null  $ignorarAgendamento  agendamento que não conta como ocupado (o que o cliente está remarcando)
     * @return list<HorarioLivre> em ordem, cada um com os profissionais livres nele
     */
    public function deQualquerProfissional(Servico $servico, string $data, ?int $ignorarAgendamento = null): array
    {
        $negocio = $this->negocioDo($servico);
        $dia = $this->diaNoFusoDo($negocio, $data);

        if (! $servico->ativo) {
            return [];
        }

        $profissionais = Profissional::withoutGlobalScope(EscopoDoNegocio::class)
            ->where('negocio_id', $negocio->id)
            ->ativos()
            ->whereIn('id', DB::table('profissional_servico')->where('servico_id', $servico->id)->select('profissional_id'))
            ->orderBy('id')
            ->get();

        /** @var array<int, array{inicio: CarbonImmutable, profissionais: list<int>}> $porHorario */
        $porHorario = [];

        foreach ($profissionais as $profissional) {
            foreach ($this->calcular($negocio, $profissional, $servico, $dia, $ignorarAgendamento) as $inicio) {
                $chave = $inicio->getTimestamp();
                $porHorario[$chave] ??= ['inicio' => $inicio, 'profissionais' => []];
                $porHorario[$chave]['profissionais'][] = $profissional->id;
            }
        }

        ksort($porHorario);

        return array_values(array_map(
            fn (array $horario) => new HorarioLivre($horario['inicio'], $horario['profissionais']),
            $porHorario,
        ));
    }

    /**
     * @return list<CarbonImmutable>
     */
    private function calcular(Negocio $negocio, Profissional $profissional, Servico $servico, CarbonImmutable $dia, ?int $ignorarAgendamento): array
    {
        $agora = CarbonImmutable::now($negocio->fuso_horario);
        $hoje = $agora->startOfDay();

        if ($dia->lt($hoje) || $dia->gt($hoje->addDays($negocio->limite_dias_futuro))) {
            return [];
        }

        $intervalos = HorarioAtendimento::withoutGlobalScope(EscopoDoNegocio::class)
            ->where('profissional_id', $profissional->id)
            ->where('dia_semana', $dia->dayOfWeek)
            ->orderBy('inicio')
            ->get();

        if ($intervalos->isEmpty()) {
            return [];
        }

        $ocupados = $this->periodosOcupados($negocio, $profissional, $dia, $dia->addDay(), $ignorarAgendamento);
        $maisCedo = $agora->addMinutes($negocio->antecedencia_minima_minutos);
        $duracao = $servico->duracao_minutos;
        $passo = $negocio->intervalo_horarios_minutos;
        $livres = [];

        foreach ($intervalos as $intervalo) {
            $abre = $dia->setTimeFromTimeString($intervalo->inicio);
            $fecha = $dia->setTimeFromTimeString($intervalo->fim);

            for ($inicio = $abre; $inicio->addMinutes($duracao)->lte($fecha); $inicio = $inicio->addMinutes($passo)) {
                if ($inicio->lt($maisCedo)) {
                    continue;
                }

                if (! $this->sobrepoe($inicio, $inicio->addMinutes($duracao), $ocupados)) {
                    $livres[] = $inicio;
                }
            }
        }

        return $livres;
    }

    /**
     * Bloqueios, agendamentos e ocupados do Google Calendar que tocam o dia, como pares [início, fim) em UTC.
     *
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function periodosOcupados(Negocio $negocio, Profissional $profissional, CarbonImmutable $inicioDoDia, CarbonImmutable $fimDoDia, ?int $ignorarAgendamento): array
    {
        // As datas do banco ficam em UTC; a consulta precisa receber UTC também.
        $de = $inicioDoDia->utc();
        $ate = $fimDoDia->utc();

        $bloqueios = Bloqueio::withoutGlobalScope(EscopoDoNegocio::class)
            ->where('negocio_id', $negocio->id)
            ->queValemPara($profissional)
            ->where('inicio', '<', $ate)
            ->where('fim', '>', $de)
            ->get(['inicio', 'fim']);

        $agendamentos = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)
            ->where('profissional_id', $profissional->id)
            ->queOcupamHorario()
            ->when($ignorarAgendamento, fn ($query) => $query->whereKeyNot($ignorarAgendamento))
            ->where('inicio', '<', $ate)
            ->where('fim', '>', $de)
            ->get(['inicio', 'fim']);

        $ocupados = [];

        foreach ([...$bloqueios, ...$agendamentos] as $periodo) {
            $ocupados[] = [$periodo->inicio->toImmutable(), $periodo->fim->toImmutable()];
        }

        // O que estiver ocupado no Google Calendar do profissional, se ele conectou
        foreach ($this->ocupadosNoGoogle->doProfissional($profissional, $inicioDoDia, $fimDoDia, $negocio->fuso_horario) as $periodo) {
            $ocupados[] = $periodo;
        }

        return $ocupados;
    }

    /**
     * Se [início, fim) se sobrepõe a algum período ocupado. Só encostar na borda não conta.
     *
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $ocupados
     */
    private function sobrepoe(CarbonImmutable $inicio, CarbonImmutable $fim, array $ocupados): bool
    {
        foreach ($ocupados as [$ocupadoDe, $ocupadoAte]) {
            if ($inicio->lt($ocupadoAte) && $fim->gt($ocupadoDe)) {
                return true;
            }
        }

        return false;
    }

    private function podeAtender(Profissional $profissional, Servico $servico): bool
    {
        return $profissional->ativo
            && $servico->ativo
            && DB::table('profissional_servico')
                ->where('profissional_id', $profissional->id)
                ->where('servico_id', $servico->id)
                ->exists();
    }

    private function negocioDo(Servico $servico): Negocio
    {
        return Negocio::query()->findOrFail($servico->negocio_id);
    }

    private function diaNoFusoDo(Negocio $negocio, string $data): CarbonImmutable
    {
        $dia = CarbonImmutable::createFromFormat('!Y-m-d', $data, $negocio->fuso_horario);

        if (! $dia instanceof CarbonImmutable || $dia->format('Y-m-d') !== $data) {
            throw new InvalidArgumentException("Data inválida: \"{$data}\". Use o formato AAAA-MM-DD.");
        }

        return $dia;
    }
}

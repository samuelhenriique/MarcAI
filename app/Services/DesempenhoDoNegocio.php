<?php

namespace App\Services;

use App\Enums\StatusAgendamento;
use App\Models\Agendamento;
use App\Models\Negocio;
use App\Models\Pagamento;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class DesempenhoDoNegocio
{
    /**
     * Agrega no fuso local, inclusive dias sem movimento. Os preços de catálogo
     * estimam o valor da agenda, enquanto o sinal tem valor e data próprios.
     *
     * @return list<array{dia: string, valor: int, sinais: int, devolucoes: int, reservas: int, servicos: array<string, int>}>
     */
    public function dias(Negocio $negocio, CarbonImmutable $hoje): array
    {
        $inicio = $hoje->subDays(29)->min($hoje->startOfMonth());
        $fim = $hoje->addDay()->utc();
        $dias = [];

        for ($dia = $inicio; $dia->lt($fim); $dia = $dia->addDay()) {
            $data = $dia->toDateString();
            $dias[$data] = ['dia' => $data, 'valor' => 0, 'sinais' => 0, 'devolucoes' => 0, 'reservas' => 0, 'servicos' => []];
        }

        $reservas = Agendamento::query()
            ->where('negocio_id', $negocio->id)
            ->whereIn('status', [StatusAgendamento::Confirmado, StatusAgendamento::Concluido])
            ->where('inicio', '>=', $inicio->utc())
            ->where('inicio', '<', $fim)
            ->select(['id', 'inicio', 'servico_id', 'itens'])
            ->with('servico:id,nome,preco_centavos')
            ->lazyById();

        foreach ($reservas as $reserva) {
            $data = $reserva->inicio->setTimezone($negocio->fuso_horario)->toDateString();
            if (! isset($dias[$data])) {
                continue;
            }
            $selecao = $reserva->servicosReservados();
            $dias[$data]['reservas']++;
            $dias[$data]['valor'] += $selecao->preco_centavos;
            foreach (array_unique(array_column($reserva->itens ?? [['nome' => $selecao->nome]], 'nome')) as $nome) {
                $dias[$data]['servicos'][$nome] = ($dias[$data]['servicos'][$nome] ?? 0) + 1;
            }
        }

        // Um reembolso pode ocorrer em um período diferente do pagamento.
        foreach (['pago_em' => 'sinais', 'reembolsado_em' => 'devolucoes'] as $campo => $indicador) {
            $pagamentos = Pagamento::query()
                ->whereHas('agendamento', fn (Builder $query) => $query->where('negocio_id', $negocio->id))
                ->where($campo, '>=', $inicio->utc())
                ->where($campo, '<', $fim)
                ->select(['id', $campo, 'valor_centavos'])
                ->lazyById();

            foreach ($pagamentos as $pagamento) {
                $instante = $campo === 'pago_em' ? $pagamento->pago_em : $pagamento->reembolsado_em;
                if ($instante !== null) {
                    $data = $instante->setTimezone($negocio->fuso_horario)->toDateString();
                    if (isset($dias[$data])) {
                        $dias[$data][$indicador] += $pagamento->valor_centavos;
                    }
                }
            }
        }

        return array_values($dias);
    }
}

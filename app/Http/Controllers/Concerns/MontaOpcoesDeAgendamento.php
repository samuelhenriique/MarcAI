<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Negocio;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Servico;
use App\Services\HorarioLivre;
use App\Services\HorariosLivres;
use App\Services\SelecaoServicos;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Consultas da área pública (agendar e remarcar pelo link). Todas tiram o filtro
 * automático do negócio logado e filtram pelo negócio do endereço ou do agendamento.
 */
trait MontaOpcoesDeAgendamento
{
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
    private function profissionaisQueFazem(Servico|SelecaoServicos $servico)
    {
        return Profissional::withoutGlobalScope(EscopoDoNegocio::class)
            ->where('negocio_id', $servico->negocio_id)
            ->ativos()
            ->whereIn('id', SelecaoServicos::profissionais($servico))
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
    private function horariosParaTela(HorariosLivres $horariosLivres, Servico|SelecaoServicos $servico, ?Profissional $profissional, CarbonImmutable $data, ?int $ignorarAgendamento = null): array
    {
        $inicios = $profissional
            ? $horariosLivres->doProfissional($profissional, $servico, $data->toDateString(), $ignorarAgendamento)
            : array_map(fn (HorarioLivre $horario) => $horario->inicio, $horariosLivres->deQualquerProfissional($servico, $data->toDateString(), $ignorarAgendamento));

        return array_map(fn (CarbonImmutable $inicio) => [
            'hora' => $inicio->format('H:i'),
            'valor' => $inicio->format('Y-m-d H:i'),
        ], $inicios);
    }
}

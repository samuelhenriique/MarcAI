<?php

namespace App\Services;

use App\Enums\StatusAgendamento;
use App\Exceptions\HorarioIndisponivel;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Negocio;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Servico;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Cria o agendamento que o cliente pediu pela página pública.
 *
 * Proteção contra dois clientes no mesmo horário (ver docs/regras-de-negocio.md, seção 9):
 * 1. trava as linhas dos profissionais envolvidos (SELECT ... FOR UPDATE) dentro de uma transação;
 * 2. com a trava, calcula os horários livres de novo e confere se o escolhido continua livre;
 * 3. se mesmo assim dois pedidos passarem, a restrição de exclusão do PostgreSQL recusa o segundo.
 */
final class AgendarHorario
{
    /** Código do PostgreSQL para violação de restrição de exclusão. */
    private const VIOLACAO_DE_EXCLUSAO = '23P01';

    public function __construct(private readonly HorariosLivres $horariosLivres) {}

    /**
     * @param  Profissional|null  $profissional  null = qualquer profissional livre no horário
     * @param  CarbonImmutable  $inicio  o horário escolhido (qualquer fuso; é convertido para o do negócio)
     * @param  array{nome: string, email: string, telefone: string}  $dadosDoCliente
     *
     * @throws HorarioIndisponivel
     */
    public function executar(Servico $servico, ?Profissional $profissional, CarbonImmutable $inicio, array $dadosDoCliente): Agendamento
    {
        $negocio = Negocio::query()->findOrFail($servico->negocio_id);
        $inicio = $inicio->setTimezone($negocio->fuso_horario);

        try {
            return DB::transaction(function () use ($negocio, $servico, $profissional, $inicio, $dadosDoCliente) {
                $profissionalId = $profissional
                    ? $this->confirmarProfissional($servico, $profissional, $inicio)
                    : $this->escolherProfissional($negocio, $servico, $inicio);

                $cliente = Cliente::withoutGlobalScope(EscopoDoNegocio::class)->updateOrCreate(
                    ['negocio_id' => $negocio->id, 'email' => mb_strtolower(trim($dadosDoCliente['email']))],
                    ['nome' => $dadosDoCliente['nome'], 'telefone' => $dadosDoCliente['telefone']],
                );

                return Agendamento::create([
                    'negocio_id' => $negocio->id,
                    'profissional_id' => $profissionalId,
                    'servico_id' => $servico->id,
                    'cliente_id' => $cliente->id,
                    // O banco guarda em UTC
                    'inicio' => $inicio->utc(),
                    'fim' => $inicio->addMinutes($servico->duracao_minutos)->utc(),
                    'status' => StatusAgendamento::Confirmado,
                ]);
            });
        } catch (QueryException $erro) {
            if ($erro->getCode() === self::VIOLACAO_DE_EXCLUSAO) {
                throw new HorarioIndisponivel;
            }

            throw $erro;
        }
    }

    /**
     * Com um profissional escolhido: trava a agenda dele e confere se o horário continua livre.
     */
    private function confirmarProfissional(Servico $servico, Profissional $profissional, CarbonImmutable $inicio): int
    {
        $this->travarAgendaDe(
            Profissional::withoutGlobalScope(EscopoDoNegocio::class)->whereKey($profissional->id),
        );

        $livres = $this->horariosLivres->doProfissional($profissional, $servico, $inicio->format('Y-m-d'));

        foreach ($livres as $livre) {
            if ($livre->equalTo($inicio)) {
                return $profissional->id;
            }
        }

        throw new HorarioIndisponivel;
    }

    /**
     * "Qualquer profissional": trava a agenda de todos que fazem o serviço e escolhe
     * o primeiro livre no horário (pela ordem de cadastro).
     */
    private function escolherProfissional(Negocio $negocio, Servico $servico, CarbonImmutable $inicio): int
    {
        $this->travarAgendaDe(
            Profissional::withoutGlobalScope(EscopoDoNegocio::class)
                ->where('negocio_id', $negocio->id)
                ->whereIn('id', DB::table('profissional_servico')->where('servico_id', $servico->id)->select('profissional_id')),
        );

        foreach ($this->horariosLivres->deQualquerProfissional($servico, $inicio->format('Y-m-d')) as $horario) {
            if ($horario->inicio->equalTo($inicio) && $horario->profissionais !== []) {
                return $horario->profissionais[0];
            }
        }

        throw new HorarioIndisponivel;
    }

    /**
     * Trava as linhas dos profissionais até o fim da transação. Sempre na mesma ordem (por id),
     * para dois pedidos ao mesmo tempo não travarem um ao outro.
     *
     * @param  Builder<Profissional>  $profissionais
     */
    private function travarAgendaDe(Builder $profissionais): void
    {
        $profissionais->orderBy('id')->lockForUpdate()->get(['id']);
    }
}

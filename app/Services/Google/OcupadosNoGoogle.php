<?php

namespace App\Services\Google;

use App\Exceptions\ContaGoogleRevogada;
use App\Models\ContaGoogle;
use App\Models\Profissional;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Os períodos ocupados no Google Calendar do profissional, para o cálculo dos horários livres.
 *
 * Fica 2 minutos em cache por profissional e dia, para a página pública não chamar o Google
 * a cada clique. Se o Google falhar, devolve nada (e registra o erro): a página pública
 * continua funcionando só com a agenda do MarcAI.
 */
class OcupadosNoGoogle
{
    private const MINUTOS_DE_CACHE = 2;

    public function __construct(private readonly GoogleCalendar $google) {}

    /**
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}> pares [início, fim) em UTC
     */
    public function doProfissional(Profissional $profissional, CarbonImmutable $inicioDoDia, CarbonImmutable $fimDoDia, string $fuso): array
    {
        if ($profissional->usuario_id === null || ! $this->google->configurado()) {
            return [];
        }

        $conta = ContaGoogle::query()->where('usuario_id', $profissional->usuario_id)->first();

        if (! $conta) {
            return [];
        }

        $chave = "google-ocupados:{$conta->id}:{$inicioDoDia->utc()->timestamp}:{$fimDoDia->utc()->timestamp}";

        /** @var list<array{0: int, 1: int}> $periodos */
        $periodos = Cache::remember($chave, now()->addMinutes(self::MINUTOS_DE_CACHE), function () use ($conta, $inicioDoDia, $fimDoDia, $fuso) {
            try {
                $ocupados = $this->google->periodosOcupados($conta, $inicioDoDia, $fimDoDia, $fuso);
            } catch (ContaGoogleRevogada) {
                return [];
            } catch (Throwable $erro) {
                report($erro);

                return [];
            }

            // Guarda como timestamps, que vão para o cache sem surpresa
            return array_map(fn (array $par) => [$par[0]->timestamp, $par[1]->timestamp], $ocupados);
        });

        return array_map(fn (array $par) => [
            CarbonImmutable::createFromTimestampUTC($par[0]),
            CarbonImmutable::createFromTimestampUTC($par[1]),
        ], $periodos);
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\PertenceAoNegocio;
use Database\Factories\BloqueioFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Período sem atendimento: feriado (negócio inteiro) ou folga (um profissional).
 *
 * Regras (ver docs/regras-de-negocio.md, seção 7):
 * - sem profissional, vale para todos os profissionais do negócio;
 * - início e fim ficam em UTC, e o fim é exclusivo;
 * - pode ser removido, porque nenhum agendamento aponta para ele.
 *
 * @property int $id
 * @property int $negocio_id
 * @property int|null $profissional_id
 * @property Carbon $inicio
 * @property Carbon $fim
 * @property string|null $motivo
 * @property Carbon|null $criado_em
 * @property Carbon|null $atualizado_em
 * @property-read Profissional|null $profissional
 */
#[Fillable(['negocio_id', 'profissional_id', 'inicio', 'fim', 'motivo'])]
class Bloqueio extends Model
{
    /** @use HasFactory<BloqueioFactory> */
    use HasFactory, PertenceAoNegocio;

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = 'atualizado_em';

    protected $table = 'bloqueios';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'inicio' => 'datetime',
            'fim' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Profissional, $this>
     */
    public function profissional(): BelongsTo
    {
        return $this->belongsTo(Profissional::class);
    }

    /**
     * Período para mostrar no painel, no fuso do negócio. Exemplos:
     * "25/12/2026 (dia inteiro)", "24/12/2026 a 26/12/2026 (dias inteiros)",
     * "15/12/2026, das 14:00 às 16:00" e "15/12/2026 às 14:00 até 16/12/2026 às 10:00".
     */
    public function periodoPorExtenso(string $fuso): string
    {
        $inicio = $this->inicio->setTimezone($fuso);
        $fim = $this->fim->setTimezone($fuso);

        if ($inicio->isStartOfDay() && $fim->isStartOfDay()) {
            $ultimoDia = $fim->subDay();

            return $inicio->isSameDay($ultimoDia)
                ? $inicio->format('d/m/Y').' (dia inteiro)'
                : $inicio->format('d/m/Y').' a '.$ultimoDia->format('d/m/Y').' (dias inteiros)';
        }

        if ($inicio->isSameDay($fim)) {
            return $inicio->format('d/m/Y').', das '.$inicio->format('H:i').' às '.$fim->format('H:i');
        }

        return $inicio->format('d/m/Y').' às '.$inicio->format('H:i').' até '.$fim->format('d/m/Y').' às '.$fim->format('H:i');
    }

    /**
     * Bloqueios que ainda não terminaram (em andamento ou futuros).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function vigentes(Builder $query): void
    {
        $query->where('fim', '>', now());
    }

    /**
     * Bloqueios que valem para o profissional: os dele e os do negócio inteiro.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function queValemPara(Builder $query, Profissional $profissional): void
    {
        $query->where(fn (Builder $query) => $query
            ->whereNull('profissional_id')
            ->orWhere('profissional_id', $profissional->id));
    }
}

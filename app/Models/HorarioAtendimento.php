<?php

namespace App\Models;

use App\Models\Concerns\PertenceAoNegocio;
use Database\Factories\HorarioAtendimentoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Um intervalo da semana em que o profissional atende, como "segunda, das 09:00 às 12:00".
 *
 * Regras (ver docs/regras-de-negocio.md, seção 7):
 * - um dia pode ter vários intervalos, sem sobreposição;
 * - a hora é a do relógio, no fuso do negócio.
 *
 * @property int $id
 * @property int $negocio_id
 * @property int $profissional_id
 * @property int $dia_semana
 * @property string $inicio
 * @property string $fim
 * @property Carbon|null $criado_em
 * @property Carbon|null $atualizado_em
 */
#[Fillable(['negocio_id', 'profissional_id', 'dia_semana', 'inicio', 'fim'])]
class HorarioAtendimento extends Model
{
    /** @use HasFactory<HorarioAtendimentoFactory> */
    use HasFactory, PertenceAoNegocio;

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = 'atualizado_em';

    /** Nomes dos dias, na ordem do Carbon (0 = domingo). */
    public const DIAS_DA_SEMANA = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'];

    /** Os horários andam de 5 em 5 minutos, como a duração dos serviços. */
    public const PASSO_EM_MINUTOS = 5;

    /** Limite de intervalos num mesmo dia. */
    public const MAXIMO_DE_INTERVALOS_POR_DIA = 6;

    protected $table = 'horarios_atendimento';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dia_semana' => 'integer',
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
     * Início no formato "HH:MM" (o banco pode devolver "HH:MM:SS").
     */
    public function inicioCurto(): string
    {
        return substr($this->inicio, 0, 5);
    }

    /**
     * Fim no formato "HH:MM".
     */
    public function fimCurto(): string
    {
        return substr($this->fim, 0, 5);
    }
}

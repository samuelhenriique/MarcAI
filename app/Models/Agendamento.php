<?php

namespace App\Models;

use App\Enums\StatusAgendamento;
use App\Models\Concerns\PertenceAoNegocio;
use Database\Factories\AgendamentoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Um horário marcado com um profissional para um serviço.
 *
 * Regras (ver docs/regras-de-negocio.md, seção 9):
 * - início e fim ficam em UTC, e o fim é exclusivo;
 * - dois agendamentos ativos do mesmo profissional nunca se sobrepõem (garantido no banco);
 * - só o status "cancelado" libera o horário.
 *
 * @property int $id
 * @property int $negocio_id
 * @property int $profissional_id
 * @property int $servico_id
 * @property int $cliente_id
 * @property Carbon $inicio
 * @property Carbon $fim
 * @property StatusAgendamento $status
 * @property Carbon|null $criado_em
 * @property Carbon|null $atualizado_em
 * @property-read Profissional $profissional
 * @property-read Servico $servico
 * @property-read Cliente $cliente
 */
#[Fillable(['negocio_id', 'profissional_id', 'servico_id', 'cliente_id', 'inicio', 'fim', 'status'])]
class Agendamento extends Model
{
    /** @use HasFactory<AgendamentoFactory> */
    use HasFactory, PertenceAoNegocio;

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = 'atualizado_em';

    protected $table = 'agendamentos';

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'pendente',
    ];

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
            'status' => StatusAgendamento::class,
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
     * @return BelongsTo<Servico, $this>
     */
    public function servico(): BelongsTo
    {
        return $this->belongsTo(Servico::class);
    }

    /**
     * @return BelongsTo<Cliente, $this>
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /**
     * Só os agendamentos que ocupam o horário (todos menos os cancelados).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function queOcupamHorario(Builder $query): void
    {
        $query->where('status', '!=', StatusAgendamento::Cancelado->value);
    }
}

<?php

namespace App\Models;

use App\Enums\StatusPagamento;
use Database\Factories\PagamentoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * O sinal de um agendamento, pago pelo Mercado Pago (ver docs/regras-de-negocio.md, seção 12).
 *
 * O status só muda com o que a API do Mercado Pago responde, nunca com o que chega
 * no corpo de uma notificação ou na URL de volta do checkout.
 *
 * @property int $id
 * @property int $agendamento_id
 * @property int $valor_centavos
 * @property StatusPagamento $status
 * @property Carbon $expira_em
 * @property string|null $mp_preferencia_id
 * @property string|null $mp_link
 * @property string|null $mp_pagamento_id
 * @property Carbon|null $pago_em
 * @property Carbon|null $reembolsado_em
 * @property Carbon|null $criado_em
 * @property Carbon|null $atualizado_em
 * @property-read Agendamento $agendamento
 */
#[Fillable([
    'agendamento_id', 'valor_centavos', 'status', 'expira_em', 'mp_preferencia_id', 'mp_link',
    'mp_pagamento_id', 'pago_em', 'reembolsado_em',
])]
class Pagamento extends Model
{
    /** @use HasFactory<PagamentoFactory> */
    use HasFactory;

    /** Quanto tempo o horário fica reservado esperando o sinal. */
    public const MINUTOS_PARA_PAGAR = 30;

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = 'atualizado_em';

    protected $table = 'pagamentos';

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'aguardando',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'valor_centavos' => 'integer',
            'status' => StatusPagamento::class,
            'expira_em' => 'datetime',
            'pago_em' => 'datetime',
            'reembolsado_em' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Agendamento, $this>
     */
    public function agendamento(): BelongsTo
    {
        return $this->belongsTo(Agendamento::class);
    }

    /**
     * Se ainda dá para pagar: aguardando e dentro do prazo.
     */
    public function podeSerPago(): bool
    {
        return $this->status === StatusPagamento::Aguardando && $this->expira_em->isFuture();
    }
}

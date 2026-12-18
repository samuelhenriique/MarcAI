<?php

namespace Database\Factories;

use App\Enums\StatusPagamento;
use App\Models\Agendamento;
use App\Models\Pagamento;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pagamento>
 */
class PagamentoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'agendamento_id' => Agendamento::factory(),
            'valor_centavos' => 2000,
            'status' => StatusPagamento::Aguardando,
            'expira_em' => now()->addMinutes(Pagamento::MINUTOS_PARA_PAGAR),
        ];
    }

    public function aprovado(string $pagamentoId = '1234567890'): static
    {
        return $this->state([
            'status' => StatusPagamento::Aprovado,
            'mp_pagamento_id' => $pagamentoId,
            'pago_em' => now(),
        ]);
    }
}

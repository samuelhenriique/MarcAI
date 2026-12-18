<?php

namespace App\Http\Controllers;

use App\Enums\StatusPagamento;
use App\Models\Agendamento;
use App\Models\Pagamento;
use App\Models\Scopes\EscopoDoNegocio;
use App\Services\MercadoPago\AtualizarPagamento;
use App\Services\MercadoPago\MercadoPago;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * O cliente paga o sinal pelo link do agendamento (Checkout Pro do Mercado Pago) e volta para ele.
 */
class PagamentoDoSinalController extends Controller
{
    /**
     * Manda o cliente para o checkout do Mercado Pago. O checkout é criado uma vez e reaproveitado.
     */
    public function pagar(string $token, MercadoPago $mercadoPago): Response
    {
        [$agendamento, $pagamento] = $this->encontrar($token);

        if (! $pagamento->podeSerPago()) {
            return to_route('gerenciar.show', $token);
        }

        if ($pagamento->mp_link === null) {
            try {
                $preferencia = $mercadoPago->criarPreferencia($pagamento, $agendamento);
            } catch (ConnectionException|RequestException $erro) {
                report($erro);

                return to_route('gerenciar.show', $token)->with('aviso', 'erro_no_pagamento');
            }

            $pagamento->update(['mp_preferencia_id' => $preferencia['id'], 'mp_link' => $preferencia['link']]);
        }

        return Inertia::location((string) $pagamento->mp_link);
    }

    /**
     * Volta do checkout. O status que vem na URL é ignorado: o pagamento é consultado na API.
     */
    public function retorno(Request $request, string $token, MercadoPago $mercadoPago, AtualizarPagamento $atualizar): RedirectResponse
    {
        [, $pagamento] = $this->encontrar($token);

        if ($pagamento->status === StatusPagamento::Aguardando) {
            $id = $request->query('payment_id', $request->query('collection_id'));

            try {
                $pagamento = is_string($id) && ctype_digit($id)
                    ? ($atualizar->aplicar($mercadoPago->buscarPagamento($id)) ?? $pagamento)
                    : $atualizar->conferir($pagamento);
            } catch (ConnectionException|RequestException $erro) {
                report($erro);
            }

            $pagamento->refresh();
        }

        return to_route('gerenciar.show', $token)->with('aviso', match ($pagamento->status) {
            StatusPagamento::Aprovado => 'pago',
            StatusPagamento::Aguardando => 'pagamento_pendente',
            default => null,
        });
    }

    /**
     * @return array{Agendamento, Pagamento}
     */
    private function encontrar(string $token): array
    {
        $agendamento = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)
            ->where('token', $token)
            ->firstOrFail();

        $pagamento = Pagamento::query()->where('agendamento_id', $agendamento->id)->firstOrFail();

        return [$agendamento, $pagamento];
    }
}

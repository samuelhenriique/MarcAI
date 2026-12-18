<?php

namespace App\Http\Controllers;

use App\Services\MercadoPago\AtualizarPagamento;
use App\Services\MercadoPago\MercadoPago;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Notificações do Mercado Pago sobre pagamentos. A assinatura é conferida e o status
 * é sempre buscado na API: o corpo da notificação só diz qual pagamento mudou.
 */
class MercadoPagoWebhookController extends Controller
{
    public function __invoke(Request $request, MercadoPago $mercadoPago, AtualizarPagamento $atualizar): Response
    {
        $tipo = $request->query('type', $request->input('type'));
        // O PHP troca o ponto de "data.id" na URL por "_"
        $id = $request->query('data_id', $request->input('data.id'));

        if ($tipo !== 'payment' || ! is_scalar($id) || (string) $id === '') {
            return response()->noContent(200);
        }

        abort_unless($mercadoPago->assinaturaValida(
            $request->header('x-signature'),
            $request->header('x-request-id'),
            (string) $id,
        ), 401);

        // Se a API falhar, a resposta de erro faz o Mercado Pago mandar de novo depois
        $atualizar->aplicar($mercadoPago->buscarPagamento((string) $id));

        return response()->noContent(200);
    }
}

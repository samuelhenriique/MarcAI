<?php

namespace App\Services\MercadoPago;

use App\Models\Agendamento;
use App\Models\Pagamento;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Cliente da API do Mercado Pago (Checkout Pro), usado para cobrar o sinal.
 *
 * Uma conta só, no .env, para todos os negócios (credenciais de teste neste projeto).
 * O status de um pagamento é sempre lido desta API: nada do que chega pela notificação
 * ou pela URL de volta do checkout é usado como verdade.
 */
class MercadoPago
{
    private const API = 'https://api.mercadopago.com';

    public function configurado(): bool
    {
        return filled(config('services.mercadopago.access_token'));
    }

    /**
     * Cria o checkout do sinal. O link expira junto com a reserva do horário.
     *
     * @return array{id: string, link: string}
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    public function criarPreferencia(Pagamento $pagamento, Agendamento $agendamento): array
    {
        $agendamento->carregarDetalhes();
        $negocio = $agendamento->negocio;
        $voltar = route('gerenciar.pagamento', $agendamento->token);
        $webhook = route('mercadopago.webhook');

        $preferencia = $this->api()
            ->withHeaders(['X-Idempotency-Key' => "preferencia-{$pagamento->id}"])
            ->post('/checkout/preferences', array_filter([
                'items' => [[
                    'id' => (string) $agendamento->servico_id,
                    'title' => "Sinal: {$agendamento->servicosReservados()->nome} em {$negocio->nome}",
                    'quantity' => 1,
                    'currency_id' => 'BRL',
                    'unit_price' => $pagamento->valor_centavos / 100,
                ]],
                'payer' => ['name' => $agendamento->nomeDoCliente(), 'email' => $agendamento->cliente->email],
                'external_reference' => self::referencia($pagamento),
                'back_urls' => ['success' => $voltar, 'pending' => $voltar, 'failure' => $voltar],
                'auto_return' => 'approved',
                // Boleto leva dias para compensar; a reserva dura minutos
                'payment_methods' => ['excluded_payment_types' => [['id' => 'ticket']], 'installments' => 1],
                'expires' => true,
                'expiration_date_to' => $pagamento->expira_em->toImmutable()->setTimezone($negocio->fuso_horario)->format('Y-m-d\TH:i:s.vP'),
                'statement_descriptor' => 'MARCAI',
                // O Mercado Pago só chama endereços públicos com https
                'notification_url' => str_starts_with($webhook, 'https://') ? $webhook : null,
            ]))
            ->throw()
            ->json();

        $teste = str_starts_with((string) config('services.mercadopago.access_token'), 'TEST-');

        return [
            'id' => (string) $preferencia['id'],
            'link' => (string) ($teste ? ($preferencia['sandbox_init_point'] ?? $preferencia['init_point']) : $preferencia['init_point']),
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    public function buscarPagamento(string $id): array
    {
        return $this->api()->get('/v1/payments/'.rawurlencode($id))->throw()->json();
    }

    /**
     * O pagamento mais recente do checkout deste sinal, se o cliente já tentou pagar.
     * Serve para quando a notificação não chega (no ambiente local, por exemplo).
     *
     * @return array<string, mixed>|null
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    public function ultimoPagamentoDe(Pagamento $pagamento): ?array
    {
        $resultados = $this->api()->get('/v1/payments/search', [
            'external_reference' => self::referencia($pagamento),
            'sort' => 'date_created',
            'criteria' => 'desc',
        ])->throw()->json('results');

        if (! is_array($resultados) || $resultados === []) {
            return null;
        }

        // Um aprovado vale mais que uma tentativa recusada depois dele
        foreach ($resultados as $resultado) {
            if (is_array($resultado) && ($resultado['status'] ?? null) === 'approved') {
                return $resultado;
            }
        }

        return is_array($resultados[0]) ? $resultados[0] : null;
    }

    /**
     * Devolve o valor todo. A chave evita devolver duas vezes se o job rodar de novo.
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    public function reembolsar(string $pagamentoId): void
    {
        $this->api()
            ->withHeaders(['X-Idempotency-Key' => "reembolso-{$pagamentoId}"])
            ->post('/v1/payments/'.rawurlencode($pagamentoId).'/refunds', (object) [])
            ->throw();
    }

    /**
     * Confere o cabeçalho x-signature de uma notificação: HMAC-SHA256 de
     * "id:{data.id};request-id:{x-request-id};ts:{ts};" com a chave secreta do webhook.
     */
    public function assinaturaValida(?string $assinatura, ?string $requestId, string $dataId): bool
    {
        $segredo = (string) config('services.mercadopago.webhook_secret');

        if ($segredo === '' || ! $assinatura) {
            return false;
        }

        $partes = [];
        foreach (explode(',', $assinatura) as $parte) {
            [$chave, $valor] = array_pad(array_map('trim', explode('=', $parte, 2)), 2, '');
            $partes[$chave] = $valor;
        }

        if (($partes['ts'] ?? '') === '' || ($partes['v1'] ?? '') === '') {
            return false;
        }

        // IDs alfanuméricos vêm em minúsculas no manifesto
        $id = ctype_alnum($dataId) ? mb_strtolower($dataId) : $dataId;
        $manifesto = "id:{$id};".($requestId ? "request-id:{$requestId};" : '')."ts:{$partes['ts']};";

        return hash_equals(hash_hmac('sha256', $manifesto, $segredo), $partes['v1']);
    }

    /**
     * O que liga um pagamento do Mercado Pago ao nosso sinal.
     */
    public static function referencia(Pagamento $pagamento): string
    {
        return "marcai-{$pagamento->id}";
    }

    private function api(): PendingRequest
    {
        return Http::baseUrl(self::API)
            ->withToken((string) config('services.mercadopago.access_token'))
            ->acceptJson()
            ->asJson()
            ->timeout(10)
            ->connectTimeout(5);
    }
}

<?php

namespace App\Services\Google;

use App\Exceptions\ContaGoogleRevogada;
use App\Models\ContaGoogle;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * OAuth do Google e as chamadas à API do Google Calendar usadas pelo MarcAI.
 *
 * Escopo pedido: só os eventos do Calendar (criar, alterar, apagar e ler os ocupados),
 * mais o e-mail da conta, para mostrar qual conta está conectada.
 */
class GoogleCalendar
{
    public const ESCOPOS = ['openid', 'email', 'https://www.googleapis.com/auth/calendar.events'];

    /** Marca, nos eventos criados pelo MarcAI, qual agendamento eles representam. */
    public const PROPRIEDADE_DO_AGENDAMENTO = 'marcai_agendamento_id';

    private const AUTORIZAR = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN = 'https://oauth2.googleapis.com/token';

    private const REVOGAR = 'https://oauth2.googleapis.com/revoke';

    private const DADOS_DA_CONTA = 'https://openidconnect.googleapis.com/v1/userinfo';

    private const CALENDARIO = 'https://www.googleapis.com/calendar/v3/calendars/';

    public function configurado(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    /**
     * Para onde mandar o usuário para ele autorizar. "offline" + "consent" garantem o
     * refresh token, que permite criar eventos mesmo com o usuário fora do painel.
     */
    public function urlDeAutorizacao(string $estado, string $retorno): string
    {
        return self::AUTORIZAR.'?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => $retorno,
            'response_type' => 'code',
            'scope' => implode(' ', self::ESCOPOS),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $estado,
        ]);
    }

    /**
     * Troca o código do retorno pelos tokens e descobre o e-mail da conta.
     *
     * @return array{email: string, access_token: string, refresh_token: string, expira_em: CarbonImmutable}
     */
    public function trocarCodigo(string $codigo, string $retorno): array
    {
        $tokens = Http::asForm()->acceptJson()->post(self::TOKEN, [
            'code' => $codigo,
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'redirect_uri' => $retorno,
            'grant_type' => 'authorization_code',
        ])->throw()->json();

        $accessToken = (string) ($tokens['access_token'] ?? '');
        $refreshToken = (string) ($tokens['refresh_token'] ?? '');

        if ($accessToken === '' || $refreshToken === '') {
            throw new \RuntimeException('O Google não devolveu os tokens esperados.');
        }

        $email = Http::withToken($accessToken)->acceptJson()->get(self::DADOS_DA_CONTA)->throw()->json('email');

        return [
            'email' => is_string($email) ? $email : '',
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'expira_em' => CarbonImmutable::now()->addSeconds((int) ($tokens['expires_in'] ?? 3600)),
        ];
    }

    /**
     * Cria o evento e devolve o id dele no Google.
     *
     * @param  array<string, mixed>  $evento
     */
    public function criarEvento(ContaGoogle $conta, array $evento): string
    {
        $id = $this->api($conta)->post($this->eventos($conta), $evento)->throw()->json('id');

        return is_string($id) ? $id : '';
    }

    /**
     * Atualiza o evento. Devolve false se ele não existe mais (apagado pelo usuário no Google).
     *
     * @param  array<string, mixed>  $evento
     */
    public function atualizarEvento(ContaGoogle $conta, string $eventoId, array $evento): bool
    {
        $resposta = $this->api($conta)->patch($this->eventos($conta).'/'.rawurlencode($eventoId), $evento);

        if (in_array($resposta->status(), [404, 410], true)) {
            return false;
        }

        $resposta->throw();

        // Um evento apagado no Google continua existindo como "cancelled"
        return $resposta->json('status') !== 'cancelled';
    }

    public function apagarEvento(ContaGoogle $conta, string $eventoId): void
    {
        $resposta = $this->api($conta)->delete($this->eventos($conta).'/'.rawurlencode($eventoId));

        // Já apagado no Google: tudo certo
        if (! in_array($resposta->status(), [404, 410], true)) {
            $resposta->throw();
        }
    }

    /**
     * Períodos ocupados na agenda, como pares [início, fim) em UTC. Ignora os eventos
     * marcados como "disponível" e os que o próprio MarcAI criou (esses já são agendamentos).
     * Eventos de dia inteiro ocupam o dia todo, no fuso informado.
     *
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    public function periodosOcupados(ContaGoogle $conta, CarbonImmutable $de, CarbonImmutable $ate, string $fuso): array
    {
        $itens = $this->api($conta)->get($this->eventos($conta), [
            'timeMin' => $de->utc()->toRfc3339String(),
            'timeMax' => $ate->utc()->toRfc3339String(),
            'singleEvents' => 'true',
            'orderBy' => 'startTime',
            'maxResults' => 250,
        ])->throw()->json('items', []);

        $ocupados = [];

        foreach (is_array($itens) ? $itens : [] as $item) {
            if (! is_array($item)
                || ($item['status'] ?? null) === 'cancelled'
                || ($item['transparency'] ?? null) === 'transparent'
                || data_get($item, 'extendedProperties.private.'.self::PROPRIEDADE_DO_AGENDAMENTO) !== null) {
                continue;
            }

            $inicio = $this->momento($item['start'] ?? null, $fuso);
            $fim = $this->momento($item['end'] ?? null, $fuso);

            if ($inicio && $fim && $fim->gt($inicio)) {
                $ocupados[] = [$inicio->utc(), $fim->utc()];
            }
        }

        return $ocupados;
    }

    /**
     * Tira o acesso do MarcAI na conta Google (ao desconectar). Falhas são ignoradas:
     * a conexão é apagada do mesmo jeito.
     */
    public function revogar(ContaGoogle $conta): void
    {
        Http::asForm()->post(self::REVOGAR, ['token' => $conta->refresh_token]);
    }

    /**
     * Um token de acesso válido, renovando com o refresh token quando estiver perto de vencer.
     *
     * @throws ContaGoogleRevogada se o Google recusar a renovação; a conexão é apagada
     */
    public function tokenValido(ContaGoogle $conta): string
    {
        if ($conta->expira_em->isAfter(now()->addMinute())) {
            return $conta->access_token;
        }

        $resposta = Http::asForm()->acceptJson()->post(self::TOKEN, [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'refresh_token' => $conta->refresh_token,
            'grant_type' => 'refresh_token',
        ]);

        if ($resposta->status() === 400 || $resposta->status() === 401) {
            $conta->delete();

            throw new ContaGoogleRevogada;
        }

        $resposta->throw();

        $conta->update([
            'access_token' => (string) $resposta->json('access_token'),
            'expira_em' => now()->addSeconds((int) ($resposta->json('expires_in') ?? 3600)),
        ]);

        return $conta->access_token;
    }

    private function api(ContaGoogle $conta): PendingRequest
    {
        return Http::withToken($this->tokenValido($conta))->acceptJson()->asJson()->timeout(10);
    }

    private function eventos(ContaGoogle $conta): string
    {
        return self::CALENDARIO.rawurlencode($conta->calendario_id).'/events';
    }

    /**
     * Início ou fim de um evento: {"dateTime": "..."} ou, no dia inteiro, {"date": "2026-12-14"}.
     */
    private function momento(mixed $quando, string $fuso): ?CarbonImmutable
    {
        if (! is_array($quando)) {
            return null;
        }

        if (is_string($quando['dateTime'] ?? null)) {
            return CarbonImmutable::parse($quando['dateTime']);
        }

        if (is_string($quando['date'] ?? null)) {
            $dia = CarbonImmutable::createFromFormat('!Y-m-d', $quando['date'], $fuso);

            return $dia instanceof CarbonImmutable ? $dia : null;
        }

        return null;
    }
}

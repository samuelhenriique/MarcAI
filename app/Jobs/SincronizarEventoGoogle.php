<?php

namespace App\Jobs;

use App\Exceptions\ContaGoogleRevogada;
use App\Models\Agendamento;
use App\Models\ContaGoogle;
use App\Models\Scopes\EscopoDoNegocio;
use App\Services\Google\GoogleCalendar;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Deixa o Google Calendar igual ao agendamento:
 *
 * - ativo e o profissional tem conta conectada: cria o evento ou atualiza o que já existe;
 * - cancelado, ou mudou para um profissional de outra conta: apaga o evento da conta antiga.
 *
 * Sempre lê o estado atual do agendamento, então rodar duas vezes não cria nada em dobro.
 * Dois jobs do mesmo agendamento não rodam ao mesmo tempo.
 */
class SincronizarEventoGoogle implements ShouldQueue
{
    use Queueable;

    /** Tenta de novo se o Google estiver fora do ar, com 1 e 5 minutos de espera. */
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $agendamentoId)
    {
        $this->afterCommit();
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping((string) $this->agendamentoId))->releaseAfter(10)->expireAfter(120)];
    }

    public function handle(GoogleCalendar $google): void
    {
        $agendamento = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->find($this->agendamentoId);

        if (! $agendamento) {
            return;
        }

        $destino = $agendamento->status->ocupaHorario() ? ContaGoogle::doProfissional($agendamento->profissional_id) : null;

        try {
            $this->tirarDaContaAntiga($google, $agendamento, $destino);

            if ($destino) {
                $this->gravarEvento($google, $agendamento, $destino);
            }
        } catch (ContaGoogleRevogada) {
            // A conexão foi apagada; não há mais o que sincronizar nessa conta
        }
    }

    /**
     * Apaga o evento da conta onde ele está, se o agendamento não deve mais ficar lá.
     */
    private function tirarDaContaAntiga(GoogleCalendar $google, Agendamento $agendamento, ?ContaGoogle $destino): void
    {
        if ($agendamento->google_evento_id === null || $agendamento->conta_google_id === $destino?->id) {
            return;
        }

        $antiga = $agendamento->conta_google_id ? ContaGoogle::query()->find($agendamento->conta_google_id) : null;

        if ($antiga) {
            $google->apagarEvento($antiga, $agendamento->google_evento_id);
        }

        $agendamento->update(['google_evento_id' => null, 'conta_google_id' => null]);
    }

    private function gravarEvento(GoogleCalendar $google, Agendamento $agendamento, ContaGoogle $conta): void
    {
        $evento = $this->evento($agendamento);

        // Já existe nesta conta: atualiza. Se o usuário apagou no Google, cria de novo.
        if ($agendamento->google_evento_id !== null && $google->atualizarEvento($conta, $agendamento->google_evento_id, $evento)) {
            return;
        }

        $agendamento->update([
            'google_evento_id' => $google->criarEvento($conta, $evento),
            'conta_google_id' => $conta->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function evento(Agendamento $agendamento): array
    {
        $agendamento->carregarDetalhes();
        $negocio = $agendamento->negocio;
        $cliente = $agendamento->cliente;

        return [
            'summary' => "{$agendamento->servicosReservados()->nome} · {$agendamento->nomeDoCliente()}",
            'description' => implode("\n", array_filter([
                "Cliente: {$agendamento->nomeDoCliente()}",
                "Telefone: {$agendamento->telefoneDoCliente()}",
                "E-mail: {$cliente->email}",
                $agendamento->presenca_confirmada_em ? 'Presença confirmada pelo Telegram' : null,
                '',
                "Agendado pelo MarcAI ({$negocio->nome}): ".route('agenda.index', ['data' => $agendamento->inicio->setTimezone($negocio->fuso_horario)->toDateString()]),
            ], fn (?string $linha) => $linha !== null)),
            'start' => ['dateTime' => $agendamento->inicio->toIso8601String(), 'timeZone' => $negocio->fuso_horario],
            'end' => ['dateTime' => $agendamento->fim->toIso8601String(), 'timeZone' => $negocio->fuso_horario],
            'extendedProperties' => ['private' => [GoogleCalendar::PROPRIEDADE_DO_AGENDAMENTO => (string) $agendamento->id]],
        ];
    }
}

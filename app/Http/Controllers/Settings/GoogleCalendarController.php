<?php

namespace App\Http\Controllers\Settings;

use App\Enums\StatusAgendamento;
use App\Http\Controllers\Controller;
use App\Jobs\SincronizarEventoGoogle;
use App\Models\Agendamento;
use App\Models\ContaGoogle;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Usuario;
use App\Services\Google\GoogleCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as RespostaHttp;
use Throwable;

/**
 * Configurações → Google Calendar: o usuário conecta a própria conta Google para os
 * agendamentos do profissional dele aparecerem lá (e os ocupados de lá bloquearem horários).
 */
class GoogleCalendarController extends Controller
{
    /** Chave da sessão com o "state" do OAuth, contra pedidos forjados. */
    private const SESSAO_ESTADO = 'google_oauth_estado';

    public function edit(Request $request, GoogleCalendar $google): Response
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $conta = $usuario->contaGoogle;

        return Inertia::render('settings/google-calendar', [
            'configurado' => $google->configurado(),
            'conta' => $conta ? ['email' => $conta->email, 'conectada_em' => $conta->criado_em?->toIso8601String()] : null,
            'profissional' => $usuario->profissional?->nome,
            'enderecoDeRetorno' => route('google-calendar.retorno'),
        ]);
    }

    /**
     * Manda o usuário para o Google autorizar o acesso à agenda.
     */
    public function conectar(Request $request, GoogleCalendar $google): RespostaHttp
    {
        abort_unless($google->configurado(), 404);

        $estado = Str::random(40);
        $request->session()->put(self::SESSAO_ESTADO, $estado);

        // Inertia::location faz o navegador sair do app (o Google não é uma página Inertia)
        return Inertia::location($google->urlDeAutorizacao($estado, route('google-calendar.retorno')));
    }

    /**
     * O Google volta para cá com o código (ou com "error", se o usuário recusou).
     */
    public function retorno(Request $request, GoogleCalendar $google): RedirectResponse
    {
        $estado = $request->session()->pull(self::SESSAO_ESTADO);

        if (! is_string($estado) || ! hash_equals($estado, $request->string('state')->toString())) {
            return $this->voltar('error', 'Não foi possível confirmar o pedido. Tente conectar de novo.');
        }

        if ($request->filled('error') || ! $request->filled('code')) {
            return $this->voltar('error', 'A conexão com o Google foi cancelada.');
        }

        try {
            $dados = $google->trocarCodigo($request->string('code')->toString(), route('google-calendar.retorno'));
        } catch (Throwable $erro) {
            report($erro);

            return $this->voltar('error', 'O Google não confirmou a conexão. Tente de novo.');
        }

        /** @var Usuario $usuario */
        $usuario = $request->user();

        ContaGoogle::query()->updateOrCreate(['usuario_id' => $usuario->id], [...$dados, 'calendario_id' => 'primary']);

        $this->levarAgendamentosFuturos($usuario);

        return $this->voltar('success', "Google Calendar conectado ({$dados['email']}).");
    }

    /**
     * Apaga a conexão. Os eventos já criados ficam no Google; os próximos agendamentos não vão mais.
     */
    public function desconectar(Request $request, GoogleCalendar $google): RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $conta = $usuario->contaGoogle;

        if ($conta) {
            $google->revogar($conta);
            $conta->delete();
        }

        return $this->voltar('success', 'Google Calendar desconectado.');
    }

    /**
     * Ao conectar, os agendamentos futuros do profissional do usuário vão para o Google.
     */
    private function levarAgendamentosFuturos(Usuario $usuario): void
    {
        $profissional = $usuario->profissional;

        if (! $profissional) {
            return;
        }

        Agendamento::withoutGlobalScope(EscopoDoNegocio::class)
            ->where('profissional_id', $profissional->id)
            ->whereIn('status', [StatusAgendamento::Pendente, StatusAgendamento::Confirmado])
            ->where('inicio', '>', now()->utc())
            ->pluck('id')
            ->each(fn (int $id) => SincronizarEventoGoogle::dispatch($id));
    }

    private function voltar(string $tipo, string $mensagem): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $tipo, 'message' => $mensagem]);

        return to_route('google-calendar.edit');
    }
}

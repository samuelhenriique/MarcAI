<?php

namespace App\Http\Controllers;

use App\Enums\StatusAgendamento;
use App\Exceptions\AgendamentoNaoPodeSerAlterado;
use App\Exceptions\HorarioIndisponivel;
use App\Models\Agendamento;
use App\Models\Negocio;
use App\Models\Scopes\EscopoDoNegocio;
use App\Services\Assistente\AssistenteDeAgendamento;
use App\Services\Assistente\AssistenteIndisponivel;
use App\Services\Assistente\Contexto;
use App\Services\Assistente\EntradaInvalida;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * O chat de agendamento com IA, na página pública (agenda) e no link do agendamento
 * (cancela e remarca). Responde em JSON para o componente do chat.
 */
class AssistenteController extends Controller
{
    public function __construct(private readonly AssistenteDeAgendamento $assistente) {}

    public function enviarNaPagina(Request $request, Negocio $negocio): JsonResponse
    {
        return $this->enviar($request, new Contexto($negocio));
    }

    public function enviarPeloLink(Request $request, string $token): JsonResponse
    {
        return $this->enviar($request, $this->contextoDoLink($token));
    }

    public function confirmarNaPagina(Negocio $negocio): JsonResponse
    {
        return $this->confirmar(new Contexto($negocio));
    }

    public function confirmarPeloLink(string $token): JsonResponse
    {
        return $this->confirmar($this->contextoDoLink($token));
    }

    public function recomecarNaPagina(Negocio $negocio): JsonResponse
    {
        $this->assistente->recomecar(new Contexto($negocio));

        return response()->json(['mensagens' => [], 'proposta' => null, 'limiteAtingido' => false]);
    }

    public function recomecarPeloLink(string $token): JsonResponse
    {
        $this->assistente->recomecar($this->contextoDoLink($token));

        return response()->json(['mensagens' => [], 'proposta' => null, 'limiteAtingido' => false]);
    }

    private function enviar(Request $request, Contexto $contexto): JsonResponse
    {
        abort_unless($this->assistente->disponivel(), 404);

        $dados = $request->validate(['mensagem' => ['required', 'string', 'max:1000']], [
            'mensagem.max' => 'Escreva até 1000 caracteres.',
        ]);

        try {
            return response()->json($this->assistente->conversar($contexto, trim($dados['mensagem'])));
        } catch (AssistenteIndisponivel) {
            return response()->json([
                'erro' => 'O assistente não está respondendo agora. Tente de novo em instantes ou use o formulário.',
            ], 503);
        }
    }

    private function confirmar(Contexto $contexto): JsonResponse
    {
        abort_unless($this->assistente->disponivel(), 404);

        try {
            $agendamento = $this->assistente->confirmar($contexto);
        } catch (HorarioIndisponivel|AgendamentoNaoPodeSerAlterado|EntradaInvalida $erro) {
            return response()->json(['erro' => $erro->getMessage()], 422);
        }

        if ($contexto->peloLink()) {
            $aviso = $agendamento->status === StatusAgendamento::Cancelado ? 'cancelado' : 'remarcado';
            session()->flash('aviso', $aviso);

            return response()->json(['redirecionar' => route('gerenciar.show', $agendamento->token)]);
        }

        // Como no formulário: com sinal, vai para o link pagar; sem sinal, para a confirmação
        if ($agendamento->status === StatusAgendamento::Pendente) {
            session()->flash('aviso', 'reservado');

            return response()->json(['redirecionar' => route('gerenciar.show', $agendamento->token)]);
        }

        session()->flash(PaginaDeAgendamentoController::SESSAO_AGENDAMENTO, $agendamento->id);

        return response()->json(['redirecionar' => route('publico.confirmacao', $contexto->negocio)]);
    }

    private function contextoDoLink(string $token): Contexto
    {
        $agendamento = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)->where('token', $token)->firstOrFail();

        return new Contexto($agendamento->carregarDetalhes()->negocio, $agendamento);
    }
}

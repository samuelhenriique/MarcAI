<?php

namespace App\Http\Controllers;

use App\Enums\StatusPagamento;
use App\Exceptions\AgendamentoNaoPodeSerAlterado;
use App\Exceptions\HorarioIndisponivel;
use App\Http\Controllers\Concerns\MontaOpcoesDeAgendamento;
use App\Mail\DescricaoDoPrazo;
use App\Models\Agendamento;
use App\Models\Negocio;
use App\Models\Pagamento;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Services\AgendarHorario;
use App\Services\Assistente\AssistenteDeAgendamento;
use App\Services\Assistente\Contexto;
use App\Services\HorariosLivres;
use App\Services\Telegram\EnviarLinkDeAtivacao;
use App\Services\Telegram\Telegram;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Link que o cliente recebe por e-mail (/a/{token}): ver, cancelar e remarcar o agendamento,
 * sem login. Quem tem o link pode mexer no agendamento, por isso o token é longo e aleatório.
 *
 * Cancelar e remarcar só valem até o prazo do negócio (prazo_alteracao_minutos) antes do horário.
 */
class GerenciarAgendamentoController extends Controller
{
    use MontaOpcoesDeAgendamento;

    public function show(Request $request, string $token, Telegram $telegram, AssistenteDeAgendamento $assistente): Response
    {
        $agendamento = $this->encontrar($token);
        $negocio = $agendamento->negocio;
        $pagamento = Pagamento::query()->where('agendamento_id', $agendamento->id)->first();
        $aguardandoSinal = $pagamento?->status === StatusPagamento::Aguardando;
        $inicio = $agendamento->inicio->setTimezone($negocio->fuso_horario);

        return Inertia::render('publico/gerenciar', [
            'negocio' => $negocio->only(['nome', 'slug', 'telefone']),
            'token' => $token,
            'agendamento' => [
                'servico' => $agendamento->servicosReservados()->nome,
                'profissional' => $agendamento->profissional->nome,
                'data' => $inicio->toDateString(),
                'hora' => $inicio->format('H:i'),
                'duracao_minutos' => $agendamento->servicosReservados()->duracao_minutos,
                'preco_centavos' => $agendamento->servicosReservados()->preco_centavos,
                'cliente' => $agendamento->nomeDoCliente(),
                'status' => $agendamento->status->value,
                'status_rotulo' => $aguardandoSinal ? $pagamento->status->rotulo() : $agendamento->status->rotulo(),
            ],
            'sinal' => $pagamento ? [
                'valor_centavos' => $pagamento->valor_centavos,
                'status' => $pagamento->status->value,
                'pode_pagar' => $pagamento->podeSerPago(),
                // Até quando o horário fica reservado, no fuso do negócio
                'expira_as' => $pagamento->expira_em->setTimezone($negocio->fuso_horario)->format('H:i'),
            ] : null,
            'podeAlterar' => $agendamento->podeSerAlteradoPeloCliente($negocio),
            'prazo' => DescricaoDoPrazo::para($negocio->prazo_alteracao_minutos),
            // O link do Telegram vai só por e-mail (quem tem este link pode não ser o dono do e-mail)
            'telegram' => $telegram->configurado() ? ['enviar' => route('gerenciar.telegram', $token)] : null,
            // Chat com IA para cancelar ou remarcar, com a chave da API configurada
            'assistente' => $assistente->disponivel() ? $assistente->conversaAtual(new Contexto($negocio, $agendamento)) : null,
            // "cancelado", "remarcado", "reservado", "pago", "pagamento_pendente" ou "erro_no_pagamento"
            'aviso' => $request->session()->get('aviso'),
        ]);
    }

    public function enviarTelegram(string $token, EnviarLinkDeAtivacao $enviar): RedirectResponse
    {
        $enviar->executar($this->encontrar($token)->cliente);

        return back();
    }

    public function cancelar(string $token, AgendarHorario $agendarHorario): RedirectResponse
    {
        $agendamento = $this->encontrarParaAlterar($token);

        try {
            $agendarHorario->cancelar($agendamento);
        } catch (AgendamentoNaoPodeSerAlterado $erro) {
            throw ValidationException::withMessages(['agendamento' => $erro->getMessage()]);
        }

        return to_route('gerenciar.show', $token)->with('aviso', 'cancelado');
    }

    /**
     * Escolha de profissional, dia e horário novos. O serviço continua o mesmo.
     */
    public function remarcar(Request $request, string $token, HorariosLivres $horariosLivres): Response|RedirectResponse
    {
        $agendamento = $this->encontrar($token);
        $negocio = $agendamento->negocio;

        if (! $agendamento->podeSerAlteradoPeloCliente($negocio)) {
            return to_route('gerenciar.show', $token);
        }

        $servico = $agendamento->servicosParaRemarcar();
        $profissionais = $this->profissionaisQueFazem($servico);
        $profissional = $profissionais->firstWhere('id', $request->integer('profissional'));

        $hoje = CarbonImmutable::now($negocio->fuso_horario)->startOfDay();
        $ultimoDia = $hoje->addDays($negocio->limite_dias_futuro);
        $data = $this->dataValida($request->string('data')->toString(), $hoje, $ultimoDia);
        $inicioAtual = $agendamento->inicio->setTimezone($negocio->fuso_horario);

        return Inertia::render('publico/remarcar', [
            'negocio' => $negocio->only(['nome', 'slug', 'telefone']),
            'token' => $token,
            'agendamento' => [
                'servico' => $servico->nome,
                'duracao_minutos' => $servico->duracao_minutos,
                'profissional' => $agendamento->profissional->nome,
                'data' => $inicioAtual->toDateString(),
                'hora' => $inicioAtual->format('H:i'),
            ],
            'profissionais' => $profissionais->map(fn (Profissional $profissional) => [
                'id' => $profissional->id,
                'nome' => $profissional->nome,
                'foto' => $profissional->urlDaFoto(),
            ])->values(),
            'selecao' => [
                'profissional' => $profissional?->id,
                'data' => $data?->toDateString(),
            ],
            'hoje' => $hoje->toDateString(),
            'ultimoDia' => $ultimoDia->toDateString(),
            'horarios' => $data
                ? $this->horariosParaTela($horariosLivres, $servico, $profissional, $data, $agendamento->id)
                : [],
        ]);
    }

    public function salvarRemarcacao(Request $request, string $token, AgendarHorario $agendarHorario): RedirectResponse
    {
        $agendamento = $this->encontrarParaAlterar($token);
        $negocio = $agendamento->negocio;

        $dados = $request->validate([
            'profissional_id' => [
                'nullable', 'integer',
                Rule::exists('profissionais', 'id')->where('negocio_id', $negocio->id)->where('ativo', true),
            ],
            'inicio' => ['required', 'date_format:Y-m-d H:i'],
        ], [], ['profissional_id' => 'profissional', 'inicio' => 'horário']);

        $profissional = isset($dados['profissional_id'])
            ? Profissional::withoutGlobalScope(EscopoDoNegocio::class)->whereKey($dados['profissional_id'])->firstOrFail()
            : null;

        $inicio = CarbonImmutable::createFromFormat('Y-m-d H:i', $dados['inicio'], $negocio->fuso_horario);

        if (! $inicio instanceof CarbonImmutable) {
            throw ValidationException::withMessages(['inicio' => 'Escolha um horário válido.']);
        }

        try {
            $agendarHorario->reagendar($agendamento, $profissional, $inicio);
        } catch (HorarioIndisponivel $erro) {
            throw ValidationException::withMessages(['inicio' => $erro->getMessage()]);
        } catch (AgendamentoNaoPodeSerAlterado $erro) {
            throw ValidationException::withMessages(['agendamento' => $erro->getMessage()]);
        }

        return to_route('gerenciar.show', $token)->with('aviso', 'remarcado');
    }

    private function encontrar(string $token): Agendamento
    {
        $agendamento = Agendamento::withoutGlobalScope(EscopoDoNegocio::class)
            ->where('token', $token)
            ->firstOrFail();

        return $agendamento->carregarDetalhes();
    }

    /**
     * O agendamento do link, conferindo o status e o prazo antes de cancelar ou remarcar.
     */
    private function encontrarParaAlterar(string $token): Agendamento
    {
        $agendamento = $this->encontrar($token);

        /** @var Negocio $negocio */
        $negocio = $agendamento->negocio;

        if (! $agendamento->podeSerAlteradoPeloCliente($negocio)) {
            throw ValidationException::withMessages([
                'agendamento' => $agendamento->status->podeSerAlterado()
                    ? 'O prazo para alterar pelo link já passou. Fale com '.$negocio->nome.'.'
                    : 'Este agendamento não pode mais ser alterado.',
            ]);
        }

        return $agendamento;
    }
}

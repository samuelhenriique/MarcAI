<?php

namespace App\Http\Controllers;

use App\Exceptions\HorarioIndisponivel;
use App\Models\Cliente;
use App\Models\Profissional;
use App\Models\Servico;
use App\Models\Usuario;
use App\Services\AgendarHorario;
use App\Services\HorariosLivres;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AgendamentoManualController extends Controller
{
    private function dono(Request $request): Usuario
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        abort_unless($usuario->ehDono(), 403);

        return $usuario;
    }

    public function clientes(Request $request): JsonResponse
    {
        $this->dono($request);
        $request->validate(['q' => 'nullable|string|max:100']);
        $busca = $request->string('q')->trim()->toString();
        $numero = preg_replace('/\D/', '', $busca) ?? '';

        $clientes = Cliente::query()->where(function ($query) use ($busca, $numero) {
            $query->whereLike('nome', "%{$busca}%")->orWhereLike('email', "%{$busca}%");
            if ($numero !== '') {
                $query->orWhereRaw("replace(replace(replace(replace(replace(telefone, ' ', ''), '-', ''), '(', ''), ')', ''), '+', '') like ?", ["%{$numero}%"]);
            }
        })->orderBy('nome')->limit(10)->get(['id', 'nome', 'telefone', 'email']);

        return response()->json($clientes)->header('Cache-Control', 'private, no-store');
    }

    public function horarios(Request $request, HorariosLivres $livres): JsonResponse
    {
        $this->dono($request);
        $request->validate(['data' => 'required|date_format:Y-m-d', 'servico_id' => 'required|integer', 'profissional_id' => 'required|integer']);
        $horarios = $livres->doProfissional(
            Profissional::query()->findOrFail($request->integer('profissional_id')),
            Servico::query()->findOrFail($request->integer('servico_id')),
            $request->string('data')->toString(),
        );

        return response()->json(array_map(fn (CarbonImmutable $h) => $h->format('H:i'), $horarios))->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, AgendarHorario $agendar): RedirectResponse
    {
        $dono = $this->dono($request);
        $id = $dono->negocio_id;
        $existente = Rule::excludeIf($request->filled('cliente_id'));
        $request->validate([
            'servico_id' => ['required', 'integer', Rule::exists('servicos', 'id')->where('negocio_id', $id)->where('ativo', true)],
            'profissional_id' => ['required', 'integer', Rule::exists('profissionais', 'id')->where('negocio_id', $id)->where('ativo', true)],
            'cliente_id' => ['nullable', 'integer', Rule::exists('clientes', 'id')->where('negocio_id', $id)],
            'nome' => [$existente, 'required', 'string', 'min:2', 'max:100'],
            'email' => [$existente, 'required', 'string', 'email', 'max:255'],
            'telefone' => [$existente, 'required', 'string', 'max:20', 'regex:/^(?=(?:\D*\d){8})[0-9()+\-\s]+$/'],
            'inicio' => 'required|date_format:Y-m-d H:i',
            'sinal' => 'required|integer|min:0',
            'filtrado' => 'sometimes|boolean',
        ]);
        $servico = Servico::query()->findOrFail($request->integer('servico_id'));
        $profissional = Profissional::query()->findOrFail($request->integer('profissional_id'));
        $inicio = CarbonImmutable::parse($request->string('inicio')->toString(), $dono->negocio->fuso_horario);
        $sinal = $request->integer('sinal');
        if ($sinal > 0 && (! $servico->cobraSinal() || $sinal !== $servico->sinal_centavos)) {
            throw ValidationException::withMessages(['sinal' => 'O sinal mudou ou está indisponível. Verifique o serviço.']);
        }

        try {
            $reserva = DB::transaction(function () use ($request, $id, $agendar, $servico, $profissional, $inicio, $sinal) {
                if ($request->filled('cliente_id')) {
                    $cliente = Cliente::query()->findOrFail($request->integer('cliente_id'));
                } else {
                    $cliente = Cliente::query()->firstOrCreate(
                        ['negocio_id' => $id, 'email' => $request->string('email')->lower()->toString()],
                        $request->only('nome', 'telefone'),
                    );
                    if (! $cliente->wasRecentlyCreated) {
                        throw ValidationException::withMessages(['email' => 'E-mail já cadastrado. Busque o cliente pelo e-mail.']);
                    }
                }

                return $agendar->executar($servico, $profissional, $inicio, $cliente, cobrarSinal: $sinal > 0);
            });
        } catch (HorarioIndisponivel $erro) {
            throw ValidationException::withMessages(['inicio' => $erro->getMessage()]);
        }

        return to_route('agenda.index', [
            'data' => $inicio->toDateString(),
            'profissional' => $request->boolean('filtrado') ? $profissional->id : null,
        ])->with('reservaCriada', $reserva->id);
    }
}

<?php

namespace App\Services;

use App\Enums\StatusAgendamento;
use App\Enums\StatusPagamento;
use App\Models\Agendamento;
use App\Models\Cliente;
use App\Models\Negocio;
use App\Models\Pagamento;
use App\Models\Profissional;
use App\Models\Scopes\EscopoDoNegocio;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Exclui o negócio com tudo o que é dele, o que acontece quando o dono exclui a conta.
 * Não deixa excluir com clientes esperando: reservas por vir ou sinais por devolver.
 */
class ExclusaoDoNegocio
{
    /**
     * O que impede a exclusão agora.
     *
     * @return array{reservas: int, reembolsos: int}
     */
    public function pendencias(Negocio $negocio): array
    {
        return [
            'reservas' => Agendamento::withoutGlobalScope(EscopoDoNegocio::class)
                ->where('negocio_id', $negocio->id)
                ->whereIn('status', [StatusAgendamento::Pendente, StatusAgendamento::Confirmado])
                ->where('fim', '>', now())
                ->count(),
            // Sinal pago de uma reserva cancelada: a devolução ainda não saiu
            'reembolsos' => Pagamento::query()
                ->where('status', StatusPagamento::Aprovado)
                ->whereIn('agendamento_id', Agendamento::withoutGlobalScope(EscopoDoNegocio::class)
                    ->where('negocio_id', $negocio->id)
                    ->where('status', StatusAgendamento::Cancelado)
                    ->select('id'))
                ->count(),
        ];
    }

    /**
     * O que a tela mostra antes de o dono confirmar.
     *
     * @return array{negocio: string, dados: array{usuarios: int, profissionais: int, clientes: int, agendamentos: int}, pendencias: array{reservas: int, reembolsos: int}}
     */
    public function resumo(Negocio $negocio): array
    {
        $contar = fn (string $modelo): int => $modelo::withoutGlobalScope(EscopoDoNegocio::class)
            ->where('negocio_id', $negocio->id)
            ->count();

        return [
            'negocio' => $negocio->nome,
            'dados' => [
                // Quem perde o acesso ao painel, além do dono
                'usuarios' => $contar(Usuario::class) - 1,
                'profissionais' => $contar(Profissional::class),
                'clientes' => $contar(Cliente::class),
                'agendamentos' => $contar(Agendamento::class),
            ],
            'pendencias' => $this->pendencias($negocio),
        ];
    }

    /**
     * @param  callable(): void  $antesDeExcluir  roda só se a exclusão for permitida
     *
     * @throws ValidationException
     */
    public function executar(Negocio $negocio, callable $antesDeExcluir): void
    {
        DB::transaction(function () use ($negocio, $antesDeExcluir) {
            // Com o negócio travado, uma reserva nova espera e não escapa da conferência
            Negocio::query()->whereKey($negocio->id)->lockForUpdate()->firstOrFail();

            if (array_sum($this->pendencias($negocio)) > 0) {
                throw ValidationException::withMessages([
                    'negocio' => 'O negócio ainda tem reservas por vir ou sinais por devolver. Resolva essas pendências antes de excluir a conta.',
                ]);
            }

            $antesDeExcluir();

            // O banco apaga os dados do negócio em cascata
            $negocio->delete();
            DB::afterCommit(fn () => Storage::disk('public')->deleteDirectory("paginas/{$negocio->id}"));
        });
    }
}

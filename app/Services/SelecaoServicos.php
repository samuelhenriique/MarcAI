<?php

namespace App\Services;

use App\Models\Servico;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Uma única janela de atendimento. Cada combo conta pelo seu próprio preço e duração. */
final readonly class SelecaoServicos
{
    /** Quantos serviços cabem numa reserva só. */
    public const MAXIMO = 10;

    public int $id;

    public string $nome;

    public int $duracao_minutos;

    public int $preco_centavos;

    public int $sinal_centavos;

    /** @param list<array{id:int,nome:string,duracao_minutos:int,preco_centavos:int,sinal_centavos:int}> $itens */
    public function __construct(public int $negocio_id, public array $itens, public bool $ativo = true)
    {
        $this->id = $itens[0]['id'];
        $this->nome = implode(' + ', array_column($itens, 'nome'));
        $this->duracao_minutos = array_sum(array_column($itens, 'duracao_minutos'));
        $this->preco_centavos = array_sum(array_column($itens, 'preco_centavos'));
        $this->sinal_centavos = array_sum(array_column($itens, 'sinal_centavos'));
    }

    public function cobraSinal(): bool
    {
        return $this->sinal_centavos > 0;
    }

    /** @param non-empty-list<Servico> $servicos */
    public static function montar(array $servicos): Servico|self
    {
        if (count($servicos) === 1) {
            return $servicos[0];
        }
        $incluidos = [];
        $itens = [];
        foreach ($servicos as $servico) {
            $partes = $servico->componentes ?: [$servico->id];
            if ($servico->negocio_id !== $servicos[0]->negocio_id || ! $servico->ativo || array_intersect($partes, $incluidos)) {
                throw ValidationException::withMessages(['servico_id' => 'Seleção inválida ou com serviços repetidos em um combo.']);
            }
            $incluidos = array_merge($incluidos, $partes);
            $itens[] = [
                'id' => $servico->id, 'nome' => $servico->nome,
                'duracao_minutos' => $servico->duracao_minutos,
                'preco_centavos' => $servico->preco_centavos,
                'sinal_centavos' => $servico->cobraSinal() ? $servico->sinal_centavos : 0,
            ];
        }

        return new self($servicos[0]->negocio_id, $itens);
    }

    public static function profissionais(Servico|self $servico): Builder
    {
        $ids = $servico instanceof self ? array_column($servico->itens, 'id') : [$servico->id];

        return DB::table('profissional_servico')->select('profissional_id')
            ->whereIn('servico_id', $ids)->groupBy('profissional_id')
            ->havingRaw('COUNT(DISTINCT servico_id) = ?', [count($ids)]);
    }
}

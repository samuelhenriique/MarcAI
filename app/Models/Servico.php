<?php

namespace App\Models;

use App\Models\Concerns\PertenceAoNegocio;
use Database\Factories\ServicoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Um serviço que o negócio oferece, como "Corte masculino".
 *
 * Regras (ver docs/regras-de-negocio.md, seção 5):
 * - duração de 5 a 480 minutos, em múltiplos de 5;
 * - preço em centavos, zero significa gratuito;
 * - nunca é excluído, só desativado.
 *
 * @property int $id
 * @property int $negocio_id
 * @property string $nome
 * @property string|null $descricao
 * @property int $duracao_minutos
 * @property int $preco_centavos
 * @property bool $ativo
 * @property Carbon|null $criado_em
 * @property Carbon|null $atualizado_em
 */
#[Fillable(['negocio_id', 'nome', 'descricao', 'duracao_minutos', 'preco_centavos', 'ativo'])]
class Servico extends Model
{
    /** @use HasFactory<ServicoFactory> */
    use HasFactory, PertenceAoNegocio;

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = 'atualizado_em';

    public const DURACAO_MINIMA = 5;

    public const DURACAO_MAXIMA = 480;

    public const PASSO_DA_DURACAO = 5;

    protected $table = 'servicos';

    /** @var array<string, mixed> */
    protected $attributes = [
        'ativo' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'duracao_minutos' => 'integer',
            'preco_centavos' => 'integer',
            'ativo' => 'boolean',
        ];
    }

    /**
     * Profissionais que fazem este serviço.
     *
     * @return BelongsToMany<Profissional, $this>
     */
    public function profissionais(): BelongsToMany
    {
        return $this->belongsToMany(Profissional::class, 'profissional_servico');
    }

    /**
     * Só os serviços ativos (os que aparecem para o cliente).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ativos(Builder $query): void
    {
        $query->where('ativo', true);
    }

    /**
     * Preço no formato do formulário: 3550 vira "35,50".
     */
    public function precoParaFormulario(): string
    {
        return intdiv($this->preco_centavos, 100).','.str_pad((string) ($this->preco_centavos % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Converte o preço digitado ("35", "35,5", "35.50") para centavos, sem usar float.
     */
    public static function precoEmCentavos(string $preco): int
    {
        $partes = explode('.', str_replace(',', '.', trim($preco)), 2);

        return (int) $partes[0] * 100 + (int) str_pad($partes[1] ?? '0', 2, '0');
    }
}

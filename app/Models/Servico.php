<?php

namespace App\Models;

use App\Models\Concerns\PertenceAoNegocio;
use App\Services\MercadoPago\MercadoPago;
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
 * @property int $sinal_centavos
 * @property string|null $categoria
 * @property bool $destaque
 * @property list<int>|null $componentes
 * @property bool $ativo
 * @property Carbon|null $criado_em
 * @property Carbon|null $atualizado_em
 */
#[Fillable(['categoria', 'destaque', 'componentes', 'negocio_id', 'nome', 'descricao', 'duracao_minutos', 'preco_centavos', 'sinal_centavos', 'ativo'])]
class Servico extends Model
{
    /** @use HasFactory<ServicoFactory> */
    use HasFactory, PertenceAoNegocio;

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = 'atualizado_em';

    public const DURACAO_MINIMA = 5;

    public const DURACAO_MAXIMA = 480;

    public const PASSO_DA_DURACAO = 5;

    /** Menor sinal aceito, em centavos (o Mercado Pago recusa valores muito baixos). */
    public const SINAL_MINIMO = 100;

    protected $table = 'servicos';

    /** @var array<string, mixed> */
    protected $attributes = [
        'ativo' => true,
        'sinal_centavos' => 0,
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
            'sinal_centavos' => 'integer',
            'ativo' => 'boolean',
            'destaque' => 'boolean',
            'componentes' => 'array',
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
        return self::centavosParaFormulario($this->preco_centavos);
    }

    /**
     * Sinal no formato do formulário; vazio quando o serviço não cobra sinal.
     */
    public function sinalParaFormulario(): string
    {
        return $this->sinal_centavos > 0 ? self::centavosParaFormulario($this->sinal_centavos) : '';
    }

    /**
     * Se o cliente paga um sinal ao agendar (só quando o Mercado Pago está configurado).
     */
    public function cobraSinal(): bool
    {
        return $this->sinal_centavos > 0 && app(MercadoPago::class)->configurado();
    }

    private static function centavosParaFormulario(int $centavos): string
    {
        return intdiv($centavos, 100).','.str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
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

<?php

namespace App\Models;

use Database\Factories\NegocioFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Um estabelecimento que usa o MarcAI. Todos os dados do painel pertencem a um negócio.
 *
 * @property int $id
 * @property string $nome
 * @property string $slug
 * @property string|null $telefone
 * @property string $fuso_horario
 * @property int $antecedencia_minima_minutos
 * @property int $limite_dias_futuro
 * @property int $intervalo_horarios_minutos
 * @property int $prazo_alteracao_minutos
 * @property array<string, mixed>|null $configuracoes
 * @property Carbon|null $criado_em
 * @property Carbon|null $atualizado_em
 */
#[Fillable([
    'nome', 'slug', 'telefone', 'fuso_horario',
    'antecedencia_minima_minutos', 'limite_dias_futuro', 'intervalo_horarios_minutos',
    'prazo_alteracao_minutos', 'configuracoes',
])]
class Negocio extends Model
{
    /** @use HasFactory<NegocioFactory> */
    use HasFactory;

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = 'atualizado_em';

    /** Opções de antecedência mínima para agendar, em minutos (de "sem antecedência" a 2 dias). */
    public const ANTECEDENCIAS_MINIMAS = [0, 30, 60, 120, 240, 720, 1440, 2880];

    /** Opções de intervalo entre os horários oferecidos, em minutos. */
    public const INTERVALOS_DE_HORARIOS = [5, 10, 15, 20, 30, 60];

    /** Limite máximo de dias à frente para agendar. */
    public const LIMITE_DIAS_FUTURO_MAXIMO = 365;

    /** Opções de prazo para o cliente cancelar ou reagendar pelo link, em minutos antes do horário. */
    public const PRAZOS_DE_ALTERACAO = [0, 60, 120, 240, 720, 1440, 2880];

    protected $table = 'negocios';

    /**
     * Os mesmos valores padrão do banco, para o model novo já sair com eles.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'antecedencia_minima_minutos' => 120,
        'limite_dias_futuro' => 60,
        'intervalo_horarios_minutos' => 15,
        'prazo_alteracao_minutos' => 1440,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'antecedencia_minima_minutos' => 'integer',
            'limite_dias_futuro' => 'integer',
            'intervalo_horarios_minutos' => 'integer',
            'prazo_alteracao_minutos' => 'integer',
            'configuracoes' => 'array',
        ];
    }

    /**
     * @return HasMany<Usuario, $this>
     */
    public function usuarios(): HasMany
    {
        return $this->hasMany(Usuario::class);
    }

    /**
     * @return HasMany<Servico, $this>
     */
    public function servicos(): HasMany
    {
        return $this->hasMany(Servico::class);
    }

    /**
     * @return HasMany<Profissional, $this>
     */
    public function profissionais(): HasMany
    {
        return $this->hasMany(Profissional::class);
    }

    /** @return array{endereco: string|null, horario_funcionamento: string|null} */
    public function informacoesPublicas(): array
    {
        return [
            'endereco' => $this->configuracoes['endereco'] ?? null,
            'horario_funcionamento' => $this->configuracoes['horario_funcionamento'] ?? null,
        ];
    }

    /**
     * Gera um slug único a partir do nome, como "barbearia-do-joao" ou "barbearia-do-joao-2".
     */
    public static function slugUnicoPara(string $nome): string
    {
        $base = Str::slug($nome) ?: 'negocio';
        $slug = $base;

        for ($i = 2; static::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}

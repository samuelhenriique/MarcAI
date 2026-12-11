<?php

namespace App\Models;

use App\Models\Concerns\PertenceAoNegocio;
use Database\Factories\ProfissionalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Quem atende os clientes, como "João" da barbearia.
 *
 * Regras (ver docs/regras-de-negocio.md, seção 6):
 * - pode ou não estar ligado a um usuário do painel (o dono também pode atender);
 * - tem a sua própria lista de serviços;
 * - nunca é excluído, só desativado.
 *
 * @property int $id
 * @property int $negocio_id
 * @property int|null $usuario_id
 * @property string $nome
 * @property string|null $foto_caminho
 * @property bool $ativo
 * @property Carbon|null $criado_em
 * @property Carbon|null $atualizado_em
 * @property-read Usuario|null $usuario
 */
#[Fillable(['negocio_id', 'usuario_id', 'nome', 'foto_caminho', 'ativo'])]
class Profissional extends Model
{
    /** @use HasFactory<ProfissionalFactory> */
    use HasFactory, PertenceAoNegocio;

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = 'atualizado_em';

    /** Disco onde ficam as fotos. */
    public const DISCO_DAS_FOTOS = 'public';

    protected $table = 'profissionais';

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
            'ativo' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    /**
     * @return BelongsToMany<Servico, $this>
     */
    public function servicos(): BelongsToMany
    {
        return $this->belongsToMany(Servico::class, 'profissional_servico');
    }

    /**
     * Intervalos da semana em que atende.
     *
     * @return HasMany<HorarioAtendimento, $this>
     */
    public function horarios(): HasMany
    {
        return $this->hasMany(HorarioAtendimento::class);
    }

    /**
     * Folgas só deste profissional (os bloqueios do negócio inteiro ficam de fora).
     *
     * @return HasMany<Bloqueio, $this>
     */
    public function bloqueios(): HasMany
    {
        return $this->hasMany(Bloqueio::class);
    }

    /**
     * @return HasMany<Agendamento, $this>
     */
    public function agendamentos(): HasMany
    {
        return $this->hasMany(Agendamento::class);
    }

    /**
     * Só os profissionais ativos (os que aparecem para o cliente).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ativos(Builder $query): void
    {
        $query->where('ativo', true);
    }

    public function urlDaFoto(): ?string
    {
        return $this->foto_caminho
            ? Storage::disk(self::DISCO_DAS_FOTOS)->url($this->foto_caminho)
            : null;
    }
}

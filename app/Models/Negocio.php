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
 * @property array<string, mixed>|null $configuracoes
 * @property Carbon|null $criado_em
 * @property Carbon|null $atualizado_em
 */
#[Fillable(['nome', 'slug', 'telefone', 'fuso_horario', 'configuracoes'])]
class Negocio extends Model
{
    /** @use HasFactory<NegocioFactory> */
    use HasFactory;

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = 'atualizado_em';

    protected $table = 'negocios';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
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

<?php

namespace App\Models;

use App\Models\Concerns\PertenceAoNegocio;
use Database\Factories\ClienteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Quem agenda pela página pública, sem criar conta.
 *
 * Regras (ver docs/regras-de-negocio.md, seção 9):
 * - um registro por e-mail em cada negócio (o e-mail fica em minúsculas);
 * - ao agendar de novo, o nome e o telefone são atualizados com os dados mais recentes.
 *
 * @property int $id
 * @property int $negocio_id
 * @property string $nome
 * @property string $email
 * @property string $telefone
 * @property string|null $telegram_chat_id
 * @property Carbon|null $telegram_vinculado_em
 * @property Carbon|null $criado_em
 * @property Carbon|null $atualizado_em
 */
#[Fillable(['negocio_id', 'nome', 'email', 'telefone', 'telegram_chat_id', 'telegram_vinculado_em'])]
class Cliente extends Model
{
    /** @use HasFactory<ClienteFactory> */
    use HasFactory, PertenceAoNegocio;

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = 'atualizado_em';

    protected $table = 'clientes';

    /**
     * @var list<string>
     */
    protected $hidden = ['telegram_chat_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'telegram_vinculado_em' => 'datetime',
        ];
    }

    public function temTelegram(): bool
    {
        return $this->telegram_chat_id !== null;
    }

    /**
     * @return HasMany<Agendamento, $this>
     */
    public function agendamentos(): HasMany
    {
        return $this->hasMany(Agendamento::class);
    }

    /**
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $email) => Str::lower(trim($email)));
    }
}

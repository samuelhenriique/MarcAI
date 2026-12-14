<?php

namespace App\Models;

use Database\Factories\ContaGoogleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Conta Google conectada por um usuário do painel, para levar os agendamentos do
 * profissional dele para o Google Calendar (ver docs/regras-de-negocio.md, seção 11).
 *
 * Os tokens ficam criptografados no banco e nunca vão para as telas.
 *
 * @property int $id
 * @property int $usuario_id
 * @property string $email
 * @property string $access_token
 * @property string $refresh_token
 * @property Carbon $expira_em
 * @property string $calendario_id
 * @property Carbon|null $criado_em
 * @property Carbon|null $atualizado_em
 * @property-read Usuario $usuario
 */
#[Fillable(['usuario_id', 'email', 'access_token', 'refresh_token', 'expira_em', 'calendario_id'])]
class ContaGoogle extends Model
{
    /** @use HasFactory<ContaGoogleFactory> */
    use HasFactory;

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = 'atualizado_em';

    protected $table = 'contas_google';

    /** @var list<string> */
    protected $hidden = ['access_token', 'refresh_token'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'expira_em' => 'datetime',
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
     * A conta conectada pelo usuário ligado a este profissional, se houver.
     */
    public static function doProfissional(int $profissionalId): ?self
    {
        return self::query()
            ->whereIn('usuario_id', Profissional::withoutGlobalScopes()->whereKey($profissionalId)->whereNotNull('usuario_id')->select('usuario_id'))
            ->first();
    }
}

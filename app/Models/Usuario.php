<?php

namespace App\Models;

use App\Enums\PapelUsuario;
use Database\Factories\UsuarioFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;

/**
 * Pessoa que acessa o painel: o dono do negócio ou um profissional.
 *
 * As colunas two_factor_* ficam em inglês porque os nomes são fixos no Laravel Fortify.
 *
 * @property int $id
 * @property int $negocio_id
 * @property PapelUsuario $papel
 * @property-read Negocio $negocio
 * @property-read Profissional|null $profissional
 * @property-read ContaGoogle|null $contaGoogle
 * @property string $nome
 * @property string $email
 * @property Carbon|null $email_verificado_em
 * @property string $senha
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $token_lembrar
 * @property Carbon|null $criado_em
 * @property Carbon|null $atualizado_em
 */
#[Fillable(['negocio_id', 'papel', 'nome', 'email', 'senha'])]
#[Hidden(['senha', 'two_factor_secret', 'two_factor_recovery_codes', 'token_lembrar'])]
class Usuario extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UsuarioFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    public const CREATED_AT = 'criado_em';

    public const UPDATED_AT = 'atualizado_em';

    protected $table = 'usuarios';

    /** Coluna da senha usada pelo login do Laravel. */
    protected $authPasswordName = 'senha';

    /** Coluna do token "lembrar de mim". */
    protected $rememberTokenName = 'token_lembrar';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verificado_em' => 'datetime',
            'senha' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'papel' => PapelUsuario::class,
        ];
    }

    /**
     * @return BelongsTo<Negocio, $this>
     */
    public function negocio(): BelongsTo
    {
        return $this->belongsTo(Negocio::class);
    }

    /**
     * O cadastro de profissional deste usuário, se ele atende clientes.
     *
     * @return HasOne<Profissional, $this>
     */
    public function profissional(): HasOne
    {
        return $this->hasOne(Profissional::class);
    }

    /**
     * A conta Google que este usuário conectou para o Google Calendar.
     *
     * @return HasOne<ContaGoogle, $this>
     */
    public function contaGoogle(): HasOne
    {
        return $this->hasOne(ContaGoogle::class);
    }

    /**
     * O pacote de passkeys usa a coluna "user_id" fixa no código dele; sem isto o
     * Laravel deduziria "usuario_id" a partir do nome do model.
     *
     * @return HasMany<Passkey, Model>
     */
    public function passkeys(): HasMany
    {
        return self::passkeysDo($this);
    }

    /**
     * Monta a relação a partir de um Model genérico para bater com o tipo do
     * contrato PasskeyUser (HasMany<Passkey, Model>).
     *
     * @return HasMany<Passkey, Model>
     */
    private static function passkeysDo(Model $usuario): HasMany
    {
        return $usuario->hasMany(Passkeys::passkeyModel(), 'user_id');
    }

    public function ehDono(): bool
    {
        return $this->papel === PapelUsuario::Dono;
    }

    /*
     * Verificação de e-mail: o Laravel usa a coluna "email_verified_at" por padrão,
     * aqui ela se chama "email_verificado_em".
     */

    public function hasVerifiedEmail(): bool
    {
        return ! is_null($this->email_verificado_em);
    }

    public function markEmailAsVerified(): bool
    {
        return $this->forceFill([
            'email_verificado_em' => $this->freshTimestamp(),
        ])->save();
    }

    public function markEmailAsUnverified(): bool
    {
        return $this->forceFill([
            'email_verificado_em' => null,
        ])->save();
    }
}

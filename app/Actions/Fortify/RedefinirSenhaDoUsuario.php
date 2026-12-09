<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Models\Usuario;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class RedefinirSenhaDoUsuario implements ResetsUserPasswords
{
    use PasswordValidationRules;

    /**
     * Valida e grava a nova senha de quem esqueceu a anterior.
     *
     * @param  array<string, string>  $input
     */
    public function reset(Usuario $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        $user->forceFill([
            'senha' => $input['password'],
        ])->save();
    }
}

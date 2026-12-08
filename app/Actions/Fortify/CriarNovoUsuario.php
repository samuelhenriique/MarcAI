<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\PapelUsuario;
use App\Models\Negocio;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CriarNovoUsuario implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Valida o cadastro e cria o negócio junto com o seu dono.
     *
     * O campo da senha continua "password" porque é o nome que o Laravel Fortify
     * usa no login, na confirmação e na troca de senha.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): Usuario
    {
        Validator::make($input, [
            'nome_negocio' => ['required', 'string', 'max:255'],
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ], attributes: [
            'nome_negocio' => 'nome do negócio',
        ])->validate();

        return DB::transaction(function () use ($input) {
            $negocio = Negocio::create([
                'nome' => $input['nome_negocio'],
                'slug' => Negocio::slugUnicoPara($input['nome_negocio']),
            ]);

            return Usuario::create([
                'negocio_id' => $negocio->id,
                'papel' => PapelUsuario::Dono,
                'nome' => $input['nome'],
                'email' => $input['email'],
                'senha' => $input['password'],
            ]);
        });
    }
}

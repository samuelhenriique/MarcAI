<?php

namespace App\Policies;

use App\Models\Negocio;
use App\Models\Usuario;

class NegocioPolicy
{
    /**
     * Qualquer usuário do negócio pode ver os dados dele.
     */
    public function view(Usuario $usuario, Negocio $negocio): bool
    {
        return $usuario->negocio_id === $negocio->id;
    }

    /**
     * Só o dono altera as configurações do negócio.
     */
    public function update(Usuario $usuario, Negocio $negocio): bool
    {
        return $usuario->negocio_id === $negocio->id && $usuario->ehDono();
    }
}

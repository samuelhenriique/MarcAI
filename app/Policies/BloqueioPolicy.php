<?php

namespace App\Policies;

use App\Models\Bloqueio;
use App\Models\Usuario;

class BloqueioPolicy
{
    /**
     * Qualquer usuário do negócio vê os bloqueios.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Só o dono cadastra bloqueios.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->ehDono();
    }

    /**
     * Só o dono do mesmo negócio remove o bloqueio.
     */
    public function delete(Usuario $usuario, Bloqueio $bloqueio): bool
    {
        return $usuario->negocio_id === $bloqueio->negocio_id && $usuario->ehDono();
    }
}

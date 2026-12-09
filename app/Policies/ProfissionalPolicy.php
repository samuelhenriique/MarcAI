<?php

namespace App\Policies;

use App\Models\Profissional;
use App\Models\Usuario;

class ProfissionalPolicy
{
    /**
     * Qualquer usuário do negócio vê a lista de profissionais.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Só o dono cadastra profissionais.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->ehDono();
    }

    /**
     * Só o dono do mesmo negócio edita, desativa ou reativa o profissional.
     */
    public function update(Usuario $usuario, Profissional $profissional): bool
    {
        return $usuario->negocio_id === $profissional->negocio_id && $usuario->ehDono();
    }
}

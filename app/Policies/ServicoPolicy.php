<?php

namespace App\Policies;

use App\Models\Servico;
use App\Models\Usuario;

class ServicoPolicy
{
    /**
     * Qualquer usuário do negócio vê a lista de serviços.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Só o dono cadastra serviços.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->ehDono();
    }

    /**
     * Só o dono do mesmo negócio edita, desativa ou reativa o serviço.
     */
    public function update(Usuario $usuario, Servico $servico): bool
    {
        return $usuario->negocio_id === $servico->negocio_id && $usuario->ehDono();
    }
}

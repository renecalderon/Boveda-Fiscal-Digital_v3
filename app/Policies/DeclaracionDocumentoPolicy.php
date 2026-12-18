<?php

namespace App\Policies;

use App\Models\DeclaracionDocumento;
use App\Models\User;
use App\Services\Declaraciones\EmpresaAccesoService;
use Illuminate\Auth\Access\HandlesAuthorization;

class DeclaracionDocumentoPolicy
{
    use HandlesAuthorization;

    public function __construct(private EmpresaAccesoService $acceso)
    {
    }

    public function view(User $usuario, DeclaracionDocumento $documento): bool
    {
        return $usuario->can('declaraciones-sat-ver')
            && $this->acceso->puedeAccederEmpresa($usuario, $documento->empresa_id);
    }

    public function update(User $usuario, DeclaracionDocumento $documento): bool
    {
        return $usuario->can('declaraciones-sat-corregir')
            && $this->acceso->puedeAccederEmpresa($usuario, $documento->empresa_id);
    }
}

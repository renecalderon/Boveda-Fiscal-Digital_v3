<?php

namespace App\Policies;

use App\Models\AcuseCancelacion;
use App\Models\User;
use App\Services\EmpresaAccesoService;
use Illuminate\Auth\Access\HandlesAuthorization;

class AcuseCancelacionPolicy
{
    use HandlesAuthorization;

    public function __construct(private EmpresaAccesoService $acceso)
    {
    }

    public function download(User $usuario, AcuseCancelacion $acuse): bool
    {
        return $usuario->can('cancelaciones-acuses-descargar')
            && $this->acceso->puedeAccederEmpresa($usuario, $acuse->empresa_id);
    }
}

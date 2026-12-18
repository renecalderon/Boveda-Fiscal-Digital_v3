<?php

namespace App\Policies;

use App\Models\CancelacionRecibida;
use App\Models\User;
use App\Services\EmpresaAccesoService;
use Illuminate\Auth\Access\HandlesAuthorization;

class CancelacionRecibidaPolicy
{
    use HandlesAuthorization;

    public function __construct(private EmpresaAccesoService $acceso)
    {
    }

    public function download(User $usuario, CancelacionRecibida $recibida): bool
    {
        return $usuario->can('cancelaciones-acuses-descargar')
            && $this->acceso->puedeAccederRfc($usuario, $recibida->rfc_receptor);
    }
}

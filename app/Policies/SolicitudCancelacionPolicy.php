<?php

namespace App\Policies;

use App\Models\SolicitudCancelacion;
use App\Models\User;
use App\Services\EmpresaAccesoService;
use Illuminate\Auth\Access\HandlesAuthorization;

class SolicitudCancelacionPolicy
{
    use HandlesAuthorization;

    public function __construct(private EmpresaAccesoService $acceso)
    {
    }

    public function viewAny(User $usuario): bool
    {
        return $usuario->can('cancelaciones-consultar');
    }

    public function view(User $usuario, SolicitudCancelacion $solicitud): bool
    {
        return $this->viewAny($usuario)
            && $this->acceso->puedeAccederEmpresa($usuario, $solicitud->empresa_id);
    }

    public function create(User $usuario): bool
    {
        return $usuario->can('cancelaciones-solicitar');
    }

    public function createMassive(User $usuario): bool
    {
        return $usuario->can('cancelaciones-masivas');
    }

    public function viewPending(User $usuario): bool
    {
        return $usuario->can('cancelaciones-pendientes');
    }

    public function accept(User $usuario, SolicitudCancelacion $solicitud): bool
    {
        return $solicitud->direccion === SolicitudCancelacion::DIRECCION_RECIBIDA
            && $usuario->can('cancelaciones-recibidas-aceptar')
            && $this->acceso->puedeAccederEmpresa($usuario, $solicitud->empresa_id);
    }

    public function reject(User $usuario, SolicitudCancelacion $solicitud): bool
    {
        return $solicitud->direccion === SolicitudCancelacion::DIRECCION_RECIBIDA
            && $usuario->can('cancelaciones-recibidas-rechazar')
            && $this->acceso->puedeAccederEmpresa($usuario, $solicitud->empresa_id);
    }
}

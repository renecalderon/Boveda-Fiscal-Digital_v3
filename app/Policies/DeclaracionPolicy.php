<?php

namespace App\Policies;

use App\Models\Declaracion;
use App\Models\User;
use App\Services\Declaraciones\EmpresaAccesoService;
use Illuminate\Auth\Access\HandlesAuthorization;

class DeclaracionPolicy
{
    use HandlesAuthorization;

    public function __construct(private EmpresaAccesoService $acceso)
    {
    }

    public function viewAny(User $usuario): bool
    {
        return $usuario->can('declaraciones-sat-ver');
    }

    public function view(User $usuario, Declaracion $declaracion): bool
    {
        return $this->viewAny($usuario)
            && $this->acceso->puedeAccederEmpresa($usuario, $declaracion->empresa_id);
    }

    public function create(User $usuario): bool
    {
        return $usuario->can('declaraciones-sat-cargar');
    }

    public function update(User $usuario, Declaracion $declaracion): bool
    {
        return $usuario->can('declaraciones-sat-corregir')
            && $this->acceso->puedeAccederEmpresa($usuario, $declaracion->empresa_id);
    }

    public function validate(User $usuario, Declaracion $declaracion): bool
    {
        return $usuario->can('declaraciones-sat-validar')
            && $this->acceso->puedeAccederEmpresa($usuario, $declaracion->empresa_id);
    }

    public function export(User $usuario, Declaracion $declaracion): bool
    {
        return $usuario->can('declaraciones-sat-exportar')
            && $this->acceso->puedeAccederEmpresa($usuario, $declaracion->empresa_id);
    }
}

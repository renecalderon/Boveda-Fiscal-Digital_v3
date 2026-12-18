<?php

namespace App\Traits;

use App\Models\User;
use App\Services\Declaraciones\EmpresaAccesoService;

trait RestringeDeclaracionPorEmpresa
{
    public function scopeParaUsuario($query, User $usuario)
    {
        return $query->whereIn(
            'empresa_id',
            app(EmpresaAccesoService::class)->empresaIds($usuario)
        );
    }
}

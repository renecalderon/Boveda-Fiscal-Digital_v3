<?php

namespace App\Policies;

use App\Models\Novedad;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * Quién puede administrar novedades.
 *
 * Hoy delega en los permisos de Spatie, igual que el middleware de las rutas.
 * Existe como policy —y no sólo como middleware— para que después se puedan
 * agregar reglas con contexto (que un editor sólo toque las suyas, o las de su
 * empresa) sin repartir condiciones por los controladores.
 *
 * Consultar novedades no pasa por aquí: el popup y el historial son para
 * cualquier usuario autenticado.
 */
class NovedadPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('novedad-list');
    }

    public function view(User $user, Novedad $novedad): bool
    {
        return $user->can('novedad-list');
    }

    public function create(User $user): bool
    {
        return $user->can('novedad-create');
    }

    public function update(User $user, Novedad $novedad): bool
    {
        return $user->can('novedad-edit');
    }

    public function delete(User $user, Novedad $novedad): bool
    {
        return $user->can('novedad-delete');
    }

    /**
     * Duplicar es crear a partir de una existente: pide ambos permisos.
     */
    public function duplicate(User $user, Novedad $novedad): bool
    {
        return $user->can('novedad-create') && $user->can('novedad-list');
    }
}

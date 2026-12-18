<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Permisos del módulo "Notificaciones PLD":
 *   - pld-notificaciones-ver:          bandeja, detalle y descarga de adjuntos
 *   - pld-notificaciones-revisar:      cambiar el estado interno de revisión
 *   - pld-notificaciones-sincronizar:  lanzar la consulta al SPPLD (efecto legal)
 *   - pld-notificaciones-aviso:        recibir por correo el aviso de notificaciones
 *                                      nuevas (NO se asigna a ningún rol: se otorga
 *                                      explícitamente a quien deba recibirlo)
 *
 * php artisan db:seed --class=NotificacionesPldPermissionSeeder
 */
class NotificacionesPldPermissionSeeder extends Seeder
{
    public function run()
    {
        $sysadmin = Role::where('name', 'Sysadmin')->firstOrFail();

        foreach (['pld-notificaciones-ver', 'pld-notificaciones-revisar', 'pld-notificaciones-sincronizar'] as $permiso) {
            Permission::firstOrCreate(['name' => $permiso])->syncRoles([$sysadmin]);
        }

        Permission::firstOrCreate(['name' => 'pld-notificaciones-aviso']);
    }
}

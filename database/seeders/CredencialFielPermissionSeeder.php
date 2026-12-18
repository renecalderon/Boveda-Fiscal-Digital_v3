<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Permisos del módulo "Credenciales FIEL". Sólo Sysadmin: la e.firma es la
 * llave fiscal de la empresa y quien pueda cargarla o borrarla puede actuar
 * ante el SAT en su nombre.
 */
class CredencialFielPermissionSeeder extends Seeder
{
    public function run()
    {
        $sysadmin = Role::where('name', 'Sysadmin')->firstOrFail();

        $permisos = [
            'credencial-fiel-list',
            'credencial-fiel-create',
            'credencial-fiel-edit',
            'credencial-fiel-delete',
        ];

        foreach ($permisos as $name) {
            Permission::firstOrCreate(['name' => $name])->syncRoles([$sysadmin]);
        }
    }
}

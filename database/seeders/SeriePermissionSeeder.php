<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class SeriePermissionSeeder extends Seeder
{
    public function run()
    {
        $sysadmin = Role::where('name', 'Sysadmin')->firstOrFail();

        $permisos = [
            'serie-list', 'serie-create', 'serie-edit', 'serie-delete',
            'serie-tipo-list', 'serie-tipo-create', 'serie-tipo-edit', 'serie-tipo-delete',
        ];
        foreach ($permisos as $name) {
            Permission::firstOrCreate(['name' => $name])->syncRoles([$sysadmin]);
        }
    }
}

<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class ReporteRecibidasPermissionSeeder extends Seeder
{
    public function run()
    {
        $sysadmin = Role::where('name', 'Sysadmin')->firstOrFail();

        Permission::firstOrCreate(['name' => 'reporte-recibidas'])
            ->syncRoles([$sysadmin]);
    }
}

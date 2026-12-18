<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class ContabilidadElectronicaPermissionSeeder extends Seeder
{
    public function run()
    {
        $sysadmin = Role::where('name', 'Sysadmin')->firstOrFail();

        Permission::firstOrCreate(['name' => 'contabilidad-electronica'])
            ->syncRoles([$sysadmin]);
    }
}

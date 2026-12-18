<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AnalisisFiscalPermissionSeeder extends Seeder
{
    public function run()
    {
        $sysadmin = Role::where('name', 'Sysadmin')->firstOrFail();

        Permission::firstOrCreate(['name' => 'analisis-fiscal'])
            ->syncRoles([$sysadmin]);
    }
}

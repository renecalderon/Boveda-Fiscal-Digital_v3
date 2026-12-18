<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AnalisisPPDPermissionSeeder extends Seeder
{
    public function run()
    {
        $sysadmin = Role::where('name', 'Sysadmin')->first();

        Permission::firstOrCreate(['name' => 'analisis-ppd'])
            ->syncRoles($sysadmin ? [$sysadmin] : []);
    }
}

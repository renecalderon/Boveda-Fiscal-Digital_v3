<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PpdPendientesPermissionSeeder extends Seeder
{
    public function run()
    {
        $sysadmin = Role::where('name', 'Sysadmin')->first();

        Permission::firstOrCreate(['name' => 'ppd-pendientes'])
            ->syncRoles($sysadmin ? [$sysadmin] : []);
    }
}

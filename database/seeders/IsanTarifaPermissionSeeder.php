<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class IsanTarifaPermissionSeeder extends Seeder
{
    public function run()
    {
        $sysadmin = Role::where('name', 'Sysadmin')->firstOrFail();

        foreach (['isan-tarifa-list', 'isan-tarifa-create', 'isan-tarifa-edit', 'isan-tarifa-delete'] as $name) {
            Permission::firstOrCreate(['name' => $name])
                ->syncRoles([$sysadmin]);
        }
    }
}

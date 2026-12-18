<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class UmaPermissionSeeder extends Seeder
{
    public function run()
    {
        $sysadmin = Role::where('name', 'Sysadmin')->firstOrFail();

        foreach (['uma-list', 'uma-create', 'uma-edit', 'uma-delete'] as $name) {
            Permission::firstOrCreate(['name' => $name])
                ->syncRoles([$sysadmin]);
        }
    }
}

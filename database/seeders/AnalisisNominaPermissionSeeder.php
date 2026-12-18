<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AnalisisNominaPermissionSeeder extends Seeder
{
    public function run()
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::firstOrCreate(['name' => 'analisis-nomina']);

        $sysadmin = Role::where('name', 'Sysadmin')->first();
        if ($sysadmin) {
            $sysadmin->givePermissionTo($permission);
        }
    }
}

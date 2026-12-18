<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class ComplementosPagosRecibidasPermissionSeeder extends Seeder
{
    public function run()
    {
        $sysadmin = Role::where('name', 'Sysadmin')->firstOrFail();

        Permission::firstOrCreate(['name' => 'complementos-pagos-recibidas'])
            ->syncRoles([$sysadmin]);
    }
}

<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleTableSeeder extends Seeder
{
    public function run()
    {
        // Roles
        $sysadmin = Role::create(['name' => 'Sysadmin']); 

        // Permisos
        Permission::create(['name' => 'user-list'])->syncRoles([$sysadmin]);
        Permission::create(['name' => 'user-create'])->syncRoles([$sysadmin]);
        Permission::create(['name' => 'user-edit'])->syncRoles([$sysadmin]);
        Permission::create(['name' => 'user-delete'])->syncRoles([$sysadmin]);

        Permission::create(['name' => 'role-list'])->syncRoles([$sysadmin]);
        Permission::create(['name' => 'role-create'])->syncRoles([$sysadmin]);
        Permission::create(['name' => 'role-edit'])->syncRoles([$sysadmin]);
        Permission::create(['name' => 'role-delete'])->syncRoles([$sysadmin]);

        Permission::create(['name' => 'permission-list'])->syncRoles([$sysadmin]);
        Permission::create(['name' => 'permission-create'])->syncRoles([$sysadmin]);
        Permission::create(['name' => 'permission-edit'])->syncRoles([$sysadmin]);
        Permission::create(['name' => 'permission-delete'])->syncRoles([$sysadmin]);

        Permission::create(['name' => 'empresa-list'])->syncRoles([$sysadmin]);
        Permission::create(['name' => 'empresa-create'])->syncRoles([$sysadmin]);
        Permission::create(['name' => 'empresa-edit'])->syncRoles([$sysadmin]);
        Permission::create(['name' => 'empresa-delete'])->syncRoles([$sysadmin]);

        Permission::create(['name' => 'sucursal-list'])->syncRoles([$sysadmin]);
        Permission::create(['name' => 'sucursal-create'])->syncRoles([$sysadmin]);
        Permission::create(['name' => 'sucursal-edit'])->syncRoles([$sysadmin]);
        Permission::create(['name' => 'sucursal-delete'])->syncRoles([$sysadmin]);

        Permission::create(['name' => 'marca-list'])->syncRoles([$sysadmin]);
        Permission::create(['name' => 'marca-create'])->syncRoles([$sysadmin]);
        Permission::create(['name' => 'marca-edit'])->syncRoles([$sysadmin]);
        Permission::create(['name' => 'marca-delete'])->syncRoles([$sysadmin]);

    }
}

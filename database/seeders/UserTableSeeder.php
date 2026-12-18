<?php

namespace Database\Seeders;

use Hash;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Illuminate\Database\Seeder;

class UserTableSeeder extends Seeder
{
    public function run()
    {
        $user = User::create([
            'name' => 'Rene',
            'apellido_paterno' => 'Calderón',
            'apellido_materno' => 'M',
            'email' => 'renecalderon@gmail.com',
            'celular' => '744-131-8373',
            'telegram_id' => '18635916',
            'password' => Hash::make('password'),
            'active' => true
        ])->assignRole('Sysadmin');

        /* $role = Role::find(1);
        $permissions = Permission::pluck('id', 'id')->all();
        $role->syncPermissions($permissions);
        $user->assignRole([$role->id]); */

        //User::factory(200)->create();
    }
}

<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DeclaracionesSatPermissionSeeder extends Seeder
{
    protected array $permisos = [
        'declaraciones-sat-ver' => 'Consultar declaraciones y documentos de las empresas asignadas',
        'declaraciones-sat-cargar' => 'Cargar declaraciones, acuses y documentos relacionados',
        'declaraciones-sat-corregir' => 'Corregir datos extraídos y asociaciones de documentos',
        'declaraciones-sat-validar' => 'Validar información fiscal revisada',
        'declaraciones-sat-importar' => 'Ejecutar y consultar importaciones de directorios',
        'declaraciones-sat-exportar' => 'Exportar declaraciones y análisis a Excel',
    ];

    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permisos = collect(array_keys($this->permisos))
            ->map(fn (string $nombre) => Permission::firstOrCreate([
                'name' => $nombre,
                'guard_name' => 'web',
            ]));

        $sysadmin = Role::where('name', 'Sysadmin')->first();

        if ($sysadmin) {
            $sysadmin->givePermissionTo($permisos->all());
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $this->command?->info('Permisos del módulo Declaraciones SAT creados correctamente');
    }
}

<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class CancelacionesCfdiPermissionSeeder extends Seeder
{
    protected array $permisos = [
        'cancelaciones-consultar' => 'Consultar cancelaciones y expedientes de las empresas asignadas',
        'cancelaciones-solicitar' => 'Solicitar la cancelación individual de CFDI emitidos',
        'cancelaciones-masivas' => 'Solicitar cancelaciones masivas de CFDI emitidos',
        'cancelaciones-pendientes' => 'Consultar y dar seguimiento a solicitudes pendientes',
        'cancelaciones-recibidas-aceptar' => 'Aceptar solicitudes de cancelación recibidas',
        'cancelaciones-recibidas-rechazar' => 'Rechazar solicitudes de cancelación recibidas',
        'cancelaciones-acuses-descargar' => 'Descargar acuses de cancelación de empresas asignadas',
        'cancelaciones-configurar' => 'Administrar la configuración del módulo de cancelaciones',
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

        $this->command?->info('Permisos del módulo Cancelaciones CFDI creados correctamente');
    }
}

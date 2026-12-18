<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permisos del módulo de Novedades.
 *
 * Sólo cubren la administración: consultar las novedades —el aviso al entrar y
 * la pantalla "Qué hay de nuevo"— es para cualquier usuario autenticado, así
 * que no lleva permiso propio. De otro modo habría que dárselo a todos los
 * perfiles existentes para que el módulo sirviera de algo.
 */
class NovedadPermissionsSeeder extends Seeder
{
    /**
     * Permiso => para qué sirve. El comentario es el que se muestra en la
     * pantalla de permisos del sistema.
     *
     * @var array<string, string>
     */
    protected array $permisos = [
        'novedad-list'   => 'Entrar a la administración de novedades y ver el listado',
        'novedad-create' => 'Publicar novedades nuevas y duplicar las existentes',
        'novedad-edit'   => 'Editar novedades y activarlas o desactivarlas',
        'novedad-delete' => 'Eliminar novedades',
    ];

    public function run(): void
    {
        // Spatie resuelve los permisos contra una colección cacheada. Si el
        // proceso ya la cargó antes de que este seeder creara los permisos, la
        // asignación por nombre falla con "There is no permission named ...".
        // Se descarta la caché antes de tocar nada.
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permisos = collect(array_keys($this->permisos))
            ->map(fn (string $nombre) => Permission::firstOrCreate(
                ['name' => $nombre, 'guard_name' => 'web']
            ));

        // Se asignan a Sysadmin, que es quien reparte permisos desde la
        // pantalla de roles. Se pasan los modelos y no sus nombres: así la
        // asignación no vuelve a pasar por la búsqueda en la caché.
        $sysadmin = Role::where('name', 'Sysadmin')->first();

        if ($sysadmin) {
            $sysadmin->givePermissionTo($permisos->all());
        }

        // Y se vuelve a descartar, para que la aplicación lea los nuevos.
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $this->command->info('Permisos del módulo de Novedades creados correctamente');
    }
}

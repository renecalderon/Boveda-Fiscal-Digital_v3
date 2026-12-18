<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Tipos de serie base. Idempotente por `nombre`. Solo "Nuevos" aplica ISAN;
 * "Seminuevos" reclasifica y no paga ISAN.
 */
class SerieTiposSeeder extends Seeder
{
    public function run(): void
    {
        $tipos = [
            ['nombre' => 'Nuevos',      'aplica_isan' => true,  'es_seminuevo' => false, 'descripcion' => 'Venta de vehículos nuevos (paga ISAN)'],
            ['nombre' => 'Seminuevos',  'aplica_isan' => false, 'es_seminuevo' => true,  'descripcion' => 'Venta de seminuevos (no paga ISAN)'],
            ['nombre' => 'Refacciones', 'aplica_isan' => false, 'es_seminuevo' => false, 'descripcion' => 'Venta de refacciones'],
            ['nombre' => 'Servicio',    'aplica_isan' => false, 'es_seminuevo' => false, 'descripcion' => 'Servicio de taller'],
            ['nombre' => 'Otros',       'aplica_isan' => false, 'es_seminuevo' => false, 'descripcion' => 'Otros conceptos'],
        ];

        $now = now();
        foreach ($tipos as $t) {
            DB::table('serie_tipos')->updateOrInsert(
                ['nombre' => $t['nombre']],
                [
                    'aplica_isan'  => $t['aplica_isan'],
                    'es_seminuevo' => $t['es_seminuevo'],
                    'descripcion'  => $t['descripcion'],
                    'updated_at'   => $now,
                    'created_at'   => $now,
                ]
            );
        }
    }
}

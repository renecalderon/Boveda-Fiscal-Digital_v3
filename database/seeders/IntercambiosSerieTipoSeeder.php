<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Tipo de serie "Intercambios": ventas de unidades NUEVAS a otras agencias. No
 * pagan ISAN y NO se reclasifican a Seminuevos (quedan como Factura PUE/PPD).
 * Idempotente por `nombre`.
 */
class IntercambiosSerieTipoSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('serie_tipos')->updateOrInsert(
            ['nombre' => 'Intercambios'],
            [
                'aplica_isan'    => false,
                'es_seminuevo'   => false,
                'es_intercambio' => true,
                'descripcion'    => 'Venta de unidades nuevas a otras agencias (sin ISAN, no es seminuevo).',
                'updated_at'     => now(),
                'created_at'     => now(),
            ]
        );
    }
}

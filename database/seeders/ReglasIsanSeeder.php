<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Regla vigente: los vehículos híbridos y eléctricos (HEV/PHEV/EV/FCEV) están
 * exentos del ISAN — Art. 8, fracción IV de la Ley Federal del ISAN. Se siembra
 * la exención por ejercicio (2016 en adelante, sin fecha fin). Idempotente por
 * (ejercicio, tipo_propulsion). Cuando la legislación cambie, editar/agregar.
 */
class ReglasIsanSeeder extends Seeder
{
    public function run(): void
    {
        $exentas = ['HEV', 'PHEV', 'EV', 'FCEV'];
        $desde   = 2016;
        $hasta   = 2035;
        $fundamento = 'Art. 8, fracción IV, Ley Federal del ISAN (vehículos eléctricos e híbridos exentos).';

        $now = now();
        foreach (range($desde, $hasta) as $ejercicio) {
            foreach ($exentas as $prop) {
                DB::table('reglas_isan')->updateOrInsert(
                    ['ejercicio' => $ejercicio, 'tipo_propulsion' => $prop],
                    [
                        'aplica_isan'         => false,
                        'tiene_estimulo'      => false,
                        'porcentaje_estimulo' => null,
                        'fundamento_legal'    => $fundamento,
                        'fecha_inicio'        => $ejercicio . '-01-01',
                        'fecha_fin'           => null,
                        'updated_at'          => $now,
                        'created_at'          => $now,
                    ]
                );
            }
        }
    }
}

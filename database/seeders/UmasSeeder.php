<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Valores de la UMA por año y umbrales de la Ley Antilavado (LFPIORPI) en
 * número de UMAs. Idempotente: actualiza por año.
 *
 * Nota: 2014 y 2015 corresponden al salario mínimo (SMGVDF), vigente como
 * unidad de referencia antes de que existiera la UMA (reforma DOF 27-ene-2016).
 */
class UmasSeeder extends Seeder
{
    public function run(): void
    {
        $umas = [
            ['anio' => 2014, 'uma' => 67.29,  'fecha_inicio' => '2014-01-01', 'fecha_fin' => '2014-12-31', 'identificable' => 3210, 'reportable' => 6420],
            ['anio' => 2015, 'uma' => 70.10,  'fecha_inicio' => '2015-01-01', 'fecha_fin' => '2016-01-31', 'identificable' => 3210, 'reportable' => 6420],
            ['anio' => 2016, 'uma' => 73.04,  'fecha_inicio' => '2016-02-01', 'fecha_fin' => '2017-01-31', 'identificable' => 3210, 'reportable' => 6420],
            ['anio' => 2017, 'uma' => 75.49,  'fecha_inicio' => '2017-02-01', 'fecha_fin' => '2018-01-31', 'identificable' => 3210, 'reportable' => 6420],
            ['anio' => 2018, 'uma' => 80.60,  'fecha_inicio' => '2018-02-01', 'fecha_fin' => '2019-01-31', 'identificable' => 3210, 'reportable' => 6420],
            ['anio' => 2019, 'uma' => 84.49,  'fecha_inicio' => '2019-02-01', 'fecha_fin' => '2020-01-31', 'identificable' => 3210, 'reportable' => 6420],
            ['anio' => 2020, 'uma' => 86.88,  'fecha_inicio' => '2020-02-01', 'fecha_fin' => '2021-01-31', 'identificable' => 3210, 'reportable' => 6420],
            ['anio' => 2021, 'uma' => 89.62,  'fecha_inicio' => '2021-02-01', 'fecha_fin' => '2022-01-31', 'identificable' => 3210, 'reportable' => 6420],
            ['anio' => 2022, 'uma' => 96.22,  'fecha_inicio' => '2022-02-01', 'fecha_fin' => '2023-01-31', 'identificable' => 3210, 'reportable' => 6420],
            ['anio' => 2023, 'uma' => 103.74, 'fecha_inicio' => '2023-02-01', 'fecha_fin' => '2024-01-31', 'identificable' => 3210, 'reportable' => 6420],
            ['anio' => 2024, 'uma' => 108.57, 'fecha_inicio' => '2024-02-01', 'fecha_fin' => '2025-01-31', 'identificable' => 3210, 'reportable' => 6420],
            ['anio' => 2025, 'uma' => 113.14, 'fecha_inicio' => '2025-02-01', 'fecha_fin' => '2026-01-31', 'identificable' => 3210, 'reportable' => 6420],
            ['anio' => 2026, 'uma' => 117.31, 'fecha_inicio' => '2026-02-01', 'fecha_fin' => '2027-01-31', 'identificable' => 3210, 'reportable' => 6420],
        ];

        $now = now();
        foreach ($umas as $u) {
            DB::table('umas')->updateOrInsert(
                ['anio' => $u['anio']],
                [
                    'uma'           => $u['uma'],
                    'fecha_inicio'  => $u['fecha_inicio'],
                    'fecha_fin'     => $u['fecha_fin'],
                    'identificable' => $u['identificable'],
                    'reportable'    => $u['reportable'],
                    'updated_at'    => $now,
                    'created_at'    => $now,
                ]
            );
        }
    }
}

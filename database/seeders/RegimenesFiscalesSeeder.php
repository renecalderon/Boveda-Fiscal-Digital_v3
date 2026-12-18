<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo c_RegimenFiscal del SAT. Idempotente: actualiza por código.
 */
class RegimenesFiscalesSeeder extends Seeder
{
    public function run(): void
    {
        $regimenes = [
            ['codigo' => '601', 'descripcion' => 'General de Ley Personas Morales', 'fisica' => false, 'moral' => true],
            ['codigo' => '603', 'descripcion' => 'Personas Morales con Fines no Lucrativos', 'fisica' => false, 'moral' => true],
            ['codigo' => '605', 'descripcion' => 'Sueldos y Salarios e Ingresos Asimilados a Salarios', 'fisica' => true, 'moral' => false],
            ['codigo' => '606', 'descripcion' => 'Arrendamiento', 'fisica' => true, 'moral' => false],
            ['codigo' => '607', 'descripcion' => 'Régimen de Enajenación o Adquisición de Bienes', 'fisica' => true, 'moral' => false],
            ['codigo' => '608', 'descripcion' => 'Demás ingresos', 'fisica' => true, 'moral' => false],
            ['codigo' => '610', 'descripcion' => 'Residentes en el Extranjero sin Establecimiento Permanente', 'fisica' => true, 'moral' => true],
            ['codigo' => '611', 'descripcion' => 'Ingresos por Dividendos (socios y accionistas)', 'fisica' => true, 'moral' => false],
            ['codigo' => '612', 'descripcion' => 'Personas Físicas con Actividades Empresariales y Profesionales', 'fisica' => true, 'moral' => false],
            ['codigo' => '614', 'descripcion' => 'Ingresos por intereses', 'fisica' => true, 'moral' => false],
            ['codigo' => '615', 'descripcion' => 'Régimen de los ingresos por obtención de premios', 'fisica' => true, 'moral' => false],
            ['codigo' => '616', 'descripcion' => 'Sin obligaciones fiscales', 'fisica' => true, 'moral' => true],
            ['codigo' => '620', 'descripcion' => 'Sociedades Cooperativas de Producción que optan por diferir sus ingresos', 'fisica' => false, 'moral' => true],
            ['codigo' => '621', 'descripcion' => 'Incorporación Fiscal', 'fisica' => true, 'moral' => false],
            ['codigo' => '622', 'descripcion' => 'Actividades Agrícolas, Ganaderas, Silvícolas y Pesqueras', 'fisica' => true, 'moral' => true],
            ['codigo' => '623', 'descripcion' => 'Opcional para Grupos de Sociedades', 'fisica' => false, 'moral' => true],
            ['codigo' => '624', 'descripcion' => 'Coordinados', 'fisica' => false, 'moral' => true],
            ['codigo' => '625', 'descripcion' => 'Régimen de las Actividades Empresariales con ingresos a través de Plataformas Tecnológicas', 'fisica' => true, 'moral' => false],
            ['codigo' => '626', 'descripcion' => 'Régimen Simplificado de Confianza', 'fisica' => true, 'moral' => true],
        ];

        $now = now();
        foreach ($regimenes as $r) {
            DB::table('regimenes_fiscales')->updateOrInsert(
                ['codigo' => $r['codigo']],
                [
                    'descripcion' => $r['descripcion'],
                    'fisica'      => $r['fisica'],
                    'moral'       => $r['moral'],
                    'updated_at'  => $now,
                    'created_at'  => $now,
                ]
            );
        }
    }
}

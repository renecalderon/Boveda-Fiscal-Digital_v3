<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo c_UsoCFDI del SAT. Idempotente: actualiza por código.
 */
class UsosCfdiSeeder extends Seeder
{
    public function run(): void
    {
        $usosCfdi = [
            ['codigo' => 'G01', 'descripcion' => 'Adquisición de mercancías', 'fisica' => true, 'moral' => true],
            ['codigo' => 'G02', 'descripcion' => 'Devoluciones, descuentos o bonificaciones', 'fisica' => true, 'moral' => true],
            ['codigo' => 'G03', 'descripcion' => 'Gastos en general', 'fisica' => true, 'moral' => true],
            ['codigo' => 'I01', 'descripcion' => 'Construcciones', 'fisica' => true, 'moral' => true],
            ['codigo' => 'I02', 'descripcion' => 'Mobiliario y equipo de oficina por inversiones', 'fisica' => true, 'moral' => true],
            ['codigo' => 'I03', 'descripcion' => 'Equipo de transporte', 'fisica' => true, 'moral' => true],
            ['codigo' => 'I04', 'descripcion' => 'Equipo de cómputo y accesorios', 'fisica' => true, 'moral' => true],
            ['codigo' => 'I05', 'descripcion' => 'Dados, troqueles, moldes, matrices y herramental', 'fisica' => true, 'moral' => true],
            ['codigo' => 'I06', 'descripcion' => 'Comunicaciones telefónicas', 'fisica' => true, 'moral' => true],
            ['codigo' => 'I07', 'descripcion' => 'Comunicaciones satelitales', 'fisica' => true, 'moral' => true],
            ['codigo' => 'I08', 'descripcion' => 'Otra maquinaria y equipo', 'fisica' => true, 'moral' => true],
            ['codigo' => 'D01', 'descripcion' => 'Honorarios médicos, dentales y gastos hospitalarios', 'fisica' => true, 'moral' => false],
            ['codigo' => 'D02', 'descripcion' => 'Gastos médicos por incapacidad o discapacidad', 'fisica' => true, 'moral' => false],
            ['codigo' => 'D03', 'descripcion' => 'Gastos funerales', 'fisica' => true, 'moral' => false],
            ['codigo' => 'D04', 'descripcion' => 'Donativos', 'fisica' => true, 'moral' => false],
            ['codigo' => 'D05', 'descripcion' => 'Intereses reales efectivamente pagados por créditos hipotecarios (casa habitación)', 'fisica' => true, 'moral' => false],
            ['codigo' => 'D06', 'descripcion' => 'Aportaciones voluntarias al SAR', 'fisica' => true, 'moral' => false],
            ['codigo' => 'D07', 'descripcion' => 'Primas por seguros de gastos médicos', 'fisica' => true, 'moral' => false],
            ['codigo' => 'D08', 'descripcion' => 'Gastos de transportación escolar obligatoria', 'fisica' => true, 'moral' => false],
            ['codigo' => 'D09', 'descripcion' => 'Depósitos en cuentas para el ahorro, primas que tengan como base planes de pensiones', 'fisica' => true, 'moral' => false],
            ['codigo' => 'D10', 'descripcion' => 'Pagos por servicios educativos (colegiaturas)', 'fisica' => true, 'moral' => false],
            ['codigo' => 'S01', 'descripcion' => 'Sin efectos fiscales', 'fisica' => true, 'moral' => true],
            ['codigo' => 'CP01', 'descripcion' => 'Pagos', 'fisica' => true, 'moral' => true],
            ['codigo' => 'CN01', 'descripcion' => 'Nómina', 'fisica' => true, 'moral' => false],
            ['codigo' => 'P01', 'descripcion' => 'Por definir', 'fisica' => true, 'moral' => true],
        ];

        $now = now();
        foreach ($usosCfdi as $u) {
            DB::table('usos_cfdi')->updateOrInsert(
                ['codigo' => $u['codigo']],
                [
                    'descripcion' => $u['descripcion'],
                    'fisica'      => $u['fisica'],
                    'moral'       => $u['moral'],
                    'updated_at'  => $now,
                    'created_at'  => $now,
                ]
            );
        }
    }
}

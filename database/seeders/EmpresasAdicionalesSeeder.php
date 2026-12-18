<?php

namespace Database\Seeders;

use App\Models\Empresa;
use Illuminate\Database\Seeder;

class EmpresasAdicionalesSeeder extends Seeder
{
    /**
     * Empresas adicionales a las ya sembradas por EmpresaSeeder.
     * Cada registro se inserta sólo si su RFC aún no existe en la tabla
     * 'empresas', por lo que el seeder es idempotente y puede correrse
     * varias veces sin duplicar.
     */
    public function run()
    {
        $empresas = [
            ['rfc' => 'SCO940330H6A', 'razonsocial' => 'SERVICIOS CORPORATIVOS OTREBLA'],
            ['rfc' => 'SAA000911ET6', 'razonsocial' => 'SERVICIOS AEREOS'],
        ];

        foreach ($empresas as $empresa) {
            if (Empresa::where('rfc', $empresa['rfc'])->exists()) {
                $this->command->warn("Omitida (ya existe): {$empresa['rfc']} - {$empresa['razonsocial']}");
                continue;
            }

            // Continuar la numeración secuencial de codigo_empresa (EMPNNN).
            $siguiente = ((int) str_replace('EMP', '', (string) Empresa::max('codigo_empresa'))) + 1;

            Empresa::create([
                'rfc'                  => $empresa['rfc'],
                'razonsocial'          => $empresa['razonsocial'],
                'email_administrativo' => 'administrativo@alden.mx',
                'codigo_empresa'       => 'EMP' . str_pad($siguiente, 3, '0', STR_PAD_LEFT),
            ]);

            $this->command->info("Agregada: {$empresa['rfc']} - {$empresa['razonsocial']}");
        }
    }
}

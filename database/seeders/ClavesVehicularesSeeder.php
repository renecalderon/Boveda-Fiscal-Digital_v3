<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo de claves vehiculares del SAT — Anexo 15 COMPILADO (DOF 28/12/2025,
 * numeral "1. Registradas", ~19k claves acumuladas). Lee el JSON comprimido
 * database/catalogos/claves_vehiculares.json.gz (generado por
 * database/catalogos/anexo15_compilado_parser.php desde el PDF oficial) y hace
 * upsert por clave_vehicular, para recargarlo cuando el SAT publique cambios.
 */
class ClavesVehicularesSeeder extends Seeder
{
    public function run(): void
    {
        $ruta = database_path('catalogos/claves_vehiculares.json.gz');
        if (!is_file($ruta)) {
            $this->command->warn("No se encontró {$ruta}; se omite ClavesVehicularesSeeder.");
            return;
        }

        $registros = json_decode(gzdecode(file_get_contents($ruta)), true) ?: [];
        $now = now();
        $filas = [];
        foreach ($registros as $r) {
            $filas[] = [
                'clave_vehicular'        => $r['ClaveVehicular'],
                'empresa'                => $r['Empresa'] ?? null,
                'marca'                  => $r['Marca'] ?? null,
                'submarca'               => $r['SubMarca'] ?? null,
                'modelo'                 => $r['Modelo'] ?? null,
                'version'                => $r['Version'] ?? null,
                'descripcion_completa'   => $r['DescripcionCompleta'] ?? null,
                'motor'                  => $r['Motor'] ?? null,
                'cilindrada'             => $r['Cilindrada'] ?? null,
                'cilindros'              => $r['Cilindros'] ?? null,
                'transmision'            => $r['Transmision'] ?? null,
                'puertas'                => $r['Puertas'] ?? null,
                'tipo_propulsion'        => $r['TipoPropulsion'] ?? null,
                'es_gasolina'            => (int) ($r['EsGasolina'] ?? 0),
                'es_diesel'              => (int) ($r['EsDiesel'] ?? 0),
                'es_hibrido'             => (int) ($r['EsHibrido'] ?? 0),
                'es_hibrido_conectable'  => (int) ($r['EsHibridoConectable'] ?? 0),
                'es_electrico'           => (int) ($r['EsElectrico'] ?? 0),
                'es_hidrogeno'           => (int) ($r['EsHidrogeno'] ?? 0),
                'requiere_revision_isan' => (int) ($r['RequiereRevisionISAN'] ?? 0),
                'observaciones'          => $r['Observaciones'] ?? null,
                'updated_at'             => $now,
                'created_at'             => $now,
            ];
        }

        foreach (array_chunk($filas, 200) as $lote) {
            DB::table('catalogo_clave_vehicular')->upsert(
                $lote,
                ['clave_vehicular'],
                ['empresa', 'marca', 'submarca', 'modelo', 'version', 'descripcion_completa',
                 'motor', 'cilindrada', 'cilindros', 'transmision', 'puertas', 'tipo_propulsion',
                 'es_gasolina', 'es_diesel', 'es_hibrido', 'es_hibrido_conectable', 'es_electrico',
                 'es_hidrogeno', 'requiere_revision_isan', 'observaciones', 'updated_at']
            );
        }
    }
}

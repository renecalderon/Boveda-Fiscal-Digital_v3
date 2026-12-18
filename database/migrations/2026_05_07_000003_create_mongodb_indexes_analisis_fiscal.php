<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Config;
use App\Models\Empresa;

class CreateMongodbIndexesAnalisisFiscal extends Migration
{
    /**
     * Índices compuestos para optimizar las consultas de Análisis Fiscal.
     *
     * Ambas consultas (viewDashboard y exportarAlertas) filtran por:
     *   Equality  → rfc (emisor/receptor)
     *   Equality  → @tipodecomprobante ($in: I, E, P, N)
     *   Range     → @fecha ($gte / $lte)
     *
     * Regla ESR: Equality → Sort/Range al final.
     *
     * Colecciones afectadas (una base de datos por RFC):
     *   - EmitidasSAT  → { cfdi:emisor.@rfc, @tipodecomprobante, @fecha }
     *   - RecibidasSAT → { cfdi:receptor.@rfc, @tipodecomprobante, @fecha }
     *
     * Nota: Los índices anteriores (idx_rfc_emisor_fecha, idx_rfc_receptor_fecha_estadosat)
     * no incluyen @tipodecomprobante, por lo que MongoDB no puede usarlos para filtrar
     * el tipo en el index scan. Estos nuevos índices cubren el predicado completo.
     */
    public function up(): void
    {
        $rfcs = Empresa::pluck('rfc')->filter()->unique()->values();

        $indexEmitidas = [
            'key'  => [
                'comprobante.cfdi:emisor.@rfc'   => 1,
                'comprobante.@tipodecomprobante' => 1,
                'comprobante.@fecha'             => 1,
            ],
            'name' => 'idx_analisis_emisor_tipo_fecha',
        ];

        $indexRecibidas = [
            'key'  => [
                'comprobante.cfdi:receptor.@rfc' => 1,
                'comprobante.@tipodecomprobante' => 1,
                'comprobante.@fecha'             => 1,
            ],
            'name' => 'idx_analisis_receptor_tipo_fecha',
        ];

        $ok    = 0;
        $error = 0;

        foreach ($rfcs as $rfc) {
            try {
                Config::set('database.connections.mongodb.database', $rfc);
                app('db')->purge('mongodb');

                $db = app('db')->connection('mongodb')->getMongoDB();

                $db->selectCollection('EmitidasSAT')->createIndex(
                    $indexEmitidas['key'],
                    ['name' => $indexEmitidas['name'], 'background' => true]
                );

                $db->selectCollection('RecibidasSAT')->createIndex(
                    $indexRecibidas['key'],
                    ['name' => $indexRecibidas['name'], 'background' => true]
                );

                $ok++;
                echo "  ✓ {$rfc}\n";

            } catch (\Throwable $e) {
                $error++;
                echo "  ✗ {$rfc}: " . $e->getMessage() . "\n";
            }
        }

        echo "\nÍndices Análisis Fiscal aplicados: {$ok} bases OK, {$error} con error.\n";
    }

    public function down(): void
    {
        $rfcs = Empresa::pluck('rfc')->filter()->unique()->values();

        foreach ($rfcs as $rfc) {
            try {
                Config::set('database.connections.mongodb.database', $rfc);
                app('db')->purge('mongodb');

                $db = app('db')->connection('mongodb')->getMongoDB();

                $db->selectCollection('EmitidasSAT')->dropIndex('idx_analisis_emisor_tipo_fecha');
                $db->selectCollection('RecibidasSAT')->dropIndex('idx_analisis_receptor_tipo_fecha');

            } catch (\Throwable $e) {
                // Ignorar si el índice ya no existe
            }
        }
    }
}

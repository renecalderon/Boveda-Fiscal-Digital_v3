<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Config;
use App\Models\Empresa;

class CreateMongodbIndexesAnalisisPpd extends Migration
{
    /**
     * Índice compuesto para optimizar obtenerFacturasPPD() en AnalisisPPDController
     * cuando tipo_analisis = 'emitidas'.
     *
     * Colección: EmitidasSAT (una base de datos por RFC de empresa)
     *
     * Query que se optimiza:
     *   Emitida::where([
     *     'comprobante.cfdi:emisor.@rfc'  => $rfc,  // equality
     *     'comprobante.@tipodecomprobante' => 'I',   // equality
     *     'comprobante.@metodopago'        => 'PPD', // equality
     *     'comprobante.@fecha'             => range, // range + sort
     *   ])->orderBy('comprobante.@fecha', 'asc')
     *
     * Regla ESR: los 3 campos de igualdad primero, fecha al final
     * (cubre simultáneamente el rango y el ORDER BY → no SORT stage).
     *
     * Nota: el índice equivalente para RecibidasSAT
     * (idx_ppd_receptor_tipo_metodo_fecha) ya existe en la migración
     * 2026_05_07_000002_create_mongodb_indexes_ppd_pendientes.php.
     *
     * Las otras dos consultas del controlador (obtenerComplementos y
     * obtenerNotasCredito) ya están cubiertas por los índices creados en
     * 2026_05_07_000003_create_mongodb_indexes_analisis_fiscal.php.
     */
    public function up(): void
    {
        $rfcs = Empresa::pluck('rfc')->filter()->unique()->values();

        $indexKey  = [
            'comprobante.cfdi:emisor.@rfc'   => 1,
            'comprobante.@tipodecomprobante' => 1,
            'comprobante.@metodopago'        => 1,
            'comprobante.@fecha'             => 1,
        ];
        $indexName = 'idx_ppd_emisor_tipo_metodo_fecha';

        $ok    = 0;
        $error = 0;

        foreach ($rfcs as $rfc) {
            try {
                Config::set('database.connections.mongodb.database', $rfc);
                app('db')->purge('mongodb');

                app('db')->connection('mongodb')
                    ->getMongoDB()
                    ->selectCollection('EmitidasSAT')
                    ->createIndex($indexKey, ['name' => $indexName, 'background' => true]);

                $ok++;
                echo "  ✓ {$rfc}\n";

            } catch (\Throwable $e) {
                $error++;
                echo "  ✗ {$rfc}: " . $e->getMessage() . "\n";
            }
        }

        echo "\nÍndice PPD EmitidasSAT aplicado: {$ok} bases OK, {$error} con error.\n";
    }

    public function down(): void
    {
        $rfcs = Empresa::pluck('rfc')->filter()->unique()->values();

        foreach ($rfcs as $rfc) {
            try {
                Config::set('database.connections.mongodb.database', $rfc);
                app('db')->purge('mongodb');

                app('db')->connection('mongodb')
                    ->getMongoDB()
                    ->selectCollection('EmitidasSAT')
                    ->dropIndex('idx_ppd_emisor_tipo_metodo_fecha');

            } catch (\Throwable) {
                // El índice puede no existir en esta base — ignorar
            }
        }
    }
}

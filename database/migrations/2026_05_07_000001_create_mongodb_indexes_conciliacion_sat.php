<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Config;
use App\Models\Empresa;

class CreateMongodbIndexesConciliacionSat extends Migration
{
    /**
     * Índices compuestos para optimizar las consultas de Conciliación SAT.
     *
     * Colecciones afectadas por RFC (una base de datos por RFC):
     *   - EmitidasSAT        → índice compuesto rfc + fecha
     *   - RecibidasSAT       → índice compuesto rfc + fecha + estadosat
     *   - EmitidasSATMetadata  → índice compuesto rfc + fecha
     *   - RecibidasSATMetadata → índice compuesto rfc + fecha + estatus
     */
    public function up(): void
    {
        $rfcs = Empresa::pluck('rfc')->filter()->unique()->values();

        $indexesXmlEmitidas = [
            'key'  => ['comprobante.cfdi:emisor.@rfc' => 1, 'comprobante.@fecha' => 1],
            'name' => 'idx_rfc_emisor_fecha',
        ];

        $indexesXmlRecibidas = [
            'key'  => ['comprobante.cfdi:receptor.@rfc' => 1, 'comprobante.@fecha' => 1, '@estadosat' => 1],
            'name' => 'idx_rfc_receptor_fecha_estadosat',
        ];

        $indexesMetaEmitidas = [
            'key'  => ['RfcEmisor' => 1, 'FechaEmision' => 1],
            'name' => 'idx_rfcemisor_fechaemision',
        ];

        $indexesMetaRecibidas = [
            'key'  => ['RfcReceptor' => 1, 'FechaEmision' => 1, 'Estatus' => 1],
            'name' => 'idx_rfcreceptor_fechaemision_estatus',
        ];

        $ok    = 0;
        $error = 0;

        foreach ($rfcs as $rfc) {
            try {
                Config::set('database.connections.mongodb.database', $rfc);
                app('db')->purge('mongodb');

                $db = app('db')->connection('mongodb')->getMongoDB();

                $db->selectCollection('EmitidasSAT')->createIndex(
                    $indexesXmlEmitidas['key'],
                    ['name' => $indexesXmlEmitidas['name'], 'background' => true]
                );

                $db->selectCollection('RecibidasSAT')->createIndex(
                    $indexesXmlRecibidas['key'],
                    ['name' => $indexesXmlRecibidas['name'], 'background' => true]
                );

                $db->selectCollection('EmitidasSATMetadata')->createIndex(
                    $indexesMetaEmitidas['key'],
                    ['name' => $indexesMetaEmitidas['name'], 'background' => true]
                );

                $db->selectCollection('RecibidasSATMetadata')->createIndex(
                    $indexesMetaRecibidas['key'],
                    ['name' => $indexesMetaRecibidas['name'], 'background' => true]
                );

                $ok++;
                echo "  ✓ {$rfc}\n";

            } catch (\Throwable $e) {
                $error++;
                echo "  ✗ {$rfc}: " . $e->getMessage() . "\n";
            }
        }

        echo "\nÍndices aplicados: {$ok} bases OK, {$error} con error.\n";
    }

    public function down(): void
    {
        $rfcs = Empresa::pluck('rfc')->filter()->unique()->values();

        $collections = [
            'EmitidasSAT'          => 'idx_rfc_emisor_fecha',
            'RecibidasSAT'         => 'idx_rfc_receptor_fecha_estadosat',
            'EmitidasSATMetadata'  => 'idx_rfcemisor_fechaemision',
            'RecibidasSATMetadata' => 'idx_rfcreceptor_fechaemision_estatus',
        ];

        foreach ($rfcs as $rfc) {
            try {
                Config::set('database.connections.mongodb.database', $rfc);
                app('db')->purge('mongodb');

                $db = app('db')->connection('mongodb')->getMongoDB();

                foreach ($collections as $collection => $indexName) {
                    try {
                        $db->selectCollection($collection)->dropIndex($indexName);
                    } catch (\Throwable) {
                        // El índice puede no existir en esta base — ignorar
                    }
                }
            } catch (\Throwable $e) {
                echo "  ✗ {$rfc}: " . $e->getMessage() . "\n";
            }
        }
    }
}

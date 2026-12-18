<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Config;
use App\Models\Empresa;

class CreateMongodbIndexesPpdPendientes extends Migration
{
    /**
     * Índice compuesto para optimizar la consulta del módulo PPD Pendientes.
     *
     * Colección: RecibidasSAT (una base de datos por RFC de empresa)
     *
     * Query que se optimiza:
     *   where([
     *     'comprobante.cfdi:receptor.@rfc'  => $rfc,  // equality
     *     'comprobante.@tipodecomprobante'   => 'I',   // equality
     *     'comprobante.@metodopago'          => 'PPD', // equality
     *     'comprobante.@fecha'               => range, // range + sort
     *   ])->orderBy('comprobante.@fecha', 'asc')
     *
     * Orden ESR: Equality → Sort/Range → los 3 campos de igualdad primero,
     * la fecha al final (actúa como rango y como clave de ordenamiento).
     */
    public function up(): void
    {
        $rfcs = Empresa::pluck('rfc')->filter()->unique()->values();

        $indexKey  = [
            'comprobante.cfdi:receptor.@rfc'  => 1,
            'comprobante.@tipodecomprobante'   => 1,
            'comprobante.@metodopago'          => 1,
            'comprobante.@fecha'               => 1,
        ];
        $indexName = 'idx_ppd_receptor_tipo_metodo_fecha';

        $ok    = 0;
        $error = 0;

        foreach ($rfcs as $rfc) {
            try {
                Config::set('database.connections.mongodb.database', $rfc);
                app('db')->purge('mongodb');

                app('db')->connection('mongodb')
                    ->getMongoDB()
                    ->selectCollection('RecibidasSAT')
                    ->createIndex($indexKey, ['name' => $indexName, 'background' => true]);

                $ok++;
                echo "  ✓ {$rfc}\n";

            } catch (\Throwable $e) {
                $error++;
                echo "  ✗ {$rfc}: " . $e->getMessage() . "\n";
            }
        }

        echo "\nÍndices PPD aplicados: {$ok} bases OK, {$error} con error.\n";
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
                    ->selectCollection('RecibidasSAT')
                    ->dropIndex('idx_ppd_receptor_tipo_metodo_fecha');

            } catch (\Throwable) {
                // El índice puede no existir en esta base — ignorar
            }
        }
    }
}

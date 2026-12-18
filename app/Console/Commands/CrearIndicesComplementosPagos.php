<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use MongoDB\Driver\Exception\Exception as MongoException;

class CrearIndicesComplementosPagos extends Command
{
    protected $signature = 'mongo:indices-complementos
                            {--db= : Limitar a una sola base de datos (RFC)}
                            {--drop : Elimina los índices antes de recrearlos}';

    protected $description = 'Crea índices en EmitidasSAT y RecibidasSAT de todas las bases Mongo para agilizar los reportes de complementos de pago';

    /**
     * Definición de índices por colección.
     * La ruta del RFC cambia: en EmitidasSAT el RFC propio es el emisor; en RecibidasSAT, el receptor.
     */
    private function indicesPara(string $rfcPath): array
    {
        $tipo      = 'comprobante.@tipodecomprobante';
        $fecha     = 'comprobante.@fecha';
        $fechaPag20 = 'comprobante.cfdi:complemento.pago20:pagos.pago20:pago.@fechapago';
        $fechaPag10 = 'comprobante.cfdi:complemento.pago10:pagos.pago10:pago.@fechapago';

        return [
            // Filtro por fecha de emisión (modo por defecto del reporte)
            ['name' => 'cpp_rfc_tipo_fecha',    'key' => [$rfcPath => 1, $tipo => 1, $fecha => 1]],
            // Filtro por @fechapago (Pagos 2.0)
            ['name' => 'cpp_rfc_tipo_fpago20',  'key' => [$rfcPath => 1, $tipo => 1, $fechaPag20 => 1]],
            // Filtro por @fechapago (Pagos 1.0 - legado)
            ['name' => 'cpp_rfc_tipo_fpago10',  'key' => [$rfcPath => 1, $tipo => 1, $fechaPag10 => 1]],
        ];
    }

    public function handle(): int
    {
        $client = DB::connection('mongodb')->getClient();

        $colecciones = [
            'EmitidasSAT'  => 'comprobante.cfdi:emisor.@rfc',
            'RecibidasSAT' => 'comprobante.cfdi:receptor.@rfc',
        ];

        $soloDb = $this->option('db') ? strtoupper(trim($this->option('db'))) : null;
        $drop   = (bool) $this->option('drop');

        // Listar bases de datos (cada RFC es una base). Se omiten las del sistema.
        try {
            $bases = collect($client->listDatabaseNames())
                ->reject(fn ($name) => in_array($name, ['admin', 'local', 'config'], true))
                ->when($soloDb, fn ($c) => $c->filter(fn ($n) => strtoupper($n) === $soloDb))
                ->values();
        } catch (\Throwable $e) {
            $this->error('No se pudieron listar las bases de datos: ' . $e->getMessage());
            return self::FAILURE;
        }

        if ($bases->isEmpty()) {
            $this->warn('No se encontraron bases de datos que procesar.');
            return self::SUCCESS;
        }

        $this->info("Procesando {$bases->count()} base(s) de datos...");
        $totalCreados    = 0;
        $totalExistentes = 0;
        $totalErrores    = 0;

        foreach ($bases as $dbName) {
            $database = $client->getDatabase($dbName);

            // Colecciones existentes en esta base (para no crear colecciones vacías)
            try {
                $existentes = collect($database->listCollectionNames())->all();
            } catch (\Throwable $e) {
                $this->error("  [{$dbName}] Error al listar colecciones: " . $e->getMessage());
                $totalErrores++;
                continue;
            }

            foreach ($colecciones as $coleccion => $rfcPath) {
                if (!in_array($coleccion, $existentes, true)) {
                    continue; // la base no tiene esta colección
                }

                $collection = $database->getCollection($coleccion);

                foreach ($this->indicesPara($rfcPath) as $idx) {
                    try {
                        if ($drop) {
                            try { $collection->dropIndex($idx['name']); } catch (\Throwable $e) { /* no existía */ }
                        }

                        $collection->createIndex($idx['key'], ['name' => $idx['name']]);
                        $totalCreados++;
                        $this->line("  <info>✓</info> {$dbName}.{$coleccion} → {$idx['name']}");
                    } catch (MongoException | \Throwable $e) {
                        // Códigos 85/86: ya existe un índice con la misma clave (posiblemente con otro nombre). Es benigno.
                        if (in_array($e->getCode(), [85, 86], true) || stripos($e->getMessage(), 'already exists') !== false) {
                            $totalExistentes++;
                            $this->line("  <comment>=</comment> {$dbName}.{$coleccion} → {$idx['name']} (ya existe)");
                        } else {
                            $totalErrores++;
                            $this->error("  ✗ {$dbName}.{$coleccion} → {$idx['name']}: " . $e->getMessage());
                        }
                    }
                }
            }
        }

        $this->newLine();
        $this->info("Creados: {$totalCreados} | Ya existían: {$totalExistentes}" . ($totalErrores ? " | Errores: {$totalErrores}" : ''));

        return $totalErrores ? self::FAILURE : self::SUCCESS;
    }
}

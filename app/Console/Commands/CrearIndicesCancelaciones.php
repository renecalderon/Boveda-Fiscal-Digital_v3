<?php

namespace App\Console\Commands;

use App\Services\Cancelaciones\CancelacionesSchema;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CrearIndicesCancelaciones extends Command
{
    protected $signature = 'cancelaciones:indices';

    protected $description = 'Crea los índices centrales del módulo Cancelaciones CFDI';

    public function handle(): int
    {
        $conexion = 'mongodb_cancelaciones';
        $database = config("database.connections.{$conexion}.database");

        if (!is_string($database) || trim($database) === '') {
            $this->error('MONGO_CANCELACIONES_DATABASE no está configurado.');

            return self::FAILURE;
        }

        $mongo = DB::connection($conexion)->getClient()->getDatabase($database);
        $errores = 0;

        foreach (CancelacionesSchema::indices() as $coleccion => $indices) {
            foreach ($indices as $indice) {
                $opciones = ['name' => $indice['name']];

                foreach (['unique', 'sparse'] as $opcion) {
                    if ($indice[$opcion] ?? false) {
                        $opciones[$opcion] = true;
                    }
                }

                try {
                    $mongo->getCollection($coleccion)->createIndex($indice['key'], $opciones);
                    $this->line("{$coleccion}: {$indice['name']}");
                } catch (\Throwable $e) {
                    $errores++;
                    $this->error("{$coleccion}: {$indice['name']}: {$e->getMessage()}");
                }
            }
        }

        if ($errores > 0) {
            $this->error("No se pudieron crear {$errores} índice(s).");

            return self::FAILURE;
        }

        $this->info('Índices de Cancelaciones CFDI verificados correctamente.');

        return self::SUCCESS;
    }
}

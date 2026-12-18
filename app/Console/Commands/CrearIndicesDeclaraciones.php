<?php

namespace App\Console\Commands;

use App\Services\Declaraciones\DeclaracionesSchema;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CrearIndicesDeclaraciones extends Command
{
    protected $signature = 'declaraciones:indices';

    protected $description = 'Crea los índices de las colecciones del módulo Declaraciones SAT';

    public function handle(): int
    {
        $database = config('database.connections.mongodb.database');

        if (!is_string($database) || trim($database) === '') {
            $this->error('MONGO_DB_DATABASE no está configurado.');

            return self::FAILURE;
        }

        $mongo = DB::connection('mongodb')->getClient()->getDatabase($database);
        $errores = 0;

        foreach (DeclaracionesSchema::indices() as $coleccion => $indices) {
            foreach ($indices as $indice) {
                $opciones = ['name' => $indice['name']];

                if ($indice['unique'] ?? false) {
                    $opciones['unique'] = true;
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

        $this->info('Índices de Declaraciones SAT verificados correctamente.');

        return self::SUCCESS;
    }
}

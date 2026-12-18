<?php

namespace App\Console\Commands;

use App\Jobs\ExtraerTextoDeclaracionJob;
use App\Models\DeclaracionDocumento;
use Illuminate\Console\Command;

class ReprocesarDeclaraciones extends Command
{
    protected $signature = 'declaraciones:reprocesar {documento? : ID del documento} {--errores : Encola todos los documentos con error}';

    protected $description = 'Vuelve a encolar la extracción sin modificar los PDF originales ni borrar el historial';

    public function handle(): int
    {
        $id = $this->argument('documento');
        if ($id) {
            $documentos = DeclaracionDocumento::where('_id', $id)->get();
            if ($documentos->isEmpty()) {
                $this->error('El documento no existe.');

                return self::FAILURE;
            }
        } elseif ($this->option('errores')) {
            $documentos = DeclaracionDocumento::where('estado_procesamiento', DeclaracionDocumento::PROCESAMIENTO_ERROR)->get();
        } else {
            $this->error('Indique un ID de documento o use --errores.');

            return self::INVALID;
        }

        foreach ($documentos as $documento) {
            ExtraerTextoDeclaracionJob::dispatch($documento->id);
            $this->line("Encolado: {$documento->id} — {$documento->nombre_original}");
        }
        $this->info("Documentos encolados: {$documentos->count()}.");

        return self::SUCCESS;
    }
}

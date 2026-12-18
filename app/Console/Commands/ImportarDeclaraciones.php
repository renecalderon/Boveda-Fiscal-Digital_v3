<?php

namespace App\Console\Commands;

use App\Services\Declaraciones\DeclaracionesImportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ImportarDeclaraciones extends Command
{
    protected $signature = 'declaraciones:importar {--origen= : Importa únicamente el origen con este nombre}';

    protected $description = 'Importa PDF de declaraciones desde los directorios configurados y encola su procesamiento';

    public function handle(DeclaracionesImportService $importador): int
    {
        $lock = Cache::lock(
            'declaraciones-importar',
            (int) config('declaraciones.importacion.lock_seconds', 3600)
        );

        if (!$lock->get()) {
            $this->warn('Ya existe una importación de declaraciones en ejecución.');

            return self::SUCCESS;
        }

        try {
            $importaciones = $importador->importar($this->option('origen'));
            if ($importaciones === []) {
                $this->warn('No hay orígenes habilitados que coincidan con la selección.');

                return self::SUCCESS;
            }

            foreach ($importaciones as $importacion) {
                $estadisticas = $importacion->estadisticas;
                $this->info("{$importacion->origen}: {$estadisticas['archivos_encontrados']} encontrados, {$estadisticas['archivos_importados']} importados, {$estadisticas['archivos_duplicados']} duplicados, {$estadisticas['archivos_rechazados']} rechazados.");
                foreach ($importacion->errores as $error) {
                    $this->error(($error['archivo'] ?? $importacion->directorio) . ': ' . $error['error']);
                }
            }

            return collect($importaciones)->contains(fn ($importacion) => $importacion->errores !== [])
                ? self::FAILURE
                : self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}

<?php

namespace App\Console\Commands;

use App\Models\DeclaracionDocumento;
use App\Services\Declaraciones\DeclaracionesStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

class VerificarIntegridadDeclaraciones extends Command
{
    protected $signature = 'declaraciones:integridad {--sha256 : Verifica también el contenido y no solo las rutas}';

    protected $description = 'Verifica originales y textos derivados de Declaraciones SAT';

    public function handle(DeclaracionesStorage $almacenamiento): int
    {
        $errores = 0;
        $revisados = 0;

        DeclaracionDocumento::orderBy('_id')->chunk(100, function ($documentos) use ($almacenamiento, &$errores, &$revisados) {
            foreach ($documentos as $documento) {
                $revisados++;
                try {
                    if (!Storage::disk($documento->storage_disk)->exists($documento->storage_path)) {
                        throw new \RuntimeException('Falta el PDF original.');
                    }
                    if ($documento->texto_storage_path && !Storage::disk($documento->storage_disk)->exists($documento->texto_storage_path)) {
                        throw new \RuntimeException('Falta el texto derivado.');
                    }
                    if ($this->option('sha256') && !hash_equals($documento->sha256, hash('sha256', $almacenamiento->leer($documento)))) {
                        throw new \RuntimeException('La huella SHA-256 del original no coincide.');
                    }
                    if ($this->option('sha256') && $documento->texto_storage_path && !hash_equals($documento->texto_sha256, hash('sha256', $almacenamiento->leerTexto($documento)))) {
                        throw new \RuntimeException('La huella SHA-256 del texto no coincide.');
                    }
                } catch (Throwable $e) {
                    $errores++;
                    $this->error("{$documento->id}: {$e->getMessage()}");
                }
            }
        });

        $this->info("Documentos revisados: {$revisados}; errores: {$errores}.");

        return $errores === 0 ? self::SUCCESS : self::FAILURE;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\DeclaracionDocumento;
use Illuminate\Console\Command;

class RevisarDeclaracionesPendientes extends Command
{
    protected $signature = 'declaraciones:pendientes';

    protected $description = 'Lista documentos pendientes de procesamiento o revisión sin modificar sus datos';

    public function handle(): int
    {
        $documentos = DeclaracionDocumento::whereIn('estado_procesamiento', [
            DeclaracionDocumento::PROCESAMIENTO_PENDIENTE,
            DeclaracionDocumento::PROCESAMIENTO_PENDIENTE_REVISION,
            DeclaracionDocumento::PROCESAMIENTO_ERROR,
        ])->orderBy('created_at')->get();

        $this->table(['ID', 'Empresa', 'Documento', 'Estado', 'Campos pendientes / errores'], $documentos->map(fn ($documento) => [
            $documento->id,
            $documento->empresa_id,
            $documento->nombre_original,
            $documento->estado_procesamiento,
            implode('; ', array_merge(
                $documento->procesamiento['campos_pendientes'] ?? [],
                $documento->procesamiento['errores'] ?? []
            )),
        ]));
        $this->info("Documentos pendientes: {$documentos->count()}.");

        return self::SUCCESS;
    }
}

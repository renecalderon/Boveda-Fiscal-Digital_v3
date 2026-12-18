<?php

namespace App\Http\Controllers;

use App\Models\Declaracion;
use App\Models\DeclaracionDocumento;
use App\Services\Declaraciones\DeclaracionesStorage;

class DeclaracionDocumentoController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:declaraciones-sat-ver');
    }

    public function ver(Declaracion $declaracion, DeclaracionDocumento $documento, DeclaracionesStorage $storage)
    {
        $this->validarAsociacion($declaracion, $documento);
        $this->authorize('view', $documento);
        $contenido = $storage->leer($documento);

        return response($contenido)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Length', (string) strlen($contenido))
            ->header('Content-Disposition', 'inline; filename="' . $this->nombreDescarga($documento) . '"')
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    public function descargar(Declaracion $declaracion, DeclaracionDocumento $documento, DeclaracionesStorage $storage)
    {
        $this->validarAsociacion($declaracion, $documento);
        $this->authorize('view', $documento);
        $contenido = $storage->leer($documento);

        return response()->streamDownload(function () use ($contenido) {
            echo $contenido;
        }, $this->nombreDescarga($documento), [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function validarAsociacion(Declaracion $declaracion, DeclaracionDocumento $documento): void
    {
        abort_unless((string) $documento->declaracion_id === (string) $declaracion->id, 404);
    }

    private function nombreDescarga(DeclaracionDocumento $documento): string
    {
        $nombre = basename(str_replace('\\', '/', $documento->nombre_original));
        $nombre = str_replace(["\r", "\n", '"'], '_', $nombre);

        return str_ends_with(strtolower($nombre), '.pdf') ? $nombre : $nombre . '.pdf';
    }
}

<?php

namespace App\Services\Declaraciones;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class DeclaracionPdfValidator
{
    public function validar(UploadedFile $archivo, int|string $indice): string
    {
        $campo = "documentos.{$indice}";
        $nombre = $archivo->getClientOriginalName();

        if (!$archivo->isValid()) {
            throw ValidationException::withMessages([$campo => "{$nombre} no se cargó correctamente."]);
        }

        if (strtolower($archivo->getClientOriginalExtension()) !== 'pdf'
            || $archivo->getMimeType() !== 'application/pdf'
            || !$this->tieneEncabezadoPdf($archivo)) {
            throw ValidationException::withMessages([$campo => "{$nombre} no es un PDF válido."]);
        }

        $maximo = (int) config('declaraciones.max_pdf_kb', 20480) * 1024;
        if ($archivo->getSize() > $maximo) {
            throw ValidationException::withMessages([$campo => "{$nombre} excede el tamaño máximo permitido."]);
        }

        $ruta = $archivo->getRealPath();
        $sha256 = is_string($ruta) ? hash_file('sha256', $ruta) : false;

        if (!is_string($sha256)) {
            throw ValidationException::withMessages([$campo => "No se pudo calcular la huella de {$nombre}."]);
        }

        return $sha256;
    }

    public function validarRuta(string $ruta): array
    {
        if (!is_file($ruta) || !is_readable($ruta)) {
            throw new \RuntimeException('El archivo no existe o no se puede leer.');
        }

        $nombre = basename($ruta);
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        if (strtolower(pathinfo($nombre, PATHINFO_EXTENSION)) !== 'pdf'
            || $finfo->file($ruta) !== 'application/pdf'
            || file_get_contents($ruta, false, null, 0, 5) !== '%PDF-') {
            throw new \RuntimeException("{$nombre} no es un PDF válido.");
        }

        $size = filesize($ruta);
        if ($size === false || $size > (int) config('declaraciones.max_pdf_kb', 20480) * 1024) {
            throw new \RuntimeException("{$nombre} excede el tamaño máximo permitido.");
        }

        $sha256 = hash_file('sha256', $ruta);
        if (!is_string($sha256)) {
            throw new \RuntimeException("No se pudo calcular la huella de {$nombre}.");
        }

        return ['sha256' => $sha256, 'size' => $size];
    }

    private function tieneEncabezadoPdf(UploadedFile $archivo): bool
    {
        $ruta = $archivo->getRealPath();

        if (!is_string($ruta) || !is_file($ruta)) {
            return false;
        }

        return file_get_contents($ruta, false, null, 0, 5) === '%PDF-';
    }
}

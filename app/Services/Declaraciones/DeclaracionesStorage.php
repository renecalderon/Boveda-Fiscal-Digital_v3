<?php

namespace App\Services\Declaraciones;

use App\Models\DeclaracionDocumento;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class DeclaracionesStorage
{
    public function guardarOriginal(
        string $contenido,
        string $rfc,
        int $ejercicio,
        int $periodo
    ): array {
        return $this->guardar($contenido, $rfc, $ejercicio, $periodo, 'originales', 'pdf');
    }

    public function guardarTexto(
        string $texto,
        string $rfc,
        int $ejercicio,
        int $periodo,
        string $identificador
    ): array {
        $this->validarIdentificador($identificador);

        return $this->guardar($texto, $rfc, $ejercicio, $periodo, 'derivados', 'txt', $identificador);
    }

    public function leer(DeclaracionDocumento $documento): string
    {
        $contenido = $this->disco($documento->storage_disk)->get($documento->storage_path);

        if (!is_string($contenido)) {
            throw new RuntimeException('No se pudo leer el documento almacenado.');
        }

        return $contenido;
    }

    public function leerTexto(DeclaracionDocumento $documento): string
    {
        if (!$documento->texto_storage_path) {
            throw new RuntimeException('El documento no tiene texto extraído almacenado.');
        }

        $texto = $this->disco($documento->storage_disk)->get($documento->texto_storage_path);

        if (!is_string($texto)) {
            throw new RuntimeException('No se pudo leer el texto extraído.');
        }

        return $texto;
    }

    public function eliminarCargaIncompleta(string $disk, string $path): void
    {
        $prefix = trim(config('declaraciones.storage_prefix', 'DeclaracionesSAT'), '/');

        if (!str_starts_with($path, $prefix . '/')) {
            throw new InvalidArgumentException('La ruta no pertenece al almacenamiento de declaraciones.');
        }

        $this->disco($disk)->delete($path);
    }

    private function guardar(
        string $contenido,
        string $rfc,
        int $ejercicio,
        int $periodo,
        string $directorio,
        string $extension,
        ?string $identificador = null
    ): array {
        $rfc = strtoupper(trim($rfc));
        $this->validarRfc($rfc);

        if ($ejercicio < 1900 || $ejercicio > 9999 || $periodo < 1 || $periodo > 12) {
            throw new InvalidArgumentException('El ejercicio o periodo no es válido.');
        }

        $identificador ??= (string) Str::uuid();
        $diskName = config('declaraciones.storage_disk', 's3');
        $prefix = trim(config('declaraciones.storage_prefix', 'DeclaracionesSAT'), '/');
        $path = sprintf(
            '%s/%s/%04d/%02d/%s/%s.%s',
            $prefix,
            $rfc,
            $ejercicio,
            $periodo,
            $directorio,
            $identificador,
            $extension
        );
        $disk = $this->disco($diskName);

        if ($disk->exists($path)) {
            throw new RuntimeException('Ya existe un archivo en la ruta de destino; no se sobrescribirá.');
        }

        if (!$disk->put($path, $contenido, ['visibility' => 'private'])) {
            throw new RuntimeException('No se pudo almacenar el archivo.');
        }

        return [
            'storage_disk' => $diskName,
            'storage_path' => $path,
            'sha256' => hash('sha256', $contenido),
            'size' => strlen($contenido),
        ];
    }

    private function disco(?string $nombre = null): Filesystem
    {
        return Storage::disk($nombre ?: config('declaraciones.storage_disk', 's3'));
    }

    private function validarRfc(string $rfc): void
    {
        if (!preg_match('/^[A-Z&Ñ]{3,4}\d{6}[A-Z0-9]{3}$/u', $rfc)) {
            throw new InvalidArgumentException('El RFC no tiene un formato válido.');
        }
    }

    private function validarIdentificador(string $identificador): void
    {
        if (!preg_match('/^[A-Za-z0-9-]+$/', $identificador)) {
            throw new InvalidArgumentException('El identificador del derivado no es válido.');
        }
    }
}

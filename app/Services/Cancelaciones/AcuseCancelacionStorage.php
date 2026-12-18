<?php

namespace App\Services\Cancelaciones;

use App\Models\CancelacionRecibida;
use App\Models\SolicitudCancelacion;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;

class AcuseCancelacionStorage
{
    public function guardar(
        SolicitudCancelacion $solicitud,
        string $contenido,
        string $tipo = 'respuesta_sat',
    ): array {
        $id = (string) $solicitud->getKey();
        if ($id === '') {
            throw new InvalidArgumentException('La solicitud debe persistirse antes de guardar el acuse.');
        }

        return $this->guardarContenido($solicitud->rfc, $solicitud->uuid, $id, $contenido, $tipo);
    }

    public function guardarRecibida(
        CancelacionRecibida $recibida,
        string $contenido,
        string $tipo = 'respuesta_pac',
    ): array {
        $id = (string) $recibida->getKey();
        if ($id === '') {
            throw new InvalidArgumentException('La solicitud recibida debe persistirse antes de guardar el acuse.');
        }

        return $this->guardarContenido(
            $recibida->rfc_receptor,
            $recibida->uuid,
            'recibida-' . $id,
            $contenido,
            $tipo,
        );
    }

    private function guardarContenido(
        string $rfc,
        string $uuid,
        string $id,
        string $contenido,
        string $tipo,
    ): array {
        if (trim($contenido) === '') {
            throw new InvalidArgumentException('El acuse está vacío.');
        }

        if (!preg_match('/^[a-z0-9_]+$/', $tipo)) {
            throw new InvalidArgumentException('El tipo de acuse no es válido.');
        }

        $disk = config('cancelaciones.storage_disk', 's3');
        $prefix = trim(config('cancelaciones.storage_prefix', 'CancelacionesCFDI'), '/');
        $sha256 = hash('sha256', $contenido);
        $path = sprintf(
            '%s/%s/%s/%s/%s-%s.xml',
            $prefix,
            strtoupper($rfc),
            strtoupper($uuid),
            $id,
            $tipo,
            $sha256,
        );
        $filesystem = Storage::disk($disk);

        if ($filesystem->exists($path)) {
            throw new RuntimeException('Ya existe un acuse en la ruta de destino; no se sobrescribirá.');
        }

        if (!$filesystem->put($path, $contenido, ['visibility' => 'private'])) {
            throw new RuntimeException('No se pudo almacenar el acuse de cancelación.');
        }

        return [
            'disk' => $disk,
            'path' => $path,
            'mime' => 'application/xml',
            'tamano' => strlen($contenido),
            'sha256' => $sha256,
        ];
    }
}

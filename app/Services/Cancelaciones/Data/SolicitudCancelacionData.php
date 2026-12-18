<?php

namespace App\Services\Cancelaciones\Data;

use InvalidArgumentException;

class SolicitudCancelacionData
{
    public readonly string $rfcEmisor;
    public readonly string $uuid;
    public readonly string $motivo;
    public readonly ?string $uuidSustituto;

    public function __construct(
        string $rfcEmisor,
        string $uuid,
        string $motivo,
        ?string $uuidSustituto = null,
    ) {
        $this->rfcEmisor = strtoupper(trim($rfcEmisor));
        $this->uuid = self::normalizarUuid($uuid);
        $this->motivo = trim($motivo);
        $uuidSustituto = $uuidSustituto !== null && trim($uuidSustituto) !== ''
            ? self::normalizarUuid($uuidSustituto)
            : null;

        if ($this->rfcEmisor === '') {
            throw new InvalidArgumentException('El RFC emisor es obligatorio.');
        }

        if (!in_array($this->motivo, ['01', '02', '03', '04'], true)) {
            throw new InvalidArgumentException('El motivo de cancelación debe ser 01, 02, 03 o 04.');
        }

        if ($this->motivo === '01' && $uuidSustituto === null) {
            throw new InvalidArgumentException('El motivo 01 requiere el UUID del CFDI sustituto.');
        }

        if ($this->motivo !== '01' && $uuidSustituto !== null) {
            throw new InvalidArgumentException('El UUID sustituto sólo se admite con el motivo 01.');
        }

        if ($uuidSustituto === $this->uuid) {
            throw new InvalidArgumentException('El CFDI sustituto debe ser distinto del CFDI que se cancela.');
        }

        $this->uuidSustituto = $uuidSustituto;
    }

    public static function normalizarUuid(string $uuid): string
    {
        $uuid = strtoupper(trim($uuid));

        if (!preg_match('/^[0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{12}$/', $uuid)) {
            throw new InvalidArgumentException('El UUID no tiene un formato válido.');
        }

        return $uuid;
    }

    public function huella(): string
    {
        return hash('sha256', implode('|', [
            $this->rfcEmisor,
            $this->uuid,
            $this->motivo,
            $this->uuidSustituto ?? '',
        ]));
    }
}

<?php

namespace App\Enums;

/** Estado de una consulta al SPPLD (pld_sincronizaciones.estado). */
enum EstadoSincronizacionPld: string
{
    case Pendiente  = 'pendiente';
    case EnProceso  = 'en_proceso';
    case Completada = 'completada';
    case Parcial    = 'parcial';     // listado OK, falló la descarga de algún adjunto
    case Fallida    = 'fallida';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Pendiente  => 'Pendiente',
            self::EnProceso  => 'En proceso',
            self::Completada => 'Completada',
            self::Parcial    => 'Parcial',
            self::Fallida    => 'Fallida',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Pendiente, self::EnProceso => 'badge-secondary',
            self::Completada                 => 'badge-success',
            self::Parcial                    => 'badge-warning',
            self::Fallida                    => 'badge-danger',
        };
    }

    public function terminada(): bool
    {
        return in_array($this, [self::Completada, self::Parcial, self::Fallida], true);
    }
}

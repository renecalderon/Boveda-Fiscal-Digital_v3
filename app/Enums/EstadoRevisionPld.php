<?php

namespace App\Enums;

/**
 * Seguimiento INTERNO de una notificación PLD en Bóveda Fiscal. No tiene
 * relación con el estado de lectura del SAT (el SPPLD no lo reporta por
 * renglón y abrirla allá tiene efectos legales).
 */
enum EstadoRevisionPld: string
{
    case Nueva         = 'nueva';
    case Revisada      = 'revisada';
    case EnSeguimiento = 'en_seguimiento';
    case Atendida      = 'atendida';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Nueva         => 'Nueva',
            self::Revisada      => 'Revisada',
            self::EnSeguimiento => 'En seguimiento',
            self::Atendida      => 'Atendida',
        };
    }

    /** Clase de badge de AdminLTE. */
    public function badge(): string
    {
        return match ($this) {
            self::Nueva         => 'badge-danger',
            self::Revisada      => 'badge-info',
            self::EnSeguimiento => 'badge-warning',
            self::Atendida      => 'badge-success',
        };
    }
}

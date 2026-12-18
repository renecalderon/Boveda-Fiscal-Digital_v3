<?php

namespace App\Services\Sat;

/**
 * El acuse de cancelación no se pudo obtener. El mensaje está pensado para
 * mostrarse tal cual al usuario.
 */
class AcuseNoDisponibleException extends \RuntimeException
{
    /**
     * @param  array<int, array{etiqueta:string, valor:string}>  $detalles
     *         Datos del SAT que complementan el mensaje (p. ej. el estatus de
     *         cancelación y la fecha de la solicitud mientras está en proceso).
     */
    public function __construct(
        string $message = '',
        int $code = 0,
        ?\Throwable $previous = null,
        public readonly array $detalles = []
    ) {
        parent::__construct($message, $code, $previous);
    }
}

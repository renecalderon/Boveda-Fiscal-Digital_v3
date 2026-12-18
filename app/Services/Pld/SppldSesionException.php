<?php

namespace App\Services\Pld;

/**
 * Falla de inicio de sesión en el SPPLD. $reintentable = false para rechazos
 * que no se resuelven repitiendo (e.firma rechazada, límite de sesiones
 * simultáneas): reintentar en ciclo empeoraría el problema.
 */
class SppldSesionException extends \RuntimeException
{
    public function __construct(string $mensaje, public readonly bool $reintentable = false)
    {
        parent::__construct($mensaje);
    }
}

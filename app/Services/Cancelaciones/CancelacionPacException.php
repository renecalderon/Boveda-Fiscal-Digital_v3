<?php

namespace App\Services\Cancelaciones;

use Exception;

/**
 * Error de comunicación o de negocio con el PAC usado para el flujo de
 * "Aceptación / Rechazo de solicitudes de cancelación".
 *
 * Es la excepción base; cada PAC concreto la especializa:
 *   - App\Services\Sw\SwException          (SmarterWeb / SW sapien, API REST)
 *   - App\Services\Cancelaciones\FinkokException (Finkok, SOAP)
 *
 * El módulo (Livewire / comandos) captura esta clase base para no acoplarse
 * a un PAC específico.
 */
class CancelacionPacException extends Exception
{
    /** Carga útil cruda devuelta por el PAC (para diagnóstico/log). */
    protected $contexto;

    public function __construct(string $message, $contexto = null, int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
        $this->contexto = $contexto;
    }

    public function contexto()
    {
        return $this->contexto;
    }
}

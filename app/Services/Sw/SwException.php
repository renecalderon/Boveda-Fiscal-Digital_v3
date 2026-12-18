<?php

namespace App\Services\Sw;

use App\Services\Cancelaciones\CancelacionPacException;

/**
 * Error de comunicación o de negocio con el PAC SW sapien (SmarterWeb).
 *
 * Se lanza desde SwClient / SwCancelacionesService cuando:
 *  - faltan credenciales (token o CSD) para el RFC,
 *  - la API responde con un código de error (status = "error"),
 *  - o la respuesta no tiene el formato esperado.
 *
 * Especializa la excepción base del módulo para que la UI/comandos puedan
 * capturar CancelacionPacException sin acoplarse a un PAC concreto.
 */
class SwException extends CancelacionPacException
{
}

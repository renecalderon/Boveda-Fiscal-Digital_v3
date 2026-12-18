<?php

namespace App\Services\Cancelaciones;

/**
 * Contrato común de un PAC para el flujo de "Cancelaciones recibidas":
 * consultar las solicitudes de cancelación pendientes de un RFC receptor y
 * responderlas (aceptar/rechazar).
 *
 * Implementaciones:
 *   - App\Services\Sw\SwClient                   (SmarterWeb / SW sapien, REST)
 *   - App\Services\Cancelaciones\FinkokClient    (Finkok, SOAP)
 *
 * El PAC concreto se selecciona en config('cancelaciones.pac') y se inyecta vía
 * el contenedor (ver AppServiceProvider). Toda implementación normaliza su
 * respuesta de "responder" a la misma forma para que SwCancelacionesService no
 * dependa del PAC.
 */
interface CancelacionesPacClient
{
    /** Tokens canónicos de la decisión (valor que también espera Finkok en `respuesta`). */
    public const ACCION_ACEPTAR  = 'Aceptacion';
    public const ACCION_RECHAZAR = 'Rechazo';

    /** Códigos NORMALIZADOS del resultado de responder (cada PAC mapea a estos). */
    public const COD_APLICADO      = '1000'; // la respuesta sí quedó registrada para el UUID
    public const COD_SIN_PETICION  = '1001'; // no había petición pendiente para el UUID
    public const COD_YA_RESPONDIDA = '1002'; // ya se había respondido esa petición

    /**
     * ¿El RFC tiene configuradas las variables de entorno necesarias para
     * CONSULTAR/revisar sus solicitudes de cancelación pendientes?
     *
     * Solo evalúa las credenciales que exige la consulta (no el CSD de firma,
     * que únicamente hace falta al aceptar/rechazar). Permite que el módulo
     * omita las empresas sin configurar en vez de fallar al consultarlas.
     */
    public function puedeRevisar(string $rfc): bool;

    /**
     * UUID con solicitud de cancelación pendiente de aceptar/rechazar para el RFC receptor.
     *
     * @return string[] UUID en mayúsculas (vacío si no hay).
     * @throws CancelacionPacException
     */
    public function consultarPendientes(string $rfc): array;

    /**
     * Acepta o rechaza la solicitud de cancelación de un UUID.
     *
     * @param  string $accion self::ACCION_ACEPTAR | self::ACCION_RECHAZAR
     * @return array{exito:bool,aplicado:bool,codigo:?string,mensaje:?string,acuse:?string,raw:array}
     * @throws CancelacionPacException
     */
    public function responder(string $rfc, string $uuid, string $accion): array;

    /**
     * Resuelve el CSD (certificado/llave/contraseña) del RFC para firmar la respuesta.
     *
     * @return array{csd_path:?string,key_path:?string,key_password:?string}
     * @throws CancelacionPacException
     */
    public function credenciales(string $rfc): array;
}

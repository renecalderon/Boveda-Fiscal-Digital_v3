<?php

/*
|--------------------------------------------------------------------------
| Módulo "Cancelaciones CFDI"
|--------------------------------------------------------------------------
|
| Define qué PAC se usa exclusivamente para consultar y responder solicitudes
| de cancelación recibidas. Las cancelaciones de CFDI emitidos se firman
| localmente y se envían directamente al SAT, sin utilizar este PAC.
|
|   - 'sw'     : SmarterWeb / SW sapien (API REST). Config en config/sw.php
|   - 'finkok' : Finkok (web service SOAP). Config en config/finkok.php
|
*/

return [
    'pac' => strtolower((string) env('CANCELACIONES_PAC', 'sw')), // sw | finkok

    'storage_disk' => env('CANCELACIONES_STORAGE_DISK', 's3'),
    'storage_prefix' => env('CANCELACIONES_STORAGE_PREFIX', 'CancelacionesCFDI'),
    'minutos_proxima_consulta' => (int) env('CANCELACIONES_MINUTOS_PROXIMA_CONSULTA', 60),

    'reglas' => [
        'fuente' => 'https://www.sat.gob.mx/minisitio/Factura/documentos/PreguntasFrecuentes_CancelacionFactura25082026.pdf',
        'version' => '2026-08-25',
        'monto_maximo_sin_aceptacion' => env('CANCELACIONES_MONTO_SIN_ACEPTACION', '1000.00'),
        'horas_emision_sin_aceptacion' => (int) env('CANCELACIONES_HORAS_SIN_ACEPTACION', 24),
        'tipos_sin_aceptacion' => ['N', 'E', 'T', 'P'],
        'rfc_publico_general' => 'XAXX010101000',
        'rfc_residente_extranjero' => 'XEXX010101000',
    ],

    'masivas' => [
        'limite' => (int) env('CANCELACIONES_MASIVAS_LIMITE', 50),
        'resultados' => (int) env('CANCELACIONES_MASIVAS_RESULTADOS', 100),
        'job_timeout' => (int) env('CANCELACIONES_MASIVAS_JOB_TIMEOUT', 120),
    ],

    'consulta' => [
        'enabled' => (bool) env('CANCELACIONES_CONSULTA_ENABLED', false),
        'schedule' => env('CANCELACIONES_CONSULTA_SCHEDULE', '*/10 * * * *'),
        'limite' => (int) env('CANCELACIONES_CONSULTA_LIMITE', 50),
        'minutos_reintento' => (int) env('CANCELACIONES_MINUTOS_REINTENTO', 15),
        'horas_alerta' => (int) env('CANCELACIONES_HORAS_ALERTA', 24),
        'alerta_enabled' => (bool) env('CANCELACIONES_ALERTA_ENABLED', false),
        'alerta_schedule' => env('CANCELACIONES_ALERTA_SCHEDULE', '17 * * * *'),
        'alerta_limite' => (int) env('CANCELACIONES_ALERTA_LIMITE', 100),
    ],

    'recibidas' => [
        'enabled' => (bool) env('CANCELACIONES_RECIBIDAS_ENABLED', false),
        'schedule' => env('CANCELACIONES_RECIBIDAS_SCHEDULE', '*/15 * * * *'),
        'limite' => (int) env('CANCELACIONES_RECIBIDAS_LIMITE', 20),
        'job_timeout' => (int) env('CANCELACIONES_RECIBIDAS_JOB_TIMEOUT', 90),
        'tries' => (int) env('CANCELACIONES_RECIBIDAS_TRIES', 3),
        'backoff' => (int) env('CANCELACIONES_RECIBIDAS_BACKOFF', 60),
    ],
];

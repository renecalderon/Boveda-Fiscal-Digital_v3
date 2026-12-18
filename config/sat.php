<?php

// Ruta de los certificados. Si SAT_CERT_PATH es relativa se resuelve contra la
// raíz del proyecto para que funcione sin importar el CWD del proceso (los
// workers de cola y php-fpm no corren desde la raíz del proyecto).
$certPath = env('SAT_CERT_PATH', storage_path('app/sat/certificados'));
if (is_string($certPath) && $certPath !== '' && !str_starts_with($certPath, '/')) {
    $certPath = base_path($certPath);
}

return [

    /*
    |--------------------------------------------------------------------------
    | Certificados FIEL
    |--------------------------------------------------------------------------
    | Directorio donde se almacenan los archivos .cer/.key de cada RFC. Por
    | defecto, fuera del árbol público en storage/app/sat/certificados. Puede
    | apuntarse (vía SAT_CERT_PATH) al directorio existente del backend de
    | scraping. Los permisos recomendados son 700 en el directorio y 600 en
    | los archivos, propiedad del usuario del servidor web.
    */
    'cert_path' => $certPath,

    /*
    | CA bundle para las peticiones TLS al portal del SAT. Históricamente el
    | SAT no enviaba su certificado intermedio (GlobalSign) y la verificación
    | fallaba con el trust store por defecto; de ahí el bundle = CA del sistema
    | + el intermedio del SAT. OJO: el bundle REEMPLAZA al trust store del
    | sistema. Desde el 2026-10-26 el SAT usa un certificado nuevo con raíz
    | "GlobalSign Root R46" (y sí manda el intermedio): si el bundle no trae esa
    | raíz, el login falla con "cURL error 60: unable to get local issuer
    | certificate".
    |
    | Prioridad: SAT_CA_BUNDLE (env) > archivo convencional
    | storage/app/sat/sat-ca-bundle.crt (si existe) > null (verificación normal).
    */
    'ca_bundle' => env('SAT_CA_BUNDLE')
        ?: (is_file(storage_path('app/sat/sat-ca-bundle.crt'))
            ? storage_path('app/sat/sat-ca-bundle.crt')
            : null),

    /*
    | Tiempo máximo (segundos) que puede correr el job de actualización de
    | estado antes de considerarse fallido. El scraping de rangos amplios
    | puede tardar varios minutos.
    */
    'job_timeout' => (int) env('SAT_JOB_TIMEOUT', 1800),

    /*
    | Tiempo máximo (segundos) por consulta individual al web service público
    | del SAT (ConsultaCFDIService) usado para refrescar el estado en vivo de un
    | CFDI por su UUID. Aplica por documento consultado.
    */
    'consulta_timeout' => (int) env('SAT_CONSULTA_TIMEOUT', 15),

    /*
    | Servicio oficial CancelaCFDService para cancelaciones de CFDI emitidos.
    | La solicitud se firma localmente con el CSD y se envía directamente al SAT.
    */
    'cancelacion_url' => env(
        'SAT_CANCELACION_URL',
        'https://cancelacion.facturaelectronica.sat.gob.mx/Cancelacion/CancelaCFDService.svc'
    ),
    'cancelacion_timeout' => (int) env('SAT_CANCELACION_TIMEOUT', 30),

    /*
    | Días hacia atrás que consulta la prueba en vivo al validar una FIEL
    | (módulo "Credenciales FIEL"). Cada día es una petición al portal, así que
    | subirlo alarga la validación; el objetivo no es traer datos, sino probar
    | que el listado responde y se puede interpretar.
    */
    'validacion_dias_prueba' => (int) env('SAT_VALIDACION_DIAS_PRUEBA', 7),

    /*
    | Consulta OCSP del estado de una FIEL (vigente / revocada) al validarla.
    | Usa el CLI de openssl con los certificados de resources/sat/ocsp. Ver
    | App\Services\Sat\EstadoCertificadoSat.
    */
    'ocsp_url'     => env('SAT_OCSP_URL', 'https://cfdi.sat.gob.mx/edofiel'),
    'ocsp_timeout' => (int) env('SAT_OCSP_TIMEOUT', 20),
    'openssl_bin'  => env('SAT_OPENSSL_BIN', 'openssl'),

    /*
    | Cota de cordura del módulo "Actualizar estado": proporción máxima del
    | rango que el SAT puede reportar como cancelada antes de que la ejecución
    | se aborte sin escribir. Protege contra un portal que pierde el filtro de
    | estado y devuelve el listado completo (incidente del 2026-08-26: 457 de
    | 1192 emitidas marcadas como canceladas siendo 4 las reales). Sólo aplica
    | a partir de 20 CFDIs reportados. 0 desactiva la cota.
    */
    'max_cancelados_ratio' => (float) env('SAT_MAX_CANCELADOS_RATIO', 0.30),

    /*
    | Cola dedicada a los jobs del SAT (scraping con FIEL y normalización de
    | vigentes), separada de la cola `default`. Objetivo: que un scraping lento
    | no retrase las determinaciones de los usuarios. Requiere un worker
    | escuchando esta cola (servicio systemd boveda-worker-sat con --queue=sat);
    | si nadie la escucha, estos jobs quedan encolados sin procesarse.
    */
    'queue' => env('SAT_QUEUE', 'sat'),

];

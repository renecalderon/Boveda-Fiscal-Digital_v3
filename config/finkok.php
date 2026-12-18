<?php

/*
|--------------------------------------------------------------------------
| Configuración del PAC Finkok — Cancelaciones recibidas (web service SOAP)
|--------------------------------------------------------------------------
|
| Solo se usa cuando config('cancelaciones.pac') = 'finkok'.
|
| Documentación: https://wiki.finkok.com/home/webservices/ws_cancelacion
|   - get_pending / accept_reject: solicitudes recibidas.
|
| Finkok requiere el CSD del RFC receptor para firmar las respuestas.
| Las cancelaciones de CFDI emitidos no utilizan Finkok: van directo al SAT.
|
*/

return [

    // WSDL del web service de cancelación.
    //   Demo : https://demo-facturacion.finkok.com/servicios/soap/cancel.wsdl
    //   Prod : https://facturacion.finkok.com/servicios/soap/cancel.wsdl
    'wsdl_cancel' => env('FINKOK_WSDL_CANCEL', 'https://demo-facturacion.finkok.com/servicios/soap/cancel.wsdl'),

    // WSDL del web service de timbrado (solo lo usa el script de pruebas finkok:factura-demo).
    //   Demo : https://demo-facturacion.finkok.com/servicios/soap/stamp.wsdl
    //   Prod : https://facturacion.finkok.com/servicios/soap/stamp.wsdl
    'wsdl_stamp' => env('FINKOK_WSDL_STAMP', 'https://demo-facturacion.finkok.com/servicios/soap/stamp.wsdl'),

    // WSDL de registro de clientes (alta del RFC emisor + carga de su CSD bajo la
    // cuenta de socio). Lo usa "finkok:factura-demo registrar".
    //   Demo : https://demo-facturacion.finkok.com/servicios/soap/registration.wsdl
    //   Prod : https://facturacion.finkok.com/servicios/soap/registration.wsdl
    'wsdl_registration' => env('FINKOK_WSDL_REGISTRATION', 'https://demo-facturacion.finkok.com/servicios/soap/registration.wsdl'),

    // Ambiente lógico, solo informativo / para banners en la UI.
    'ambiente' => env('FINKOK_AMBIENTE', 'demo'), // demo | prod

    // Credenciales WS GLOBALES de Finkok (fallback). username = usuario/correo,
    // password = token/API key.
    //
    // Finkok suele emitir un token POR RFC. Para que cada operación use el token de
    // su RFC (p. ej. el receptor consulta/acepta con SU token), define credenciales
    // por RFC en .env con el patrón (reemplaza guiones/& del RFC por "_"):
    //
    //   FINKOK_{RFC}_USERNAME=...
    //   FINKOK_{RFC}_PASSWORD=...
    //
    // App\Services\Cancelaciones\FinkokClient::credencialesWs($rfc) las resuelve y,
    // si no existen, cae a estas globales.
    'username' => env('FINKOK_USERNAME'),
    'password' => env('FINKOK_PASSWORD'),

    // Tiempo máximo de espera (segundos) por petición SOAP.
    'timeout' => (int) env('FINKOK_TIMEOUT', 30),

    // Verificar el certificado TLS del servidor de Finkok.
    'verify_ssl' => filter_var(env('FINKOK_VERIFY_SSL', true), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | CSD por RFC / empresa
    |--------------------------------------------------------------------------
    |
    | Cada empresa tiene su certificado (.cer), llave (.key) y contraseña de la
    | llave. Convención en .env (reemplaza guiones/ampersand del RFC por "_"); las
    | rutas pueden ser absolutas o relativas a la raíz del proyecto:
    |
    |   FINKOK_{RFC}_CSD_PATH=storage/app/csd/{RFC}.cer
    |   FINKOK_{RFC}_KEY_PATH=storage/app/csd/{RFC}.key
    |   FINKOK_{RFC}_KEY_PASSWORD=...
    |
    | App\Services\Cancelaciones\FinkokClient::credenciales($rfc) resuelve estas llaves.
    |
    */
    'credenciales' => [
        // Opcional: overrides explícitos por RFC (tienen prioridad sobre .env).
        // 'XAXX010101000' => [
        //     'csd_path'     => storage_path('app/csd/XAXX010101000.cer'),
        //     'key_path'     => storage_path('app/csd/XAXX010101000.key'),
        //     'key_password' => 'clavecsd',
        // ],
    ],

];

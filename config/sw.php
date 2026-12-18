<?php

/*
|--------------------------------------------------------------------------
| Configuración del PAC SW sapien (SmarterWeb) — Cancelaciones recibidas
|--------------------------------------------------------------------------
|
| Documentación: https://developers.sw.com.mx
|   - Autenticación v2 : POST /v2/security/authenticate
|   - Pendientes       : GET  /pendings/{rfc}
|   - Aceptar/Rechazar : POST /acceptreject/csd
|
| Las cancelaciones de CFDI emitidos no utilizan SW: se envían directo al SAT.
|
*/

return [

    // URL base de la API de SW (sin slash final).
    //   https://services.test.sw.com.mx   (pruebas)
    //   https://services.sw.com.mx        (producción)
    'base_url' => rtrim(env('SW_BASE_URL', 'https://services.test.sw.com.mx'), '/'),

    // Ambiente lógico, solo informativo / para banners en la UI.
    'ambiente' => env('SW_AMBIENTE', 'test'), // test | prod

    // Tiempo máximo de espera (segundos) por petición HTTP.
    'timeout' => (int) env('SW_TIMEOUT', 30),

    // Verificar el certificado TLS del servidor de SW.
    'verify_ssl' => filter_var(env('SW_VERIFY_SSL', true), FILTER_VALIDATE_BOOLEAN),

    /*
    | Modo de firma al aceptar/rechazar:
    |   - 'portal' (recomendado): SW firma con el CSD que cargaste UNA vez en su
    |     panel/portal; tu proyecto NO almacena .cer/.key/contraseña. Usa el
    |     endpoint POST /acceptreject/{rfc}/{uuid}/{accion} (sin cuerpo).
    |   - 'csd': tu app envía el .cer/.key (base64) + contraseña por RFC. Usa el
    |     endpoint POST /acceptreject/csd.
    */
    'firma_modo' => env('SW_FIRMA_MODO', 'portal'), // portal | csd

    // Rutas (paths) de los recursos REST, relativas a base_url.
    'endpoints' => [
        'auth'       => env('SW_ENDPOINT_AUTH', '/v2/security/authenticate'),
        // La consulta es GET /pendings/{rfc}; aquí va solo el prefijo.
        'pendientes' => env('SW_ENDPOINT_PENDIENTES', '/pendings'),
        // Aceptar/rechazar con CSD precargado en el portal de SW (sin certificados).
        // El cliente arma /acceptreject/{rfc}/{uuid}/{accion}.
        'responder_portal' => env('SW_ENDPOINT_RESPONDER_PORTAL', '/acceptreject'),
        // Aceptar/rechazar enviando el CSD del receptor en base64.
        'responder_csd'    => env('SW_ENDPOINT_RESPONDER_CSD', '/acceptreject/csd'),
    ],

    /*
    | Autenticación de la cuenta SW (a nivel cuenta, no por RFC).
    |   - SW_TOKEN: token permanente generado en el portal de SW (recomendado).
    |   - SW_USER / SW_PASSWORD: credenciales para login (token temporal de 2 h).
    | Si hay token permanente se usa ese; si no, se hace login con user/password.
    */
    'auth' => [
        'token'    => env('SW_TOKEN'),
        'user'     => env('SW_USER'),
        'password' => env('SW_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | CSD por RFC / empresa  (SOLO cuando firma_modo = 'csd')
    |--------------------------------------------------------------------------
    |
    | Con firma_modo = 'portal' NO necesitas nada de esto: cargas el CSD una vez
    | en el panel de SW y tu proyecto no resguarda certificados.
    |
    | Si usas firma_modo = 'csd', cada empresa tiene su propio certificado (.cer),
    | llave (.key) y contraseña de la llave.
    |
    | Convención en .env (reemplaza guiones/ampersand del RFC por "_"). Las rutas
    | pueden ser absolutas o relativas a la raíz del proyecto:
    |
    |   SW_{RFC}_CSD_PATH=storage/app/csd/{RFC}.cer
    |   SW_{RFC}_KEY_PATH=storage/app/csd/{RFC}.key
    |   SW_{RFC}_KEY_PASSWORD=...
    |
    | App\Services\Sw\SwClient::credenciales($rfc) resuelve estas llaves.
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

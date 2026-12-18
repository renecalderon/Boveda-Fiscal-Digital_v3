<?php

return [

    /*
    | Máximo de adjuntos a descargar en una sincronización. El resto queda
    | pendiente para la siguiente (los comunicados ya descargados para otra
    | empresa se reutilizan sin volver a pedirlos al SAT).
    */
    'max_adjuntos_por_sincronizacion' => (int) env('PLD_MAX_ADJUNTOS', 100),

    /*
    | Reintentos ante errores de conexión (NO ante rechazo de login ni límite
    | de sesiones simultáneas, que no se reintentan) y espera entre ellos.
    */
    'reintentos'        => (int) env('PLD_REINTENTOS', 2),
    'espera_reintento'  => (int) env('PLD_ESPERA_REINTENTO', 20),

    /*
    | Candado por empresa (segundos) para impedir consultas simultáneas.
    */
    'lock_segundos' => (int) env('PLD_LOCK_SEGUNDOS', 900),

    /*
    | Directorio (disco local, relativo a storage/app) para adjuntos y
    | evidencias de consulta.
    */
    'directorio' => 'pld',

    'job_timeout' => (int) env('PLD_JOB_TIMEOUT', 1200),

    /*
    | Un adjunto que el SAT devuelve vacío este número de veces se marca como
    | "vacío en el SAT" y deja de reintentarse (no vuelve a dejar la
    | sincronización en Parcial). Caso real: folio 4985 "ANEXO Ñ Iran.pdf".
    */
    'max_intentos_adjunto_vacio' => (int) env('PLD_MAX_INTENTOS_ADJUNTO_VACIO', 3),

    /*
    | En la primera consulta de una empresa (carga inicial) todo su histórico
    | se marca como Atendida, para no dejar notificaciones viejas pendientes
    | de revisar. Queda nota y registro en la bitácora como acción automática.
    */
    'carga_inicial_atendida' => (bool) env('PLD_CARGA_INICIAL_ATENDIDA', true),

    /*
    |--------------------------------------------------------------------------
    | Aviso por correo de notificaciones nuevas
    |--------------------------------------------------------------------------
    | Al terminar una sincronización con notificaciones nuevas se envía un
    | correo a los usuarios activos con el permiso "pld-notificaciones-aviso"
    | y acceso a la empresa, más los correos adicionales. El permiso no se
    | asigna a ningún rol por defecto: hay que otorgarlo explícitamente.
    |
    | carga_inicial: la primera sincronización de una empresa trae todo su
    | histórico (~55 comunicados masivos de la UIF); por defecto no avisa.
    */
    'aviso' => [
        'enabled'        => (bool) env('PLD_AVISO_CORREO_ACTIVO', true),
        'adicionales'    => array_values(array_filter(array_map('trim',
            explode(',', (string) env('PLD_AVISO_CORREOS_ADICIONALES', ''))))),
        'carga_inicial'  => (bool) env('PLD_AVISO_CARGA_INICIAL', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Sincronización diaria programada (Scheduler)
    |--------------------------------------------------------------------------
    | Apagada por defecto. Cada ejecución consulta el módulo Notificaciones del
    | SPPLD de cada RFC habilitado, lo que da por efectuadas las notificaciones
    | ese día (decisión del usuario 2026-12-10: consultar a diario). Encola un
    | Job por empresa en la cola del SAT; el worker los procesa de uno en uno.
    */
    'sincronizacion' => [
        'enabled'  => (bool) env('PLD_SINCRONIZACION_ACTIVA', false),
        'schedule' => env('PLD_SINCRONIZACION_CRON', '0 7 * * *'),   // 07:00 hora de México
    ],

];

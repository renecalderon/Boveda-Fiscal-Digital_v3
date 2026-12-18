<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Anthropic (Claude)
    |--------------------------------------------------------------------------
    | ANTHROPIC_API_KEY → tu API key del API de Claude (console.anthropic.com).
    |                     OJO: NO es la suscripción Claude Pro de claude.ai; el
    |                     API se factura aparte, por consumo.
    | ANTHROPIC_MODEL   → modelo a usar. claude-sonnet-4-6 da buen balance
    |                     calidad/costo; claude-haiku-4-5 es más económico.
    */
    'anthropic_api_key' => env('ANTHROPIC_API_KEY'),
    'anthropic_model'   => env('ANTHROPIC_MODEL', 'claude-sonnet-4-6'),

    /*
    |--------------------------------------------------------------------------
    | Capacidades del asistente
    |--------------------------------------------------------------------------
    | thinking   → razonamiento adaptativo de Claude antes de responder. Mejora
    |              la precisión en dudas fiscales a cambio de algo de costo/latencia.
    | web_search → habilita la búsqueda web de Claude para consultar reglas/tasas
    |              fiscales vigentes (herramienta de servidor, costo por consulta).
    | web_search_max_uses → tope de búsquedas por mensaje (control de costo).
    */
    'thinking'            => env('ASISTENTE_THINKING', true),
    'web_search'          => env('ASISTENTE_WEB_SEARCH', true),
    'web_search_max_uses' => env('ASISTENTE_WEB_SEARCH_MAX', 5),

    /*
    |--------------------------------------------------------------------------
    | Transporte hacia la API de Claude
    |--------------------------------------------------------------------------
    | stream → recibe la respuesta por eventos (SSE) en vez de esperar a que la
    |          API la entregue completa. Sin streaming, un turno largo mantiene la
    |          conexión muda hasta terminar y acaba en "timeout con 0 bytes
    |          recibidos", sin poder distinguir un modelo trabajando de una
    |          conexión caída. Ponlo en false solo si el servidor no puede abrir
    |          el flujo (requiere allow_url_fopen).
    | timeout_api → segundos que se espera UNA llamada a la API. Debe quedar por
    |          debajo del timeout del servidor web (nginx/Apache), o el navegador
    |          verá el corte antes de que la aplicación pueda explicar el error.
    */
    'stream'      => env('ASISTENTE_STREAM', true),
    'timeout_api' => env('ASISTENTE_TIMEOUT_API', 120),

    /*
    |--------------------------------------------------------------------------
    | Profundidad del razonamiento (effort)
    |--------------------------------------------------------------------------
    | low | medium | high | max. Vacío = el valor por omisión de la API (high).
    |
    | Es la palanca de latencia más directa que hay: medido en producción, las
    | consultas a Mongo tardan ~0 s y prácticamente todo el tiempo de una
    | respuesta se va en que el modelo genere. Bajar a 'medium' acorta bastante
    | las respuestas largas —como escribir la tabla de un documento— a cambio de
    | un razonamiento menos profundo. Para preguntas de datos suele bastar.
    */
    'esfuerzo' => env('ASISTENTE_ESFUERZO', ''),

    /*
    |--------------------------------------------------------------------------
    | Análisis de datos en vivo
    |--------------------------------------------------------------------------
    | consulta_datos → habilita la herramienta 'consultar_cfdis', con la que el
    |                  asistente lee y agrega los CFDIs del usuario dentro de la
    |                  conversación (totales, agrupaciones, listados) en lugar de
    |                  tener que generar antes un reporte.
    | consulta_max_docs  → tope de comprobantes que puede escanear una consulta.
    |                      Protege el tiempo de respuesta: al alcanzarlo, el
    |                      resultado se marca como truncado.
    | consulta_max_filas → tope de grupos/comprobantes devueltos en una consulta
    |                      (control del tamaño del contexto que recibe el modelo).
    | consulta_max_segundos → presupuesto de reloj de UNA consulta. Se aplica por
    |                      partida doble: como maxTimeMS en MongoDB y como corte
    |                      entre lotes. Al agotarse, la consulta devuelve lo que
    |                      alcanzó marcado como PARCIAL, en vez de dejar que el
    |                      servidor web corte la petición. Debe quedar holgadamente
    |                      por debajo del timeout de nginx/PHP-FPM.
    */
    'consulta_datos'        => env('ASISTENTE_CONSULTA_DATOS', true),
    'consulta_max_docs'     => env('ASISTENTE_CONSULTA_MAX_DOCS', 20000),
    'consulta_max_filas'    => env('ASISTENTE_CONSULTA_MAX_FILAS', 100),
    'consulta_max_segundos' => env('ASISTENTE_CONSULTA_MAX_SEGUNDOS', 25),

    /*
    |--------------------------------------------------------------------------
    | Lectura del código del proyecto
    |--------------------------------------------------------------------------
    | acceso_codigo → habilita 'buscar_en_proyecto' y 'leer_archivo_proyecto',
    |                 con las que el asistente consulta el código fuente y la
    |                 documentación para explicar cómo calcula cada módulo sus
    |                 valores. Es SOLO LECTURA y está acotado a las carpetas de
    |                 AsistenteCodigoService (app, vistas, rutas, migraciones y
    |                 docs); nunca alcanza .env, config, storage ni vendor.
    */
    'acceso_codigo' => env('ASISTENTE_ACCESO_CODIGO', true),

    /*
    |--------------------------------------------------------------------------
    | Límites del agente
    |--------------------------------------------------------------------------
    | max_turns → máximo de rondas tool-call antes de forzar respuesta final.
    |             Con el análisis en vivo y la lectura de código el asistente
    |             encadena varias herramientas por respuesta, así que necesita
    |             margen (consultar → leer → generar archivo).
    | max_history → mensajes que se guardan en sesión para dar contexto
    */
    'max_turns'   => env('ASISTENTE_MAX_TURNS', 14),
    'max_history' => 20,

    /*
    |--------------------------------------------------------------------------
    | Presupuesto del turno completo (segundos)
    |--------------------------------------------------------------------------
    | Una respuesta puede encadenar varias llamadas al modelo con herramientas en
    | medio. Al agotarse este presupuesto el asistente deja de iterar y contesta
    | diciendo qué alcanzó a hacer, en vez de que el servidor web corte la
    | petición con un 504 (que además deja el proceso vivo reteniendo el lock de
    | la sesión, tumbando el mensaje siguiente).
    |
    | La escalera de tiempos, de menor a mayor, debe respetarse:
    |   tiempo_max_turno  <  tiempo_max_respuesta  <  timeout del servidor web
    */
    'tiempo_max_turno' => env('ASISTENTE_TIEMPO_MAX_TURNO', 150),

    /*
    |--------------------------------------------------------------------------
    | Tiempo máximo de una respuesta (segundos)
    |--------------------------------------------------------------------------
    | El controlador del chat aplica este set_time_limit porque un turno puede
    | encadenar varias llamadas a Claude con consultas a Mongo en medio. Los
    | timeouts de nginx/PHP-FPM del servidor deben ser al menos igual de holgados.
    */
    'tiempo_max_respuesta' => env('ASISTENTE_TIEMPO_MAX', 220),

];

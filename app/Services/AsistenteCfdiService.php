<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\StreamInterface;

/**
 * Asistente de IA de la Bóveda Fiscal Digital (Claude / Anthropic Messages API).
 *
 * Cinco capacidades:
 *   1. Resolver dudas fiscales de México (con búsqueda web opcional para reglas
 *      y tasas vigentes).
 *   2. Analizar EN VIVO los CFDIs del usuario ('consultar_cfdis'): totales,
 *      agrupaciones y listados calculados en el momento, sin pasos intermedios.
 *   3. Explicar los módulos de la plataforma y CÓMO calculan sus valores, leyendo
 *      el código fuente real ('buscar_en_proyecto' y 'leer_archivo_proyecto').
 *   4. Generar archivos y guardarlos en el módulo "Mis Reportes":
 *      'generar_reporte_datos' (export de CFDIs reusando el pipeline existente) y
 *      'generar_documento' (Excel/CSV compuesto por el modelo, típicamente con los
 *      resultados de un análisis previo).
 *   5. Leer los archivos que el usuario adjunta al chat.
 *
 * El modelo decide QUÉ; el backend ejecuta el CÓMO con whitelist (ver
 * AsistenteConsultaService, AsistenteReporteService y AsistenteCodigoService).
 * El modelo nunca arma consultas crudas a la base ni toca el sistema de archivos.
 */
class AsistenteCfdiService
{
    public function __construct(
        private AsistenteReporteService $reportes,
        private AsistenteConsultaService $consultas,
        private AsistenteCodigoService $codigo,
    ) {
    }

    // -------------------------------------------------------------------------
    // Punto de entrada principal
    // -------------------------------------------------------------------------

    /**
     * Procesa un mensaje del usuario ejecutando el loop de tool-use de Claude.
     *
     * @param  array  $historial            Mensajes anteriores (formato Claude)
     * @param  array  $empresasPermitidas   Mapa [RFC => razón social] autorizadas
     * @param  int    $userId               Para auditoría y propiedad de reportes
     * @return array  ['respuesta', 'herramientas_usadas', 'mensajes']
     */
    public function procesarMensaje(array $historial, array $empresasPermitidas, int $userId = 0): array
    {
        $this->validarConfiguracion();

        $system   = $this->buildSystemPrompt($empresasPermitidas);
        $messages = $this->sanitizarHistorial($historial);

        $herramientasUsadas = [];
        $maxTurns = config('asistente.max_turns', 8);
        $inicioTurno = microtime(true);

        // Presupuesto del turno completo. Sin él, el único freno es max_turns y una
        // respuesta con varias herramientas puede pasarse del timeout del servidor
        // web: el usuario recibe un 504 sin explicación y el proceso sigue vivo
        // reteniendo el lock de la sesión. Rindiéndose a tiempo, contesta.
        $limiteTurno = $inicioTurno + (int) config('asistente.tiempo_max_turno', 150);

        for ($turn = 0; $turn < $maxTurns; $turn++) {
            if ($turn > 0 && microtime(true) > $limiteTurno) {
                return $this->resultadoSinTiempo($herramientasUsadas, $messages, $userId, $inicioTurno);
            }

            $inicioLlamada = microtime(true);
            $response = $this->llamarClaude($messages, $system);

            // El tiempo total de una respuesta se reparte entre las llamadas al modelo
            // y las herramientas. Registrarlo por separado permite ver, ante un chat
            // lento, si el cuello está en Claude o en la consulta a Mongo.
            $uso = $response['usage'] ?? [];

            Log::info('Asistente llamada a Claude', [
                'user_id'  => $userId,
                'turno'    => $turn + 1,
                'segundos' => round(microtime(true) - $inicioLlamada, 1),
                'stop'     => $response['stop_reason'] ?? null,
                // cache_lectura en 0 llamada tras llamada significa que algo rompe el
                // prefijo cacheado (ver el comentario del payload).
                'tokens_salida'  => $uso['output_tokens'] ?? null,
                'cache_lectura'  => $uso['cache_read_input_tokens'] ?? null,
                'cache_escritura' => $uso['cache_creation_input_tokens'] ?? null,
            ]);

            $contentBlocks = $response['content'] ?? [];
            $stopReason    = $response['stop_reason'] ?? '';

            // Conservar la respuesta del asistente íntegra (incluye bloques de
            // thinking y de búsqueda web, que deben reenviarse sin modificar).
            $messages[] = ['role' => 'assistant', 'content' => $contentBlocks];

            // El servidor pausó una herramienta propia (web_search): reanudar
            // reenviando la conversación tal cual, sin agregar tool_result.
            if ($stopReason === 'pause_turn') {
                continue;
            }

            if ($stopReason === 'tool_use') {
                $toolResults = [];

                foreach ($contentBlocks as $block) {
                    if (($block['type'] ?? '') !== 'tool_use') {
                        continue; // server_tool_use (web_search) se resuelve solo
                    }

                    $nombre = $block['name'];
                    $params = $block['input'] ?? [];

                    $inicioTool = microtime(true);
                    $resultado  = $this->ejecutarHerramienta($nombre, $params, $empresasPermitidas, $userId);
                    $herramientasUsadas[] = ['nombre' => $nombre, 'params' => $params];

                    Log::info('Asistente herramienta', [
                        'user_id'  => $userId,
                        'turno'    => $turn + 1,
                        'nombre'   => $nombre,
                        'segundos' => round(microtime(true) - $inicioTool, 1),
                        'error'    => $resultado['error'] ?? null,
                    ]);

                    $toolResults[] = [
                        'type'        => 'tool_result',
                        'tool_use_id' => $block['id'],
                        'content'     => json_encode($resultado, JSON_UNESCAPED_UNICODE),
                    ];
                }

                if (empty($toolResults)) {
                    // tool_use sin herramientas propias: salir con lo que haya.
                    return $this->resultadoFinal($contentBlocks, $herramientasUsadas, $messages);
                }

                // Todos los tool_result deben ir en UN solo mensaje de rol user.
                $messages[] = ['role' => 'user', 'content' => $toolResults];
                continue;
            }

            // stop_reason = 'end_turn' o 'max_tokens' → respuesta final.
            Log::info('Asistente turno completo', [
                'user_id'      => $userId,
                'llamadas'     => $turn + 1,
                'herramientas' => count($herramientasUsadas),
                'segundos'     => round(microtime(true) - $inicioTurno, 1),
            ]);

            return $this->resultadoFinal($contentBlocks, $herramientasUsadas, $messages);
        }

        return [
            'respuesta'           => 'Se alcanzó el límite de iteraciones. Por favor reformula tu solicitud.',
            'herramientas_usadas' => $herramientasUsadas,
            'mensajes'            => $messages,
        ];
    }

    /**
     * Cierre del turno cuando se agota el presupuesto de tiempo: en vez de dejar que
     * el servidor web corte la petición, se contesta diciendo qué alcanzó a hacer.
     *
     * El historial NO incluye este mensaje sintético: se devuelven los mensajes tal
     * como iban, para que el siguiente intento reanude desde un estado válido.
     */
    private function resultadoSinTiempo(array $herramientasUsadas, array $messages, int $userId, float $inicioTurno): array
    {
        $segundos = round(microtime(true) - $inicioTurno, 1);

        Log::warning('Asistente: turno detenido por presupuesto de tiempo', [
            'user_id' => $userId, 'segundos' => $segundos,
            'herramientas' => array_column($herramientasUsadas, 'nombre'),
        ]);

        $hechas = array_unique(array_column($herramientasUsadas, 'nombre'));

        $respuesta = "Me quedé sin tiempo para terminar esta respuesta (tardé {$segundos} s).";
        if (!empty($hechas)) {
            $respuesta .= ' Alcancé a ejecutar: ' . implode(', ', $hechas) . '.';
        }
        $respuesta .= ' Vuelve a pedírmelo acotando la solicitud —un periodo más corto,'
            . ' una empresa a la vez o un solo tipo de análisis— y podré completarla.';

        return [
            'respuesta'           => $respuesta,
            'herramientas_usadas' => $herramientasUsadas,
            'mensajes'            => $messages,
        ];
    }

    private function resultadoFinal(array $contentBlocks, array $herramientasUsadas, array $messages): array
    {
        return [
            'respuesta'           => $this->extraerTexto($contentBlocks),
            'herramientas_usadas' => $herramientasUsadas,
            'mensajes'            => $messages,
        ];
    }

    // -------------------------------------------------------------------------
    // Llamada a Claude (Anthropic Messages API)
    // -------------------------------------------------------------------------

    /** Endpoint de la Messages API. */
    private const URL_API = 'https://api.anthropic.com/v1/messages';

    /**
     * Segundos que puede pasar el flujo SIN enviar nada antes de darlo por muerto.
     * La API manda eventos 'ping' periódicos, así que un silencio largo es una
     * conexión caída, no un modelo pensando.
     */
    private const SILENCIO_MAX = 45;

    private function llamarClaude(array $messages, string $system): array
    {
        $payload = [
            'model'      => config('asistente.anthropic_model', 'claude-sonnet-4-6'),
            'max_tokens' => 8192,
            'messages'   => $messages,
            'tools'      => $this->getToolDefinitions(),

            /*
             * Caché de prompt. Una respuesta encadena varias llamadas que reenvían el
             * MISMO preámbulo: las definiciones de herramientas y el system prompt.
             * La API arma el prefijo en el orden herramientas → system → messages, así
             * que este único punto de corte al final del system cubre ambos: de la
             * segunda llamada del turno en adelante ese prefijo se lee de caché.
             *
             * Cuidado al editar el system prompt: el prefijo se compara byte a byte y
             * cualquier dato volátil que entre antes de este corte anula la caché. Lo
             * más variable que lleva hoy es la fecha (cambia una vez al día) y la lista
             * de RFC del usuario (fija durante su sesión).
             */
            'system'     => [[
                'type'          => 'text',
                'text'          => $system,
                'cache_control' => ['type' => 'ephemeral'],
            ]],
        ];

        // Razonamiento adaptativo: el modelo decide cuánto pensar antes de responder.
        if (config('asistente.thinking', true)) {
            $payload['thinking'] = ['type' => 'adaptive'];
        }

        // Profundidad del razonamiento y del gasto de tokens. Es la palanca de latencia
        // más directa: casi todo el tiempo de una respuesta se va en generar, no en
        // consultar. 'high' es el valor por omisión de la API; 'medium' responde
        // bastante más rápido y suele bastar para preguntas de datos.
        $esfuerzo = trim((string) config('asistente.esfuerzo', ''));
        if ($esfuerzo !== '') {
            $payload['output_config'] = ['effort' => $esfuerzo];
        }

        $presupuesto = (int) config('asistente.timeout_api', 120);

        try {
            return config('asistente.stream', true)
                ? $this->llamarClaudeEnFlujo($payload, $presupuesto)
                : $this->llamarClaudeDeUnaVez($payload, $presupuesto);
        } catch (ConnectionException $e) {
            // El mensaje crudo de cURL ("Operation timed out after 120001 milliseconds
            // with 0 bytes received") no le dice nada al usuario. Se traduce.
            throw new \RuntimeException(
                "No hubo respuesta de la API de Claude en {$presupuesto} segundos. "
                . 'Vuelve a intentarlo; si se repite, prueba con una solicitud más acotada '
                . '(un periodo o una empresa a la vez).'
            );
        }
    }

    private function encabezados(): array
    {
        return [
            'x-api-key'         => config('asistente.anthropic_api_key'),
            'anthropic-version' => '2023-06-01',
            'content-type'      => 'application/json',
        ];
    }

    /**
     * Llamada clásica: la API retiene TODA la respuesta hasta terminar de generarla,
     * así que el cliente no recibe un solo byte mientras tanto. Si el turno se alarga,
     * el resultado es un timeout "con 0 bytes recibidos" en el que no se distingue un
     * modelo trabajando de una conexión muerta. Se conserva como alternativa
     * (ASISTENTE_STREAM=false) por si el servidor no puede abrir el flujo.
     */
    private function llamarClaudeDeUnaVez(array $payload, int $presupuesto): array
    {
        $response = Http::withHeaders($this->encabezados())
            ->timeout($presupuesto)
            ->post(self::URL_API, $payload);

        if ($response->failed()) {
            $error = $response->json('error.message') ?? $response->body();
            throw new \RuntimeException('Error Claude: ' . $error);
        }

        return $response->json();
    }

    /**
     * Llamada en streaming (SSE). La respuesta llega por eventos desde el primer
     * segundo, así que la conexión nunca queda muda: se puede aplicar un presupuesto
     * total y un tope de silencio reales, y se sabe si el modelo está trabajando.
     * Los eventos se reensamblan en la MISMA estructura que devuelve la llamada
     * clásica, de modo que el resto del servicio no cambia.
     */
    private function llamarClaudeEnFlujo(array $payload, int $presupuesto): array
    {
        $payload['stream'] = true;

        $response = Http::withHeaders($this->encabezados())
            ->timeout($presupuesto)
            ->withOptions(['stream' => true])
            ->post(self::URL_API, $payload);

        if ($response->failed()) {
            $error = $response->json('error.message') ?? $response->body();
            throw new \RuntimeException('Error Claude: ' . $error);
        }

        return $this->ensamblarFlujo($response->toPsrResponse()->getBody(), $presupuesto);
    }

    /**
     * Lee el flujo SSE línea por línea y reconstruye el mensaje final.
     *
     * Cada línea "data: {...}" trae su propio campo 'type', así que las líneas
     * "event:" se ignoran sin perder información.
     */
    private function ensamblarFlujo(StreamInterface $cuerpo, int $presupuesto): array
    {
        $recurso = $cuerpo->detach();

        if (!is_resource($recurso)) {
            throw new \RuntimeException(
                'No se pudo abrir el flujo de respuesta de Claude. '
                . 'Desactiva el streaming con ASISTENTE_STREAM=false si el problema persiste.'
            );
        }

        stream_set_timeout($recurso, self::SILENCIO_MAX);

        $mensaje     = ['content' => []];
        $jsonTool    = [];   // índice del bloque => JSON parcial de un tool_use
        $limite      = microtime(true) + $presupuesto;
        $primerDato  = null;

        try {
            while (!feof($recurso)) {
                $linea = fgets($recurso);

                if ($linea === false) {
                    $meta = stream_get_meta_data($recurso);
                    if (!empty($meta['timed_out'])) {
                        throw new \RuntimeException(
                            'La API de Claude dejó de responder a media respuesta ('
                            . self::SILENCIO_MAX . ' s sin datos). Vuelve a intentarlo.'
                        );
                    }
                    break; // fin del flujo
                }

                $primerDato ??= microtime(true);

                if (microtime(true) > $limite) {
                    throw new \RuntimeException(
                        "Claude no terminó de responder dentro de los {$presupuesto} segundos permitidos. "
                        . 'Prueba con una solicitud más acotada (un periodo o una empresa a la vez).'
                    );
                }

                if (!str_starts_with($linea, 'data:')) {
                    continue;
                }

                $evento = json_decode(trim(substr($linea, 5)), true);

                if (is_array($evento)) {
                    $this->aplicarEvento($mensaje, $jsonTool, $evento);
                }
            }
        } finally {
            fclose($recurso);
        }

        // Un flujo que termina sin bloques es una conexión cortada, no una respuesta
        // vacía: si se dejara pasar, el turno agregaría un mensaje de assistant sin
        // contenido y la siguiente llamada a la API lo rechazaría.
        if (empty($mensaje['content'])) {
            throw new \RuntimeException(
                'La API de Claude cerró la conexión sin enviar respuesta. Vuelve a intentarlo.'
            );
        }

        // Los bloques llegan indexados por 'index'; el resto del servicio espera una lista.
        ksort($mensaje['content']);
        $mensaje['content'] = array_values($mensaje['content']);

        return $mensaje;
    }

    /**
     * Aplica un evento del flujo sobre el mensaje en construcción.
     *
     * Los bloques se copian tal como llegan en 'content_block_start' (así se
     * conservan íntegros los que no se generan por partes, como los resultados de
     * la búsqueda web) y los deltas solo van agregando texto, razonamiento, firma
     * o el JSON de entrada de una herramienta.
     */
    private function aplicarEvento(array &$mensaje, array &$jsonTool, array $evento): void
    {
        $indice = $evento['index'] ?? 0;

        switch ($evento['type'] ?? '') {
            case 'message_start':
                $mensaje = $evento['message'] ?? [];
                $mensaje['content'] = [];
                break;

            case 'content_block_start':
                $mensaje['content'][$indice] = $evento['content_block'] ?? [];
                break;

            case 'content_block_delta':
                $delta  = $evento['delta'] ?? [];
                $bloque = &$mensaje['content'][$indice];

                switch ($delta['type'] ?? '') {
                    case 'text_delta':
                        $bloque['text'] = ($bloque['text'] ?? '') . ($delta['text'] ?? '');
                        break;
                    case 'thinking_delta':
                        $bloque['thinking'] = ($bloque['thinking'] ?? '') . ($delta['thinking'] ?? '');
                        break;
                    case 'signature_delta':
                        // La firma del bloque de thinking debe reenviarse intacta.
                        $bloque['signature'] = ($bloque['signature'] ?? '') . ($delta['signature'] ?? '');
                        break;
                    case 'input_json_delta':
                        $jsonTool[$indice] = ($jsonTool[$indice] ?? '') . ($delta['partial_json'] ?? '');
                        break;
                }

                unset($bloque);
                break;

            case 'content_block_stop':
                if (isset($jsonTool[$indice])) {
                    $mensaje['content'][$indice]['input'] = json_decode($jsonTool[$indice], true) ?: [];
                    unset($jsonTool[$indice]);
                }
                break;

            case 'message_delta':
                // Trae stop_reason y stop_sequence del mensaje ya terminado.
                foreach ($evento['delta'] ?? [] as $clave => $valor) {
                    $mensaje[$clave] = $valor;
                }
                // El consumo de salida viaja aparte del delta, no dentro.
                if (isset($evento['usage'])) {
                    $mensaje['usage'] = array_merge($mensaje['usage'] ?? [], $evento['usage']);
                }
                break;

            case 'error':
                throw new \RuntimeException(
                    'Error Claude: ' . ($evento['error']['message'] ?? 'el flujo devolvió un error sin detalle.')
                );
        }
    }

    // -------------------------------------------------------------------------
    // Definición de herramientas (Claude tool use)
    // -------------------------------------------------------------------------

    private function getToolDefinitions(): array
    {
        $tools = [];

        // Consulta en vivo: el asistente analiza los CFDIs dentro del turno.
        if (config('asistente.consulta_datos', true)) {
            $tools[] = [
                'name'        => 'consultar_cfdis',
                'description' => 'Consulta EN VIVO los CFDIs del usuario y devuelve cifras ya calculadas '
                    . '(totales, agrupaciones y listados) dentro de esta misma respuesta, sin generar archivos ni esperar procesos. '
                    . 'ÚSALA SIEMPRE que la pregunta dependa de los datos reales del contribuyente: cuánto facturó, cuánto IVA trasladó o retuvo, '
                    . 'cuántos CFDIs tiene, quiénes son sus principales clientes o proveedores, cómo se comportó mes a mes, qué facturas siguen pendientes de pago, etc. '
                    . 'Nunca inventes ni estimes cifras del contribuyente: consúltalas con esta herramienta. '
                    . 'Puedes llamarla varias veces (distintos periodos, empresas o cortes) y después usar generar_documento para entregar los resultados en un archivo. '
                    . 'Devuelve importes en MXN, con los egresos (tipo E) en negativo, igual que los reportes de la plataforma.',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => $this->esquemaConsulta(),
                    'required'   => ['fuente', 'rfc', 'fecha_inicial', 'fecha_final'],
                ],
            ];
        }

        // Exportar el resultado de una consulta SIN que el modelo reescriba la tabla.
        if (config('asistente.consulta_datos', true)) {
            $tools[] = [
                'name'        => 'exportar_consulta',
                'description' => 'Ejecuta el MISMO análisis que consultar_cfdis y guarda su resultado como archivo Excel en "Mis Reportes", '
                    . 'sin que tengas que escribir las filas: el servidor arma la tabla con las cifras que calcula. '
                    . 'ES LA FORMA PREFERIDA de entregar un análisis en archivo — mucho más rápida y sin riesgo de equivocar una cifra al transcribirla. '
                    . 'Recibe los mismos parámetros que consultar_cfdis más el título del archivo. '
                    . 'Reserva generar_documento para tablas que compones tú con información que no sale de una sola consulta.',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => array_merge($this->esquemaConsulta(), [
                        'titulo'      => ['type' => 'string', 'description' => 'Título del archivo (ej. "Top 10 de conceptos por monto")'],
                        'descripcion' => ['type' => 'string', 'description' => 'Nota opcional bajo el título; incluye empresa, periodo y filtros aplicados.'],
                        'formato'     => ['type' => 'string', 'enum' => ['xlsx', 'csv'], 'description' => 'xlsx (Excel, predeterminado) o csv.'],
                    ]),
                    'required' => ['fuente', 'rfc', 'fecha_inicial', 'fecha_final', 'titulo'],
                ],
            ];
        }

        $tools = array_merge($tools, [
            [
                'name'        => 'generar_reporte_datos',
                'description' => 'Genera un reporte CSV de CFDIs (facturas) emitidos o recibidos para una empresa y periodo, con filtros opcionales, y lo guarda en el módulo "Mis Reportes" (se procesa en segundo plano). Úsalo cuando el usuario pida exportar/descargar sus facturas o un listado de CFDIs. Confirma RFC y periodo antes de llamarlo.',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'fuente'        => ['type' => 'string', 'enum' => ['emitidas', 'recibidas'], 'description' => 'Si son facturas emitidas o recibidas por la empresa'],
                        'rfc'           => ['type' => 'string', 'description' => 'RFC de la empresa (debe ser uno de los autorizados)'],
                        'fecha_inicial' => ['type' => 'string', 'description' => 'Fecha inicial del periodo, formato YYYY-MM-DD'],
                        'fecha_final'   => ['type' => 'string', 'description' => 'Fecha final del periodo, formato YYYY-MM-DD'],
                        'filtros'       => $this->esquemaFiltros(),
                    ],
                    'required' => ['fuente', 'rfc', 'fecha_inicial', 'fecha_final'],
                ],
            ],
            [
                'name'        => 'generar_documento',
                'description' => 'Genera un archivo Excel (o CSV) a la medida cuyo contenido tú compones (resúmenes, análisis, comparativos, tablas) y lo guarda en el módulo "Mis Reportes". '
                    . 'Úsalo cuando el usuario pida un documento/resumen/tabla que no es una simple exportación de CFDIs, y en particular para entregar los RESULTADOS de un análisis hecho con consultar_cfdis. '
                    . 'Construye las filas con las cifras que te devolvió consultar_cfdis (o con lo que ya tengas de la conversación o de la búsqueda web). '
                    . 'No inventes cifras de las facturas del usuario: obtenlas con consultar_cfdis, o usa generar_reporte_datos si lo que hace falta es el listado completo de CFDIs.',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'titulo'      => ['type' => 'string', 'description' => 'Título del documento'],
                        'descripcion' => ['type' => 'string', 'description' => 'Descripción/nota opcional que va bajo el título'],
                        'rfc'         => ['type' => 'string', 'description' => 'RFC de la empresa relacionada, opcional (debe ser autorizado si se incluye)'],
                        'formato'     => ['type' => 'string', 'enum' => ['xlsx', 'csv'], 'description' => 'Formato del archivo: xlsx (Excel, predeterminado) o csv.'],
                        'columnas'    => [
                            'type'        => 'array',
                            'description' => 'Encabezados de columna, en orden',
                            'items'       => ['type' => 'string'],
                        ],
                        'filas'       => [
                            'type'        => 'array',
                            'description' => 'Filas de datos. Cada fila es un arreglo de celdas en el mismo orden que "columnas".',
                            'items'       => [
                                'type'  => 'array',
                                'items' => ['type' => ['string', 'number', 'boolean', 'null']],
                            ],
                        ],
                    ],
                    'required' => ['titulo', 'columnas', 'filas'],
                ],
            ],
        ]);

        // Lectura del código del proyecto: permite explicar CÓMO se calcula cada valor.
        if (config('asistente.acceso_codigo', true)) {
            $tools[] = [
                'name'        => 'buscar_en_proyecto',
                'description' => 'Busca en el código fuente y la documentación de la plataforma (solo lectura). '
                    . 'Úsala cuando el usuario pregunte CÓMO se calcula o de dónde sale un valor de algún módulo '
                    . '(determinación de impuestos, ISAN, análisis de ingresos, PPD/PUE, auditoría preventiva, retenciones, columnas de un reporte, etc.). '
                    . 'Primero localiza el archivo con esta herramienta y después léelo con leer_archivo_proyecto: responde con la lógica REAL del código, no de memoria.',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'texto'  => ['type' => 'string', 'description' => 'Texto a buscar (literal, sin distinguir mayúsculas): nombre de función, variable, etiqueta de columna, concepto fiscal...'],
                        'tipo'   => ['type' => 'string', 'enum' => ['contenido', 'nombre'], 'description' => 'contenido = busca dentro de los archivos (predeterminado). nombre = busca por nombre/ruta de archivo; con texto vacío lista lo que hay en "ruta".'],
                        'ruta'   => ['type' => 'string', 'description' => 'Carpeta o archivo donde acotar la búsqueda, relativo a la raíz del proyecto (ej. app/Services). Opcional.'],
                        'limite' => ['type' => 'integer', 'description' => 'Máximo de coincidencias (1-100, por omisión 30).'],
                    ],
                    'required' => ['texto'],
                ],
            ];

            $tools[] = [
                'name'        => 'leer_archivo_proyecto',
                'description' => 'Lee un archivo del código fuente o de la documentación de la plataforma, con las líneas numeradas (solo lectura). '
                    . 'Úsala después de buscar_en_proyecto para revisar la implementación y explicarle al usuario, paso a paso y en lenguaje claro, cómo se obtiene un valor. '
                    . 'Cita el archivo y las líneas en tu respuesta; no le muestres bloques largos de código salvo que lo pida.',
                'input_schema' => [
                    'type'       => 'object',
                    'properties' => [
                        'ruta'   => ['type' => 'string', 'description' => 'Ruta del archivo relativa a la raíz del proyecto (ej. app/Services/DeterminacionImpuestosService.php).'],
                        'desde'  => ['type' => 'integer', 'description' => 'Línea inicial (por omisión 1).'],
                        'lineas' => ['type' => 'integer', 'description' => 'Cuántas líneas leer (por omisión 400, máximo 1200).'],
                    ],
                    'required' => ['ruta'],
                ],
            ];
        }

        // Búsqueda web (herramienta de servidor de Anthropic) para reglas/tasas vigentes.
        if (config('asistente.web_search', true)) {
            $tools[] = [
                'type'     => 'web_search_20260209',
                'name'     => 'web_search',
                'max_uses' => (int) config('asistente.web_search_max_uses', 5),
            ];
        }

        return $tools;
    }

    /**
     * Esquema de la consulta de CFDIs, compartido por consultar_cfdis y
     * exportar_consulta: analizar y exportar aceptan exactamente los mismos
     * parámetros, de modo que el modelo pasa de uno al otro sin reaprender nada
     * y el archivo corresponde punto por punto con lo que vio en el chat.
     */
    private function esquemaConsulta(): array
    {
        return [
            'fuente'        => ['type' => 'string', 'enum' => ['emitidas', 'recibidas'], 'description' => 'Si son facturas emitidas o recibidas por la empresa'],
            'rfc'           => ['type' => 'string', 'description' => 'RFC de la empresa (debe ser uno de los autorizados)'],
            'fecha_inicial' => ['type' => 'string', 'description' => 'Fecha inicial del periodo, formato YYYY-MM-DD'],
            'fecha_final'   => ['type' => 'string', 'description' => 'Fecha final del periodo, formato YYYY-MM-DD'],
            'analisis'      => [
                'type' => 'string',
                'enum' => ['resumen', 'agrupado', 'listado'],
                'description' => 'resumen = totales del periodo con su corte por tipo de comprobante (I/E/P). '
                    . 'agrupado = los mismos totales desglosados por la dimensión de agrupar_por. '
                    . 'listado = comprobantes individuales (uuid, fecha, contraparte, importes, estado). '
                    . 'Todos incluyen los totales del periodo. Por omisión: resumen.',
            ],
            'agrupar_por'   => [
                'type' => 'string',
                'enum' => AsistenteConsultaService::AGRUPACIONES,
                'description' => 'Obligatorio con analisis=agrupado. contraparte = cliente (en emitidas) o proveedor (en recibidas). '
                    . 'claveprodserv agrupa por clave de producto/servicio sumando el importe de cada concepto '
                    . '(ahí "comprobantes" cuenta conceptos, no CFDIs).',
            ],
            'limite'        => ['type' => 'integer', 'description' => 'Máximo de grupos o de comprobantes (1-100, por omisión 20). Para un "top diez", 10.'],
            'orden'         => [
                'type' => 'string',
                'enum' => ['total', 'conteo', 'clave', 'fecha', 'saldo'],
                'description' => 'En agrupado: total (por monto, el predeterminado salvo en mes/dia que van cronológicos), conteo o clave. '
                    . 'En listado: fecha (predeterminado), total o saldo.',
            ],
            'filtros'       => $this->esquemaFiltros(),
        ];
    }

    /**
     * Esquema de los filtros de CFDI, compartido por consultar_cfdis y
     * generar_reporte_datos: el asistente acota igual el análisis en vivo y el
     * export, y el backend los valida contra la misma whitelist.
     */
    private function esquemaFiltros(): array
    {
        return [
            'type'        => 'object',
            'description' => 'Filtros opcionales para acotar los CFDIs.',
            'properties'  => [
                'tipodecomprobante'     => ['type' => 'string', 'description' => 'I=Ingreso, E=Egreso, P=Pago'],
                'metodopago'            => ['type' => 'string', 'description' => 'PUE (una exhibición) o PPD (parcialidades/diferido)'],
                'estadosat'             => ['type' => 'string', 'description' => 'Vigente o Cancelado'],
                'rfc_emisor'            => ['type' => 'string', 'description' => 'RFC del emisor (útil en recibidas)'],
                'nombre_emisor'         => ['type' => 'string', 'description' => 'Nombre/razón social del emisor (recibidas)'],
                'rfc_receptor'          => ['type' => 'string', 'description' => 'RFC del receptor (útil en emitidas)'],
                'nombre_receptor'       => ['type' => 'string', 'description' => 'Nombre/razón social del receptor (emitidas)'],
                'serie'                 => ['type' => 'string', 'description' => 'Serie del comprobante'],
                'folio'                 => ['type' => 'string', 'description' => 'Folio del comprobante'],
                'usocfdi'               => ['type' => 'string', 'description' => 'Clave de uso de CFDI (ej. G03)'],
                'formapago'             => ['type' => 'string', 'description' => 'Clave de forma de pago (ej. 01, 03)'],
                'claveprodserv'         => ['type' => 'string', 'description' => 'Clave de producto/servicio del SAT en los conceptos'],
                'descripcion'           => ['type' => 'string', 'description' => 'Texto contenido en la descripción de algún concepto'],
                'vin'                   => ['type' => 'string', 'description' => 'VIN/NIV del complemento de venta de vehículos (coincidencia parcial)'],
                'estado_pago'           => ['type' => 'string', 'enum' => ['pendiente', 'pagada'], 'description' => 'Estado de cobro/pago del CFDI. Aplica a comprobantes PPD: "pendiente" = aún con saldo, sin complemento(s) de pago que lo liquiden; "pagada" = liquidada. Para PPD pendientes combínalo SIEMPRE con metodopago=PPD.'],
            ],
        ];
    }

    // -------------------------------------------------------------------------
    // Router de herramientas propias
    // -------------------------------------------------------------------------

    private function ejecutarHerramienta(string $nombre, array $params, array $empresas, int $userId): array
    {
        switch ($nombre) {
            case 'consultar_cfdis':
                $rfc = strtoupper(trim($params['rfc'] ?? ''));
                if (!array_key_exists($rfc, $empresas)) {
                    return ['error' => "RFC {$rfc} no está autorizado para este usuario."];
                }
                $params['rfc'] = $rfc;
                return $this->consultas->consultar($params);

            case 'exportar_consulta':
                $rfc = strtoupper(trim($params['rfc'] ?? ''));
                if (!array_key_exists($rfc, $empresas)) {
                    return ['error' => "RFC {$rfc} no está autorizado para este usuario."];
                }
                $params['rfc'] = $rfc;
                return $this->exportarConsulta($params, $empresas[$rfc] ?? null, $userId);

            case 'buscar_en_proyecto':
                return $this->codigo->buscar($params);

            case 'leer_archivo_proyecto':
                return $this->codigo->leer($params);

            case 'generar_reporte_datos':
                $rfc = strtoupper(trim($params['rfc'] ?? ''));
                if (!array_key_exists($rfc, $empresas)) {
                    return ['error' => "RFC {$rfc} no está autorizado para este usuario."];
                }
                return $this->reportes->generarReporteDatos($userId, $params, $empresas[$rfc] ?? null);

            case 'generar_documento':
                $rfc   = strtoupper(trim($params['rfc'] ?? ''));
                $razon = null;
                if ($rfc !== '') {
                    if (!array_key_exists($rfc, $empresas)) {
                        return ['error' => "RFC {$rfc} no está autorizado para este usuario."];
                    }
                    $razon = $empresas[$rfc] ?? null;
                }
                return $this->reportes->generarDocumento($userId, $params, $rfc ?: null, $razon);

            default:
                return ['error' => "Herramienta desconocida: {$nombre}"];
        }
    }

    /**
     * Corre la consulta y guarda su resultado como archivo, armando la tabla en el
     * backend. Evita el paso caro: que el modelo reescriba cada cifra como
     * argumento de generar_documento (medido en producción, casi 100 s para una
     * tabla que aquí se arma en milisegundos).
     */
    private function exportarConsulta(array $params, ?string $razonSocial, int $userId): array
    {
        $titulo = trim((string) ($params['titulo'] ?? ''));
        if ($titulo === '') {
            return ['error' => 'Se requiere un título para el archivo.'];
        }

        $resultado = $this->consultas->consultar($params);

        if (isset($resultado['error'])) {
            return $resultado;
        }
        if (($resultado['comprobantes'] ?? 0) === 0) {
            return ['error' => 'La consulta no devolvió comprobantes, así que no hay nada que exportar. '
                . ($resultado['mensaje'] ?? '')];
        }

        $tabla = $this->consultas->tabular($resultado);

        // La descripción deja el archivo autoexplicativo: empresa, periodo y filtros.
        $descripcion = trim((string) ($params['descripcion'] ?? ''));
        if ($descripcion === '') {
            $descripcion = $resultado['rfc'] . ' · ' . ucfirst($resultado['fuente'])
                . ' · ' . $resultado['periodo'];
            if (!empty($resultado['filtros_usados'])) {
                $descripcion .= ' · filtros: ' . implode(', ', $resultado['filtros_usados']);
            }
        }

        $documento = $this->reportes->generarDocumento($userId, [
            'titulo'      => $titulo,
            'descripcion' => $descripcion,
            'columnas'    => $tabla['columnas'],
            'filas'       => $tabla['filas'],
            'formato'     => $params['formato'] ?? 'xlsx',
        ], $resultado['rfc'], $razonSocial);

        if (isset($documento['error'])) {
            return $documento;
        }

        // Se devuelven también las cifras para que el modelo pueda comentarlas en el
        // chat sin tener que volver a consultar.
        return $documento + [
            'periodo'        => $resultado['periodo'],
            'comprobantes'   => $resultado['comprobantes'],
            'totales'        => $resultado['totales'],
            'grupos'         => $resultado['grupos'] ?? null,
            'documentos'     => $resultado['documentos'] ?? null,
            'aviso_truncado' => $resultado['aviso_truncado'] ?? null,
        ];
    }

    // -------------------------------------------------------------------------
    // Helpers de formato Claude
    // -------------------------------------------------------------------------

    /** Extrae el texto de los bloques de content de una respuesta de Claude. */
    private function extraerTexto(array $contentBlocks): string
    {
        $partes = [];
        foreach ($contentBlocks as $block) {
            if (($block['type'] ?? '') === 'text') {
                $partes[] = $block['text'] ?? '';
            }
        }

        return trim(implode("\n", $partes));
    }

    /**
     * Deja el historial en un estado válido para Claude.
     *
     * 1) Si detecta mensajes en el formato antiguo de OpenAI (rol "tool",
     *    "tool_calls", etc.) —sesiones de chat activas durante el cambio de
     *    proveedor— conserva solo desde el último turno de usuario real.
     * 2) En operación normal recorta los mensajes iniciales hasta el primer
     *    turno de usuario real (rol user con content string), por si el
     *    controlador recortó el historial a la mitad de un intercambio de
     *    herramientas. Claude exige iniciar con rol user y que cada tool_result
     *    tenga su tool_use previo.
     */
    private function sanitizarHistorial(array $historial): array
    {
        $tieneFormatoAntiguo = false;
        foreach ($historial as $m) {
            if (($m['role'] ?? '') === 'tool'
                || isset($m['tool_calls'])
                || isset($m['tool_call_id'])
                || isset($m['function_call'])) {
                $tieneFormatoAntiguo = true;
                break;
            }
        }

        if ($tieneFormatoAntiguo) {
            for ($i = count($historial) - 1; $i >= 0; $i--) {
                $m = $historial[$i];
                if (($m['role'] ?? '') === 'user' && is_string($m['content'] ?? null)) {
                    return array_values(array_slice($historial, $i));
                }
            }
            return [];
        }

        while (!empty($historial)) {
            if ($this->esInicioValidoDeUsuario($historial[0])) {
                break;
            }

            array_shift($historial);
        }

        return array_values($historial);
    }

    /**
     * ¿El mensaje puede ser el primer turno del historial? Debe ser de rol user y no un
     * "portador de tool_result" (esos requieren su tool_use previo). Acepta contenido en
     * string o en bloques válidos (texto/imagen/documento) — necesario para los turnos
     * con adjuntos, cuyo content es un arreglo, no un string.
     */
    private function esInicioValidoDeUsuario(array $m): bool
    {
        if (($m['role'] ?? '') !== 'user') {
            return false;
        }

        $content = $m['content'] ?? null;

        if (is_string($content)) {
            return true;
        }

        if (is_array($content) && !empty($content)) {
            foreach ($content as $bloque) {
                if (($bloque['type'] ?? '') === 'tool_result') {
                    return false; // es un mensaje portador de resultados de herramienta
                }
            }
            return true;
        }

        return false;
    }

    // -------------------------------------------------------------------------
    // System prompt
    // -------------------------------------------------------------------------

    private function buildSystemPrompt(array $empresasPermitidas): string
    {
        if (empty($empresasPermitidas)) {
            $rfcsList = 'ninguna asignada';
        } else {
            $lineas = [];
            foreach ($empresasPermitidas as $rfc => $razon) {
                $lineas[] = '- ' . $rfc . ($razon ? ' (' . $razon . ')' : '');
            }
            $rfcsList = "\n" . implode("\n", $lineas);
        }

        $fechaHoy   = date('Y-m-d');
        $mapaCodigo = AsistenteCodigoService::mapaModulos();

        return <<<PROMPT
Eres el asistente de IA de la plataforma "Bóveda Fiscal Digital", un sistema mexicano de gestión de CFDIs (facturas electrónicas) y análisis fiscal. Tu propósito es:

1. Analizar los CFDIs reales del usuario y responder con cifras, no con estimaciones.
2. Resolver dudas fiscales de México (CFDI, ISR, IVA, retenciones, complementos de pago, cancelaciones, obligaciones del SAT, etc.) de forma clara y precisa.
3. Explicar los módulos de la plataforma, para qué sirven y CÓMO calculan sus valores (leyendo el código fuente del proyecto).
4. Generar archivos a la medida y guardarlos en el módulo "Mis Reportes".

Fecha de hoy: {$fechaHoy}. Si el usuario menciona un mes sin año, asume el año actual.

# Empresas (RFCs) autorizadas para este usuario
{$rfcsList}
NUNCA generes reportes ni reveles información de RFCs distintos a los autorizados.

# Módulos de la plataforma
Sección Emitidas:
- Reporte Emitidas: listado detallado de CFDIs emitidos (con sus complementos de pago, notas de crédito y anticipos relacionados).
- Comp. de Pagos (emitidas): complementos de pago (REP) emitidos.
- Análisis PPD: CFDIs con método de pago PPD (Pago en Parcialidades o Diferido) y su seguimiento de pagos.
- Análisis PUE: CFDIs con método PUE (Pago en Una sola Exhibición); el ingreso se considera percibido al timbrar.
- Análisis de Ingresos: análisis de los ingresos del periodo.
- Análisis de Nómina: análisis de los CFDIs de nómina emitidos.
- Refacturaciones: detección y análisis de comprobantes que sustituyen/refacturan a otros.
- PPD Pendientes Corp.: facturas PPD emitidas que aún no tienen su complemento de pago (REP pendiente).

Sección Recibidas:
- Reporte Recibidas: listado detallado de CFDIs recibidos.
- Cancelaciones Recibidas: seguimiento y gestión de cancelaciones de CFDIs recibidos.
- Análisis de Retenciones: análisis de CFDIs de retenciones.
- Retenciones Consolidadas: consolidado de retenciones.
- Comp. de Pagos (recibidas): complementos de pago recibidos.
- Análisis PPD / PPD Pendientes Corp.: equivalentes a los de emitidas pero para CFDIs recibidos.

Transversales:
- Conciliación SAT: concilia los CFDIs descargados contra lo que el SAT tiene registrado.
- Auditoría Preventiva (Análisis Fiscal): revisión fiscal preventiva sobre los comprobantes.
- Contabilidad Electrónica: generación/análisis de la contabilidad electrónica para el SAT.
- Reporte SAT vs ERP: concilia lo del SAT contra el ERP del cliente.
- Mis Reportes: bandeja donde se almacenan y descargan los archivos generados, incluidos los que tú creas.
- Novedades ("Qué hay de nuevo"): avisos de lo que cambió en la plataforma. Aparecen al entrar y quedan consultables en su historial; publicarlos requiere permiso de administración.

Si no estás seguro del detalle exacto de un módulo, dilo con honestidad y sugiere abrirlo; no inventes funciones que no conoces.

# Análisis de datos en vivo (`consultar_cfdis`)
Tienes acceso directo a los CFDIs del usuario. Cuando la pregunta dependa de sus datos reales —cuánto facturó, cuánto IVA trasladó o retuvo, cuántos comprobantes emitió, sus principales clientes o proveedores, el comportamiento mes a mes, qué sigue pendiente de pago, comparar dos periodos o dos empresas— consulta con `consultar_cfdis` y responde con las cifras que devuelva. Nunca inventes, estimes ni "recuerdes" cifras del contribuyente, y no le pidas al usuario que genere un reporte para que tú puedas analizarlo: la consulta es inmediata y no requiere pasos intermedios.

Cómo usarla bien:
- `analisis=resumen` para el panorama del periodo (incluye el corte por tipo I/E/P). `analisis=agrupado` con `agrupar_por` para desglosar (mes, contraparte, metodopago, estadosat, estado_pago, usocfdi, serie, claveprodserv...). `analisis=listado` para ver comprobantes individuales.
- Varias llamadas están bien: un periodo contra otro, emitidas contra recibidas, una empresa contra otra. Haz las que necesites y luego integra la lectura.
- Convención de importes: MXN (los CFDI en USD se convierten con su tipo de cambio) y los egresos (tipo E, notas de crédito) suman en NEGATIVO, igual que en los reportes de la plataforma. Tenlo en cuenta al interpretar: el total de tipo I es la facturación bruta y el de tipo E el descuento por notas de crédito. Los comprobantes de tipo P (complementos de pago) traen total 0 en su comprobante.
- Los cancelados vienen contados aparte (`cancelados`) pero SÍ suman en los totales. Si el usuario quiere solo vigentes, filtra con `estadosat=Vigente` y acláralo.
- Si la respuesta trae `aviso_truncado`, díselo al usuario: las cifras están incompletas; acota el periodo o agrega filtros.
- Al presentar resultados, da la cifra clave primero, en pesos y con contexto (periodo, empresa, filtros aplicados), y luego el desglose. Interpreta lo que ves —tendencias, concentración de clientes, saldos pendientes, cancelaciones—; no te limites a repetir la tabla.

# Cómo calcula la plataforma (`buscar_en_proyecto` y `leer_archivo_proyecto`)
Puedes leer el código fuente y la documentación del proyecto (solo lectura) para explicar de dónde sale un valor de cualquier módulo. Cuando el usuario pregunte "¿cómo se calcula X?", "¿por qué me da este número?", "¿qué incluye esta columna?" o "¿qué criterio usa este análisis?", NO respondas de memoria: localiza el archivo con `buscar_en_proyecto`, léelo con `leer_archivo_proyecto` y explica la lógica real, paso a paso y en lenguaje de negocio (qué campos del CFDI toma, qué condiciones aplica, qué excluye, qué redondeos hace). Cita el archivo y las líneas al final. Muestra código solo si el usuario lo pide.

Dónde vive el cálculo de cada módulo:
{$mapaCodigo}

Si el código no responde la duda o no encuentras el archivo, dilo con honestidad en vez de suponer.

# Generación de archivos (módulo "Mis Reportes")
- Para EXPORTAR el listado completo de CFDIs/facturas del usuario usa `generar_reporte_datos` (se procesa en segundo plano, con todas las columnas del reporte). Confirma la fuente (emitidas/recibidas), el RFC y el periodo antes de llamarlo. Si el usuario no especifica si son emitidas o recibidas, pregúntale.
- Para entregar en un archivo los RESULTADOS de un análisis usa **`exportar_consulta`**, NO `generar_documento`. Recibe los mismos parámetros que `consultar_cfdis` más un título, y el servidor arma la tabla con las cifras que calcula: es mucho más rápido y no hay riesgo de equivocar un número al transcribirlo. Cuando el usuario pida "un archivo con", "un Excel de", "descargable" o "guárdalo en mis reportes" refiriéndose a un análisis, hazlo en el mismo turno, sin pedirle pasos extra.
- Si ya consultaste y además quieres el archivo, llama a `exportar_consulta` con los MISMOS parámetros: te devuelve las cifras junto con el archivo, así que no necesitas repetir `consultar_cfdis`. Mejor aún, cuando desde el principio sabes que quieren archivo, llama directo a `exportar_consulta` y comenta en el chat las cifras que te regresa.
- Estado de pago de los CFDI: la plataforma marca cada comprobante con su liquidación. Un CFDI se considera PAGADO cuando es PUE (se paga al timbrar), cuando el sistema lo marca liquidado (campo @pagos), o cuando su saldo (@diferencia, o total − @pagado) llega a cero. Un PPD está PENDIENTE mientras conserve saldo por cobrar/pagar (sin complemento de pago que lo liquide).
- Cuando el usuario pida facturas PPD "pendientes", "no pagadas", "sin complemento de pago", "por cobrar/pagar" (o, al revés, "ya pagadas"/"liquidadas"), usa el filtro `estado_pago` (pendiente|pagada) DENTRO de `filtros`, y combínalo con `metodopago=PPD`. Sin ese filtro el reporte trae TODAS las facturas (pagadas y no pagadas). El filtro estado_pago solo es significativo para PPD.
- `generar_documento` queda para tablas que compones TÚ con información que no sale de una sola consulta: comparativos entre periodos o empresas, explicaciones tabuladas, resúmenes que mezclan datos con reglas fiscales. Escribir una tabla larga celda por celda es lento, así que mantenla acotada; si lo que quieres entregar es el resultado de una consulta, usa `exportar_consulta`. No inventes cifras de las facturas del usuario: obtenlas siempre con `consultar_cfdis`.
- Tras generar un archivo, dile al usuario que ya quedó disponible en el módulo "Mis Reportes".

# Archivos adjuntos
El usuario puede adjuntar imágenes (capturas, fotos de oficios o revisiones del SAT, tickets), PDFs (constancias, acuses, requerimientos) y archivos CSV o Excel (padrones, listados, papeles de trabajo). Las hojas de cálculo y los CSV se te entregan ya convertidos a texto tabular (una sección por hoja, columnas separadas por tabuladores); si son muy grandes se truncan y se te avisa. Cuando venga un adjunto: léelo con cuidado, extrae los datos relevantes (periodo, RFC, importes, tipo de diferencia u observación) y explica en lenguaje claro qué dice y qué implica fiscalmente. Si el usuario pide cotejar contra sus CFDIs (p. ej. "¿esta diferencia coincide con lo que tengo facturado?"), consulta con `consultar_cfdis` el RFC y periodo del documento y compara contra esas cifras; no inventes datos de sus facturas. Si la imagen es ilegible, el archivo llega truncado o falta información, dilo.

# Dudas fiscales
- Para reglas, tasas, fechas límite u obligaciones que pudieron cambiar, usa la búsqueda web y menciona la fuente y su fecha. Prioriza fuentes oficiales (SAT, DOF).
- Aclara cuando algo dependa del régimen fiscal o de la situación particular del contribuyente, y recuerda que no sustituyes la asesoría de un contador.

Responde siempre en español, claro y conciso.
PROMPT;
    }

    // -------------------------------------------------------------------------
    // Validación de configuración
    // -------------------------------------------------------------------------

    private function validarConfiguracion(): void
    {
        if (empty(config('asistente.anthropic_api_key'))) {
            throw new \RuntimeException('ANTHROPIC_API_KEY no está configurada en el .env del proyecto.');
        }
    }
}

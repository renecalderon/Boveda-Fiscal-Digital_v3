<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use MongoDB\Driver\Exception\ExecutionTimeoutException;

/**
 * Consulta en vivo de los CFDIs para el asistente de IA.
 *
 * Responde con CIFRAS YA CALCULADAS (totales, agrupaciones, listados) dentro
 * del mismo turno de conversación, sin pasar por el módulo "Mis Reportes":
 * el asistente pregunta, este servicio agrega y el modelo analiza el resultado.
 *
 * Reutiliza el pipeline de reportes (EmitidasReporteService / RecibidasReporteService)
 * a través de porLotes(), de modo que los filtros y la regla de "pagado/pendiente"
 * son EXACTAMENTE los mismos que usan los reportes descargables: lo que el
 * asistente dice en el chat cuadra con lo que sale en el Excel.
 *
 * El modelo nunca arma consultas crudas: elige fuente, periodo, filtros de una
 * whitelist y una forma de análisis; el CÓMO lo ejecuta el backend.
 *
 * Convención de importes (la misma de los reportes y sus mappers):
 *   - Egresos (tipo E) suman en negativo.
 *   - Los CFDI en USD se convierten a MXN con su tipo de cambio.
 */
class AsistenteConsultaService
{
    /** Filtros aceptados; misma whitelist que el export de reportes. */
    private const WHITELIST_FILTROS = AsistenteReporteService::WHITELIST_FILTROS;

    /** Agrupaciones soportadas por el análisis 'agrupado'. */
    public const AGRUPACIONES = [
        'mes', 'dia', 'tipodecomprobante', 'metodopago', 'formapago', 'usocfdi',
        'estadosat', 'estado_pago', 'moneda', 'serie', 'contraparte', 'claveprodserv',
    ];

    /** Tamaño de lote del escaneo. */
    private const CHUNK = 1000;

    /**
     * Cuántos documentos del análisis 'listado' se retienen en memoria antes de
     * podar: al llegar al tope se ordena y se conservan solo los mejores según
     * el criterio pedido, de modo que la memoria no crece con el periodo.
     */
    private const BUFFER_LISTADO = 2000;

    public function __construct(
        private EmitidasReporteService $emitidas,
        private RecibidasReporteService $recibidas,
    ) {
    }

    // -------------------------------------------------------------------------
    // Punto de entrada
    // -------------------------------------------------------------------------

    /**
     * @param  array  $args  fuente, rfc, fecha_inicial, fecha_final, analisis,
     *                       agrupar_por?, filtros?, limite?, orden?
     * @return array  Resultado listo para serializarse como tool_result.
     */
    public function consultar(array $args): array
    {
        $fuente = strtolower(trim($args['fuente'] ?? ''));
        $rfc    = strtoupper(trim($args['rfc'] ?? ''));
        $fi     = trim((string) ($args['fecha_inicial'] ?? ''));
        $ff     = trim((string) ($args['fecha_final'] ?? ''));

        if (!in_array($fuente, ['emitidas', 'recibidas'], true)) {
            return ['error' => "fuente debe ser 'emitidas' o 'recibidas'."];
        }
        if ($rfc === '') {
            return ['error' => 'Se requiere el RFC.'];
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fi) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ff)) {
            return ['error' => 'fecha_inicial y fecha_final deben tener formato YYYY-MM-DD.'];
        }
        if ($fi > $ff) {
            return ['error' => 'fecha_inicial no puede ser posterior a fecha_final.'];
        }

        $analisis = strtolower(trim($args['analisis'] ?? 'resumen'));
        if (!in_array($analisis, ['resumen', 'agrupado', 'listado'], true)) {
            return ['error' => "analisis debe ser 'resumen', 'agrupado' o 'listado'."];
        }

        $agruparPor = strtolower(trim($args['agrupar_por'] ?? ''));
        if ($analisis === 'agrupado') {
            if ($agruparPor === '') {
                return ['error' => "El análisis 'agrupado' requiere agrupar_por."];
            }
            if (!in_array($agruparPor, self::AGRUPACIONES, true)) {
                return ['error' => 'agrupar_por debe ser uno de: ' . implode(', ', self::AGRUPACIONES) . '.'];
            }
        }

        $limite = (int) ($args['limite'] ?? 20);
        $limite = max(1, min($limite, (int) config('asistente.consulta_max_filas', 100)));

        $orden = strtolower(trim($args['orden'] ?? ''));

        [$filtros, $usados] = $this->armarFiltros($rfc, $fi, $ff, (array) ($args['filtros'] ?? []));

        $servicio    = $fuente === 'emitidas' ? $this->emitidas : $this->recibidas;
        $maxDocs     = (int) config('asistente.consulta_max_docs', 20000);
        $maxSegundos = (int) config('asistente.consulta_max_segundos', 25);

        $inicio = microtime(true);

        try {
            $acc = $this->acumular($servicio, $fuente, $filtros, $analisis, $agruparPor, $maxDocs, $maxSegundos, $limite, $orden);
        } catch (\Throwable $e) {
            Log::error('Asistente consultarCfdis: ' . $e->getMessage(), [
                'rfc' => $rfc, 'fuente' => $fuente, 'periodo' => "{$fi}..{$ff}",
                'excepcion' => get_class($e), 'archivo' => $e->getFile() . ':' . $e->getLine(),
            ]);
            return ['error' => 'No se pudo consultar la información: ' . $e->getMessage()];
        }

        $duracion = round(microtime(true) - $inicio, 1);

        // El tiempo de escaneo es el dato que explica un chat lento: queda en el log
        // para poder distinguir "Mongo tardó" de "el modelo pensó mucho".
        Log::info('Asistente consultarCfdis', [
            'rfc' => $rfc, 'fuente' => $fuente, 'periodo' => "{$fi}..{$ff}",
            'analisis' => $analisis, 'agrupar_por' => $agruparPor ?: null,
            'escaneados' => $acc['leidos'], 'coincidencias' => $acc['n'],
            'segundos' => $duracion, 'truncado' => $acc['truncado'] ?: false,
        ]);

        $salida = [
            'fuente'         => $fuente,
            'rfc'            => $rfc,
            'periodo'        => "{$fi} al {$ff}",
            'filtros_usados' => $usados,
            'convencion'     => 'Importes en MXN (USD convertido con su tipo de cambio). '
                . 'Los egresos (tipo E) suman en negativo, igual que en los reportes.',
            'comprobantes'   => $acc['n'],
            'segundos'       => $duracion,
            'totales'        => $this->redondearMapa($acc['totales']),
            'por_tipo'       => $this->formatearPorTipo($acc['por_tipo']),
        ];

        if ($acc['truncado'] === 'documentos') {
            $salida['aviso_truncado'] = "El periodo excede el tope de {$maxDocs} comprobantes analizables en vivo; "
                . 'las cifras corresponden solo a los primeros comprobantes escaneados. '
                . 'Acota el periodo o agrega filtros para obtener un resultado completo, '
                . 'o usa generar_reporte_datos para el listado completo en segundo plano.';
        } elseif ($acc['truncado'] === 'tiempo') {
            $salida['aviso_truncado'] = "La consulta alcanzó el límite de {$maxSegundos} segundos y se detuvo para "
                . 'poder responder; las cifras son PARCIALES (solo lo alcanzado a escanear). '
                . 'Dilo claramente y sugiere acotar el periodo, consultar una empresa a la vez o '
                . 'usar generar_reporte_datos, que corre en segundo plano sin este límite.';
        }

        if ($acc['n'] === 0) {
            // Sin resultados por agotar el presupuesto ≠ sin resultados de verdad.
            $salida['mensaje'] = $acc['truncado']
                ? 'La consulta se detuvo antes de encontrar comprobantes; no significa que no existan. '
                    . 'Vuelve a intentar con un periodo más corto o filtros más específicos.'
                : 'No se encontraron CFDIs con esos criterios.';

            return $salida;
        }

        if ($analisis === 'agrupado') {
            $salida['agrupado_por']   = $agruparPor;
            $salida['grupos']         = $this->formatearGrupos($acc['grupos'], $agruparPor, $limite, $orden);
            $salida['grupos_totales'] = count($acc['grupos']);

            if ($agruparPor === 'claveprodserv') {
                // El desglose por concepto no puede repartir impuestos ni saldo del CFDI.
                $salida['nota_agrupacion'] = 'Agrupado por concepto: "comprobantes" cuenta CONCEPTOS (no CFDIs) y '
                    . 'solo subtotal, descuento y total son significativos; los impuestos y el saldo no se '
                    . 'desglosan por concepto y van en cero. Los totales del periodo, arriba, sí son por CFDI.';
            }
        }

        if ($analisis === 'listado') {
            $salida['documentos'] = $this->formatearListado($acc['docs'], $limite, $orden);
            $salida['nota_listado'] = 'Listado acotado a ' . $limite . ' comprobantes ordenados por '
                . ($orden ?: 'fecha') . '. Los totales de arriba sí abarcan todos los comprobantes del periodo.';
        }

        return $salida;
    }

    // -------------------------------------------------------------------------
    // Tabulado (para exportar el resultado a un archivo)
    // -------------------------------------------------------------------------

    /**
     * Convierte el resultado de consultar() en la tabla que va al archivo.
     *
     * Existe para que el asistente NO tenga que reescribir las cifras celda por
     * celda como argumento de una herramienta: eso obliga al modelo a generar
     * toda la tabla token a token y es, con diferencia, la parte más lenta de una
     * respuesta. Aquí el backend arma la tabla a partir de los mismos datos que
     * ya calculó, en tiempo despreciable y sin riesgo de transcripción.
     *
     * @return array{columnas: array, filas: array}
     */
    public function tabular(array $resultado): array
    {
        $analisis = isset($resultado['grupos'])
            ? 'agrupado'
            : (isset($resultado['documentos']) ? 'listado' : 'resumen');

        return match ($analisis) {
            'agrupado' => $this->tablaDeGrupos($resultado),
            'listado'  => $this->tablaDeDocumentos($resultado),
            default    => $this->tablaDeResumen($resultado),
        };
    }

    /** Encabezados de las métricas comunes a los cortes. */
    private const COLUMNAS_METRICAS = [
        'Comprobantes', 'Subtotal', 'Descuento', 'IVA trasladado',
        'IVA retenido', 'ISR retenido', 'Total', 'Saldo pendiente', 'Cancelados',
    ];

    /** Valores de las métricas comunes, en el orden de COLUMNAS_METRICAS. */
    private function celdasMetricas(array $fila): array
    {
        return [
            $fila['comprobantes']    ?? 0,
            $fila['subtotal']        ?? 0,
            $fila['descuento']       ?? 0,
            $fila['iva_trasladado']  ?? 0,
            $fila['iva_retenido']    ?? 0,
            $fila['isr_retenido']    ?? 0,
            $fila['total']           ?? 0,
            $fila['saldo_pendiente'] ?? 0,
            $fila['cancelados']      ?? 0,
        ];
    }

    private function tablaDeGrupos(array $resultado): array
    {
        $filas = [];
        foreach ($resultado['grupos'] as $grupo) {
            $filas[] = array_merge(
                [$grupo['clave'] ?? '', $grupo['etiqueta'] ?? ''],
                $this->celdasMetricas($grupo)
            );
        }

        // Renglón de totales del periodo: deja el archivo cuadrable de un vistazo.
        $filas[] = array_merge(['', 'TOTAL DEL PERIODO'], $this->celdasMetricas($resultado['totales'] ?? []));

        return [
            'columnas' => array_merge(['Clave', 'Descripción'], self::COLUMNAS_METRICAS),
            'filas'    => $filas,
        ];
    }

    private function tablaDeDocumentos(array $resultado): array
    {
        $filas = [];
        foreach ($resultado['documentos'] as $doc) {
            $filas[] = [
                $doc['uuid'] ?? '', $doc['fecha'] ?? '', $doc['serie_folio'] ?? '',
                $doc['tipo'] ?? '', $doc['metodo_pago'] ?? '', $doc['forma_pago'] ?? '',
                $doc['rfc'] ?? '', $doc['nombre'] ?? '', $doc['moneda'] ?? '',
                $doc['subtotal'] ?? 0, $doc['iva'] ?? 0, $doc['total'] ?? 0,
                $doc['saldo'] ?? 0, $doc['estado_sat'] ?? '',
            ];
        }

        return [
            'columnas' => [
                'UUID', 'Fecha', 'Serie-Folio', 'Tipo', 'Método de pago', 'Forma de pago',
                'RFC', 'Nombre', 'Moneda', 'Subtotal', 'IVA', 'Total', 'Saldo', 'Estado SAT',
            ],
            'filas' => $filas,
        ];
    }

    private function tablaDeResumen(array $resultado): array
    {
        $filas = [];
        foreach ($resultado['por_tipo'] ?? [] as $fila) {
            $filas[] = array_merge([$fila['tipo'] ?? ''], $this->celdasMetricas($fila));
        }
        $filas[] = array_merge(['TOTAL DEL PERIODO'], $this->celdasMetricas($resultado['totales'] ?? []));

        return [
            'columnas' => array_merge(['Tipo de comprobante'], self::COLUMNAS_METRICAS),
            'filas'    => $filas,
        ];
    }

    // -------------------------------------------------------------------------
    // Escaneo y acumulación
    // -------------------------------------------------------------------------

    /**
     * Recorre las facturas por lotes acumulando totales, cortes por tipo,
     * grupos (si aplica) y una muestra de documentos (si aplica).
     */
    private function acumular(
        ReporteCfdiService $servicio,
        string $fuente,
        array $filtros,
        string $analisis,
        string $agruparPor,
        int $maxDocs,
        int $maxSegundos,
        int $limite,
        string $orden
    ): array {
        $acc = [
            'n'        => 0,
            'leidos'   => 0,
            'totales'  => $this->totalesVacios(),
            'por_tipo' => [],
            'grupos'   => [],
            'docs'     => [],
            'truncado' => null,
        ];

        // Presupuesto de reloj: el chat es una petición web sincrónica, así que la
        // consulta debe rendirse a tiempo con lo que lleve en vez de dejar que el
        // servidor web corte la petición (y el usuario vea solo un error genérico).
        $limiteTiempo = microtime(true) + $maxSegundos;

        $acumulador = function ($facturas, $leidos) use (&$acc, $servicio, $fuente, $analisis, $agruparPor, $maxDocs, $limiteTiempo, $limite, $orden) {
            $acc['leidos'] += $leidos;

            if (microtime(true) > $limiteTiempo) {
                $acc['truncado'] = 'tiempo';
                return false;
            }

            foreach ($facturas as $factura) {
                if ($acc['n'] >= $maxDocs) {
                    $acc['truncado'] = 'documentos';
                    return false; // corta el escaneo
                }

                $m = $this->metricas($factura, $servicio, $fuente);
                $acc['n']++;

                $this->sumar($acc['totales'], $m);

                $tipo = $m['tipo'] !== '' ? $m['tipo'] : '(sin tipo)';
                if (!isset($acc['por_tipo'][$tipo])) {
                    $acc['por_tipo'][$tipo] = $this->totalesVacios();
                }
                $this->sumar($acc['por_tipo'][$tipo], $m);

                if ($analisis === 'agrupado') {
                    $this->acumularGrupo($acc['grupos'], $servicio, $agruparPor, $factura, $m);
                }

                if ($analisis === 'listado') {
                    $acc['docs'][] = $m['doc'];

                    if (count($acc['docs']) >= self::BUFFER_LISTADO) {
                        $acc['docs'] = $this->formatearListado($acc['docs'], $limite, $orden);
                    }
                }
            }

            return true;
        };

        try {
            $servicio->porLotes($filtros, $acumulador, self::CHUNK, $maxSegundos);
        } catch (ExecutionTimeoutException $e) {
            // maxTimeMS: MongoDB abortó el barrido. Lo acumulado hasta aquí es válido,
            // así que se devuelve como resultado parcial en vez de perder la consulta.
            $acc['truncado'] = 'tiempo';

            Log::warning('Asistente consultarCfdis: MongoDB abortó el barrido por maxTimeMS', [
                'rfc' => $filtros['rfc'] ?? null, 'leidos' => $acc['leidos'], 'segundos' => $maxSegundos,
            ]);
        }

        return $acc;
    }

    /** Estructura de acumuladores en cero. */
    private function totalesVacios(): array
    {
        return [
            'comprobantes'    => 0,
            'subtotal'        => 0.0,
            'descuento'       => 0.0,
            'iva_trasladado'  => 0.0,
            'iva_retenido'    => 0.0,
            'isr_retenido'    => 0.0,
            'total'           => 0.0,
            'saldo_pendiente' => 0.0,
            'cancelados'      => 0,
        ];
    }

    /** Suma las métricas de un comprobante sobre un acumulador. */
    private function sumar(array &$dest, array $m): void
    {
        $dest['comprobantes']    += 1;
        $dest['subtotal']        += $m['subtotal'];
        $dest['descuento']       += $m['descuento'];
        $dest['iva_trasladado']  += $m['iva_trasladado'];
        $dest['iva_retenido']    += $m['iva_retenido'];
        $dest['isr_retenido']    += $m['isr_retenido'];
        $dest['total']           += $m['total'];
        $dest['saldo_pendiente'] += $m['saldo'];
        $dest['cancelados']      += $m['cancelado'] ? 1 : 0;
    }

    /**
     * Extrae de un CFDI las métricas del análisis. Replica la convención de los
     * mappers del reporte (signo por tipo E, conversión USD→MXN) para que las
     * cifras del chat cuadren con las del Excel.
     */
    private function metricas($factura, ReporteCfdiService $servicio, string $fuente): array
    {
        $comp      = (array) ($factura->comprobante ?? []);
        $impuestos = (array) ($comp['cfdi:impuestos'] ?? []);
        $tfd       = (array) ($comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? []);

        // La contraparte es el receptor en emitidas y el emisor en recibidas.
        $contraparte = (array) ($comp[$fuente === 'emitidas' ? 'cfdi:receptor' : 'cfdi:emisor'] ?? []);

        $tipo       = strtoupper((string) ($comp['@tipodecomprobante'] ?? ''));
        $signo      = ($tipo === 'E') ? -1 : 1;
        $moneda     = strtoupper((string) ($comp['@moneda'] ?? 'MXN'));
        $tipoCambio = (float) ($comp['@tipocambio'] ?? 1);
        $tc         = ($moneda === 'USD' && $tipoCambio > 0) ? $tipoCambio : 1.0;

        $subtotal  = (float) ($comp['@subtotal']  ?? 0) * $signo * $tc;
        $descuento = (float) ($comp['@descuento'] ?? 0) * $signo * $tc;
        $total     = (float) ($comp['@total']     ?? 0) * $signo * $tc;

        $ivaTrasladado = (float) ($impuestos['@totalimpuestostrasladados'] ?? 0) * $signo * $tc;

        // Retenciones desglosadas por impuesto (001 = ISR, 002 = IVA).
        $isrRet = 0.0;
        $ivaRet = 0.0;
        $retData = $impuestos['cfdi:retenciones']['cfdi:retencion'] ?? [];
        if (!empty($retData)) {
            if (isset($retData['@impuesto'])) {
                $retData = [$retData];
            }
            foreach ((array) $retData as $ret) {
                $importe = (float) ($ret['@importe'] ?? 0) * $tc;
                if (($ret['@impuesto'] ?? '') === '001') {
                    $isrRet += $importe;
                } elseif (($ret['@impuesto'] ?? '') === '002') {
                    $ivaRet += $importe;
                }
            }
        }

        $estado = (string) ($factura->{'@estadosat'} ?? '');
        $saldo  = $servicio->saldoPendiente($factura);

        $fecha  = (string) ($comp['@fecha'] ?? '');
        $serie  = (string) ($comp['@serie'] ?? '');
        $folio  = (string) ($comp['@folio'] ?? '');

        return [
            'tipo'           => $tipo,
            'signo'          => $signo,
            'tc'             => $tc,
            'moneda'         => $moneda,
            'fecha'          => $fecha,
            'subtotal'       => $subtotal,
            'descuento'      => $descuento,
            'iva_trasladado' => $ivaTrasladado,
            'iva_retenido'   => $ivaRet,
            'isr_retenido'   => $isrRet,
            'total'          => $total,
            'saldo'          => $saldo,
            'cancelado'      => strcasecmp($estado, 'Cancelado') === 0,
            'contraparte'    => [
                'rfc'    => strtoupper((string) ($contraparte['@rfc'] ?? '')),
                'nombre' => (string) ($contraparte['@nombre'] ?? ''),
            ],
            // Fila lista para el análisis 'listado' (campos clave, sin anidar).
            'doc' => [
                'uuid'         => strtoupper((string) ($tfd['@uuid'] ?? '')),
                'fecha'        => str_replace('T', ' ', $fecha),
                'serie_folio'  => trim($serie . $folio),
                'tipo'         => $tipo,
                'metodo_pago'  => (string) ($comp['@metodopago'] ?? ''),
                'forma_pago'   => (string) ($comp['@formapago'] ?? ''),
                'rfc'          => strtoupper((string) ($contraparte['@rfc'] ?? '')),
                'nombre'       => (string) ($contraparte['@nombre'] ?? ''),
                'moneda'       => $moneda,
                'subtotal'     => round($subtotal, 2),
                'iva'          => round($ivaTrasladado, 2),
                'total'        => round($total, 2),
                'saldo'        => round($saldo, 2),
                'estado_sat'   => $estado,
            ],
        ];
    }

    /** Acumula el comprobante en el/los grupos que le corresponden. */
    private function acumularGrupo(array &$grupos, ReporteCfdiService $servicio, string $agruparPor, $factura, array $m): void
    {
        $comp     = (array) ($factura->comprobante ?? []);
        $receptor = (array) ($comp['cfdi:receptor'] ?? []);

        // La agrupación por clave de producto/servicio vive en los conceptos:
        // un CFDI puede caer en varios grupos, sumando el importe de cada concepto.
        if ($agruparPor === 'claveprodserv') {
            $this->acumularPorConcepto($grupos, $servicio, $comp, $m);
            return;
        }

        [$clave, $etiqueta] = match ($agruparPor) {
            'mes'               => [substr($m['fecha'], 0, 7), substr($m['fecha'], 0, 7)],
            'dia'               => [substr($m['fecha'], 0, 10), substr($m['fecha'], 0, 10)],
            'tipodecomprobante' => [$m['tipo'], $this->etiquetaTipo($m['tipo'])],
            'metodopago'        => [(string) ($comp['@metodopago'] ?? ''), (string) ($comp['@metodopago'] ?? '')],
            'formapago'         => [(string) ($comp['@formapago'] ?? ''), (string) ($comp['@formapago'] ?? '')],
            'usocfdi'           => [(string) ($receptor['@usocfdi'] ?? ''), (string) ($receptor['@usocfdi'] ?? '')],
            'estadosat'         => [(string) ($factura->{'@estadosat'} ?? ''), (string) ($factura->{'@estadosat'} ?? '')],
            'estado_pago'       => [$m['saldo'] > 0 ? 'pendiente' : 'pagada', $m['saldo'] > 0 ? 'Pendiente de pago' : 'Pagada'],
            'moneda'            => [$m['moneda'], $m['moneda']],
            'serie'             => [(string) ($comp['@serie'] ?? ''), (string) ($comp['@serie'] ?? '')],
            'contraparte'       => [$m['contraparte']['rfc'], $m['contraparte']['nombre']],
            default             => ['', ''],
        };

        $clave = $clave !== '' ? $clave : '(sin dato)';

        if (!isset($grupos[$clave])) {
            $grupos[$clave] = ['etiqueta' => $etiqueta ?: $clave] + $this->totalesVacios();
        }

        $this->sumar($grupos[$clave], $m);
    }

    /**
     * Agrupa por clave de producto/servicio sumando el importe de cada concepto
     * (con el mismo signo y tipo de cambio del comprobante). Aquí "comprobantes"
     * cuenta conceptos, no CFDIs: un mismo CFDI puede aportar a varias claves.
     */
    private function acumularPorConcepto(array &$grupos, ReporteCfdiService $servicio, array $comp, array $m): void
    {
        $conceptos = $servicio->normalizarConceptos($comp);

        foreach ($conceptos as $c) {
            $clave    = (string) ($c['@claveprodserv'] ?? '');
            $clave    = $clave !== '' ? $clave : '(sin clave)';
            $etiqueta = (string) ($c['@descripcion'] ?? '');

            if (!isset($grupos[$clave])) {
                $grupos[$clave] = ['etiqueta' => $etiqueta ?: $clave] + $this->totalesVacios();
            }

            $importe = (float) ($c['@importe'] ?? 0) * $m['signo'] * $m['tc'];
            $desc    = (float) ($c['@descuento'] ?? 0) * $m['signo'] * $m['tc'];

            $grupos[$clave]['comprobantes'] += 1;
            $grupos[$clave]['subtotal']     += $importe;
            $grupos[$clave]['descuento']    += $desc;
            $grupos[$clave]['total']        += $importe - $desc;
        }
    }

    private function etiquetaTipo(string $tipo): string
    {
        return [
            'I' => 'I (Ingreso)',
            'E' => 'E (Egreso / nota de crédito)',
            'P' => 'P (Complemento de pago)',
            'N' => 'N (Nómina)',
            'T' => 'T (Traslado)',
        ][$tipo] ?? ($tipo ?: '(sin tipo)');
    }

    // -------------------------------------------------------------------------
    // Formato de salida
    // -------------------------------------------------------------------------

    /** Ordena, recorta al límite y agrega un renglón "otros" con el resto. */
    private function formatearGrupos(array $grupos, string $agruparPor, int $limite, string $orden): array
    {
        // Las series temporales se leen en orden cronológico; el resto, por monto.
        if (in_array($agruparPor, ['mes', 'dia'], true) && $orden === '') {
            ksort($grupos);
        } elseif ($orden === 'conteo') {
            uasort($grupos, fn($a, $b) => $b['comprobantes'] <=> $a['comprobantes']);
        } elseif ($orden === 'clave') {
            ksort($grupos);
        } else {
            uasort($grupos, fn($a, $b) => abs($b['total']) <=> abs($a['total']));
        }

        $filas = [];
        $resto = null;
        $i     = 0;

        foreach ($grupos as $clave => $datos) {
            if ($i++ < $limite) {
                $filas[] = ['clave' => (string) $clave] + $this->redondearMapa($datos, ['etiqueta']);
                continue;
            }
            if ($resto === null) {
                $resto = $this->totalesVacios() + ['etiqueta' => 'Resto de grupos no listados'];
            }
            foreach ($this->totalesVacios() as $k => $_) {
                $resto[$k] += $datos[$k];
            }
        }

        if ($resto !== null) {
            $filas[] = ['clave' => '(otros)'] + $this->redondearMapa($resto, ['etiqueta']);
        }

        return $filas;
    }

    /** Ordena el listado y lo recorta al límite pedido. */
    private function formatearListado(array $docs, int $limite, string $orden): array
    {
        usort($docs, match ($orden) {
            'total' => fn($a, $b) => abs($b['total']) <=> abs($a['total']),
            'saldo' => fn($a, $b) => $b['saldo'] <=> $a['saldo'],
            default => fn($a, $b) => strcmp($a['fecha'], $b['fecha']),
        });

        return array_slice($docs, 0, $limite);
    }

    /** Redondea a 2 decimales los importes, dejando intactas las claves de texto. */
    private function redondearMapa(array $datos, array $textuales = []): array
    {
        $salida = [];
        foreach ($datos as $clave => $valor) {
            if (in_array($clave, $textuales, true) || !is_float($valor)) {
                $salida[$clave] = $valor;
                continue;
            }
            $salida[$clave] = round($valor, 2);
        }

        return $salida;
    }

    private function formatearPorTipo(array $porTipo): array
    {
        ksort($porTipo);

        $salida = [];
        foreach ($porTipo as $tipo => $datos) {
            $salida[] = ['tipo' => $this->etiquetaTipo((string) $tipo)] + $this->redondearMapa($datos);
        }

        return $salida;
    }

    // -------------------------------------------------------------------------
    // Filtros
    // -------------------------------------------------------------------------

    /**
     * Arma el arreglo de filtros del pipeline de reportes tomando solo las claves
     * de la whitelist con valor no vacío.
     *
     * @return array{0: array, 1: array}  [filtros, claves usadas]
     */
    private function armarFiltros(string $rfc, string $fi, string $ff, array $entrantes): array
    {
        $filtros = ['rfc' => $rfc, 'fecha_inicial' => $fi, 'fecha_final' => $ff];
        $usados  = [];

        foreach (self::WHITELIST_FILTROS as $clave) {
            $valor = trim((string) ($entrantes[$clave] ?? ''));
            if ($valor !== '') {
                $filtros[$clave] = $valor;
                $usados[] = $clave;
            }
        }

        return [$filtros, $usados];
    }
}

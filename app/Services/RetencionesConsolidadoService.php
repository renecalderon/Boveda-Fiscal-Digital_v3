<?php

namespace App\Services;

use Carbon\Carbon;
use App\Models\Emitida;
use App\Models\Recibida;
use Illuminate\Support\Facades\Config;

/**
 * RetencionesConsolidadoService
 *
 * Consolida retenciones de ISR e IVA provenientes de dos fuentes:
 *
 *   1. CFDIs tipo I con método de pago PUE:
 *      la retención se materializa en la fecha de emisión del CFDI.
 *
 *   2. Complementos de pago (tipo P) asociados a CFDIs tipo I con PPD:
 *      la retención se materializa en la fecha del pago registrada
 *      dentro del complemento (pago20:@fechapago).
 *
 * Regla anti-duplicidad:
 *   Un CFDI tipo I con PPD NUNCA se registra como línea de retención directa.
 *   Solo los complementos de pago que lo referencian generan líneas fiscales.
 *
 * Fuentes de retención en complementos:
 *   - pago20: se extraen de pago20:doctorelacionado → pago20:impuestosdr
 *             (retenciones ya distribuidas por documento relacionado)
 *   - pago10: se extraen de pago10:pago → pago10:impuestos (nivel pago,
 *             se prorratean si hay varios documentos relacionados)
 */
class RetencionesConsolidadoService
{
    // -----------------------------------------------------------------------
    // Constantes de impuesto SAT
    // -----------------------------------------------------------------------
    const ISR = '001';
    const IVA = '002';

    // -----------------------------------------------------------------------
    // Punto de entrada principal
    // -----------------------------------------------------------------------

    /**
     * Genera el conjunto consolidado de retenciones.
     *
     * @param  string  $rfc           RFC de la empresa (nombre de la base MongoDB)
     * @param  string  $fi            Fecha inicial (Y-m-d)
     * @param  string  $ff            Fecha final   (Y-m-d)
     * @param  string  $tipoAnalisis  'emitidas' | 'recibidas'
     * @return array{
     *     lineas:      array,   // Filas consolidadas del reporte
     *     resumen:     array,   // Totalizadores generales
     *     contraparte: array,   // Agrupado por RFC contraparte
     *     alertas:     array,   // Observaciones fiscales detectadas
     * }
     */
    public function consolidar(string $rfc, string $fi, string $ff, string $tipoAnalisis): array
    {
        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        // 1. Retenciones PUE ---------------------------------------------------
        $lineasPUE = $this->obtenerRetencionasPUE($rfc, $fi, $ff, $tipoAnalisis);

        // 2. Retenciones de complementos de pago (PPD) -------------------------
        $lineasPPD = $this->obtenerRetencionesComplementos($rfc, $fi, $ff, $tipoAnalisis);

        // 3. Unificar ----------------------------------------------------------
        $lineas = array_merge($lineasPUE, $lineasPPD);

        // Ordenar por fecha de materialización ascendente
        usort($lineas, fn($a, $b) => strcmp($a['fechaMaterializacion'], $b['fechaMaterializacion']));

        // 4. Resumen y agrupaciones -------------------------------------------
        $resumen     = $this->computarResumen($lineas);
        $contraparte = $this->agruparPorContraparte($lineas);
        $alertas     = $this->generarAlertas($lineas, $contraparte);

        return compact('lineas', 'resumen', 'contraparte', 'alertas');
    }

    // -----------------------------------------------------------------------
    // FUENTE 1 — CFDIs PUE con retenciones
    // -----------------------------------------------------------------------

    private function obtenerRetencionasPUE(string $rfc, string $fi, string $ff, string $tipo): array
    {
        [$model, $campoRfc] = $this->resolverModeloYCampo($tipo);

        $docs = $model::where([
            $campoRfc                                => $rfc,
            'comprobante.@tipodecomprobante'         => 'I',
            'comprobante.@metodopago'                => 'PUE',
            'comprobante.@fecha'                     => [
                '$gte' => $fi . 'T00:00:00',
                '$lte' => $ff . 'T23:59:59',
            ],
        ])->orderBy('comprobante.@fecha', 'asc')->get();

        $lineas = [];
        foreach ($docs as $doc) {
            $linea = $this->normalizarLineaPUE($doc, $tipo);
            // Solo incluir si tiene alguna retención real
            if ($linea['isrRet'] > 0.0 || $linea['ivaRet'] > 0.0) {
                $lineas[] = $linea;
            }
        }
        return $lineas;
    }

    private function normalizarLineaPUE($doc, string $tipo): array
    {
        $comp      = (array)($doc->comprobante ?? []);
        $emisor    = (array)($comp['cfdi:emisor']   ?? []);
        $receptor  = (array)($comp['cfdi:receptor'] ?? []);
        $tfd       = (array)($comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? []);
        $impuestos = (array)($comp['cfdi:impuestos'] ?? []);

        [$isrRet, $ivaRet, $baseIsr, $baseIva] = $this->extraerRetencionesImpuestos($impuestos);
        $base = max($baseIsr, $baseIva, round((float)($comp['@subtotal'] ?? 0) - (float)($comp['@descuento'] ?? 0), 2));

        $uuid  = strtolower($tfd['@uuid'] ?? (string)($doc->_id ?? ''));
        $fecha = substr($comp['@fecha'] ?? '', 0, 10);

        return [
            // Identificación
            'uuid'                => $uuid,
            'uuidComplemento'     => null,
            'tipoCFDI'            => 'Ingreso',
            'metodoPago'          => 'PUE',
            'fuente'              => 'PUE',

            // Fechas
            'fechaEmision'        => $fecha,
            'fechaMaterializacion'=> $fecha,   // Para PUE: igual a emisión

            // Montos
            'subtotal'            => round((float)($comp['@subtotal'] ?? 0), 2),
            'descuento'           => round((float)($comp['@descuento'] ?? 0), 2),
            'baseGravable'        => $base,
            'isrRet'              => $isrRet,
            'ivaRet'              => $ivaRet,
            'total'               => round((float)($comp['@total'] ?? 0), 2),

            // Contraparte
            'rfcEmisor'           => strtoupper($emisor['@rfc']    ?? ''),
            'nombreEmisor'        => $emisor['@nombre']             ?? '',
            'rfcReceptor'         => strtoupper($receptor['@rfc']  ?? ''),
            'nombreReceptor'      => $receptor['@nombre']           ?? '',
            'rfcContraparte'      => $tipo === 'recibidas'
                                        ? strtoupper($emisor['@rfc'] ?? '')
                                        : strtoupper($receptor['@rfc'] ?? ''),
            'nombreContraparte'   => $tipo === 'recibidas'
                                        ? ($emisor['@nombre'] ?? '')
                                        : ($receptor['@nombre'] ?? ''),
            'esPF'                => strlen(strtoupper($tipo === 'recibidas'
                                        ? ($emisor['@rfc']   ?? '')
                                        : ($receptor['@rfc'] ?? ''))) === 13,

            // Meta
            'serie'               => ($comp['@serie'] ?? '') . (($comp['@folio'] ?? '') !== '' ? '-' . ($comp['@folio'] ?? '') : ''),
            'formaPago'           => $comp['@formapago']    ?? '',
            'moneda'              => $comp['@moneda']       ?? 'MXN',
            'usoCfdi'             => strtoupper($receptor['@usocfdi'] ?? ''),
            'estadoSat'           => $doc->{'@estadosat'}   ?? 'Vigente',
            'fechaCancelacion'    => $doc->{'@fechadecancelacion'} ?? '',
            'regimenFiscal'       => $tipo === 'recibidas'
                                        ? ($emisor['@regimenfiscal']   ?? '')
                                        : ($receptor['@regimenfiscalreceptor'] ?? ''),
        ];
    }

    // -----------------------------------------------------------------------
    // FUENTE 2 — Complementos de pago (tipo P) con retenciones
    // -----------------------------------------------------------------------

    private function obtenerRetencionesComplementos(string $rfc, string $fi, string $ff, string $tipo): array
    {
        [$model, $campoRfc] = $this->resolverModeloYCampo($tipo);

        // Ampliamos ±6 meses para capturar pagos de facturas emitidas
        // justo en el borde del periodo solicitado.
        $fiExtendida = Carbon::parse($fi)->subMonths(6)->toDateString();
        $ffExtendida = Carbon::parse($ff)->addMonths(6)->toDateString();

        $complementos = $model::where([
            $campoRfc                                => $rfc,
            'comprobante.@tipodecomprobante'         => 'P',
            'comprobante.@fecha'                     => [
                '$gte' => $fiExtendida . 'T00:00:00',
                '$lte' => $ffExtendida . 'T23:59:59',
            ],
        ])->get();

        $lineas = [];
        foreach ($complementos as $comp) {
            $extraidas = $this->expandirComplemento($comp, $tipo, $fi, $ff);
            foreach ($extraidas as $linea) {
                $lineas[] = $linea;
            }
        }
        return $lineas;
    }

    /**
     * Expande un complemento de pago en líneas de retención,
     * una por cada doctorelacionado que tenga retenciones.
     * Solo incluye líneas cuya @fechapago cae dentro del periodo solicitado.
     */
    private function expandirComplemento($compPago, string $tipo, string $fi, string $ff): array
    {
        $lineas      = [];
        $compData    = (array)($compPago->comprobante ?? []);
        $emisor      = (array)($compData['cfdi:emisor']   ?? []);
        $receptor    = (array)($compData['cfdi:receptor'] ?? []);
        $complemento = (array)($compData['cfdi:complemento'] ?? []);

        $ver      = isset($complemento['pago20:pagos']) ? '20' : '10';
        $pagosNode = (array)($complemento["pago{$ver}:pagos"] ?? []);
        $pagoRaw  = $pagosNode["pago{$ver}:pago"] ?? [];

        // Normalizar: puede ser un pago o array de pagos
        $pagos = isset($pagoRaw['@monto']) ? [$pagoRaw] : array_values((array)$pagoRaw);

        $uuidComplemento = strtolower((string)($compPago->_id ?? ''));
        $estadoSat       = $compPago->{'@estadosat'} ?? 'Vigente';

        foreach ($pagos as $pago) {
            $pago        = (array)$pago;
            $fechaPago   = substr($pago['@fechapago'] ?? '', 0, 10);
            $formaDePago = $pago['@formadepagop'] ?? '';

            // Filtrar solo pagos cuya fecha de pago cae dentro del periodo
            if ($fechaPago < $fi || $fechaPago > $ff) {
                continue;
            }

            $doctoRel = $pago["pago{$ver}:doctorelacionado"] ?? [];
            if (empty($doctoRel)) continue;

            $docs = isset($doctoRel['@iddocumento']) ? [$doctoRel] : array_values((array)$doctoRel);

            if ($ver === '20') {
                // pago20: retenciones por docto relacionado (el más preciso)
                foreach ($docs as $dr) {
                    $dr = (array)$dr;
                    [$isrRet, $ivaRet, $baseIsr, $baseIva] = $this->extraerRetencionesDR20($dr);
                    if ($isrRet <= 0.0 && $ivaRet <= 0.0) continue;

                    $impPagado  = (float)($dr['@imppagado']   ?? 0);
                    $baseGrav   = max($baseIsr, $baseIva, $impPagado);
                    $uuidDocto  = strtolower($dr['@iddocumento'] ?? '');

                    $lineas[] = $this->construirLineaComplemento(
                        $uuidComplemento, $uuidDocto, $compData, $emisor, $receptor,
                        $fechaPago, $formaDePago, $baseGrav, $isrRet, $ivaRet,
                        $impPagado, $estadoSat, $tipo, $dr
                    );
                }
            } else {
                // pago10: retenciones a nivel de pago; se distribuyen proporcionalmente
                [$isrTotal, $ivaTotal] = $this->extraerRetencionesPago10($pago);
                if ($isrTotal <= 0.0 && $ivaTotal <= 0.0) continue;

                $impPagadoTotal = array_sum(array_map(
                    fn($d) => (float)(((array)$d)['@imppagado'] ?? 0),
                    $docs
                ));

                foreach ($docs as $dr) {
                    $dr         = (array)$dr;
                    $impPagado  = (float)($dr['@imppagado'] ?? 0);
                    $proporcion = $impPagadoTotal > 0 ? $impPagado / $impPagadoTotal : (1 / count($docs));
                    $isrRet     = round($isrTotal * $proporcion, 2);
                    $ivaRet     = round($ivaTotal * $proporcion, 2);
                    if ($isrRet <= 0.0 && $ivaRet <= 0.0) continue;

                    $uuidDocto  = strtolower($dr['@iddocumento'] ?? '');

                    $lineas[] = $this->construirLineaComplemento(
                        $uuidComplemento, $uuidDocto, $compData, $emisor, $receptor,
                        $fechaPago, $formaDePago, $impPagado, $isrRet, $ivaRet,
                        $impPagado, $estadoSat, $tipo, $dr
                    );
                }
            }
        }

        return $lineas;
    }

    private function construirLineaComplemento(
        string $uuidComp,
        string $uuidDocto,
        array  $compData,
        array  $emisor,
        array  $receptor,
        string $fechaPago,
        string $formaDePago,
        float  $baseGravable,
        float  $isrRet,
        float  $ivaRet,
        float  $impPagado,
        string $estadoSat,
        string $tipo,
        array  $dr
    ): array {
        $fechaComp = substr($compData['@fecha'] ?? '', 0, 10);

        return [
            // Identificación
            'uuid'                 => $uuidComp,
            'uuidComplemento'      => $uuidComp,
            'uuidFacturaPPD'       => $uuidDocto,
            'tipoCFDI'             => 'Pago',
            'metodoPago'           => 'PPD',
            'fuente'               => 'Complemento de Pago',

            // Fechas
            'fechaEmision'         => $fechaComp,
            'fechaMaterializacion' => $fechaPago,   // Fecha del pago: aquí se retiene

            // Montos
            'subtotal'             => $impPagado,
            'descuento'            => 0.0,
            'baseGravable'         => round($baseGravable, 2),
            'isrRet'               => $isrRet,
            'ivaRet'               => $ivaRet,
            'total'                => round((float)($compData['@total'] ?? 0), 2),

            // Contraparte
            'rfcEmisor'            => strtoupper($emisor['@rfc']   ?? ''),
            'nombreEmisor'         => $emisor['@nombre']            ?? '',
            'rfcReceptor'          => strtoupper($receptor['@rfc'] ?? ''),
            'nombreReceptor'       => $receptor['@nombre']          ?? '',
            'rfcContraparte'       => $tipo === 'recibidas'
                                          ? strtoupper($emisor['@rfc']   ?? '')
                                          : strtoupper($receptor['@rfc'] ?? ''),
            'nombreContraparte'    => $tipo === 'recibidas'
                                          ? ($emisor['@nombre']   ?? '')
                                          : ($receptor['@nombre'] ?? ''),
            'esPF'                 => strlen(strtoupper($tipo === 'recibidas'
                                          ? ($emisor['@rfc']   ?? '')
                                          : ($receptor['@rfc'] ?? ''))) === 13,

            // Meta
            'serie'                => ($compData['@serie'] ?? '') . (($compData['@folio'] ?? '') !== '' ? '-' . ($compData['@folio'] ?? '') : ''),
            'formaPago'            => $formaDePago,
            'moneda'               => $dr['@monedadr'] ?? ($compData['@moneda'] ?? 'MXN'),
            'usoCfdi'              => '',
            'estadoSat'            => $estadoSat,
            'fechaCancelacion'     => '',
            'regimenFiscal'        => '',
            'parcialidad'          => (int)($dr['@numparcialidad'] ?? 0),
            'saldoAnterior'        => (float)($dr['@impsaldoant']      ?? 0),
            'saldoInsoluto'        => (float)($dr['@impsaldoinsoluto'] ?? 0),
        ];
    }

    // -----------------------------------------------------------------------
    // Extracción de impuestos
    // -----------------------------------------------------------------------

    /**
     * Extrae ISR e IVA retenidos de cfdi:impuestos (CFDIs tipo I).
     * Retorna [isrRet, ivaRet, baseIsr, baseIva].
     */
    private function extraerRetencionesImpuestos(array $impuestos): array
    {
        $retData = $impuestos['cfdi:retenciones']['cfdi:retencion'] ?? [];
        $isrRet  = 0.0;
        $ivaRet  = 0.0;
        $baseIsr = 0.0;
        $baseIva = 0.0;

        if (empty($retData)) return [$isrRet, $ivaRet, $baseIsr, $baseIva];
        if (isset($retData['@impuesto'])) $retData = [$retData];

        foreach ((array)$retData as $r) {
            $imp    = (float)($r['@importe'] ?? 0);
            $base   = (float)($r['@base']   ?? 0);
            if (($r['@impuesto'] ?? '') === self::ISR) { $isrRet += $imp; $baseIsr = max($baseIsr, $base); }
            if (($r['@impuesto'] ?? '') === self::IVA) { $ivaRet += $imp; $baseIva = max($baseIva, $base); }
        }
        return [$isrRet, $ivaRet, $baseIsr, $baseIva];
    }

    /**
     * Extrae retenciones del nodo pago20:impuestosdr → pago20:retencionesdr.
     * [isrRet, ivaRet, baseIsr, baseIva]
     */
    private function extraerRetencionesDR20(array $dr): array
    {
        $impDr   = (array)($dr['pago20:impuestosdr'] ?? []);
        $retsDr  = (array)($impDr['pago20:retencionesdr'] ?? []);
        $retData = $retsDr['pago20:retenciondr'] ?? [];

        $isrRet = 0.0;
        $ivaRet = 0.0;
        $baseIsr = 0.0;
        $baseIva = 0.0;

        if (empty($retData)) return [$isrRet, $ivaRet, $baseIsr, $baseIva];
        if (isset($retData['@impuestodr'])) $retData = [$retData];

        foreach ((array)$retData as $r) {
            $imp  = (float)($r['@importedr'] ?? 0);
            $base = (float)($r['@basedr']    ?? 0);
            if (($r['@impuestodr'] ?? '') === self::ISR) { $isrRet += $imp; $baseIsr = max($baseIsr, $base); }
            if (($r['@impuestodr'] ?? '') === self::IVA) { $ivaRet += $imp; $baseIva = max($baseIva, $base); }
        }
        return [$isrRet, $ivaRet, $baseIsr, $baseIva];
    }

    /**
     * Extrae retenciones del nodo pago10:impuestos (nivel pago, no por docto).
     * [isrTotal, ivaTotal]
     */
    private function extraerRetencionesPago10(array $pago): array
    {
        $impuestos = (array)($pago['pago10:impuestos'] ?? []);
        $retData   = (array)($impuestos['pago10:retenciones']['pago10:retencion'] ?? []);

        $isrTotal = 0.0;
        $ivaTotal = 0.0;

        if (empty($retData)) return [$isrTotal, $ivaTotal];
        if (isset($retData['@impuesto'])) $retData = [$retData];

        foreach ((array)$retData as $r) {
            if (($r['@impuesto'] ?? '') === self::ISR) $isrTotal += (float)($r['@importe'] ?? 0);
            if (($r['@impuesto'] ?? '') === self::IVA) $ivaTotal += (float)($r['@importe'] ?? 0);
        }
        return [$isrTotal, $ivaTotal];
    }

    // -----------------------------------------------------------------------
    // Totalizadores y agrupaciones
    // -----------------------------------------------------------------------

    private function computarResumen(array $lineas): array
    {
        $totalLineas     = count($lineas);
        $vigentes        = array_filter($lineas, fn($l) => strtolower($l['estadoSat']) !== 'cancelado');
        $cancelados      = array_filter($lineas, fn($l) => strtolower($l['estadoSat']) === 'cancelado');
        $pueLineas       = array_filter($vigentes, fn($l) => $l['fuente'] === 'PUE');
        $ppdLineas       = array_filter($vigentes, fn($l) => $l['fuente'] === 'Complemento de Pago');

        $isrTotal        = array_sum(array_column(array_values($vigentes), 'isrRet'));
        $ivaTotal        = array_sum(array_column(array_values($vigentes), 'ivaRet'));
        $isrPUE          = array_sum(array_column(array_values($pueLineas), 'isrRet'));
        $ivaPUE          = array_sum(array_column(array_values($pueLineas), 'ivaRet'));
        $isrPPD          = array_sum(array_column(array_values($ppdLineas), 'isrRet'));
        $ivaPPD          = array_sum(array_column(array_values($ppdLineas), 'ivaRet'));
        $baseTotal       = array_sum(array_column(array_values($vigentes), 'baseGravable'));

        $contrapartesUnicas = count(array_unique(array_column(array_values($vigentes), 'rfcContraparte')));

        return [
            'totalLineas'         => $totalLineas,
            'totalVigentes'       => count($vigentes),
            'totalCancelados'     => count($cancelados),
            'totalPUE'            => count($pueLineas),
            'totalPPD'            => count($ppdLineas),
            'baseTotal'           => round($baseTotal, 2),
            'isrTotal'            => round($isrTotal, 2),
            'ivaTotal'            => round($ivaTotal, 2),
            'totalRetenciones'    => round($isrTotal + $ivaTotal, 2),
            'isrPUE'              => round($isrPUE, 2),
            'ivaPUE'              => round($ivaPUE, 2),
            'isrPPD'              => round($isrPPD, 2),
            'ivaPPD'              => round($ivaPPD, 2),
            'contrapartesUnicas'  => $contrapartesUnicas,
        ];
    }

    private function agruparPorContraparte(array $lineas): array
    {
        $grupos = [];
        foreach ($lineas as $l) {
            if (strtolower($l['estadoSat']) === 'cancelado') continue;
            $rfc = $l['rfcContraparte'];
            if (!isset($grupos[$rfc])) {
                $grupos[$rfc] = [
                    'rfc'           => $rfc,
                    'nombre'        => $l['nombreContraparte'],
                    'esPF'          => $l['esPF'],
                    'isrRet'        => 0.0,
                    'ivaRet'        => 0.0,
                    'baseGravable'  => 0.0,
                    'conteo'        => 0,
                    'conteoPUE'     => 0,
                    'conteoPPD'     => 0,
                ];
            }
            $g = &$grupos[$rfc];
            $g['isrRet']       += $l['isrRet'];
            $g['ivaRet']       += $l['ivaRet'];
            $g['baseGravable'] += $l['baseGravable'];
            $g['conteo']++;
            if ($l['fuente'] === 'PUE')                  $g['conteoPUE']++;
            if ($l['fuente'] === 'Complemento de Pago')  $g['conteoPPD']++;
        }
        uasort($grupos, fn($a, $b) => $b['isrRet'] + $b['ivaRet'] <=> $a['isrRet'] + $a['ivaRet']);
        return $grupos;
    }

    // -----------------------------------------------------------------------
    // Alertas fiscales
    // -----------------------------------------------------------------------

    private function generarAlertas(array $lineas, array $contraparte): array
    {
        $alertas = [];

        // ── 1. PF sin retención de ISR ni IVA (vigentes) ─────────────────
        foreach ($lineas as $l) {
            if (strtolower($l['estadoSat']) === 'cancelado') continue;
            if ($l['esPF'] && $l['isrRet'] == 0 && $l['ivaRet'] == 0 && $l['baseGravable'] > 0) {
                $alertas[] = [
                    'nivel'   => 'alto',
                    'codigo'  => 'RET-001',
                    'tipo'    => 'PF sin retención',
                    'uuid'    => $l['uuid'],
                    'rfc'     => $l['rfcContraparte'],
                    'nombre'  => $l['nombreContraparte'],
                    'fecha'   => $l['fechaMaterializacion'],
                    'detalle' => 'Persona Física con base gravable $' . number_format($l['baseGravable'], 2) .
                                 ' sin ISR ni IVA retenido. Fuente: ' . $l['fuente'],
                    'accion'  => 'Verificar si aplica exención (RESICO, honorarios sin obligación de retener). De no ser así, corregir y enterar diferencia.',
                ];
            }
        }

        // ── 2. ISR retenido fuera de proporción para PF ──────────────────
        foreach ($lineas as $l) {
            if (strtolower($l['estadoSat']) === 'cancelado') continue;
            if ($l['esPF'] && $l['isrRet'] > 0 && $l['baseGravable'] > 0) {
                $prop = $l['isrRet'] / $l['baseGravable'];
                if ($prop < 0.07 || $prop > 0.13) {
                    $alertas[] = [
                        'nivel'   => 'medio',
                        'codigo'  => 'RET-002',
                        'tipo'    => 'ISR fuera de proporción',
                        'uuid'    => $l['uuid'],
                        'rfc'     => $l['rfcContraparte'],
                        'nombre'  => $l['nombreContraparte'],
                        'fecha'   => $l['fechaMaterializacion'],
                        'detalle' => sprintf(
                            'Base: $%s | ISR: $%s | Proporción: %s%% (esperado ~10%%)',
                            number_format($l['baseGravable'], 2),
                            number_format($l['isrRet'], 2),
                            number_format($prop * 100, 1)
                        ),
                        'accion'  => 'Revisar si el proveedor es RESICO (1%) u otro régimen con tasa distinta.',
                    ];
                }
            }
        }

        // ── 3. IVA retenido fuera de proporción ───────────────────────────
        foreach ($lineas as $l) {
            if (strtolower($l['estadoSat']) === 'cancelado') continue;
            if ($l['ivaRet'] > 0 && $l['baseGravable'] > 0) {
                $ivaEsperado = $l['baseGravable'] * 0.16;
                if ($ivaEsperado > 0) {
                    $proporcionIva = $l['ivaRet'] / $ivaEsperado;
                    // Proporciones válidas: 2/3 (~0.667 PF servicios) o 6/16 (~0.375 arrendamiento/fletes PM)
                    $fuera = $proporcionIva < 0.30 || ($proporcionIva > 0.75 && $proporcionIva < 0.95) || $proporcionIva > 1.05;
                    if ($fuera) {
                        $alertas[] = [
                            'nivel'   => 'medio',
                            'codigo'  => 'RET-003',
                            'tipo'    => 'IVA retenido inusual',
                            'uuid'    => $l['uuid'],
                            'rfc'     => $l['rfcContraparte'],
                            'nombre'  => $l['nombreContraparte'],
                            'fecha'   => $l['fechaMaterializacion'],
                            'detalle' => sprintf(
                                'IVA retenido $%s sobre base $%s (%s%% del IVA al 16%%). Esperado ~66.7%% (PF) o ~37.5%% (fletes/arrendamiento PM)',
                                number_format($l['ivaRet'], 2),
                                number_format($l['baseGravable'], 2),
                                number_format($proporcionIva * 100, 1)
                            ),
                            'accion'  => 'Verificar tipo de operación y régimen del proveedor.',
                        ];
                    }
                }
            }
        }

        // ── 4. CFDI cancelado con retenciones materializadas ─────────────
        foreach ($lineas as $l) {
            if (strtolower($l['estadoSat']) !== 'cancelado') continue;
            if ($l['isrRet'] > 0 || $l['ivaRet'] > 0) {
                $alertas[] = [
                    'nivel'   => 'alto',
                    'codigo'  => 'RET-004',
                    'tipo'    => 'Retención en CFDI cancelado',
                    'uuid'    => $l['uuid'],
                    'rfc'     => $l['rfcContraparte'],
                    'nombre'  => $l['nombreContraparte'],
                    'fecha'   => $l['fechaMaterializacion'],
                    'detalle' => sprintf(
                        'CFDI cancelado con ISR $%s e IVA $%s retenidos. Fuente: %s',
                        number_format($l['isrRet'], 2),
                        number_format($l['ivaRet'], 2),
                        $l['fuente']
                    ),
                    'accion'  => 'Verificar si la retención fue devuelta al proveedor. Si ya se enteró al SAT, puede requerirse una nota de crédito o compensación.',
                ];
            }
        }

        // ── 5. Comportamiento mixto PUE/PPD por contraparte ──────────────
        foreach ($contraparte as $g) {
            if ($g['conteoPUE'] > 0 && $g['conteoPPD'] > 0) {
                $alertas[] = [
                    'nivel'   => 'bajo',
                    'codigo'  => 'RET-005',
                    'tipo'    => 'Métodos de pago mixtos',
                    'uuid'    => '—',
                    'rfc'     => $g['rfc'],
                    'nombre'  => $g['nombre'],
                    'fecha'   => '—',
                    'detalle' => sprintf(
                        '%d operaciones PUE y %d operaciones PPD con el mismo proveedor.',
                        $g['conteoPUE'],
                        $g['conteoPPD']
                    ),
                    'accion'  => 'Confirmar que la inconsistencia es intencional y no un error de captura en el método de pago.',
                ];
            }
        }

        usort($alertas, function ($a, $b) {
            $ord = ['alto' => 0, 'medio' => 1, 'bajo' => 2];
            return ($ord[$a['nivel']] ?? 9) <=> ($ord[$b['nivel']] ?? 9);
        });

        return $alertas;
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function resolverModeloYCampo(string $tipo): array
    {
        if ($tipo === 'emitidas') {
            return [Emitida::class, 'comprobante.cfdi:emisor.@rfc'];
        }
        return [Recibida::class, 'comprobante.cfdi:receptor.@rfc'];
    }
}

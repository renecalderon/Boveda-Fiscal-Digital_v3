<?php

namespace App\Services;

use App\Exports\AnalisisComplementosPagosExport;
use App\Exports\AnalisisEmitidasExport;
use App\Exports\AnalisisIngresosExport;
use App\Helpers\IngresoMapper;
use App\Models\Emitida;
use Carbon\Carbon;
use Illuminate\Support\Facades\Config;

/**
 * Lectura y cómputo del módulo "Análisis de Ingresos".
 *
 * Vive fuera del controlador porque el reporte también se arma desde un job en
 * segundo plano (GenerarAnalisisIngresosJob) cuando el periodo consultado es amplio.
 */
class AnalisisIngresosReporteService
{
    /** Categorías que se detallan con la estructura del reporte de Emitidas. */
    public const CATEGORIAS_EMITIDAS = [
        'Factura PUE', 'Factura PPD', 'Anticipo',
        'Aplicacion de Anticipo', 'Notas de Credito', 'No identificado',
    ];

    public const CATEGORIAS_NOMINA = ['Sueldos', 'Asimilados'];

    /**
     * Documentos a partir de los cuales el Excel se genera en segundo plano, igual
     * que el UMBRAL de Emitidas/Recibidas.
     *
     * Es bastante más bajo que el de esos módulos (15000) porque aquí cada documento
     * cuesta mucho más: el archivo lleva una hoja por categoría con ~80 columnas y
     * filasEmitidas() hace consultas cruzadas por documento (aplicaciones de anticipo,
     * origen) para las facturas PUE/PPD.
     */
    public const UMBRAL = 5000;

    private const FORMAS_PAGO = [
        '01' => 'Efectivo',
        '02' => 'Cheque nominativo',
        '03' => 'Transferencia electrónica',
        '04' => 'Tarjeta de crédito',
        '05' => 'Monedero electrónico',
        '06' => 'Dinero electrónico',
        '08' => 'Vales de despensa',
        '12' => 'Dación en pago',
        '13' => 'Pago por subrogación',
        '14' => 'Pago por consignación',
        '15' => 'Condonación',
        '17' => 'Compensación',
        '23' => 'Novación',
        '24' => 'Confusión',
        '25' => 'Remisión de deuda',
        '26' => 'Prescripción o caducidad',
        '27' => 'A satisfacción del acreedor',
        '28' => 'Tarjeta de débito',
        '29' => 'Tarjeta de servicios',
        '30' => 'Aplicación de anticipos',
        '31' => 'Intermediario de pagos',
        '99' => 'Por definir',
    ];
    /** Base query: CFDI emitidos por el RFC dentro del periodo (por fecha de emisión). */
    private function baseQuery(string $rfc, string $fi, string $ff)
    {
        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        $fi = Carbon::parse($fi)->toDateString();
        $ff = Carbon::parse($ff)->toDateString();

        return Emitida::where([
            'comprobante.cfdi:emisor.@rfc' => $rfc,
            'comprobante.@fecha'           => [
                '$gte' => $fi . 'T00:00:00',
                '$lte' => $ff . 'T23:59:59',
            ],
        ]);
    }

    /**
     * Cursor de CFDI emitidos por el RFC dentro del periodo (por fecha de emisión).
     */
    public function consultarDocs(string $rfc, string $fi, string $ff)
    {
        return $this->baseQuery($rfc, $fi, $ff)
            ->select(['comprobante', '@estadosat', '@fechadecancelacion'])
            ->cursor();
    }

    /** Documentos que abarcaría el reporte. COUNT barato sobre la base query. */
    public function contar(string $rfc, string $fi, string $ff): int
    {
        return $this->baseQuery($rfc, $fi, $ff)->count();
    }

    public static function requiereBackground(int $totalDocs): bool
    {
        return $totalDocs > self::UMBRAL;
    }

    /**
     * Un solo pass sobre la colección para calcular todos los indicadores.
     *
     * $fi/$ff acotan el conteo de cancelados: un CFDI emitido en el periodo pero
     * cancelado fuera de él no suma en las columnas de Cancelados (se rige por
     * @fechadecancelacion, no por la fecha de emisión).
     */
    public function computarAnalisis($docs, string $fi, string $ff): array
    {
        $fiDate = Carbon::parse($fi)->toDateString();
        $ffDate = Carbon::parse($ff)->toDateString();
        $resumen = [
            'total_docs'       => 0,
            // Facturas tipo I vigentes
            'fact_count'       => 0, 'fact_subtotal' => 0.0, 'fact_iva' => 0.0, 'fact_total' => 0.0,
            // Cancelados (todos los tipos)
            'can_count'        => 0, 'can_total' => 0.0,
            // IVA por tasa
            'iva_16'           => 0.0,
            'iva_0'            => 0.0,
            // Retenciones (ISR, IVA)
            'isr_ret'          => 0.0,
            'iva_ret'          => 0.0,
            // NC (tipo E, Notas de Credito vigentes)
            'nc_count'         => 0, 'nc_total' => 0.0,
            // Cobrado registrado via Complemento de Pago
            'cobrado_p'        => 0.0,
        ];

        // [categoria => [...]]
        $ordenCat = ['Factura PUE', 'Factura PPD', 'Anticipo', 'Aplicacion de Anticipo', 'Notas de Credito',
                     'Complemento de Pagos', 'Sueldos', 'Asimilados', 'No identificado'];

        $emptyCategoria = ['vig_count' => 0, 'vig_subtotal' => 0.0, 'vig_iva' => 0.0, 'vig_total' => 0.0,
                           'can_count' => 0, 'can_total'    => 0.0,
                           'isr_ret'   => 0.0, 'iva_ret'    => 0.0];
        $porCategoria = array_fill_keys($ordenCat, $emptyCategoria);

        // [YYYY-MM => [ingreso, egreso, cobrado, count_i, count_e]]
        $porMes = [];

        // [PUE/PPD => [count, total]]
        $porMetodoPago = [];

        // [codigo => [nombre, count, total]]
        $porFormaPago = [];

        // [codigo => [nombre, count, total]]  — Anticipos + Facturas PUE + Complementos de Pago
        $porFormaPagoConsolidado = [];

        // [rfc => [nombre, count, subtotal, iva, total]]
        $receptores = [];

        // [categoria => [docs para hoja de detalle Excel]]
        $docsPorCategoria = [];

        foreach ($docs as $doc) {
            $comp      = (array) ($doc->comprobante ?? []);
            $impuestos = (array) ($comp['cfdi:impuestos'] ?? []);
            $emisor    = (array) ($comp['cfdi:emisor']    ?? []);
            $receptor  = (array) ($comp['cfdi:receptor']  ?? []);
            $tfd       = (array) ($comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? []);
            $tipo      = strtoupper($comp['@tipodecomprobante'] ?? '');
            $mes       = substr($comp['@fecha'] ?? '', 0, 7); // YYYY-MM

            $resumen['total_docs']++;
            $cancelado = strtolower($doc['@estadosat'] ?? '') === 'cancelado';
            $categoria = IngresoMapper::obtenerCategoria($comp);

            // Sólo cuenta como cancelado del periodo si la cancelación ocurrió dentro de él
            $fechaCan       = substr((string) ($doc['@fechadecancelacion'] ?? ''), 0, 10);
            $canceladoEnPer = $cancelado && $fechaCan !== ''
                           && $fechaCan >= $fiDate && $fechaCan <= $ffDate;

            $subtotal  = (float) ($comp['@subtotal']  ?? 0);
            $iva       = (float) ($impuestos['@totalimpuestostrasladados'] ?? 0);
            $total     = (float) ($comp['@total']     ?? 0);

            // ---- Inicializar categoría ----
            if (!isset($porCategoria[$categoria])) {
                $porCategoria[$categoria] = [
                    'vig_count' => 0, 'vig_subtotal' => 0.0, 'vig_iva' => 0.0, 'vig_total' => 0.0,
                    'can_count' => 0, 'can_total'    => 0.0,
                    'isr_ret'   => 0.0, 'iva_ret'    => 0.0,
                ];
            }

            // ---- Importe real para tipo P (CFDI tiene @total=0, el monto está en ImpPagado) ----
            if ($tipo === 'P') {
                $ver_p      = isset($comp['cfdi:complemento']['pago20:pagos']) ? '20' : '10';
                $pagoNodo_p = $comp['cfdi:complemento']["pago{$ver_p}:pagos"]["pago{$ver_p}:pago"] ?? [];
                $pagoList_p = isset($pagoNodo_p['@formadepagop']) ? [$pagoNodo_p] : array_values((array) $pagoNodo_p);
                $total = 0.0;
                foreach ($pagoList_p as $pago_p) {
                    $doctoRel_p  = $pago_p["pago{$ver_p}:doctorelacionado"] ?? [];
                    $doctoList_p = isset($doctoRel_p['@imppagado']) ? [$doctoRel_p] : array_values((array) $doctoRel_p);
                    foreach ($doctoList_p as $d_p) {
                        $total += (float) ($d_p['@imppagado'] ?? 0);
                    }
                }
            }

            // ---- Acumular vigentes / cancelados ----
            if ($cancelado) {
                if ($canceladoEnPer) {
                    $porCategoria[$categoria]['can_count']++;
                    $porCategoria[$categoria]['can_total'] += $total;
                    $resumen['can_count']++;
                    $resumen['can_total'] += $total;
                }
            } else {
                $porCategoria[$categoria]['vig_count']++;
                $porCategoria[$categoria]['vig_subtotal'] += $subtotal;
                $porCategoria[$categoria]['vig_iva']      += $iva;
                $porCategoria[$categoria]['vig_total']    += $total;

                if ($tipo === 'I') {
                    $resumen['fact_count']++;
                    $resumen['fact_subtotal'] += $subtotal;
                    $resumen['fact_iva']      += $iva;
                    $resumen['fact_total']    += $total;
                }
                if ($tipo === 'E' && $categoria === 'Notas de Credito') {
                    $resumen['nc_count']++;
                    $resumen['nc_total'] += $total;
                }
            }

            // ---- IVA por tasa y retenciones (vigente I/E) ----
            if (!$cancelado && in_array($tipo, ['I', 'E'])) {
                $traslados = $impuestos['cfdi:traslados']['cfdi:traslado'] ?? [];
                if (!empty($traslados)) {
                    $traslados = isset($traslados['@impuesto'])
                        ? [$traslados]
                        : array_values((array) $traslados);
                    foreach ($traslados as $tr) {
                        if (($tr['@impuesto'] ?? '') !== '002') continue;
                        $ivaImp = (float) ($tr['@importe']    ?? 0);
                        if ((float) ($tr['@tasaocuota'] ?? 0) >= 0.15) {
                            $resumen['iva_16'] += $ivaImp;
                        } else {
                            $resumen['iva_0']  += $ivaImp;
                        }
                    }
                }

                $rets = $impuestos['cfdi:retenciones']['cfdi:retencion'] ?? [];
                if (!empty($rets)) {
                    $rets = isset($rets['@impuesto'])
                        ? [$rets]
                        : array_values((array) $rets);
                    foreach ($rets as $ret) {
                        $imp = (float) ($ret['@importe'] ?? 0);
                        if (($ret['@impuesto'] ?? '') === '001') {
                            $resumen['isr_ret']                  += $imp;
                            $porCategoria[$categoria]['isr_ret'] += $imp;
                        }
                        if (($ret['@impuesto'] ?? '') === '002') {
                            $resumen['iva_ret']                  += $imp;
                            $porCategoria[$categoria]['iva_ret'] += $imp;
                        }
                    }
                }
            }

            // ---- Cobrado via complemento de pago (vigente) ----
            if (!$cancelado && $tipo === 'P') {
                $resumen['cobrado_p'] += $total;
            }

            // ---- Por mes (vigente) ----
            if ($mes && !$cancelado) {
                if (!isset($porMes[$mes])) {
                    $porMes[$mes] = ['ingreso' => 0.0, 'egreso' => 0.0, 'cobrado' => 0.0, 'count_i' => 0, 'count_e' => 0];
                }
                if ($tipo === 'I')      { $porMes[$mes]['ingreso']  += $total; $porMes[$mes]['count_i']++; }
                elseif ($tipo === 'E')  { $porMes[$mes]['egreso']   += $total; $porMes[$mes]['count_e']++; }
                elseif ($tipo === 'P')  { $porMes[$mes]['cobrado']  += $total; }
            }

            // ---- Método de pago (tipo I vigente) ----
            if (!$cancelado && $tipo === 'I') {
                $met = strtoupper($comp['@metodopago'] ?? '');
                if ($met) {
                    $porMetodoPago[$met] ??= ['count' => 0, 'total' => 0.0];
                    $porMetodoPago[$met]['count']++;
                    $porMetodoPago[$met]['total'] += $total;
                }
            }

            // ---- Forma de pago (tipo I vigente PUE) ----
            if (!$cancelado && $tipo === 'I' && strtoupper($comp['@metodopago'] ?? '') === 'PUE') {
                $fp = $comp['@formapago'] ?? '';
                if ($fp) {
                    $porFormaPago[$fp] ??= ['nombre' => self::FORMAS_PAGO[$fp] ?? "Clave $fp", 'count' => 0, 'total' => 0.0];
                    $porFormaPago[$fp]['count']++;
                    $porFormaPago[$fp]['total'] += $total;
                }
            }

            // ---- Forma de pago consolidada (Anticipo + Factura PUE + Complemento de Pago vigentes) ----
            if (!$cancelado && $tipo === 'I' && ($categoria === 'Anticipo' || strtoupper($comp['@metodopago'] ?? '') === 'PUE')) {
                $fp = $comp['@formapago'] ?? '';
                if ($fp) {
                    $porFormaPagoConsolidado[$fp] ??= ['nombre' => self::FORMAS_PAGO[$fp] ?? "Clave $fp", 'count' => 0, 'total' => 0.0];
                    $porFormaPagoConsolidado[$fp]['count']++;
                    $porFormaPagoConsolidado[$fp]['total'] += $total;
                }
            }
            if (!$cancelado && $tipo === 'P') {
                $ver_pc      = isset($comp['cfdi:complemento']['pago20:pagos']) ? '20' : '10';
                $pagoNodo_pc = $comp['cfdi:complemento']["pago{$ver_pc}:pagos"]["pago{$ver_pc}:pago"] ?? [];
                $pagoList_pc = isset($pagoNodo_pc['@formadepagop']) ? [$pagoNodo_pc] : array_values((array) $pagoNodo_pc);
                foreach ($pagoList_pc as $pago_pc) {
                    $fp = $pago_pc['@formadepagop'] ?? '';
                    if (!$fp) continue;
                    $doctoRel_pc  = $pago_pc["pago{$ver_pc}:doctorelacionado"] ?? [];
                    $doctoList_pc = isset($doctoRel_pc['@imppagado']) ? [$doctoRel_pc] : array_values((array) $doctoRel_pc);
                    $montoPago = 0.0;
                    foreach ($doctoList_pc as $d_pc) {
                        $montoPago += (float) ($d_pc['@imppagado'] ?? 0);
                    }
                    $porFormaPagoConsolidado[$fp] ??= ['nombre' => self::FORMAS_PAGO[$fp] ?? "Clave $fp", 'count' => 0, 'total' => 0.0];
                    $porFormaPagoConsolidado[$fp]['count']++;
                    $porFormaPagoConsolidado[$fp]['total'] += $montoPago;
                }
            }

            // ---- Top receptores (Anticipo, Factura PUE y Complemento de Pago vigentes) ----
            $esAnticipo  = !$cancelado && $tipo === 'I' && $categoria === 'Anticipo';
            $esFactPUE   = !$cancelado && $tipo === 'I' && $categoria === 'Factura PUE';
            $esCompPago  = !$cancelado && $tipo === 'P';
            if ($esAnticipo || $esFactPUE || $esCompPago) {
                $rfcRec   = $receptor['@rfc'] ?? 'N/A';
                $rfcUpper = strtoupper($rfcRec);
                $esGenerico = in_array($rfcUpper, ['XAXX010101000', 'XEXX010101000']);
                $nombreRec  = trim($receptor['@nombre'] ?? '');

                // Clave de agrupación: RFC para clientes identificados, nombre para RFC genérico
                if ($esGenerico) {
                    $clave     = 'GENERICO::' . ($nombreRec ?: 'Sin Nombre');
                    $nombreRec = $nombreRec ?: 'Sin Nombre';
                } else {
                    $clave     = $rfcRec;
                    $nombreRec = $nombreRec ?: $rfcRec;
                }

                $receptores[$clave] ??= ['rfc' => $esGenerico ? $rfcRec : $rfcRec, 'nombre' => $nombreRec, 'count' => 0, 'subtotal' => 0.0, 'iva' => 0.0, 'total' => 0.0];
                $receptores[$clave]['count']++;
                $receptores[$clave]['subtotal'] += $subtotal;
                $receptores[$clave]['iva']      += $iva;
                $receptores[$clave]['total']    += $total;
            }

            // ---- Colección de docs por categoría (para hojas de detalle en Excel) ----
            $docsPorCategoria[$categoria][] = [
                'uuid'          => strtolower((string)($doc->_id ?? $tfd['@uuid'] ?? '')),
                'fecha'         => substr($comp['@fecha'] ?? '', 0, 10),
                'serie'         => $comp['@serie'] ?? '',
                'folio'         => $comp['@folio'] ?? '',
                'tipo'          => $tipo,
                'rfcEmisor'     => strtoupper($emisor['@rfc']    ?? ''),
                'nombreEmisor'  => $emisor['@nombre']             ?? '',
                'rfcReceptor'   => strtoupper($receptor['@rfc']  ?? ''),
                'nombreReceptor'=> $receptor['@nombre']           ?? '',
                'subtotal'      => round($subtotal, 2),
                'iva'           => round($iva, 2),
                'total'         => round($total, 2),
                'metodoPago'    => strtoupper($comp['@metodopago'] ?? ''),
                'formaPago'     => $comp['@formapago'] ?? '',
                'status'        => $cancelado ? 'Cancelado' : 'Vigente',
            ];
        }

        // ---- Post-process: ordenar y cortar ----
        ksort($porMes);

        uasort($receptores, fn($a, $b) => $b['total'] <=> $a['total']);
        $topReceptores = array_slice($receptores, 0, 15, true);

        uasort($porFormaPago, fn($a, $b) => $b['total'] <=> $a['total']);
        uasort($porFormaPagoConsolidado, fn($a, $b) => $b['total'] <=> $a['total']);

        $porCategoria = $this->ordenarCategorias($porCategoria, $ordenCat);

        return compact('resumen', 'porCategoria', 'porMes', 'porMetodoPago', 'porFormaPago', 'porFormaPagoConsolidado', 'topReceptores', 'docsPorCategoria');
    }

    /**
     * Consulta documentos emitidos ANTES del periodo pero cancelados DURANTE el periodo.
     */
    public function consultarCanceladosPeriodo(string $rfc, string $fi, string $ff): array
    {
        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        $fi = Carbon::parse($fi)->toDateString();
        $ff = Carbon::parse($ff)->toDateString();

        return $this->agruparCancelados(
            Emitida::where([
                'comprobante.cfdi:emisor.@rfc' => $rfc,
                '@estadosat'                   => 'Cancelado',
                'comprobante.@fecha'           => ['$lt' => $fi . 'T00:00:00'],
                '@fechadecancelacion'          => [
                    '$gte' => $fi . 'T00:00:00',
                    '$lte' => $ff . 'T23:59:59',
                ],
            ])->select(['comprobante', '@estadosat', '@fechadecancelacion'])->cursor()
        );
    }

    /**
     * Consulta documentos emitidos DURANTE el periodo pero cancelados DESPUÉS de él.
     *
     * Son el complemento de consultarCanceladosPeriodo(): en el desglose por tipo no
     * suman ni en Vigentes ni en Cancelados, porque su @fechadecancelacion cae fuera
     * del rango consultado. Esta tabla los deja a la vista.
     */
    public function consultarCanceladosPosteriores(string $rfc, string $fi, string $ff): array
    {
        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        $fi = Carbon::parse($fi)->toDateString();
        $ff = Carbon::parse($ff)->toDateString();

        return $this->agruparCancelados(
            Emitida::where([
                'comprobante.cfdi:emisor.@rfc' => $rfc,
                '@estadosat'                   => 'Cancelado',
                'comprobante.@fecha'           => [
                    '$gte' => $fi . 'T00:00:00',
                    '$lte' => $ff . 'T23:59:59',
                ],
                '@fechadecancelacion'          => ['$gt' => $ff . 'T23:59:59'],
            ])->select(['comprobante', '@estadosat', '@fechadecancelacion'])->cursor()
        );
    }

    /**
     * Agrupa un cursor de CFDI cancelados por categoría y arma el detalle.
     * Compartido por las dos tablas de cancelados fuera de rango.
     */
    private function agruparCancelados(iterable $cursor): array
    {
        $porCategoria  = [];
        $docs          = [];
        $totalCount    = 0;
        $totalImporte  = 0.0;
        $totalSubtotal = 0.0;
        $totalIva      = 0.0;

        foreach ($cursor as $doc) {
            $comp     = (array) ($doc->comprobante ?? []);
            $tipo     = strtoupper($comp['@tipodecomprobante'] ?? '');
            $categoria = IngresoMapper::obtenerCategoria($comp);
            $total    = (float) ($comp['@total'] ?? 0);
            $subtotal = (float) ($comp['@subtotal'] ?? 0);
            $impuestos = (array) ($comp['cfdi:impuestos'] ?? []);
            $iva      = (float) ($impuestos['@totalimpuestostrasladados'] ?? 0);
            $receptor = (array) ($comp['cfdi:receptor'] ?? []);
            $tfd      = (array) ($comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? []);

            // Para tipo P usar ImpPagado
            if ($tipo === 'P') {
                $ver   = isset($comp['cfdi:complemento']['pago20:pagos']) ? '20' : '10';
                $pNodo = $comp['cfdi:complemento']["pago{$ver}:pagos"]["pago{$ver}:pago"] ?? [];
                $pList = isset($pNodo['@formadepagop']) ? [$pNodo] : array_values((array) $pNodo);
                $total = 0.0;
                foreach ($pList as $p) {
                    $drs = $p["pago{$ver}:doctorelacionado"] ?? [];
                    $drList = isset($drs['@imppagado']) ? [$drs] : array_values((array) $drs);
                    foreach ($drList as $dr) {
                        $total += (float) ($dr['@imppagado'] ?? 0);
                    }
                }
            }

            if (!isset($porCategoria[$categoria])) {
                $porCategoria[$categoria] = ['count' => 0, 'subtotal' => 0.0, 'iva' => 0.0, 'total' => 0.0];
            }
            $porCategoria[$categoria]['count']++;
            $porCategoria[$categoria]['subtotal'] += $subtotal;
            $porCategoria[$categoria]['iva']      += $iva;
            $porCategoria[$categoria]['total']    += $total;

            $totalCount++;
            $totalImporte  += $total;
            $totalSubtotal += $subtotal;
            $totalIva      += $iva;

            $docs[] = [
                'uuid'        => $tfd['@uuid']                ?? '',
                'fecha'       => $comp['@fecha']              ?? '',
                'fecha_can'   => $doc['@fechadecancelacion']  ?? '',
                'tipo'        => $tipo,
                'serie_folio' => ($comp['@serie'] ?? '') . '-' . ($comp['@folio'] ?? ''),
                'rfc_receptor'=> $receptor['@rfc']    ?? '',
                'nombre'      => $receptor['@nombre'] ?? '',
                'categoria'   => $categoria,
                'subtotal'    => $subtotal,
                'iva'         => $iva,
                'total'       => $total,
            ];
        }

        // Ordenar documentos: más recientes primero por fecha de cancelación
        usort($docs, fn($a, $b) => strcmp($b['fecha_can'], $a['fecha_can']));

        return [
            'total_count'    => $totalCount,
            'total_subtotal' => $totalSubtotal,
            'total_iva'      => $totalIva,
            'total_importe'  => $totalImporte,
            'por_categoria'  => $porCategoria,
            'docs'           => $docs,
        ];
    }

    /**
     * Detecta refacturaciones (sustitución tipoRelación 04) y verifica que el CFDI
     * sustituido esté cancelado en el SAT. Delega en RefacturacionHelper.
     */
    public function consultarRefacturaciones(string $rfc, string $fi, string $ff): array
    {
        return \App\Helpers\RefacturacionHelper::analizar($rfc, $fi, $ff);
    }

    /**
     * Export cuya estructura de columnas corresponde a la categoría, o null si la
     * categoría no tiene una propia (nómina). Consume $docs, así que cada llamada
     * necesita su propio cursor.
     */
    public function exportDetalle(string $categoria, string $rfc, string $fi, string $ff, iterable $docs): ?object
    {
        if ($categoria === 'Complemento de Pagos') {
            return new \App\Exports\AnalisisComplementosPagosExport(
                $rfc, $fi, $ff, $this->filasComplementosPagos($docs)
            );
        }

        if (in_array($categoria, self::CATEGORIAS_EMITIDAS)) {
            return new \App\Exports\AnalisisEmitidasExport(
                $categoria, $rfc, $fi, $ff, $this->filasEmitidas($docs, $categoria)
            );
        }

        return null;
    }

    /**
     * Detalle completo por categoría para las hojas del Excel general, con las mismas
     * columnas que se ven en el dashboard.
     *
     * Recorre la colección una vez por categoría en lugar de bufferizar todos los
     * documentos: cada filas*() ya retiene en memoria los modelos de su categoría, y
     * mantener los de todas a la vez dispara el pico de memoria en periodos largos.
     */
    public function detallePorCategoria(string $rfc, string $fi, string $ff, array $categorias): array
    {
        $detalle = [];

        foreach ($categorias as $categoria) {
            $export = $this->exportDetalle(
                $categoria, $rfc, $fi, $ff, $this->consultarDocs($rfc, $fi, $ff)
            );
            if ($export === null) {
                continue;   // nómina: conserva la estructura reducida del export
            }

            $detalle[$categoria] = [
                'headings' => $export->headings(),
                'rows'     => $export->array(),
            ];
            unset($export);
        }

        return $detalle;
    }

    /**
     * Filas con la estructura completa del reporte de Emitidas (AnalisisEmitidasExport::headings()).
     * Se usa para el Excel por categoría, las hojas del Excel general y el detalle en pantalla.
     */
    public function filasEmitidas(iterable $docs, string $categoria): array
    {
        // Primer paso: filtrar docs de la categoría y recolectar UUIDs de CFDIs relacionados
        $filteredDocs = [];
        $uuidsRel     = [];

        foreach ($docs as $doc) {
            $comp = (array) ($doc->comprobante ?? []);
            if (IngresoMapper::obtenerCategoria($comp) !== $categoria) continue;
            $filteredDocs[] = $doc;

            // Recolectar UUIDs de cfdirelacionados
            $cfdiRels = $comp['cfdi:cfdirelacionados']['cfdi:cfdirelacionado'] ?? [];
            if (!empty($cfdiRels)) {
                if (isset($cfdiRels['@uuid'])) {
                    $uuidsRel[$cfdiRels['@uuid']] = $cfdiRels['@uuid'];
                } else {
                    foreach ($cfdiRels as $rel) {
                        if (isset($rel['@uuid'])) $uuidsRel[$rel['@uuid']] = $rel['@uuid'];
                    }
                }
            }
        }

        // Segundo paso: batch lookup de CFDIs relacionados (ya estamos en la BD del RFC)
        $relDocs = [];
        if (!empty($uuidsRel)) {
            foreach (Emitida::whereIn('_id', array_values($uuidsRel))->get() as $r) {
                $relDocs[$r->_id] = $r;
            }
        }

        // Tercer paso: para categoría Factura PUE/PPD — buscar sus complementos de pago (batch por UUID de factura)
        $compPagoDocs = []; // [uuidFactura => [pago1, pago2, ...]]
        $ncDocs       = []; // [uuidFactura => [nc1, ...]]
        if (in_array($categoria, ['Factura PUE', 'Factura PPD'])) {
            $uuidsFacturas = array_map(fn($d) => $d->_id, $filteredDocs);
            if (!empty($uuidsFacturas)) {
                // Complementos de pago que referencian estas facturas
                $pagos = Emitida::where('comprobante.@tipodecomprobante', 'P')
                    ->where(function ($q) use ($uuidsFacturas) {
                        $q->whereIn('comprobante.cfdi:complemento.pago10:pagos.pago10:pago.pago10:doctorelacionado.@iddocumento', $uuidsFacturas)
                          ->orWhereIn('comprobante.cfdi:complemento.pago20:pagos.pago20:pago.pago20:doctorelacionado.@iddocumento', $uuidsFacturas);
                    })->get();

                foreach ($pagos as $pago) {
                    $pComp  = (array) ($pago->comprobante ?? []);
                    $ver    = isset($pComp['cfdi:complemento']['pago20:pagos']) ? '20' : '10';
                    $pNodo  = $pComp['cfdi:complemento']["pago{$ver}:pagos"]["pago{$ver}:pago"] ?? [];
                    $pList  = isset($pNodo['@fechapago']) ? [$pNodo] : array_values((array) $pNodo);

                    foreach ($pList as $p) {
                        $drs  = $p["pago{$ver}:doctorelacionado"] ?? [];
                        $drList = isset($drs['@iddocumento']) ? [$drs] : array_values((array) $drs);
                        foreach ($drList as $dr) {
                            $uuidF = strtoupper($dr['@iddocumento'] ?? '');
                            if (!$uuidF || strtolower($pago['@estadosat'] ?? '') === 'cancelado') continue;
                            $imp = (float) ($dr['@imppagado'] ?? 0);
                            if ($imp <= 0) continue;
                            $compPagoDocs[$uuidF][] = [
                                '_id'       => $pago->_id,
                                'fecha'     => $pComp['@fecha'] ?? '',
                                'estado'    => $pago['@estadosat'] ?? '',
                                'importe'   => $imp,
                                'formaPago' => $p['@formadepagop'] ?? '',
                                'categoria' => 'Complemento de Pagos',
                            ];
                        }
                    }
                }

                // Notas de crédito que relacionan estas facturas (tipoRelacion 01)
                $ncs = Emitida::where('comprobante.@tipodecomprobante', 'E')
                    ->where('comprobante.cfdi:cfdirelacionados.@tiporelacion', '01')
                    ->whereIn('comprobante.cfdi:cfdirelacionados.cfdi:cfdirelacionado.@uuid', $uuidsFacturas)
                    ->get();

                foreach ($ncs as $nc) {
                    $nComp    = (array) ($nc->comprobante ?? []);
                    $uuidRefs = $nComp['cfdi:cfdirelacionados']['cfdi:cfdirelacionado'] ?? [];
                    $uuidRefs = isset($uuidRefs['@uuid']) ? [$uuidRefs] : array_values((array) $uuidRefs);
                    foreach ($uuidRefs as $ref) {
                        $uuidF = strtoupper($ref['@uuid'] ?? '');
                        if (!$uuidF) continue;
                        $ncDocs[$uuidF][] = [
                            '_id'       => $nc->_id,
                            'fecha'     => $nComp['@fecha'] ?? '',
                            'estado'    => $nc['@estadosat'] ?? '',
                            'total'     => (float) ($nComp['@total'] ?? 0),
                            'metodo'    => $nComp['@metodopago'] ?? '',
                            'categoria' => IngresoMapper::obtenerCategoria($nComp),
                        ];
                    }
                }
            }
        }

        // Cuarto paso: construir filas
        $rows = [];
        $x    = 1;

        foreach ($filteredDocs as $doc) {
            $comp      = (array) ($doc->comprobante ?? []);
            $emisor    = (array) ($comp['cfdi:emisor']   ?? []);
            $receptor  = (array) ($comp['cfdi:receptor'] ?? []);
            $impuestos = (array) ($comp['cfdi:impuestos'] ?? []);
            $tfd       = (array) ($comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? []);
            $tipo      = strtoupper($comp['@tipodecomprobante'] ?? '');
            $estadoSat = $doc['@estadosat']          ?? '';
            $fechaCan  = $doc['@fechadecancelacion'] ?? '';

            // Subtotal / IVA / total con signo para tipo E
            $subtotal = (float) ($comp['@subtotal'] ?? 0);
            $total    = (float) ($comp['@total']    ?? 0);
            $descuento = (float) ($comp['@descuento'] ?? 0);
            $totalImpTrasladados = (float) ($impuestos['@totalimpuestostrasladados'] ?? 0);
            $totalImpRetenidos   = (float) ($impuestos['@totalimpuestosretenidos']   ?? 0);

            if ($tipo === 'E') {
                $subtotal            *= -1;
                $total               *= -1;
                $descuento           *= -1;
                $totalImpTrasladados *= -1;
            }

            // Moneda / tipo de cambio
            $moneda     = $comp['@moneda']     ?? 'MXN';
            $tipoCambio = (float) ($comp['@tipocambio'] ?? 1.0);
            $totalOrig  = (float) ($comp['@total']      ?? 0);
            if (strtoupper($moneda) === 'USD' && $tipoCambio > 0) {
                $subtotal            *= $tipoCambio;
                $total               *= $tipoCambio;
                $descuento           *= $tipoCambio;
                $totalImpTrasladados *= $tipoCambio;
                $totalImpRetenidos   *= $tipoCambio;
            }

            // % IVA (tasa del primer traslado 002)
            $traslados = $impuestos['cfdi:traslados']['cfdi:traslado'] ?? [];
            $porcentajeIva = 0;
            if (!empty($traslados)) {
                $tr = isset($traslados['@impuesto']) ? $traslados : ($traslados[0] ?? []);
                $porcentajeIva = (float) ($tr['@tasaocuota'] ?? 0);
            }

            // Retenciones
            $isrRet = 0.0; $ivaRet = 0.0; $ivaRetTasa = 0.0; $ivaTrasladoImporte = 0.0;
            $rets = $impuestos['cfdi:retenciones']['cfdi:retencion'] ?? [];
            if (!empty($rets)) {
                $rets = isset($rets['@impuesto']) ? [$rets] : array_values((array) $rets);
                foreach ($rets as $ret) {
                    $imp = (float) ($ret['@importe'] ?? 0);
                    if (strtoupper($moneda) === 'USD' && $tipoCambio > 0) $imp *= $tipoCambio;
                    if (($ret['@impuesto'] ?? '') === '001') $isrRet = $imp;
                    if (($ret['@impuesto'] ?? '') === '002') {
                        $ivaRet     = $imp;
                        $ivaRetTasa = (float) ($ret['@tasaocuota'] ?? 0);
                    }
                }
            }
            if (!empty($traslados)) {
                $trs = isset($traslados['@impuesto']) ? [$traslados] : array_values((array) $traslados);
                foreach ($trs as $tr) {
                    if (($tr['@impuesto'] ?? '') === '002') {
                        $ivaTrasladoImporte = (float) ($tr['@importe'] ?? 0);
                        if (strtoupper($moneda) === 'USD' && $tipoCambio > 0) $ivaTrasladoImporte *= $tipoCambio;
                    }
                }
            }
            $tasaDirecto = ($subtotal - $descuento) != 0
                ? round($totalImpTrasladados / ($subtotal - $descuento), 6)
                : 0;

            // Mes/Año cancelación
            $mesCancelacion = $anioCancelacion = '';
            if (!empty($fechaCan)) {
                $anioEm = substr($comp['@fecha'] ?? '', 0, 4);
                $mesEm  = substr($comp['@fecha'] ?? '', 5, 2);
                $anioC  = substr($fechaCan, 0, 4);
                $mesC   = substr($fechaCan, 5, 2);
                $mesCancelacion  = ($anioEm === $anioC && $mesEm === $mesC) ? 'Mismo mes' : 'Mes posterior';
                $anioCancelacion = ($anioEm === $anioC) ? 'Mismo año' : ((int)$anioC === (int)$anioEm + 1 ? 'Año posterior' : '');
            }

            // Concepto
            $conceptos = $comp['cfdi:conceptos']['cfdi:concepto'] ?? [];
            $concepto  = $conceptos['@descripcion'] ?? ($conceptos[0]['@descripcion'] ?? '');

            // Serie-Folio
            $serieFolio = ($comp['@serie'] ?? '') . '-' . ($comp['@folio'] ?? '');

            // ---- CFDIs relacionados (cfdi:cfdirelacionados) ----
            $tipoRelacion = '';
            $uuidsRel2 = $fechasRel = $estadosRel = $metodosRel = $categoriasRel = [];
            $totalRelNum = 0.0;
            $cfdiRels = $comp['cfdi:cfdirelacionados']['cfdi:cfdirelacionado'] ?? [];
            if (!empty($cfdiRels)) {
                $tipoRelacion = $comp['cfdi:cfdirelacionados']['@tiporelacion'] ?? '';
                $single = isset($cfdiRels['@uuid']);
                $relList = $single ? [$cfdiRels] : array_values((array) $cfdiRels);
                foreach ($relList as $rel) {
                    $uuid = $rel['@uuid'] ?? '';
                    if (!$uuid) continue;
                    $uuidsRel2[] = $uuid;
                    if (isset($relDocs[$uuid])) {
                        $rComp = (array) ($relDocs[$uuid]->comprobante ?? []);
                        $fechasRel[]    = $rComp['@fecha']      ?? '';
                        $estadosRel[]   = $relDocs[$uuid]['@estadosat'] ?? '';
                        $totalRelNum   += (float) ($rComp['@total'] ?? 0);
                        $metodosRel[]   = $rComp['@metodopago'] ?? '';
                        $categoriasRel[] = IngresoMapper::obtenerCategoria($rComp);
                    } else {
                        $fechasRel[] = $estadosRel[] = $metodosRel[] = $categoriasRel[] = 'N/A';
                    }
                }
            }
            $ivaAcumRelacionado = $tasaDirecto != 0
                ? ($totalRelNum / (1 + abs($tasaDirecto))) * abs($tasaDirecto)
                : 0;

            // ---- Datos aplicación de anticipo (para Facturas PUE/PPD) ----
            // Busca Egresos tipo E con tipoRelacion 07 que relacionan a esta factura
            $uuidsAplic = $fechasAplic = $estadosAplic = $metodosAplic = $categoriasAplic = [];
            $totalAplicNum = 0.0;

            // ---- Origen (para Aplicacion de Anticipo: busca la Factura a la que pertenece) ----
            $uuidsOrigen = $fechasOrigen = $estadosOrigen = $metodosOrigen = $categoriasOrigen = [];
            $totalOrigenNum = 0.0;

            // Para Factura PUE/PPD: buscar aplicaciones de anticipo que la referencian
            if (in_array($categoria, ['Factura PUE', 'Factura PPD'])) {
                $aplicaciones = Emitida::where('comprobante.@tipodecomprobante', 'E')
                    ->where('comprobante.cfdi:cfdirelacionados.@tiporelacion', '07')
                    ->where('comprobante.cfdi:cfdirelacionados.cfdi:cfdirelacionado.@uuid', $doc->_id)
                    ->get();
                foreach ($aplicaciones as $ap) {
                    $apComp = (array) ($ap->comprobante ?? []);
                    $uuidsAplic[]    = $ap->_id;
                    $fechasAplic[]   = $apComp['@fecha']      ?? '';
                    $estadosAplic[]  = $ap['@estadosat']       ?? '';
                    $totalAplicNum  += (float) ($apComp['@total'] ?? 0);
                    $metodosAplic[]  = $apComp['@metodopago']  ?? '';
                    $categoriasAplic[] = IngresoMapper::obtenerCategoria($apComp);
                }
            }

            // Para Aplicacion de Anticipo: buscar la Factura de origen
            if ($categoria === 'Aplicacion de Anticipo' && $tipoRelacion === '07') {
                foreach ($uuidsRel2 as $uuidR) {
                    if (!isset($relDocs[$uuidR])) continue;
                    $rComp = (array) ($relDocs[$uuidR]->comprobante ?? []);
                    $rCat  = IngresoMapper::obtenerCategoria($rComp);
                    // Si el relacionado es un anticipo, buscar la factura que lo referencia
                    if ($rCat === 'Anticipo') {
                        $origenDocs = Emitida::where('comprobante.@tipodecomprobante', 'I')
                            ->where('comprobante.cfdi:cfdirelacionados.@tiporelacion', '07')
                            ->where('comprobante.cfdi:cfdirelacionados.cfdi:cfdirelacionado.@uuid', $uuidR)
                            ->get();
                        foreach ($origenDocs as $od) {
                            $oComp = (array) ($od->comprobante ?? []);
                            $uuidsOrigen[]    = $od->_id;
                            $fechasOrigen[]   = $oComp['@fecha']      ?? '';
                            $estadosOrigen[]  = $od['@estadosat']       ?? '';
                            $totalOrigenNum  += (float) ($oComp['@total'] ?? 0);
                            $metodosOrigen[]  = $oComp['@metodopago']  ?? '';
                            $categoriasOrigen[] = IngresoMapper::obtenerCategoria($oComp);
                        }
                    }
                }
            }

            // ---- Complementos de pago (solo para Facturas PUE/PPD) ----
            $uuidsPago = $fechasPago = $estadosPago = $metodosPago = $categoriasPago = [];
            $totalPagoNum = 0.0;
            $uuidFactura = strtoupper($doc->_id ?? '');
            if (isset($compPagoDocs[$uuidFactura])) {
                foreach ($compPagoDocs[$uuidFactura] as $p) {
                    $uuidsPago[]    = $p['_id'];
                    $fechasPago[]   = $p['fecha'];
                    $estadosPago[]  = $p['estado'];
                    $totalPagoNum  += $p['importe'];
                    $metodosPago[]  = $p['formaPago'];
                    $categoriasPago[] = $p['categoria'];
                }
            }

            // ---- Notas de crédito (solo para Facturas PUE/PPD) ----
            $uuidsNC = $fechasNC = $estadosNC = $metodosNC = $categoriasNC = [];
            $totalNCNum = 0.0;
            if (isset($ncDocs[$uuidFactura])) {
                foreach ($ncDocs[$uuidFactura] as $nc) {
                    $uuidsNC[]    = $nc['_id'];
                    $fechasNC[]   = $nc['fecha'];
                    $estadosNC[]  = $nc['estado'];
                    $totalNCNum  += $nc['total'];
                    $metodosNC[]  = $nc['metodo'];
                    $categoriasNC[] = $nc['categoria'];
                }
            }

            // Saldo y diferencia de anticipo (solo Facturas)
            $saldo = $difAnticipo = '';
            if (in_array($categoria, ['Factura PUE', 'Factura PPD'])) {
                $saldo       = $total - $totalAplicNum - $totalPagoNum - $totalNCNum;
                $difAnticipo = $totalAplicNum - array_sum(
                    array_map(fn($r) => isset($relDocs[$r]) ? (float) (((array)($relDocs[$r]->comprobante ?? []))['@total'] ?? 0) : 0,
                    array_filter($uuidsRel2, fn($u) => isset($relDocs[$u]) && IngresoMapper::obtenerCategoria((array)($relDocs[$u]->comprobante ?? [])) === 'Anticipo'))
                );
            }

            $rows[] = [
                $x,
                $tipo,
                $comp['@metodopago']  ?? '',
                $comp['@formapago']   ?? '',
                str_replace('T', ' ', $comp['@fecha'] ?? ''),
                $tfd['@fechatimbrado'] ?? '',
                $serieFolio,
                '', '', '', '', '', '', '', '', // VIN, C.Vehicular, NIV, Año, M.Adq, M.Enaj, Valor, AMDA
                $tfd['@uuid'] ?? '',
                $tipoRelacion,
                implode(', ', $uuidsRel2),
                implode(', ', $fechasRel),
                $totalRelNum ?: '',
                $ivaAcumRelacionado ?: '',
                implode(', ', $metodosRel),
                implode(', ', $estadosRel),
                implode(', ', $categoriasRel),
                $emisor['@regimenfiscal']             ?? '',
                $emisor['@nombre']                    ?? '',
                $emisor['@rfc']                       ?? '',
                $comp['@lugarexpedicion']             ?? '',   // CP Emisor
                $receptor['@nombre']                  ?? '',
                $receptor['@rfc']                     ?? '',
                $receptor['@domiciliofiscalreceptor'] ?? '',   // CP Receptor
                $receptor['@regimenfiscalreceptor']   ?? '',
                $concepto,
                $moneda,
                $tipoCambio,
                $totalOrig,
                round($subtotal,            2),
                abs($porcentajeIva),
                round($totalImpTrasladados, 2),
                round($descuento,           2),
                round($total,               2),
                round($totalImpRetenidos,   2),
                round($isrRet,              2),
                round($ivaRet,              2),
                $ivaRetTasa,
                round($totalImpTrasladados, 2),
                round($ivaTrasladoImporte,  2),
                $tasaDirecto,
                $receptor['@usocfdi']               ?? '',
                $estadoSat,
                $fechaCan,
                $mesCancelacion,
                $anioCancelacion,
                $categoria,
                implode(', ', $uuidsAplic),
                implode(', ', $fechasAplic),
                $totalAplicNum ?: '',
                implode(', ', $metodosAplic),
                implode(', ', $estadosAplic),
                implode(', ', $categoriasAplic),
                implode(', ', $uuidsOrigen),
                implode(', ', $fechasOrigen),
                $totalOrigenNum ?: '',
                implode(', ', $metodosOrigen),
                implode(', ', $estadosOrigen),
                implode(', ', $categoriasOrigen),
                implode(', ', $uuidsPago),
                implode(', ', $fechasPago),
                $totalPagoNum ?: '',
                implode(', ', $metodosPago),
                implode(', ', $estadosPago),
                implode(', ', $categoriasPago),
                implode(', ', $uuidsNC),
                implode(', ', $fechasNC),
                $totalNCNum ?: '',
                implode(', ', $metodosNC),
                implode(', ', $estadosNC),
                implode(', ', $categoriasNC),
                $saldo,
                $difAnticipo,
            ];
            $x++;
        }

        return $rows;
    }

    /**
     * Filas con la estructura completa del reporte de Complementos de Pago (una por
     * documento relacionado). Devuelve arreglos asociativos con las claves que espera
     * AnalisisComplementosPagosExport::columnas().
     */
    public function filasComplementosPagos(iterable $docs): array
    {
        // Primer paso: recolectar docs tipo P y UUIDs de documentos relacionados
        $pDocs = [];
        $uuids = [];

        foreach ($docs as $doc) {
            $comp = (array) ($doc->comprobante ?? []);
            if (strtoupper($comp['@tipodecomprobante'] ?? '') !== 'P') continue;
            $pDocs[] = $doc;

            $ver      = isset($comp['cfdi:complemento']['pago20:pagos']) ? '20' : '10';
            $pagoNodo = $comp['cfdi:complemento']["pago{$ver}:pagos"]["pago{$ver}:pago"] ?? [];
            $pagoList = isset($pagoNodo['@fechapago']) ? [$pagoNodo] : array_values((array) $pagoNodo);

            foreach ($pagoList as $pago) {
                $doctoRel  = $pago["pago{$ver}:doctorelacionado"] ?? [];
                $doctoList = isset($doctoRel['@iddocumento']) ? [$doctoRel] : array_values((array) $doctoRel);
                foreach ($doctoList as $dr) {
                    $uuid = $dr['@iddocumento'] ?? '';
                    if ($uuid) $uuids[$uuid] = $uuid;
                }
            }
        }

        // Segundo paso: consulta batch de docs relacionados (BD ya apunta al RFC)
        $relDocs = [];
        if (!empty($uuids)) {
            $results = Emitida::whereIn('_id', array_values($uuids))->get();
            foreach ($results as $r) {
                $relDocs[$r->_id] = $r;
            }
        }

        // Tercer paso: construir filas (una por doctorelacionado por pago)
        $rows = [];
        $x    = 1;

        foreach ($pDocs as $doc) {
            $comp     = (array) ($doc->comprobante ?? []);
            $ver      = isset($comp['cfdi:complemento']['pago20:pagos']) ? '20' : '10';
            $emisor   = (array) ($comp['cfdi:emisor']   ?? []);
            $receptor = (array) ($comp['cfdi:receptor'] ?? []);
            $tfd      = (array) ($comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? []);

            $estadoSat = $doc['@estadosat']          ?? '';
            $fechaCan  = $doc['@fechadecancelacion'] ?? '';
            $cancelado = strtolower($estadoSat) === 'cancelado';
            $tipoCancelacion = '';
            if ($cancelado && $fechaCan) {
                $tipoCancelacion = substr($comp['@fecha'] ?? '', 0, 7) === substr($fechaCan, 0, 7)
                    ? 'Mes actual' : 'Mes posterior';
            }

            // Descripción y ObjImp del concepto del complemento
            $concepto    = $comp['cfdi:conceptos']['cfdi:concepto'] ?? [];
            $descripcion = '';
            $objetoImp   = '';
            if (is_array($concepto)) {
                $descripcion = $concepto['@descripcion'] ?? ($concepto[0]['@descripcion'] ?? '');
                $objetoImp   = $concepto['@objetoimp']   ?? '';
            }

            // Totales del nodo pagos
            $totales    = $comp['cfdi:complemento']["pago{$ver}:pagos"]["pago{$ver}:totales"] ?? [];
            $baseIva16  = $totales['@totaltrasladosbaseiva16']    ?? '';
            $impIva16   = $totales['@totaltrasladosimpuestoiva16'] ?? '';
            $retIva     = $totales['@totalretencionesiva']        ?? '';
            $retIsr     = $totales['@totalretencionesisr']        ?? '';
            $montoTotal = $totales['@montototalpagos']            ?? '';

            $tipoPersona = strlen($receptor['@rfc'] ?? '') === 13 ? 'Persona Física' : 'Persona Moral';

            $pagoNodo = $comp['cfdi:complemento']["pago{$ver}:pagos"]["pago{$ver}:pago"] ?? [];
            $pagoList = isset($pagoNodo['@fechapago']) ? [$pagoNodo] : array_values((array) $pagoNodo);

            foreach ($pagoList as $pago) {
                $formaDePagoP = $pago['@formadepagop'] ?? '';
                $fechaPago    = $pago['@fechapago']    ?? '';

                // TasaOCuotaP solo existe en pago20
                $tasaP = '';
                if ($ver === '20') {
                    $tasaP = $pago['pago20:impuestosp']['pago20:trasladosp']['pago20:trasladop']['@tasaocuotap'] ?? '';
                }

                $doctoRel  = $pago["pago{$ver}:doctorelacionado"] ?? [];
                $doctoList = isset($doctoRel['@iddocumento']) ? [$doctoRel] : array_values((array) $doctoRel);

                foreach ($doctoList as $dr) {
                    $uuidRel = $dr['@iddocumento'] ?? '';

                    // impuestosdr solo existe en pago20
                    $impDR      = $dr["pago{$ver}:impuestosdr"]["pago{$ver}:trasladosdr"]["pago{$ver}:trasladodr"] ?? [];
                    $tasaDR     = $impDR['@tasaocuotadr'] ?? '';
                    $impuestoDR = $impDR['@impuestodr']   ?? '';
                    $importeDR  = $impDR['@importedr']    ?? '';
                    $baseDR     = $impDR['@basedr']       ?? '';

                    // Tasa efectiva: importeDR / (impPagado - importeDR)
                    $tasaEfectiva = '';
                    $impPagadoF   = (float) ($dr['@imppagado'] ?? 0);
                    $importeDRf   = (float) $importeDR;
                    $base         = $impPagadoF - $importeDRf;
                    if ($base > 0 && $importeDRf > 0) {
                        $tasaEfectiva = round($importeDRf / $base, 6);
                    }

                    // Datos del documento original relacionado
                    $metodoPagoOrigen = 'N/A';
                    $estadoOrigen     = 'N/A';
                    $categoriaOrigen  = 'N/A';
                    if (isset($relDocs[$uuidRel])) {
                        $relComp          = (array) ($relDocs[$uuidRel]->comprobante ?? []);
                        $metodoPagoOrigen = strtoupper($relComp['@metodopago'] ?? 'N/A');
                        $estadoOrigen     = $relDocs[$uuidRel]['@estadosat']    ?? 'N/A';
                        $categoriaOrigen  = IngresoMapper::obtenerCategoria($relComp);
                    }

                    $rows[] = [
                        'num'              => $x,
                        'tipo'             => $comp['@tipodecomprobante'] ?? '',
                        'formaPago'        => $comp['@formapago']         ?? '',
                        'usoCfdi'          => $receptor['@usocfdi']       ?? '',
                        'fecha'            => $comp['@fecha']             ?? '',
                        'serie'            => ($comp['@serie'] ?? '') . '-' . ($comp['@folio'] ?? ''),
                        'uuid'             => $tfd['@uuid'] ?? (string) ($doc->_id ?? ''),
                        'regimenEmisor'    => $emisor['@regimenfiscal']   ?? '',
                        'rfcEmisor'        => $emisor['@rfc']             ?? '',
                        'nombreEmisor'     => $emisor['@nombre']          ?? '',
                        'cpEmisor'         => $comp['@lugarexpedicion']   ?? '',
                        'tipoPersona'      => $tipoPersona,
                        'regimenReceptor'  => $receptor['@regimenfiscalreceptor']   ?? '',
                        'rfcReceptor'      => $receptor['@rfc']                     ?? '',
                        'nombreReceptor'   => $receptor['@nombre']                  ?? '',
                        'cpReceptor'       => $receptor['@domiciliofiscalreceptor'] ?? '',
                        'descripcion'      => $descripcion,
                        'formaDePagoP'     => $formaDePagoP,
                        'objetoImp'        => $objetoImp,
                        'baseIVA16'        => $baseIva16,
                        'tasaOcuotaP'      => $tasaP,
                        'impIVA16'         => $impIva16,
                        'retIVA'           => $retIva,
                        'retISR'           => $retIsr,
                        'totalPagos'       => $montoTotal,
                        'estadoSat'        => $estadoSat,
                        'fechaCancelacion' => $fechaCan,
                        'canceladoTipo'    => $tipoCancelacion,
                        'uuidRel'          => $uuidRel,
                        'serieRel'         => $dr['@serie'] ?? '',
                        'folioRel'         => $dr['@folio'] ?? '',
                        'metodoPagoOrig'   => $metodoPagoOrigen,
                        'estadoOrigen'     => $estadoOrigen,
                        'catOrigen'        => $categoriaOrigen,
                        'tasaEfectiva'     => $tasaEfectiva,
                        'fechaPago'        => $fechaPago,
                        'saldoAnt'         => $dr['@impsaldoant']      ?? '',
                        'impPagado'        => $dr['@imppagado']        ?? '',
                        'saldoInsol'       => $dr['@impsaldoinsoluto'] ?? '',
                        'objetoImpDR'      => $dr['@objetoimpdr']      ?? '',
                        'tasaOcuotaDR'     => $tasaDR,
                        'impuestoDR'       => $impuestoDR,
                        'importeDR'        => $importeDR,
                        'baseDR'           => $baseDR,
                    ];
                    $x++;
                }
            }
        }

        return $rows;
    }

    private function ordenarCategorias(array $raw, array $orden): array
    {
        $out = [];
        foreach ($orden as $c) {
            if (isset($raw[$c])) $out[$c] = $raw[$c];
        }
        foreach ($raw as $c => $v) {
            if (!isset($out[$c])) $out[$c] = $v;
        }
        return $out;
    }

    /**
     * Arma el export completo del análisis (todas las hojas). Lo usan tanto la
     * descarga inmediata del controlador como el job en segundo plano.
     */
    public function construirExport(string $rfc, string $fi, string $ff, bool $puedeNomina): AnalisisIngresosExport
    {
        $analisis = $this->computarAnalisis($this->consultarDocs($rfc, $fi, $ff), $fi, $ff);

        return new AnalisisIngresosExport(
            $analisis,
            $rfc,
            $fi,
            $ff,
            $this->consultarCanceladosPeriodo($rfc, $fi, $ff),
            $puedeNomina,
            $this->consultarRefacturaciones($rfc, $fi, $ff),
            $this->detallePorCategoria($rfc, $fi, $ff, array_keys($analisis['docsPorCategoria'] ?? [])),
            $this->consultarCanceladosPosteriores($rfc, $fi, $ff)
        );
    }

}

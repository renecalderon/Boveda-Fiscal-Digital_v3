<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Carbon\Carbon;
use App\Models\Recibida;
use App\Exports\AnalisisRetencionesExport;
use Maatwebsite\Excel\Facades\Excel;

class AnalisisRetencionesController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'active']);
        $this->middleware('permission:analisis-retenciones');
    }

    // -----------------------------------------------------------------------
    // VISTAS
    // -----------------------------------------------------------------------

    public function showReport()
    {
        $sucursales = auth()->user()->sucursales()->with('empresa')->get();

        $empresasDisponibles = $sucursales
            ->filter(fn($s) => $s->empresa !== null)
            ->map(fn($s) => $s->empresa)
            ->unique('id')
            ->sortBy('razonsocial')
            ->values();

        return view('analisis-retenciones.report', compact('empresasDisponibles'));
    }

    public function viewDashboard(Request $request)
    {
        $request->validate([
            'rfc'           => 'required|string',
            'fecha_inicial' => 'required|date',
            'fecha_final'   => 'required|date|after_or_equal:fecha_inicial',
        ]);

        $rfc = strtoupper(trim($request->rfc));
        $fi  = Carbon::parse($request->fecha_inicial)->toDateString();
        $ff  = Carbon::parse($request->fecha_final)->toDateString();

        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        // Solo tipo I (ingresos de proveedores): los únicos que generan obligación de retener.
        // Tipo E (NC) se excluye porque no genera retenciones nuevas.
        $raw = Recibida::where([
            'comprobante.cfdi:receptor.@rfc' => $rfc,
            'comprobante.@tipodecomprobante'  => 'I',
            'comprobante.@fecha'              => [
                '$gte' => $fi . 'T00:00:00',
                '$lte' => $ff . 'T23:59:59',
            ],
        ])->get();

        $docs = $raw->map(fn($d) => $this->normalizar($d))->values();

        // Separar vigentes y cancelados para mostrar en el reporte
        $vigentes   = $docs->filter(fn($d) => strtolower($d['status']) !== 'cancelado')->values()->all();
        $cancelados = $docs->filter(fn($d) => strtolower($d['status']) === 'cancelado')->values()->all();

        $resumen     = $this->computarResumen($vigentes, $cancelados);
        $proveedores = $this->computarProveedores($vigentes);
        $alertas     = $this->detectarAlertas($vigentes, $proveedores);
        $declaracion = $this->computarDeclaracion($vigentes);
        $diot        = $this->computarDiot($proveedores);

        // CFDIs con ISR y/o IVA retenido (tabla dedicada). Incluye la lógica PPD:
        // pagos del periodo y facturas de periodos anteriores pagadas ahora.
        $conRetencion = $this->construirConRetencion($vigentes, $rfc, $fi, $ff);

        $sucursales = auth()->user()->sucursales()->with('empresa')->get();
        $empresa = $sucursales
            ->filter(fn($s) => $s->empresa !== null && strtoupper($s->empresa->rfc) === $rfc)
            ->first()?->empresa;
        $nombreEmpresa = $empresa ? $empresa->razonsocial : $rfc;

        return view('analisis-retenciones.dashboard', compact(
            'rfc', 'fi', 'ff', 'nombreEmpresa',
            'resumen', 'proveedores', 'alertas', 'declaracion', 'diot', 'conRetencion'
        ));
    }

    public function exportarExcel(Request $request)
    {
        $request->validate([
            'rfc'           => 'required|string',
            'fecha_inicial' => 'required|date',
            'fecha_final'   => 'required|date|after_or_equal:fecha_inicial',
        ]);

        $rfc = strtoupper(trim($request->rfc));
        $fi  = Carbon::parse($request->fecha_inicial)->toDateString();
        $ff  = Carbon::parse($request->fecha_final)->toDateString();

        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        $raw = Recibida::where([
            'comprobante.cfdi:receptor.@rfc' => $rfc,
            'comprobante.@tipodecomprobante'  => 'I',
            'comprobante.@fecha'              => [
                '$gte' => $fi . 'T00:00:00',
                '$lte' => $ff . 'T23:59:59',
            ],
        ])->get();

        $docs = $raw->map(fn($d) => $this->normalizar($d))->values();

        $vigentes   = $docs->filter(fn($d) => strtolower($d['status']) !== 'cancelado')->values()->all();
        $cancelados = $docs->filter(fn($d) => strtolower($d['status']) === 'cancelado')->values()->all();

        $proveedores  = $this->computarProveedores($vigentes);
        $alertas      = $this->detectarAlertas($vigentes, $proveedores);
        $resumen      = $this->computarResumen($vigentes, $cancelados);
        $diot         = $this->computarDiot($proveedores);
        $conRetencion = $this->construirConRetencion($vigentes, $rfc, $fi, $ff);

        $sucursales = auth()->user()->sucursales()->with('empresa')->get();
        $empresa = $sucursales
            ->filter(fn($s) => $s->empresa !== null && strtoupper($s->empresa->rfc) === $rfc)
            ->first()?->empresa;
        $nombreEmpresa = $empresa ? $empresa->razonsocial : $rfc;

        $filename = 'Análisis Retenciones - ' . $rfc . ' (' . $fi . ' al ' . $ff . ').xlsx';

        return Excel::download(
            new AnalisisRetencionesExport($vigentes, $proveedores, $alertas, $diot, $resumen, $rfc, $fi, $ff, $nombreEmpresa, $conRetencion),
            $filename
        );
    }

    // -----------------------------------------------------------------------
    // NORMALIZACIÓN
    // -----------------------------------------------------------------------

    private function normalizar($doc): array
    {
        $comp       = (array)($doc->comprobante ?? []);
        $emisor     = (array)($comp['cfdi:emisor']   ?? []);
        $receptor   = (array)($comp['cfdi:receptor'] ?? []);
        $tfd        = (array)($comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? []);
        $impuestos  = (array)($comp['cfdi:impuestos'] ?? []);

        [$iva16, $iva0] = $this->extraerIVA($impuestos);
        [$isrRet, $ivaRet] = $this->extraerRetenciones($impuestos);

        $uuid      = strtolower($tfd['@uuid'] ?? (string)($doc->_id ?? ''));
        $fecha     = substr(str_replace('T', ' ', $comp['@fecha'] ?? ''), 0, 10);
        $rfcEmisor = strtoupper($emisor['@rfc'] ?? '');

        $subtotal  = (float)($comp['@subtotal']  ?? 0);
        $descuento = (float)($comp['@descuento'] ?? 0);
        $total     = (float)($comp['@total']     ?? 0);
        $base      = round($subtotal - $descuento, 2);

        // Comprobación de cuadre: base + IVA - retenciones = total
        $totalCalc  = round($base + $iva16 + $iva0 - $isrRet - $ivaRet, 2);
        $diferencia = abs($totalCalc - round($total, 2));

        return [
            'uuid'           => $uuid,
            'fecha'          => $fecha,
            'serie'          => $comp['@serie']  ?? '',
            'folio'          => $comp['@folio']  ?? '',
            'rfcEmisor'      => $rfcEmisor,
            'nombreEmisor'   => $emisor['@nombre']        ?? '',
            'regimenEmisor'  => $emisor['@regimenfiscal'] ?? '',
            'rfcReceptor'    => strtoupper($receptor['@rfc'] ?? ''),
            'nombreReceptor' => $receptor['@nombre'] ?? '',
            'usoCFDI'        => strtoupper($receptor['@usocfdi'] ?? ''),
            'metodoPago'     => strtoupper($comp['@metodopago'] ?? ''),
            'formaPago'      => $comp['@formapago'] ?? '',
            'descripcion'    => $this->primeraDescripcion($comp),
            'subtotal'       => $subtotal,
            'descuento'      => $descuento,
            'base'           => $base,
            'total'          => $total,
            'totalCalc'      => $totalCalc,
            'diferencia'     => $diferencia,
            'iva16'          => $iva16,
            'iva0'           => $iva0,
            'isrRet'         => $isrRet,
            'ivaRet'         => $ivaRet,
            'status'         => $doc->{'@estadosat'} ?? 'Vigente',
            // PF: RFC de 13 caracteres; PM: 12 caracteres
            'esPF'           => strlen($rfcEmisor) === 13,
            // PPD: el ISR retenido se declara al momento del pago, no de la emisión.
            'esPPD'          => strtoupper($comp['@metodopago'] ?? '') === 'PPD',
            // Pagos (complemento) cuya @fechapago cae en el periodo consultado.
            // Se llenan en construirConRetencion(); [] para PUE o PPD sin pago en el periodo.
            'pagosPPD'            => [],
            'montoPagadoPeriodo'  => 0.0,
            // true cuando la factura se emitió antes del periodo pero se pagó dentro de él.
            'pagoPeriodoAnterior' => false,
        ];
    }

    // -----------------------------------------------------------------------
    // COMPLEMENTOS DE PAGO (PPD)
    // -----------------------------------------------------------------------

    /**
     * Construye la tabla "CFDIs con retención" contemplando la lógica PPD:
     * el ISR/IVA retenido de una factura PPD se declara cuando se paga, y el
     * pago puede caer en un mes distinto al de emisión.
     *
     * Devuelve la unión de:
     *   (A) Facturas emitidas en el periodo con retención (comportamiento previo),
     *       enriquecidas con los pagos cuya @fechapago cae en el periodo.
     *   (B) Facturas PPD con retención emitidas ANTES del periodo pero pagadas
     *       dentro de él (se detectan por el complemento de pago del periodo).
     */
    private function construirConRetencion(array $vigentes, string $rfc, string $fi, string $ff): array
    {
        // Pagos (por factura) cuya fecha de transferencia cae en el periodo.
        $pagosPorFactura = $this->resolverPagosPeriodo($rfc, $fi, $ff);

        // (A) Facturas del periodo con retención.
        $conRetencion = [];
        $uuidsEnPeriodo = [];
        foreach ($vigentes as $d) {
            $uuidsEnPeriodo[strtoupper($d['uuid'])] = true;
            if (($d['isrRet'] ?? 0) <= 0 && ($d['ivaRet'] ?? 0) <= 0) {
                continue;
            }
            $pagos = $pagosPorFactura[strtoupper($d['uuid'])] ?? [];
            $d['pagosPPD']           = $pagos;
            $d['montoPagadoPeriodo'] = round(array_sum(array_column($pagos, 'importe')), 2);
            $conRetencion[] = $d;
        }

        // (B) Facturas pagadas en el periodo pero no incluidas arriba (emitidas
        // en un periodo anterior). Se resuelven trayendo el CFDI referenciado.
        $uuidsPagadasFuera = array_values(array_filter(
            array_keys($pagosPorFactura),
            fn($uuid) => !isset($uuidsEnPeriodo[$uuid])
        ));

        if (!empty($uuidsPagadasFuera)) {
            // El _id en Mongo puede venir en mayúsculas o minúsculas: buscamos ambos.
            $buscar = array_values(array_unique(array_merge(
                $uuidsPagadasFuera,
                array_map('strtolower', $uuidsPagadasFuera)
            )));
            $facturas = Recibida::whereIn('_id', $buscar)
                ->where('comprobante.@tipodecomprobante', 'I')
                ->get();

            foreach ($facturas as $factura) {
                $d = $this->normalizar($factura);
                // Solo interesan las que efectivamente generan retención.
                if (($d['isrRet'] ?? 0) <= 0 && ($d['ivaRet'] ?? 0) <= 0) {
                    continue;
                }
                if (strtolower($d['status']) === 'cancelado') {
                    continue;
                }
                $pagos = $pagosPorFactura[strtoupper($d['uuid'])] ?? [];
                $d['pagosPPD']            = $pagos;
                $d['montoPagadoPeriodo']  = round(array_sum(array_column($pagos, 'importe')), 2);
                $d['pagoPeriodoAnterior'] = true;
                $conRetencion[] = $d;
            }
        }

        return $conRetencion;
    }

    /**
     * Complementos de pago (tipo P) recibidos por el titular cuya fecha de pago
     * (@fechapago del nodo <pago>) cae dentro de [fi, ff]. Se ignora la fecha de
     * emisión del complemento: lo relevante es la fecha de la transferencia que
     * capturó el proveedor, pues ahí se causa la retención de la factura PPD.
     *
     * Devuelve mapa [UUID_factura_UPPER => [ ['uuidComplemento','fechaPago',
     * 'importe','formaPago','estado'], ... ]] con SOLO los pagos del periodo.
     */
    private function resolverPagosPeriodo(string $rfc, string $fi, string $ff): array
    {
        $rutas = [
            'comprobante.cfdi:complemento.pago20:pagos.pago20:pago.@fechapago',
            'comprobante.cfdi:complemento.pago10:pagos.pago10:pago.@fechapago',
        ];

        $pagos = Recibida::where('comprobante.cfdi:receptor.@rfc', $rfc)
            ->where('comprobante.@tipodecomprobante', 'P')
            ->where(function ($q) use ($rutas, $fi, $ff) {
                foreach ($rutas as $i => $ruta) {
                    $metodo = $i === 0 ? 'where' : 'orWhere';
                    $q->{$metodo}(function ($sub) use ($ruta, $fi, $ff) {
                        $sub->where($ruta, '>=', $fi . 'T00:00:00')
                            ->where($ruta, '<=', $ff . 'T23:59:59');
                    });
                }
            })
            ->get();

        $map = [];
        foreach ($pagos as $pago) {
            if (strtolower($pago->{'@estadosat'} ?? '') === 'cancelado') continue;

            $comp  = (array)($pago->comprobante ?? []);
            $compl = (array)($comp['cfdi:complemento'] ?? []);
            $ver   = isset($compl['pago20:pagos']) ? '20' : '10';
            $pagoRaw = ($compl["pago{$ver}:pagos"] ?? [])["pago{$ver}:pago"] ?? [];
            if (empty($pagoRaw)) continue;

            // Un complemento puede traer varios nodos <pago>, cada uno con su fecha.
            $pagoNodes = (isset($pagoRaw['@fechapago']) || isset($pagoRaw["pago{$ver}:doctorelacionado"]))
                ? [$pagoRaw]
                : array_values((array)$pagoRaw);

            $uuidComp = strtolower((string)($pago->_id ?? ''));

            foreach ($pagoNodes as $nodo) {
                $nodo      = (array)$nodo;
                $fechaPago = $nodo['@fechapago'] ?? '';
                $dia       = substr($fechaPago, 0, 10);
                // Solo los nodos <pago> cuya fecha de pago cae en el periodo.
                if ($dia === '' || $dia < $fi || $dia > $ff) continue;

                $formaPago = $nodo['@formadepagop'] ?? '';
                $doctoRel  = $nodo["pago{$ver}:doctorelacionado"] ?? [];
                if (empty($doctoRel)) continue;
                $docs = isset($doctoRel['@iddocumento']) ? [$doctoRel] : array_values((array)$doctoRel);

                foreach ($docs as $dr) {
                    $dr   = (array)$dr;
                    $uuid = strtoupper($dr['@iddocumento'] ?? '');
                    if ($uuid === '') continue;

                    $map[$uuid][] = [
                        'uuidComplemento' => $uuidComp,
                        'fechaPago'       => $dia,
                        'importe'         => (float)($dr['@imppagado'] ?? 0),
                        'formaPago'       => $formaPago,
                        'estado'          => $pago->{'@estadosat'} ?? 'Vigente',
                    ];
                }
            }
        }

        return $map;
    }

    private function extraerIVA(array $impuestos): array
    {
        $traslados = $impuestos['cfdi:traslados']['cfdi:traslado'] ?? [];
        $iva16 = 0.0;
        $iva0  = 0.0;
        if (empty($traslados)) return [$iva16, $iva0];

        $list = isset($traslados['@impuesto']) ? [$traslados] : array_values((array)$traslados);
        foreach ($list as $t) {
            if (($t['@impuesto'] ?? '') !== '002') continue;
            $tasa = (float)($t['@tasaocuota'] ?? 0);
            $imp  = (float)($t['@importe']    ?? 0);
            if ($tasa >= 0.15) $iva16 += $imp;
            else               $iva0  += $imp;
        }
        return [$iva16, $iva0];
    }

    /** Descripción del primer concepto del comprobante. */
    private function primeraDescripcion(array $comp): string
    {
        $raw = $comp['cfdi:conceptos']['cfdi:concepto'] ?? [];
        if (empty($raw)) {
            return '';
        }
        // Un solo concepto viene como assoc con @descripcion; varios como lista.
        $primero = isset($raw['@descripcion']) ? $raw : (array_values((array) $raw)[0] ?? []);
        return (string) ($primero['@descripcion'] ?? '');
    }

    private function extraerRetenciones(array $impuestos): array
    {
        $retData = $impuestos['cfdi:retenciones']['cfdi:retencion'] ?? [];
        $isrRet  = 0.0;
        $ivaRet  = 0.0;
        if (empty($retData)) return [$isrRet, $ivaRet];

        if (isset($retData['@impuesto'])) $retData = [$retData];
        foreach ((array)$retData as $r) {
            if (($r['@impuesto'] ?? '') === '001') $isrRet += (float)($r['@importe'] ?? 0);
            if (($r['@impuesto'] ?? '') === '002') $ivaRet += (float)($r['@importe'] ?? 0);
        }
        return [$isrRet, $ivaRet];
    }

    // -----------------------------------------------------------------------
    // CÓMPUTOS
    // -----------------------------------------------------------------------

    private function computarResumen(array $vigentes, array $cancelados): array
    {
        $totalCFDI       = count($vigentes);
        $totalCancelados = count($cancelados);
        $totalOps        = array_sum(array_column($vigentes, 'subtotal'));
        $totalIsrRet     = array_sum(array_column($vigentes, 'isrRet'));
        $totalIvaRet     = array_sum(array_column($vigentes, 'ivaRet'));
        $totalIva16      = array_sum(array_column($vigentes, 'iva16'));
        $totalIva0       = array_sum(array_column($vigentes, 'iva0'));
        $totalRet        = $totalIsrRet + $totalIvaRet;

        $proveedoresUnicos = count(array_unique(array_column($vigentes, 'rfcEmisor')));
        $cfdiConRet  = count(array_filter($vigentes, fn($d) => $d['isrRet'] > 0 || $d['ivaRet'] > 0));
        $cfdiSinRet  = $totalCFDI - $cfdiConRet;

        return compact(
            'totalCFDI', 'totalCancelados', 'totalOps',
            'totalIsrRet', 'totalIvaRet', 'totalRet',
            'totalIva16', 'totalIva0',
            'proveedoresUnicos', 'cfdiConRet', 'cfdiSinRet'
        );
    }

    private function computarProveedores(array $docs): array
    {
        $grupos = [];
        foreach ($docs as $d) {
            $rfc = $d['rfcEmisor'];
            if (!isset($grupos[$rfc])) {
                $grupos[$rfc] = [
                    'rfc'         => $rfc,
                    'nombre'      => $d['nombreEmisor'],
                    'regimen'     => $d['regimenEmisor'],
                    'esPF'        => $d['esPF'],
                    'cfdiCount'   => 0,
                    'cfdiConRet'  => 0,
                    'cfdiSinRet'  => 0,
                    'subtotal'    => 0.0,
                    'iva16'       => 0.0,
                    'iva0'        => 0.0,
                    'isrRet'      => 0.0,
                    'ivaRet'      => 0.0,
                    'total'       => 0.0,
                    'docs'        => [],
                ];
            }
            $g = &$grupos[$rfc];
            $g['cfdiCount']++;
            $g['subtotal'] += $d['subtotal'];
            $g['iva16']    += $d['iva16'];
            $g['iva0']     += $d['iva0'];
            $g['isrRet']   += $d['isrRet'];
            $g['ivaRet']   += $d['ivaRet'];
            $g['total']    += $d['total'];
            if ($d['isrRet'] > 0 || $d['ivaRet'] > 0) $g['cfdiConRet']++;
            else $g['cfdiSinRet']++;
            $g['docs'][] = $d;
        }
        // Ordenar por subtotal descendente
        uasort($grupos, fn($a, $b) => $b['subtotal'] <=> $a['subtotal']);
        return $grupos;
    }

    private function detectarAlertas(array $docs, array $proveedores): array
    {
        $alertas = [];

        // ── 1. Inconsistencia en totales ──────────────────────────────────
        foreach ($docs as $d) {
            if ($d['diferencia'] > 1.00) {
                $alertas[] = [
                    'nivel'     => 'alto',
                    'tipo'      => 'Inconsistencia en totales',
                    'uuid'      => $d['uuid'],
                    'rfc'       => $d['rfcEmisor'],
                    'proveedor' => $d['nombreEmisor'],
                    'fecha'     => $d['fecha'],
                    'detalle'   => 'Total en CFDI: $' . number_format($d['total'], 2) .
                                   ' | Total calculado: $' . number_format($d['totalCalc'], 2) .
                                   ' | Diferencia: $' . number_format($d['diferencia'], 2),
                    'accion'    => 'Solicitar corrección al proveedor. Verificar si existen descuentos o retenciones adicionales no reflejadas.',
                ];
            }
        }

        // ── 2. Persona Física con IVA trasladado pero sin retenciones ────
        foreach ($docs as $d) {
            if ($d['esPF'] && ($d['iva16'] + $d['iva0']) > 0 && $d['isrRet'] == 0 && $d['ivaRet'] == 0) {
                $alertas[] = [
                    'nivel'     => 'alto',
                    'tipo'      => 'PF sin retenciones',
                    'uuid'      => $d['uuid'],
                    'rfc'       => $d['rfcEmisor'],
                    'proveedor' => $d['nombreEmisor'],
                    'fecha'     => $d['fecha'],
                    'detalle'   => 'Persona Física con IVA trasladado $' . number_format($d['iva16'] + $d['iva0'], 2) .
                                   ' y sin ISR ni IVA retenido.',
                    'accion'    => 'Verificar si el proveedor está exento (RESICO, RIF) o si se omitió la retención al pagar. Si se omitió, retener y enterar en la próxima declaración.',
                ];
            }
        }

        // ── 3. PF solo con ISR retenido pero sin IVA retenido (cuando hay IVA) ─
        foreach ($docs as $d) {
            if ($d['esPF'] && $d['iva16'] > 0 && $d['isrRet'] > 0 && $d['ivaRet'] == 0) {
                $alertas[] = [
                    'nivel'     => 'medio',
                    'tipo'      => 'IVA retenido faltante (PF)',
                    'uuid'      => $d['uuid'],
                    'rfc'       => $d['rfcEmisor'],
                    'proveedor' => $d['nombreEmisor'],
                    'fecha'     => $d['fecha'],
                    'detalle'   => 'Se retuvo ISR ($' . number_format($d['isrRet'], 2) .
                                   ') pero no se retuvo IVA sobre $' . number_format($d['iva16'], 2) . ' de IVA al 16%.',
                    'accion'    => 'Confirmar si el tipo de operación exime la retención de IVA (ej. enajenación de bienes). De no ser así, aplicar retención faltante.',
                ];
            }
        }

        // ── 4. IVA retenido fuera de proporción ───────────────────────────
        // Proporciones válidas: ~66.7% (10.666.../16% para PF servicios)
        //                        ~37.5% (6%/16% para PM arrendamiento o fletes)
        foreach ($docs as $d) {
            if ($d['ivaRet'] > 0 && $d['iva16'] > 0) {
                $proporcion = $d['ivaRet'] / $d['iva16'];
                $fuera = $proporcion < 0.30 || ($proporcion > 0.70 && $proporcion < 0.90) || $proporcion > 1.10;
                if ($fuera) {
                    $alertas[] = [
                        'nivel'     => 'medio',
                        'tipo'      => 'IVA retenido fuera de proporción',
                        'uuid'      => $d['uuid'],
                        'rfc'       => $d['rfcEmisor'],
                        'proveedor' => $d['nombreEmisor'],
                        'fecha'     => $d['fecha'],
                        'detalle'   => 'IVA traslado: $' . number_format($d['iva16'], 2) .
                                       ' | IVA retenido: $' . number_format($d['ivaRet'], 2) .
                                       ' | Proporción: ' . number_format($proporcion * 100, 1) . '% (esperado ~66.7% PF / ~37.5% PM fletes o arrendamiento)',
                        'accion'    => 'Revisar tipo de operación y régimen del proveedor para confirmar tasa correcta de retención de IVA.',
                    ];
                }
            }
        }

        // ── 5. ISR retenido fuera de proporción para PF ──────────────────
        // Esperado ~10% del subtotal (honorarios, arrendamiento PF)
        foreach ($docs as $d) {
            if ($d['isrRet'] > 0 && $d['esPF'] && $d['subtotal'] > 0) {
                $proporcion = $d['isrRet'] / $d['subtotal'];
                if ($proporcion < 0.07 || $proporcion > 0.13) {
                    $alertas[] = [
                        'nivel'     => 'medio',
                        'tipo'      => 'ISR retenido fuera de proporción',
                        'uuid'      => $d['uuid'],
                        'rfc'       => $d['rfcEmisor'],
                        'proveedor' => $d['nombreEmisor'],
                        'fecha'     => $d['fecha'],
                        'detalle'   => 'Subtotal: $' . number_format($d['subtotal'], 2) .
                                       ' | ISR retenido: $' . number_format($d['isrRet'], 2) .
                                       ' | Proporción: ' . number_format($proporcion * 100, 1) . '% (esperado ~10% para honorarios/arrendamiento PF)',
                        'accion'    => 'Confirmar tipo de ingreso del proveedor y tasa aplicable. Puede ser 1% RESICO o diferente según régimen.',
                    ];
                }
            }
        }

        // ── 6. Proveedor con comportamiento mixto de retenciones ─────────
        foreach ($proveedores as $prov) {
            if ($prov['cfdiConRet'] > 0 && $prov['cfdiSinRet'] > 0) {
                $alertas[] = [
                    'nivel'     => 'medio',
                    'tipo'      => 'Comportamiento mixto de retenciones',
                    'uuid'      => '—',
                    'rfc'       => $prov['rfc'],
                    'proveedor' => $prov['nombre'],
                    'fecha'     => '—',
                    'detalle'   => 'El proveedor tiene ' . $prov['cfdiConRet'] . ' CFDI(s) con retenciones y ' .
                                   $prov['cfdiSinRet'] . ' CFDI(s) sin retenciones en el mismo periodo.',
                    'accion'    => 'Revisar si los CFDIs sin retención corresponden a operaciones exentas, o si existe omisión. Puede implicar diferencias al presentar declaraciones.',
                ];
            }
        }

        // ── 7. Persona Moral con ISR retenido (inusual) ──────────────────
        foreach ($docs as $d) {
            if (!$d['esPF'] && $d['isrRet'] > 0) {
                $alertas[] = [
                    'nivel'     => 'bajo',
                    'tipo'      => 'ISR retenido a Persona Moral',
                    'uuid'      => $d['uuid'],
                    'rfc'       => $d['rfcEmisor'],
                    'proveedor' => $d['nombreEmisor'],
                    'fecha'     => $d['fecha'],
                    'detalle'   => 'ISR retenido: $' . number_format($d['isrRet'], 2) . '. Las PM generalmente no son sujetas de retención de ISR salvo en casos específicos (fletes, arrendamiento).',
                    'accion'    => 'Verificar si la retención de ISR a esta PM es procedente según el tipo de servicio o si se trata de un error en el CFDI.',
                ];
            }
        }

        usort($alertas, function ($a, $b) {
            $ord = ['alto' => 0, 'medio' => 1, 'bajo' => 2];
            return ($ord[$a['nivel']] ?? 9) <=> ($ord[$b['nivel']] ?? 9);
        });

        return $alertas;
    }

    private function computarDeclaracion(array $docs): array
    {
        $isrTotal       = 0.0;
        $ivaRetTotal    = 0.0;
        $ivaAcreditable = 0.0;
        $ivaAcred0      = 0.0;
        $baseGrav16     = 0.0;
        $baseGrav0      = 0.0;

        foreach ($docs as $d) {
            $isrTotal       += $d['isrRet'];
            $ivaRetTotal    += $d['ivaRet'];
            $ivaAcreditable += $d['iva16'];
            $ivaAcred0      += $d['iva0'];
            if ($d['iva16'] > 0) $baseGrav16 += $d['base'];
            if ($d['iva0']  > 0) $baseGrav0  += $d['base'];
        }

        return [
            'isrRetenidoTotal'   => $isrTotal,
            'ivaRetenidoTotal'   => $ivaRetTotal,
            'ivaAcreditable16'   => $ivaAcreditable,
            'ivaAcreditable0'    => $ivaAcred0,
            'baseGravada16'      => $baseGrav16,
            'baseGravada0'       => $baseGrav0,
            'totalOperaciones'   => array_sum(array_column($docs, 'subtotal')),
        ];
    }

    private function computarDiot(array $proveedores): array
    {
        $diot = [];
        foreach ($proveedores as $prov) {
            $diot[] = [
                'rfc'         => $prov['rfc'],
                'nombre'      => $prov['nombre'],
                'tipo'        => $prov['esPF'] ? 'Proveedor Nacional PF' : 'Proveedor Nacional PM',
                'baseGrav16'  => $prov['iva16'] > 0
                                  ? round(array_sum(array_map(fn($d) => $d['iva16'] > 0 ? $d['base'] : 0, $prov['docs'])), 2)
                                  : 0.0,
                'baseGrav0'   => $prov['iva0'] > 0
                                  ? round(array_sum(array_map(fn($d) => $d['iva0'] > 0 ? $d['base'] : 0, $prov['docs'])), 2)
                                  : 0.0,
                'iva16'       => $prov['iva16'],
                'iva0'        => $prov['iva0'],
                'ivaRet'      => $prov['ivaRet'],
                'isrRet'      => $prov['isrRet'],
                'totalPagado' => $prov['total'],
            ];
        }
        return $diot;
    }
}

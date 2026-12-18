<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Carbon\Carbon;
use App\Models\Emitida;
use App\Models\Recibida;
use App\Exports\AnalisisPueExport;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Análisis de CFDI con método de pago PUE (Pago en Una sola Exhibición) emitidos.
 *
 * Premisa fiscal: un PUE declara que el ingreso ya se percibió al timbrar, por lo
 * que suma a la base de ISR provisional e IVA causado del periodo se haya cobrado o
 * no. Este análisis vigila la CALIDAD y CONSISTENCIA del ingreso ya reconocido:
 * consistencia método/forma de pago, retenciones de honorarios y RESICO, y el ciclo
 * de los anticipos (que por definición son PUE).
 */
class AnalisisPUEController extends Controller
{
    // -----------------------------------------------------------------------
    // Estatus de consistencia fiscal por CFDI
    // -----------------------------------------------------------------------
    const CORRECTO  = 'Correcto';
    const OBSERVADO = 'Observado';
    const RIESGO    = 'Riesgo';
    const CANCELADO = 'Cancelado';

    // -----------------------------------------------------------------------
    // Catálogos SAT
    // -----------------------------------------------------------------------
    const RFC_GLOBAL            = 'XAXX010101000'; // Público en general
    const CLAVE_ANTICIPO        = '84111506';      // ClaveProdServ de anticipo
    const FORMA_POR_DEFINIR     = '99';            // Forma de pago "Por definir"
    const FORMA_EFECTIVO        = '01';            // Efectivo

    const REGIMEN_RESICO_PF     = '626'; // Régimen Simplificado de Confianza (PF)
    const REGIMEN_ACT_EMP_PROF  = '612'; // PF con Actividades Empresariales y Profesionales
    const REGIMEN_ARRENDAMIENTO = '606'; // Arrendamiento (PF)

    const TR_APLICA_ANTICIPO    = '07';  // TipoRelacion: CFDI que aplica anticipo

    // -----------------------------------------------------------------------
    // Umbrales (parametrizables)
    // -----------------------------------------------------------------------
    const LIMITE_EFECTIVO      = 2000.0;  // Tope práctico de PUE en efectivo a vigilar
    const DIAS_ANTICIPO_ABIERTO = 30;     // Días para considerar un anticipo "abierto"
    const TASA_ISR_RESICO_PF   = 0.0125;  // 1.25% ISR retenido a RESICO PF que vende a PM
    const TASA_ISR_HONORARIOS  = 0.10;    // 10% ISR retenido a honorarios PF
    const TOLERANCIA_RET       = 0.20;    // ±20% de desviación tolerada en la retención

    public function __construct()
    {
        $this->middleware(['auth', 'active']);
        $this->middleware('permission:analisis-pue');
    }

    // -----------------------------------------------------------------------
    // Formulario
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

        return view('analisis-pue.report', compact('empresasDisponibles'));
    }

    // -----------------------------------------------------------------------
    // Dashboard
    // -----------------------------------------------------------------------

    public function viewDashboard(Request $request)
    {
        $request->validate([
            'rfc'           => 'required|string',
            'fecha_inicial' => 'required|date',
            'fecha_final'   => 'required|date|after_or_equal:fecha_inicial',
            'tipo_analisis' => 'required|in:emitidas,recibidas',
        ]);

        $rfc          = strtoupper(trim($request->rfc));
        $fi           = Carbon::parse($request->fecha_inicial)->toDateString();
        $ff           = Carbon::parse($request->fecha_final)->toDateString();
        $tipoAnalisis = $request->tipo_analisis;

        ini_set('memory_limit', '1G');
        set_time_limit(300);

        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        $facturasPUE = $this->obtenerFacturasPUE($rfc, $fi, $ff, $tipoAnalisis);

        if ($facturasPUE->isEmpty()) {
            return view('analisis-pue.dashboard', [
                'rfc'          => $rfc,
                'fi'           => $fi,
                'ff'           => $ff,
                'tipoAnalisis' => $tipoAnalisis,
                'facturas'     => [],
                'resumen'      => $this->resumenVacio(),
                'alertas'      => [],
                'nombreEmpresa' => $rfc,
            ]);
        }

        $uuidsPUE     = $facturasPUE->pluck('_id')->map(fn($id) => strtolower((string)$id))->toArray();
        $aplicaciones = $this->obtenerAplicacionesAnticipo($rfc, $uuidsPUE, $tipoAnalisis);

        $facturas = $this->analizarFacturas($facturasPUE, $aplicaciones, $tipoAnalisis);
        $resumen  = $this->computarResumen($facturas);
        $alertas  = $this->aplanarAlertas($facturas);

        $sucursales = auth()->user()->sucursales()->with('empresa')->get();
        $empresa = $sucursales
            ->filter(fn($s) => $s->empresa !== null && strtoupper($s->empresa->rfc) === $rfc)
            ->first()?->empresa;
        $nombreEmpresa = $empresa ? $empresa->razonsocial : $rfc;

        return view('analisis-pue.dashboard', compact(
            'rfc', 'fi', 'ff', 'tipoAnalisis', 'nombreEmpresa', 'facturas', 'resumen', 'alertas'
        ));
    }

    // -----------------------------------------------------------------------
    // Exportar Excel
    // -----------------------------------------------------------------------

    public function exportarExcel(Request $request)
    {
        $request->validate([
            'rfc'           => 'required|string',
            'fecha_inicial' => 'required|date',
            'fecha_final'   => 'required|date|after_or_equal:fecha_inicial',
            'tipo_analisis' => 'required|in:emitidas,recibidas',
        ]);

        $rfc          = strtoupper(trim($request->rfc));
        $fi           = Carbon::parse($request->fecha_inicial)->toDateString();
        $ff           = Carbon::parse($request->fecha_final)->toDateString();
        $tipoAnalisis = $request->tipo_analisis;

        ini_set('memory_limit', '1G');
        set_time_limit(300);

        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        $facturasPUE  = $this->obtenerFacturasPUE($rfc, $fi, $ff, $tipoAnalisis);
        $uuidsPUE     = $facturasPUE->pluck('_id')->map(fn($id) => strtolower((string)$id))->toArray();
        $aplicaciones = $facturasPUE->isEmpty() ? collect() : $this->obtenerAplicacionesAnticipo($rfc, $uuidsPUE, $tipoAnalisis);

        $facturas = $this->analizarFacturas($facturasPUE, $aplicaciones, $tipoAnalisis);
        $resumen  = $this->computarResumen($facturas);
        $alertas  = $this->aplanarAlertas($facturas);

        $sucursales = auth()->user()->sucursales()->with('empresa')->get();
        $empresa = $sucursales
            ->filter(fn($s) => $s->empresa !== null && strtoupper($s->empresa->rfc) === $rfc)
            ->first()?->empresa;
        $nombreEmpresa = $empresa ? $empresa->razonsocial : $rfc;

        $tipoLabel = $tipoAnalisis === 'emitidas' ? 'Emitidas' : 'Recibidas';
        $filename  = "Analisis PUE {$tipoLabel} - {$rfc} - {$fi} al {$ff}.xlsx";

        return Excel::download(
            new AnalisisPueExport($facturas, $resumen, $alertas, $rfc, $fi, $ff, $tipoAnalisis, $nombreEmpresa),
            $filename
        );
    }

    // -----------------------------------------------------------------------
    // Consultas MongoDB
    // -----------------------------------------------------------------------

    private function obtenerFacturasPUE(string $rfc, string $fi, string $ff, string $tipo)
    {
        $model = $tipo === 'emitidas' ? Emitida::class : Recibida::class;
        $campo = $tipo === 'emitidas'
            ? 'comprobante.cfdi:emisor.@rfc'
            : 'comprobante.cfdi:receptor.@rfc';

        return $model::where([
            $campo                           => $rfc,
            'comprobante.@tipodecomprobante' => 'I',
            'comprobante.@metodopago'        => 'PUE',
            'comprobante.@fecha'             => [
                '$gte' => $fi . 'T00:00:00',
                '$lte' => $ff . 'T23:59:59',
            ],
        ])->orderBy('comprobante.@fecha', 'asc')->get();
    }

    /**
     * Obtiene los CFDI de egreso (tipo E) que aplican alguno de los anticipos PUE
     * mediante cfdirelacionados. Se amplía la búsqueda ±12 meses para capturar
     * aplicaciones en periodos distintos al de emisión del anticipo.
     */
    private function obtenerAplicacionesAnticipo(string $rfc, array $uuidsPUE, string $tipo)
    {
        if (empty($uuidsPUE)) return collect();

        $model = $tipo === 'emitidas' ? Emitida::class : Recibida::class;
        $campo = $tipo === 'emitidas'
            ? 'comprobante.cfdi:emisor.@rfc'
            : 'comprobante.cfdi:receptor.@rfc';

        $resultado = collect();
        foreach (array_chunk($uuidsPUE, 500) as $chunk) {
            $docs = $model::where([
                $campo                           => $rfc,
                'comprobante.@tipodecomprobante' => 'E',
            ])->whereIn(
                'comprobante.cfdi:cfdirelacionados.cfdi:cfdirelacionado.@uuid',
                $chunk
            )->get();
            $resultado = $resultado->merge($docs);
        }

        return $resultado->unique(fn($c) => (string)$c->_id);
    }

    // -----------------------------------------------------------------------
    // Análisis principal por CFDI
    // -----------------------------------------------------------------------

    private function analizarFacturas($facturasPUE, $aplicaciones, string $tipo = 'emitidas'): array
    {
        // Quién tiene la obligación de retener honorarios/RESICO de PF a PM:
        // en emitidas mi empresa es el emisor (lo retiene el cliente);
        // en recibidas mi empresa es el receptor (la retención me corresponde a mí).
        $quienRetiene = $tipo === 'emitidas' ? 'El receptor (tu cliente)' : 'Tu empresa (receptor)';

        // Índice: uuid del anticipo → [aplicaciones]
        $aplicacionesPorAnticipo = [];
        foreach ($aplicaciones as $ap) {
            $apComp  = (array)($ap->comprobante ?? []);
            $rel     = $apComp['cfdi:cfdirelacionados'] ?? [];
            $tr      = $rel['@tiporelacion'] ?? '';
            $relNode = $rel['cfdi:cfdirelacionado'] ?? [];
            if (empty($relNode)) continue;
            $relList = isset($relNode['@uuid']) ? [$relNode] : array_values((array)$relNode);
            foreach ($relList as $r) {
                $uRef = strtolower(((array)$r)['@uuid'] ?? '');
                if (!$uRef) continue;
                $aplicacionesPorAnticipo[$uRef][] = [
                    'uuid'         => strtolower((string)($ap->_id ?? '')),
                    'fecha'        => substr($apComp['@fecha'] ?? '', 0, 10),
                    'tipoRelacion' => $tr,
                    'total'        => (float)($apComp['@total'] ?? 0),
                    'estadoSat'    => $ap->{'@estadosat'} ?? '',
                ];
            }
        }

        $resultado = [];

        foreach ($facturasPUE as $factura) {
            $comp      = (array)($factura->comprobante ?? []);
            $emisor    = (array)($comp['cfdi:emisor']   ?? []);
            $receptor  = (array)($comp['cfdi:receptor'] ?? []);
            $impuestos = (array)($comp['cfdi:impuestos'] ?? []);

            $uuid         = strtolower((string)($factura->_id ?? ''));
            $total        = (float)($comp['@total']  ?? 0);
            $subtotal     = (float)($comp['@subtotal'] ?? 0);
            $descuento    = (float)($comp['@descuento'] ?? 0);
            $base         = round($subtotal - $descuento, 2);
            $moneda       = $comp['@moneda'] ?? 'MXN';
            $tipoCambio   = (float)($comp['@tipocambio'] ?? 1.0);
            $fechaEmision = substr($comp['@fecha'] ?? '', 0, 10);
            $formaPago    = $comp['@formapago'] ?? '';
            $estadoSat    = $factura->{'@estadosat'} ?? 'Vigente';

            $rfcEmisor    = strtoupper($emisor['@rfc'] ?? '');
            $rfcReceptor  = strtoupper($receptor['@rfc'] ?? '');
            $regimenEmisor   = $emisor['@regimenfiscal']   ?? '';
            $regimenReceptor = $receptor['@regimenfiscal'] ?? '';

            [$iva16, $iva0]    = $this->extraerIVA($impuestos);
            [$isrRet, $ivaRet] = $this->extraerRetenciones($impuestos);

            $conceptos      = $this->extraerConceptos($comp);
            $primerConcepto = $conceptos[0]['descripcion'] ?? '';

            // ---- Banderas de clasificación ----
            $esPF        = strlen($rfcEmisor) === 13;
            $receptorPM  = strlen($rfcReceptor) === 12;
            $esResico    = $regimenEmisor === self::REGIMEN_RESICO_PF;
            $esGlobal    = $rfcReceptor === self::RFC_GLOBAL;
            $esAnticipo  = $this->esAnticipo($conceptos, $primerConcepto);
            $esHonorario = $this->esHonorario($conceptos, $primerConcepto, $regimenEmisor);
            $cancelado   = strtolower($estadoSat) === 'cancelado';

            $aplicacionesAnticipo = $aplicacionesPorAnticipo[$uuid] ?? [];

            // ---- Generación de alertas por CFDI ----
            $alertas = [];

            // PUE-001 / PUE-009 — Forma de pago "99 Por definir"
            if ($formaPago === self::FORMA_POR_DEFINIR && !$cancelado) {
                if ($esAnticipo) {
                    $alertas[] = $this->alerta('PUE-009', 'alto', $total,
                        'Anticipo con Forma de Pago "99 Por definir": un anticipo por definición ya se cobró; debe declarar una forma de pago real.');
                } else {
                    $alertas[] = $this->alerta('PUE-001', 'alto', $total,
                        'PUE con Forma de Pago "99 Por definir". El "99" está reservado para PPD; este CFDI probablemente debió emitirse como PPD.');
                }
            }

            // PUE-002 — Efectivo por importe alto
            if ($formaPago === self::FORMA_EFECTIVO && $total > self::LIMITE_EFECTIVO && !$cancelado) {
                $alertas[] = $this->alerta('PUE-002', 'medio', $total,
                    'PUE en efectivo por $' . number_format($total, 2) . ' (> $' . number_format(self::LIMITE_EFECTIVO, 2) . '). No es deducible para el cliente y es foco de revisión.');
            }

            // PUE-003 — Factura global / público en general
            if ($esGlobal && !$cancelado) {
                $alertas[] = $this->alerta('PUE-003', 'bajo', $total,
                    'CFDI al público en general (RFC ' . self::RFC_GLOBAL . '). Vigilar periodicidad de la factura global y que no encubra operaciones identificables.');
            }

            // PUE-004 / PUE-012 — Honorarios PF a PM sin retención de ISR
            if ($esHonorario && $esPF && $receptorPM && !$esResico && !$cancelado) {
                if ($isrRet <= 0.01 && $base > 0) {
                    $alertas[] = $this->alerta('PUE-004', 'alto', $total,
                        'Honorarios de PF a Persona Moral sin ISR retenido. ' . $quienRetiene . ' debió retener 10% de ISR y 2/3 de IVA. Retención omitida.');
                } elseif ($base > 0) {
                    $proporcion = $isrRet / $base;
                    if (abs($proporcion - self::TASA_ISR_HONORARIOS) > self::TASA_ISR_HONORARIOS * self::TOLERANCIA_RET) {
                        $alertas[] = $this->alerta('PUE-012', 'medio', $total,
                            'Honorarios PF a PM con ISR retenido en ' . number_format($proporcion * 100, 2) . '% (esperado ~10%). Revisar cálculo de retención.');
                    }
                }
            }

            // PUE-005 — Emisor RESICO PF a PM con retención fuera del 1.25%
            if ($esResico && $esPF && $receptorPM && !$cancelado && $base > 0) {
                $proporcion = $isrRet / $base;
                if (abs($proporcion - self::TASA_ISR_RESICO_PF) > self::TASA_ISR_RESICO_PF * self::TOLERANCIA_RET) {
                    $alertas[] = $this->alerta('PUE-005', 'alto', $total,
                        'Emisor RESICO (626) a Persona Moral con ISR retenido en ' . number_format($proporcion * 100, 3) . '% (esperado 1.25%). Retención incorrecta.');
                }
            }

            // PUE-006 — RESICO con CFDI cancelado (riesgo de pérdida de régimen)
            if ($esResico && $cancelado) {
                $alertas[] = $this->alerta('PUE-006', 'medio', $total,
                    'CFDI de emisor RESICO cancelado. Las cancelaciones e irregularidades recurrentes pueden derivar en la expulsión del régimen.');
            }

            // PUE-007 / PUE-008 — Ciclo del anticipo
            if ($esAnticipo && !$cancelado) {
                if (empty($aplicacionesAnticipo)) {
                    $dias = Carbon::parse($fechaEmision)->diffInDays(Carbon::now());
                    if ($dias > self::DIAS_ANTICIPO_ABIERTO) {
                        $alertas[] = $this->alerta('PUE-008', 'alto', $total,
                            'Anticipo PUE sin aplicar (' . $dias . ' días). Sin egreso (TipoRelacion 07) que lo descuente, infla el ingreso percibido y puede duplicar IVA al facturar el total.');
                    }
                } else {
                    foreach ($aplicacionesAnticipo as $ap) {
                        if ($ap['tipoRelacion'] === self::TR_APLICA_ANTICIPO
                            && $ap['fecha'] && $ap['fecha'] < $fechaEmision) {
                            $alertas[] = $this->alerta('PUE-007', 'alto', $total,
                                'Anticipo aplicado en fecha (' . $ap['fecha'] . ') anterior a su emisión (' . $fechaEmision . '). La fecha de cobro del anticipo no corresponde con la de su CFDI.');
                            break;
                        }
                    }
                }
            }

            // PUE-010 — PUE cancelado (ajuste de declaración si ya se declaró)
            if ($cancelado && !$esResico) {
                $alertas[] = $this->alerta('PUE-010', 'medio', $total,
                    'PUE cancelado. Si el ingreso ya se declaró en el periodo de emisión, verificar el ajuste en la declaración correspondiente.');
            }

            // PUE-011 — Moneda extranjera con tipo de cambio sospechoso
            if ($moneda !== 'MXN' && $moneda !== 'XXX' && $tipoCambio <= 1.0 && !$cancelado) {
                $alertas[] = $this->alerta('PUE-011', 'medio', $total,
                    'CFDI en ' . $moneda . ' con tipo de cambio ' . $tipoCambio . '. Debe corresponder al publicado en el DOF de la fecha de emisión.');
            }

            // ---- Estatus de consistencia ----
            $estatus = $this->determinarEstatus($cancelado, $alertas);

            $resultado[] = [
                'uuid'             => $uuid,
                'fecha'           => $fechaEmision,
                'serie'           => ($comp['@serie'] ?? '') . (($comp['@folio'] ?? '') !== '' ? '-' . $comp['@folio'] : ''),
                'concepto'        => mb_strimwidth($primerConcepto, 0, 100, '…'),
                'rfcEmisor'       => $rfcEmisor,
                'nombreEmisor'    => $emisor['@nombre']   ?? '',
                'regimenEmisor'   => $regimenEmisor,
                'rfcReceptor'     => $rfcReceptor,
                'nombreReceptor'  => $receptor['@nombre'] ?? '',
                'regimenReceptor' => $regimenReceptor,
                'usoCfdi'         => $receptor['@usocfdi'] ?? '',
                'moneda'          => $moneda,
                'tipoCambio'      => $tipoCambio,
                'subtotal'        => $subtotal,
                'descuento'       => $descuento,
                'base'            => $base,
                'total'           => $total,
                'iva16'           => $iva16,
                'iva0'            => $iva0,
                'isrRet'          => $isrRet,
                'ivaRet'          => $ivaRet,
                'formaPago'       => $formaPago,
                'metodoPago'      => 'PUE',
                'estadoSat'       => $estadoSat,
                'esPF'            => $esPF,
                'esResico'        => $esResico,
                'esAnticipo'      => $esAnticipo,
                'esHonorario'     => $esHonorario,
                'esGlobal'        => $esGlobal,
                'aplicaciones'    => $aplicacionesAnticipo,
                'alertas'         => $alertas,
                'estatus'         => $estatus,
            ];
        }

        return $resultado;
    }

    private function alerta(string $codigo, string $nivel, float $monto, string $mensaje): array
    {
        return ['codigo' => $codigo, 'nivel' => $nivel, 'monto' => $monto, 'mensaje' => $mensaje];
    }

    private function determinarEstatus(bool $cancelado, array $alertas): string
    {
        if ($cancelado) return self::CANCELADO;
        if (empty($alertas)) return self::CORRECTO;
        foreach ($alertas as $a) {
            if ($a['nivel'] === 'alto') return self::RIESGO;
        }
        return self::OBSERVADO;
    }

    // -----------------------------------------------------------------------
    // Extracción de nodos del CFDI
    // -----------------------------------------------------------------------

    private function extraerConceptos(array $comp): array
    {
        $node = $comp['cfdi:conceptos']['cfdi:concepto'] ?? [];
        if (empty($node)) return [];

        $list = isset($node['@descripcion']) ? [$node] : array_values((array)$node);
        $rows = [];
        foreach ($list as $c) {
            $c = (array)$c;
            $rows[] = [
                'descripcion'  => $c['@descripcion']  ?? '',
                'claveProdServ'=> $c['@claveprodserv'] ?? '',
                'claveUnidad'  => $c['@claveunidad']   ?? '',
                'importe'      => (float)($c['@importe'] ?? 0),
            ];
        }
        return $rows;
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

    private function esAnticipo(array $conceptos, string $primerConcepto): bool
    {
        foreach ($conceptos as $c) {
            if (($c['claveProdServ'] ?? '') === self::CLAVE_ANTICIPO) return true;
        }
        return mb_stripos($primerConcepto, 'anticipo') !== false;
    }

    private function esHonorario(array $conceptos, string $primerConcepto, string $regimenEmisor): bool
    {
        if (in_array($regimenEmisor, [self::REGIMEN_ACT_EMP_PROF, self::REGIMEN_ARRENDAMIENTO], true)) {
            return true;
        }
        $claves = ['honorario', 'servicio profesional', 'arrendamiento', 'renta'];
        foreach ($claves as $k) {
            if (mb_stripos($primerConcepto, $k) !== false) return true;
        }
        // ClaveProdServ de servicios profesionales (familias 80/81/84/93)
        foreach ($conceptos as $c) {
            $pref = substr($c['claveProdServ'] ?? '', 0, 2);
            if (in_array($pref, ['80', '81', '84', '93'], true)) return true;
        }
        return false;
    }

    // -----------------------------------------------------------------------
    // Resumen ejecutivo
    // -----------------------------------------------------------------------

    private function computarResumen(array $facturas): array
    {
        $totalIngresoPue = 0.0;
        $isrRetTotal     = 0.0;
        $ivaRetTotal     = 0.0;
        $montoEnRiesgo   = 0.0;

        $correctos = $observados = $riesgo = $cancelados = 0;
        $conForma99 = 0;
        $honorariosResico = 0;        $honorariosResicoMonto = 0.0;
        $anticipos = 0;               $anticiposAbiertos = 0; $anticiposAbiertosMonto = 0.0;

        foreach ($facturas as $f) {
            if (strtolower($f['estadoSat']) === 'cancelado') {
                $cancelados++;
                continue;
            }

            $totalIngresoPue += $f['total'];
            $isrRetTotal     += $f['isrRet'];
            $ivaRetTotal     += $f['ivaRet'];

            switch ($f['estatus']) {
                case self::CORRECTO:  $correctos++;  break;
                case self::OBSERVADO: $observados++; break;
                case self::RIESGO:    $riesgo++; $montoEnRiesgo += $f['total']; break;
            }

            if ($f['formaPago'] === self::FORMA_POR_DEFINIR) $conForma99++;

            foreach ($f['alertas'] as $a) {
                if (in_array($a['codigo'], ['PUE-004', 'PUE-005', 'PUE-012'], true)) {
                    $honorariosResico++;
                    $honorariosResicoMonto += $f['total'];
                    break;
                }
            }

            if ($f['esAnticipo']) {
                $anticipos++;
                foreach ($f['alertas'] as $a) {
                    if ($a['codigo'] === 'PUE-008') {
                        $anticiposAbiertos++;
                        $anticiposAbiertosMonto += $f['total'];
                        break;
                    }
                }
            }
        }

        return [
            'totalCfdis'             => count($facturas),
            'totalIngresoPue'        => $totalIngresoPue,
            'isrRetTotal'            => $isrRetTotal,
            'ivaRetTotal'            => $ivaRetTotal,
            'correctos'              => $correctos,
            'observados'             => $observados,
            'riesgo'                 => $riesgo,
            'cancelados'             => $cancelados,
            'montoEnRiesgo'          => $montoEnRiesgo,
            'conForma99'             => $conForma99,
            'honorariosResico'       => $honorariosResico,
            'honorariosResicoMonto'  => $honorariosResicoMonto,
            'anticipos'              => $anticipos,
            'anticiposAbiertos'      => $anticiposAbiertos,
            'anticiposAbiertosMonto' => $anticiposAbiertosMonto,
        ];
    }

    private function resumenVacio(): array
    {
        return [
            'totalCfdis' => 0, 'totalIngresoPue' => 0, 'isrRetTotal' => 0, 'ivaRetTotal' => 0,
            'correctos' => 0, 'observados' => 0, 'riesgo' => 0, 'cancelados' => 0,
            'montoEnRiesgo' => 0, 'conForma99' => 0, 'honorariosResico' => 0, 'honorariosResicoMonto' => 0,
            'anticipos' => 0, 'anticiposAbiertos' => 0, 'anticiposAbiertosMonto' => 0,
        ];
    }

    // -----------------------------------------------------------------------
    // Lista plana de alertas (para la sección de alertas y el Excel)
    // -----------------------------------------------------------------------

    private function aplanarAlertas(array $facturas): array
    {
        $alertas = [];
        foreach ($facturas as $f) {
            foreach ($f['alertas'] as $a) {
                $alertas[] = [
                    'nivel'   => $a['nivel'],
                    'codigo'  => $a['codigo'],
                    'uuid'    => $f['uuid'],
                    'rfc'     => $f['rfcReceptor'] ?: $f['rfcEmisor'],
                    'monto'   => $a['monto'],
                    'mensaje' => $a['mensaje'],
                ];
            }
        }

        $orden = ['alto' => 0, 'medio' => 1, 'bajo' => 2];
        usort($alertas, fn($a, $b) => ($orden[$a['nivel']] ?? 9) <=> ($orden[$b['nivel']] ?? 9));

        return $alertas;
    }
}

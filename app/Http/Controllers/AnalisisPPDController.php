<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Carbon\Carbon;
use App\Models\Emitida;
use App\Models\Recibida;
use App\Exports\AnalisisPpdExport;
use Maatwebsite\Excel\Facades\Excel;

class AnalisisPPDController extends Controller
{
    // -----------------------------------------------------------------------
    // Status constants
    // -----------------------------------------------------------------------
    const LIQUIDADO   = 'Liquidado';
    const PARCIAL     = 'Parcialmente Pagado';
    const PENDIENTE   = 'Pendiente';
    const INCONSISTENTE = 'Inconsistente';

    // TipoRelacion relevantes
    const TR_NOTA_CREDITO       = '01'; // NC aplicada sobre la factura
    const TR_SUSTITUYE          = '04'; // Sustitución
    const TR_APLICA_ANTICIPO    = '07'; // CFDI que aplica anticipo

    public function __construct()
    {
        $this->middleware(['auth', 'active']);
        $this->middleware('permission:analisis-ppd');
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

        return view('analisis-ppd.report', compact('empresasDisponibles'));
    }

    // -----------------------------------------------------------------------
    // Dashboard de análisis
    // -----------------------------------------------------------------------

    public function viewDashboard(Request $request)
    {
        $request->validate([
            'rfc'           => 'required|string',
            'fecha_inicial' => 'required|date',
            'fecha_final'   => 'required|date|after_or_equal:fecha_inicial',
            'tipo_analisis' => 'required|in:emitidas,recibidas',
        ]);

        $rfc           = strtoupper(trim($request->rfc));
        $fi            = Carbon::parse($request->fecha_inicial)->toDateString();
        $ff            = Carbon::parse($request->fecha_final)->toDateString();
        $tipoAnalisis  = $request->tipo_analisis;

        ini_set('memory_limit', '1G');
        set_time_limit(300);

        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        // ----------------------------------------------------------------
        // 1. Obtener facturas PPD del periodo
        // ----------------------------------------------------------------
        $facturasPPD = $this->obtenerFacturasPPD($rfc, $fi, $ff, $tipoAnalisis);

        if ($facturasPPD->isEmpty()) {
            return view('analisis-ppd.dashboard', [
                'rfc'          => $rfc,
                'fi'           => $fi,
                'ff'           => $ff,
                'tipoAnalisis' => $tipoAnalisis,
                'facturas'     => [],
                'resumen'      => $this->resumenVacio(),
                'alertas'      => [],
            ]);
        }

        $uuidsPPD = $facturasPPD->pluck('_id')->map(fn($id) => strtolower((string)$id))->toArray();

        // ----------------------------------------------------------------
        // 2. Obtener todos los complementos de pago que referencian esas facturas
        // ----------------------------------------------------------------
        $complementos = $this->obtenerComplementos($rfc, $fi, $ff, $uuidsPPD, $tipoAnalisis);

        // ----------------------------------------------------------------
        // 3. Obtener notas de crédito relacionadas (TipoRelacion 01 ó 03)
        // ----------------------------------------------------------------
        $notasCredito = $this->obtenerNotasCredito($rfc, $uuidsPPD, $tipoAnalisis);

        // ----------------------------------------------------------------
        // 4. Construir mapa de análisis por factura
        // ----------------------------------------------------------------
        $facturas = $this->analizarFacturas($facturasPPD, $complementos, $notasCredito);

        // ----------------------------------------------------------------
        // 5. Resumen ejecutivo
        // ----------------------------------------------------------------
        $resumen = $this->computarResumen($facturas);

        // ----------------------------------------------------------------
        // 6. Alertas fiscales
        // ----------------------------------------------------------------
        $alertas = $this->generarAlertas($facturas);

        // Nombre empresa
        $sucursales = auth()->user()->sucursales()->with('empresa')->get();
        $empresa = $sucursales
            ->filter(fn($s) => $s->empresa !== null && strtoupper($s->empresa->rfc) === $rfc)
            ->first()?->empresa;
        $nombreEmpresa = $empresa ? $empresa->razonsocial : $rfc;

        return view('analisis-ppd.dashboard', compact(
            'rfc', 'fi', 'ff', 'tipoAnalisis', 'nombreEmpresa',
            'facturas', 'resumen', 'alertas'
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

        $facturasPPD  = $this->obtenerFacturasPPD($rfc, $fi, $ff, $tipoAnalisis);
        $complementos = $facturasPPD->isEmpty() ? collect() : $this->obtenerComplementos($rfc, $fi, $ff, $facturasPPD->pluck('_id')->map(fn($id) => strtolower((string)$id))->toArray(), $tipoAnalisis);
        $notasCredito = $facturasPPD->isEmpty() ? collect() : $this->obtenerNotasCredito($rfc, $facturasPPD->pluck('_id')->map(fn($id) => strtolower((string)$id))->toArray(), $tipoAnalisis);

        $facturas     = $this->analizarFacturas($facturasPPD, $complementos, $notasCredito);
        $resumen      = $this->computarResumen($facturas);
        $alertas      = $this->generarAlertas($facturas);

        $sucursales    = auth()->user()->sucursales()->with('empresa')->get();
        $empresa       = $sucursales
            ->filter(fn($s) => $s->empresa !== null && strtoupper($s->empresa->rfc) === $rfc)
            ->first()?->empresa;
        $nombreEmpresa = $empresa ? $empresa->razonsocial : $rfc;

        $tipoLabel = $tipoAnalisis === 'emitidas' ? 'Emitidas' : 'Recibidas';
        $filename  = "Analisis PPD {$tipoLabel} - {$rfc} - {$fi} al {$ff}.xlsx";

        return Excel::download(
            new AnalisisPpdExport($facturas, $resumen, $alertas, $rfc, $fi, $ff, $tipoAnalisis, $nombreEmpresa),
            $filename
        );
    }

    // -----------------------------------------------------------------------
    // Consultas MongoDB
    // -----------------------------------------------------------------------

    private function obtenerFacturasPPD(string $rfc, string $fi, string $ff, string $tipo)
    {
        $model = $tipo === 'emitidas' ? Emitida::class : Recibida::class;
        $campo = $tipo === 'emitidas'
            ? 'comprobante.cfdi:emisor.@rfc'
            : 'comprobante.cfdi:receptor.@rfc';

        return $model::where([
            $campo                                  => $rfc,
            'comprobante.@tipodecomprobante'        => 'I',
            'comprobante.@metodopago'               => 'PPD',
            'comprobante.@fecha'                    => [
                '$gte' => $fi . 'T00:00:00',
                '$lte' => $ff . 'T23:59:59',
            ],
        ])->orderBy('comprobante.@fecha', 'asc')->get();
    }

    /**
     * Busca complementos de pago (tipo P) que en sus doctorelacionado
     * referencian alguno de los UUIDs de las facturas PPD.
     * Expande el rango de búsqueda ±12 meses del periodo para capturar
     * pagos fuera del mismo mes de emisión.
     */
    private function obtenerComplementos(string $rfc, string $fi, string $ff, array $uuidsPPD, string $tipo)
    {
        if (empty($uuidsPPD)) return collect();

        $model = $tipo === 'emitidas' ? Emitida::class : Recibida::class;
        $campo = $tipo === 'emitidas'
            ? 'comprobante.cfdi:emisor.@rfc'
            : 'comprobante.cfdi:receptor.@rfc';

        // Ampliar búsqueda ±12 meses para capturar pagos adelantados o tardíos
        $fiExtendida = Carbon::parse($fi)->subMonths(12)->toDateString();
        $ffExtendida = Carbon::parse($ff)->addMonths(12)->toDateString();

        $baseConditions = [
            $campo                           => $rfc,
            'comprobante.@tipodecomprobante' => 'P',
            'comprobante.@fecha'             => [
                '$gte' => $fiExtendida . 'T00:00:00',
                '$lte' => $ffExtendida . 'T23:59:59',
            ],
        ];

        // Filtrar en MongoDB por UUID referenciado para evitar cargar todos los
        // complementos en memoria. Se procesa en lotes de 500 para no exceder
        // los límites del driver con arrays $in muy grandes.
        $resultado = collect();
        foreach (array_chunk($uuidsPPD, 500) as $chunk) {
            $docs = $model::where($baseConditions)
                ->where(function ($q) use ($chunk) {
                    $q->whereIn(
                        'comprobante.cfdi:complemento.pago10:pagos.pago10:pago.pago10:doctorelacionado.@iddocumento',
                        $chunk
                    )->orWhereIn(
                        'comprobante.cfdi:complemento.pago20:pagos.pago20:pago.pago20:doctorelacionado.@iddocumento',
                        $chunk
                    );
                })->get();
            $resultado = $resultado->merge($docs);
        }

        return $resultado->unique(fn($c) => (string)$c->_id);
    }

    private function complementoRelacionaFacturas($comp, array $uuidsPPD): bool
    {
        $compData    = (array)($comp->comprobante ?? []);
        $complemento = (array)($compData['cfdi:complemento'] ?? []);
        $ver         = isset($complemento['pago20:pagos']) ? '20' : '10';
        $pagosNode   = (array)($complemento["pago{$ver}:pagos"] ?? []);
        $pagoNode    = $pagosNode["pago{$ver}:pago"] ?? [];

        // Puede ser un solo pago o un array de pagos
        $pagos = isset($pagoNode['@monto']) ? [$pagoNode] : array_values((array)$pagoNode);

        foreach ($pagos as $pago) {
            $pago      = (array)$pago;
            $doctoRel  = $pago["pago{$ver}:doctorelacionado"] ?? [];
            if (empty($doctoRel)) continue;

            $docs = isset($doctoRel['@iddocumento']) ? [$doctoRel] : array_values((array)$doctoRel);
            foreach ($docs as $dr) {
                $dr = (array)$dr;
                $uuid = strtolower($dr['@iddocumento'] ?? '');
                if (in_array($uuid, $uuidsPPD)) return true;
            }
        }
        return false;
    }

    private function obtenerNotasCredito(string $rfc, array $uuidsPPD, string $tipo)
    {
        $model = $tipo === 'emitidas' ? Emitida::class : Recibida::class;
        $campo = $tipo === 'emitidas'
            ? 'comprobante.cfdi:emisor.@rfc'
            : 'comprobante.cfdi:receptor.@rfc';

        return $model::where([
            $campo                           => $rfc,
            'comprobante.@tipodecomprobante' => 'E',
            'comprobante.cfdi:cfdirelacionados.cfdi:cfdirelacionado.@uuid' => ['$in' => $uuidsPPD],
        ])->get();
    }

    // -----------------------------------------------------------------------
    // Análisis principal por factura
    // -----------------------------------------------------------------------

    private function analizarFacturas($facturasPPD, $complementos, $notasCredito): array
    {
        $resultado = [];

        // Pre-construir índices por UUID de factura para evitar bucles O(n×m).
        // Clave: UUID de la factura referenciada → [id_complemento => objeto]
        $complementosPorFactura = [];
        foreach ($complementos as $compIdx) {
            $compDataIdx = (array)($compIdx->comprobante ?? []);
            $complIdx    = (array)($compDataIdx['cfdi:complemento'] ?? []);
            $verIdx      = isset($complIdx['pago20:pagos']) ? '20' : '10';
            $pagosRawIdx = ($complIdx["pago{$verIdx}:pagos"] ?? [])["pago{$verIdx}:pago"] ?? [];
            $pagosIdx    = isset($pagosRawIdx['@monto']) ? [$pagosRawIdx] : array_values((array)$pagosRawIdx);
            $compId      = (string)$compIdx->_id;
            foreach ($pagosIdx as $pagoIdx) {
                $pagoIdx   = (array)$pagoIdx;
                $docRelIdx = $pagoIdx["pago{$verIdx}:doctorelacionado"] ?? [];
                if (empty($docRelIdx)) continue;
                $docsIdx = isset($docRelIdx['@iddocumento']) ? [$docRelIdx] : array_values((array)$docRelIdx);
                foreach ($docsIdx as $drIdx) {
                    $uRef = strtolower(((array)$drIdx)['@iddocumento'] ?? '');
                    if ($uRef) $complementosPorFactura[$uRef][$compId] = $compIdx;
                }
            }
        }

        $ncPorFactura = [];
        foreach ($notasCredito as $ncIdx) {
            $ncCompIdx  = (array)($ncIdx->comprobante ?? []);
            $relIdx     = $ncCompIdx['cfdi:cfdirelacionados']['cfdi:cfdirelacionado'] ?? [];
            if (empty($relIdx)) continue;
            $relListIdx = isset($relIdx['@uuid']) ? [$relIdx] : array_values((array)$relIdx);
            $ncId       = (string)$ncIdx->_id;
            foreach ($relListIdx as $rIdx) {
                $uRef = strtolower(((array)$rIdx)['@uuid'] ?? '');
                if ($uRef) $ncPorFactura[$uRef][$ncId] = $ncIdx;
            }
        }

        foreach ($facturasPPD as $factura) {
            $comp     = (array)($factura->comprobante ?? []);
            $emisor   = (array)($comp['cfdi:emisor']   ?? []);
            $receptor = (array)($comp['cfdi:receptor'] ?? []);
            $tfd      = (array)($comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? []);

            $uuid       = strtolower((string)($factura->_id ?? ''));
            $total      = (float)($comp['@total']  ?? 0);
            $subtotal   = (float)($comp['@subtotal'] ?? 0);
            $descuento  = (float)($comp['@descuento'] ?? 0);
            $moneda     = $comp['@moneda'] ?? 'MXN';
            $tipoCambio = (float)($comp['@tipocambio'] ?? 1.0);
            $fechaEmision = substr($comp['@fecha'] ?? '', 0, 10);
            $estadoSat  = $factura->{'@estadosat'} ?? 'Vigente';

            // ---- Campos pre-calculados de pago (fuente primaria) ----
            $pagosFlag     = $factura->{'@pagos'} === true;
            $pagadoDoc     = isset($factura->{'@pagado'})     ? (float)$factura->{'@pagado'}     : null;
            $diferenciaDoc = isset($factura->{'@diferencia'}) ? (float)$factura->{'@diferencia'} : null;
            $pagosUltimoDoc = $factura->{'@pagosultimo'} ?? null;

            // ---- Pagos relacionados ----
            $pagosRelacionados = [];
            $totalPagado       = 0.0;
            $ultimoPago        = null;

            foreach ($complementosPorFactura[$uuid] ?? [] as $comp_pago) {
                $extraidos = $this->extraerPagosParaFactura($comp_pago, $uuid);
                foreach ($extraidos as $p) {
                    $pagosRelacionados[] = $p;
                    $totalPagado += (float)$p['impPagado'];
                    if ($ultimoPago === null || $p['fechaPago'] > $ultimoPago) {
                        $ultimoPago = $p['fechaPago'];
                    }
                }
            }

            // ---- Notas de crédito relacionadas ----
            $notasRelacionadas = [];
            $totalNC           = 0.0;

            foreach ($ncPorFactura[$uuid] ?? [] as $nc) {
                $ncComp  = (array)($nc->comprobante ?? []);
                $ncTotal = (float)($ncComp['@total'] ?? 0);
                $notasRelacionadas[] = [
                    'uuid'           => strtolower((string)($nc->_id ?? '')),
                    'fecha'          => substr($ncComp['@fecha'] ?? '', 0, 10),
                    'total'          => $ncTotal,
                    'tipoRelacion'   => $ncComp['cfdi:cfdirelacionados']['@tiporelacion'] ?? '',
                    'estadoSat'      => $nc->{'@estadosat'} ?? '',
                ];
                $totalNC += $ncTotal;
            }

            // ---- Saldo pendiente ----
            // Si el documento tiene el flag @pagos = true, los campos @pagado
            // y @diferencia son la fuente primaria (calculados por el sistema).
            if ($pagosFlag) {
                if ($pagadoDoc !== null) $totalPagado = $pagadoDoc;
                $saldoPendiente = ($diferenciaDoc !== null) ? round($diferenciaDoc, 2) : 0.0;
                if (abs($saldoPendiente) < 0.01) $saldoPendiente = 0.0;
                if ($ultimoPago === null && $pagosUltimoDoc !== null) {
                    $ultimoPago = $pagosUltimoDoc;
                }
            } else {
                $saldoPendiente = round($total - $totalPagado - $totalNC, 2);
                if (abs($saldoPendiente) < 0.01) $saldoPendiente = 0.0;
            }

            // ---- Determinación de estatus ----
            $observaciones = [];
            $estatus       = $this->determinarEstatus(
                $total, $totalPagado, $totalNC, $saldoPendiente,
                $pagosRelacionados, $fechaEmision, $estadoSat, $observaciones, $pagosFlag
            );

            // ---- Concepto (primer concepto del CFDI) ----
            $conceptoNode = $comp['cfdi:conceptos']['cfdi:concepto'] ?? [];
            if (is_array($conceptoNode) && isset($conceptoNode['@descripcion'])) {
                $primerConcepto = $conceptoNode['@descripcion'];
            } elseif (is_array($conceptoNode) && count($conceptoNode) > 0) {
                $primerConcepto = ((array)($conceptoNode[0] ?? []))['@descripcion'] ?? '';
            } else {
                $primerConcepto = '';
            }

            $resultado[] = [
                'uuid'              => $uuid,
                'fecha'             => $fechaEmision,
                'concepto'          => mb_strimwidth($primerConcepto, 0, 100, '…'),
                'rfcEmisor'         => $emisor['@rfc']    ?? '',
                'nombreEmisor'      => $emisor['@nombre'] ?? '',
                'rfcReceptor'       => $receptor['@rfc']    ?? '',
                'nombreReceptor'    => $receptor['@nombre'] ?? '',
                'moneda'            => $moneda,
                'tipoCambio'        => $tipoCambio,
                'subtotal'          => $subtotal,
                'descuento'         => $descuento,
                'total'             => $total,
                'totalPagado'       => $totalPagado,
                'totalNC'           => $totalNC,
                'saldoPendiente'    => $saldoPendiente,
                'ultimoPago'        => $ultimoPago,
                'estatus'           => $estatus,
                'estadoSat'         => $estadoSat,
                'fechaCancelacion'  => $factura->{'@fechadecancelacion'} ?? '',
                'pagos'             => $pagosRelacionados,
                'notasCredito'      => $notasRelacionadas,
                'observaciones'     => $observaciones,
                'serie'             => ($comp['@serie'] ?? '') . (($comp['@folio'] ?? '') !== '' ? '-' . $comp['@folio'] : ''),
                'metodoPago'        => $comp['@metodopago'] ?? '',
                'formaPago'         => $comp['@formapago'] ?? '',
                'usoCfdi'           => $receptor['@usocfdi'] ?? '',
            ];
        }

        return $resultado;
    }

    /**
     * Extrae del complemento de pago todos los pagos que corresponden
     * a la factura dada por uuid (puede haber múltiples pagos y múltiples
     * doctorelacionado por pago).
     */
    private function extraerPagosParaFactura($compPago, string $uuidFactura): array
    {
        $rows        = [];
        $compData    = (array)($compPago->comprobante ?? []);
        $complemento = (array)($compData['cfdi:complemento'] ?? []);
        $ver         = isset($complemento['pago20:pagos']) ? '20' : '10';
        $pagosNode   = (array)($complemento["pago{$ver}:pagos"] ?? []);
        $pagoRaw     = $pagosNode["pago{$ver}:pago"] ?? [];

        $pagos = isset($pagoRaw['@monto']) ? [$pagoRaw] : array_values((array)$pagoRaw);

        $uuidComp = strtolower((string)($compPago->_id ?? ''));

        foreach ($pagos as $pago) {
            $pago       = (array)$pago;
            $doctoRel   = $pago["pago{$ver}:doctorelacionado"] ?? [];
            if (empty($doctoRel)) continue;

            $docs = isset($doctoRel['@iddocumento']) ? [$doctoRel] : array_values((array)$doctoRel);
            foreach ($docs as $dr) {
                $dr   = (array)$dr;
                $uuid = strtolower($dr['@iddocumento'] ?? '');
                if ($uuid !== $uuidFactura) continue;

                $rows[] = [
                    'uuidComplemento' => $uuidComp,
                    'fechaComplemento' => substr($compData['@fecha'] ?? '', 0, 10),
                    'fechaPago'       => $pago['@fechapago'] ?? '',
                    'formaDePagoP'    => $pago['@formadepagop'] ?? '',
                    'impPagado'       => (float)($dr['@imppagado']        ?? 0),
                    'saldoAnt'        => (float)($dr['@impsaldoant']      ?? 0),
                    'saldoInsol'      => (float)($dr['@impsaldoinsoluto'] ?? 0),
                    'estadoSat'       => $compPago->{'@estadosat'}        ?? '',
                    'serie'           => ($compData['@serie'] ?? '') . (($compData['@folio'] ?? '') !== '' ? '-' . $compData['@folio'] : ''),
                ];
            }
        }

        return $rows;
    }

    private function ncRelacionaFactura($nc, string $uuidFactura): bool
    {
        $ncComp   = (array)($nc->comprobante ?? []);
        $rel      = $ncComp['cfdi:cfdirelacionados']['cfdi:cfdirelacionado'] ?? [];
        if (empty($rel)) return false;

        $relList = isset($rel['@uuid']) ? [$rel] : array_values((array)$rel);
        foreach ($relList as $r) {
            if (strtolower($r['@uuid'] ?? '') === $uuidFactura) return true;
        }
        return false;
    }

    // -----------------------------------------------------------------------
    // Determinación de estatus
    // -----------------------------------------------------------------------

    private function determinarEstatus(
        float $total, float $totalPagado, float $totalNC, float $saldoPendiente,
        array $pagos, string $fechaEmision, string $estadoSat, array &$observaciones,
        bool $pagosFlag = false
    ): string {
        // Cancelada: no aplica análisis de cobro
        if (strtolower($estadoSat) === 'cancelado') {
            return self::LIQUIDADO; // Canceladas no generan saldo
        }

        // @pagos = true indica liquidación confirmada por el sistema (fuente primaria)
        if ($pagosFlag) {
            return self::LIQUIDADO;
        }

        // Pagos que exceden el total → inconsistente
        if ($totalPagado > ($total + 0.10)) {
            $observaciones[] = 'Los pagos acumulados (' . number_format($totalPagado, 2) . ') exceden el total facturado (' . number_format($total, 2) . ')';
            return self::INCONSISTENTE;
        }

        // Saldo saldado
        if ($saldoPendiente <= 0.01) {
            return self::LIQUIDADO;
        }

        // Pagos parciales
        if ($totalPagado > 0.01 || $totalNC > 0.01) {
            return self::PARCIAL;
        }

        // Sin ningún pago → pendiente; alertar si llevan más de 30 días
        $diasTranscurridos = Carbon::parse($fechaEmision)->diffInDays(Carbon::now());
        if ($diasTranscurridos > 30) {
            $observaciones[] = "Sin complemento de pago después de {$diasTranscurridos} días de emisión";
        }
        return self::PENDIENTE;
    }

    // -----------------------------------------------------------------------
    // Resumen ejecutivo
    // -----------------------------------------------------------------------

    private function computarResumen(array $facturas): array
    {
        $totalFacturado = 0.0;
        $totalPagado    = 0.0;
        $totalPendiente = 0.0;
        $liquidados     = 0;
        $parciales      = 0;
        $pendientes     = 0;
        $inconsistentes = 0;

        foreach ($facturas as $f) {
            // Excluir canceladas del monto total
            if (strtolower($f['estadoSat']) === 'cancelado') {
                $liquidados++;
                continue;
            }
            $totalFacturado += $f['total'];
            $totalPagado    += $f['totalPagado'];
            $totalPendiente += max(0, $f['saldoPendiente']);

            switch ($f['estatus']) {
                case self::LIQUIDADO:     $liquidados++;     break;
                case self::PARCIAL:       $parciales++;      break;
                case self::PENDIENTE:     $pendientes++;     break;
                case self::INCONSISTENTE: $inconsistentes++; break;
            }
        }

        return [
            'totalFacturas'   => count($facturas),
            'totalFacturado'  => $totalFacturado,
            'totalPagado'     => $totalPagado,
            'totalPendiente'  => $totalPendiente,
            'liquidados'      => $liquidados,
            'parciales'       => $parciales,
            'pendientes'      => $pendientes,
            'inconsistentes'  => $inconsistentes,
        ];
    }

    private function resumenVacio(): array
    {
        return [
            'totalFacturas' => 0, 'totalFacturado' => 0, 'totalPagado' => 0,
            'totalPendiente' => 0, 'liquidados' => 0, 'parciales' => 0,
            'pendientes' => 0, 'inconsistentes' => 0,
        ];
    }

    // -----------------------------------------------------------------------
    // Alertas fiscales
    // -----------------------------------------------------------------------

    private function generarAlertas(array $facturas): array
    {
        $alertas = [];

        foreach ($facturas as $f) {
            if (strtolower($f['estadoSat']) === 'cancelado') continue;

            // PPD sin complemento
            if (empty($f['pagos']) && empty($f['notasCredito']) && $f['estatus'] === self::PENDIENTE) {
                $dias = Carbon::parse($f['fecha'])->diffInDays(Carbon::now());
                if ($dias > 30) {
                    $alertas[] = [
                        'nivel'  => 'alto',
                        'codigo' => 'PPD-001',
                        'uuid'   => $f['uuid'],
                        'rfc'    => $f['rfcReceptor'] ?: $f['rfcEmisor'],
                        'monto'  => $f['total'],
                        'mensaje' => "CFDI PPD sin complemento de pago ({$dias} días transcurridos). Total: $" . number_format($f['total'], 2),
                    ];
                }
            }

            // Saldo excedido
            if ($f['estatus'] === self::INCONSISTENTE) {
                $alertas[] = [
                    'nivel'  => 'alto',
                    'codigo' => 'PPD-002',
                    'uuid'   => $f['uuid'],
                    'rfc'    => $f['rfcReceptor'] ?: $f['rfcEmisor'],
                    'monto'  => $f['total'],
                    'mensaje' => implode('; ', $f['observaciones']),
                ];
            }

            // Pagos en complementos cancelados
            foreach ($f['pagos'] as $p) {
                if (strtolower($p['estadoSat']) === 'cancelado') {
                    $alertas[] = [
                        'nivel'  => 'medio',
                        'codigo' => 'PPD-003',
                        'uuid'   => $f['uuid'],
                        'rfc'    => $f['rfcReceptor'] ?: $f['rfcEmisor'],
                        'monto'  => $p['impPagado'],
                        'mensaje' => "Complemento de pago cancelado (UUID: {$p['uuidComplemento']}). Importe: $" . number_format($p['impPagado'], 2),
                    ];
                }
            }

            // Saldo parcial > 0 con más de 60 días sin nuevo pago
            if ($f['estatus'] === self::PARCIAL && !empty($f['ultimoPago'])) {
                $diasSinPago = Carbon::parse($f['ultimoPago'])->diffInDays(Carbon::now());
                if ($diasSinPago > 60) {
                    $alertas[] = [
                        'nivel'  => 'medio',
                        'codigo' => 'PPD-004',
                        'uuid'   => $f['uuid'],
                        'rfc'    => $f['rfcReceptor'] ?: $f['rfcEmisor'],
                        'monto'  => $f['saldoPendiente'],
                        'mensaje' => "Saldo insoluto de $" . number_format($f['saldoPendiente'], 2) . " con {$diasSinPago} días sin nuevo pago.",
                    ];
                }
            }
        }

        // Ordenar: alto primero
        usort($alertas, fn($a, $b) => $a['nivel'] === 'alto' && $b['nivel'] !== 'alto' ? -1 : 1);

        return $alertas;
    }
}

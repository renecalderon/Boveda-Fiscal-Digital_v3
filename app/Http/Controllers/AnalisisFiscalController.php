<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Carbon\Carbon;
use App\Models\Emitida;
use App\Models\Recibida;
use App\Services\MotorRiesgoFiscal;
use App\Services\SatListasService;
use App\Exports\AlertasFiscalesExport;
use Maatwebsite\Excel\Facades\Excel;

class AnalisisFiscalController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'active']);
        $this->middleware('permission:analisis-fiscal');
    }

    // -----------------------------------------------------------------------
    // EXPORTAR ALERTAS A EXCEL
    // -----------------------------------------------------------------------

    public function exportarAlertas(Request $request)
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

        $rawEmitidas  = Emitida::where([
            'comprobante.cfdi:emisor.@rfc'   => $rfc,
            'comprobante.@tipodecomprobante' => ['$in' => ['I', 'E', 'P', 'N']],
            'comprobante.@fecha'             => [
                '$gte' => $fi . 'T00:00:00',
                '$lte' => $ff . 'T23:59:59',
            ],
        ])->get();

        $rawRecibidas = Recibida::where([
            'comprobante.cfdi:receptor.@rfc' => $rfc,
            'comprobante.@tipodecomprobante' => ['$in' => ['I', 'E', 'P']],
            'comprobante.@fecha'             => [
                '$gte' => $fi . 'T00:00:00',
                '$lte' => $ff . 'T23:59:59',
            ],
        ])->get();

        $emitidas  = $rawEmitidas->map(fn($d) => $this->normalizar($d, true))->values()->toArray();
        $recibidas = $rawRecibidas->map(fn($d) => $this->normalizar($d, false))->values()->toArray();

        $motor  = new MotorRiesgoFiscal();
        $riesgo = $motor->analizar($emitidas, $recibidas);

        $filename = 'alertas-fiscales-' . $rfc . '-' . $fi . '_' . $ff . '.xlsx';

        return Excel::download(
            new AlertasFiscalesExport($riesgo['alertas'], $rfc, $fi, $ff),
            $filename
        );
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

        return view('analisis-fiscal.report', compact('empresasDisponibles'));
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

        // ── Cambiar base MongoDB ───────────────────────────────────────────
        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        // ── Consultas ─────────────────────────────────────────────────────
        $rawEmitidas  = Emitida::where([
            'comprobante.cfdi:emisor.@rfc'   => $rfc,
            'comprobante.@tipodecomprobante' => ['$in' => ['I', 'E', 'P', 'N']],
            'comprobante.@fecha'             => [
                '$gte' => $fi . 'T00:00:00',
                '$lte' => $ff . 'T23:59:59',
            ],
        ])->get();

        $rawRecibidas = Recibida::where([
            'comprobante.cfdi:receptor.@rfc' => $rfc,
            'comprobante.@tipodecomprobante' => ['$in' => ['I', 'E', 'P']],
            'comprobante.@fecha'             => [
                '$gte' => $fi . 'T00:00:00',
                '$lte' => $ff . 'T23:59:59',
            ],
        ])->get();

        // ── Normalizar ────────────────────────────────────────────────────
        // ppd_cubierto se resuelve dentro de normalizar() leyendo el campo @pagos
        // que el backend ya calculó considerando anticipos, aplicaciones, complementos y NC.
        $emitidas  = $rawEmitidas->map(fn($d) => $this->normalizar($d, true))->values()->toArray();
        $recibidas = $rawRecibidas->map(fn($d) => $this->normalizar($d, false))->values()->toArray();

        // ── Análisis ──────────────────────────────────────────────────────
        $motor    = new MotorRiesgoFiscal();
        $riesgo   = $motor->analizar($emitidas, $recibidas);

        $resumen      = $this->computarResumen($emitidas, $recibidas);
        $simulacion   = $this->computarSimulacion($emitidas, $recibidas);
        $conciliacion = $this->computarConciliacion($emitidas);
        $concentracion = $this->computarConcentracion($emitidas, $recibidas);
        $checklist    = $this->generarChecklist($riesgo, $simulacion, $conciliacion);

        // ── Listas negras SAT ─────────────────────────────────────────────
        // Recolectar todos los RFCs de proveedores y clientes del periodo
        $rfcsProveedores = array_unique(array_filter(array_column($recibidas, 'rfcEmisor')));
        $rfcsClientes    = array_unique(array_filter(array_column($emitidas, 'rfcReceptor')));
        $rfcsTodos       = array_unique(array_merge($rfcsProveedores, $rfcsClientes));

        $satService = new SatListasService();
        $satListas  = $satService->consultarLote($rfcsTodos);
        $satEstado  = $satService->estadoListas();

        // Agregar alertas EFOS al array de riesgo
        foreach ($satListas['efos'] as $rfcEnLista => $registro) {
            $montoEnRiesgo = (float) array_sum(array_column(
                array_filter($recibidas, fn($d) => strtoupper($d['rfcEmisor'] ?? '') === $rfcEnLista),
                'total'
            ));
            $riesgo['alertas'][] = [
                'nivel'        => 'alto',
                'codigo'       => 'EFOS-001',
                'categoria'    => 'Proveedor en Lista 69-B (EFOS)',
                'descripcion'  => "El RFC {$rfcEnLista} ({$registro->nombre}) aparece en la lista de Empresas que Facturan Operaciones Simuladas (Art. 69-B). Situación: " . ($registro->situacion ?? 'N/D') . ". Los CFDIs de este proveedor NO son deducibles ni acreditables.",
                'impacto'      => 'Deducción e IVA acreditable rechazados + multas + posible responsabilidad solidaria.',
                'recomendacion'=> 'No deducir facturas de este proveedor. Cancelar si aplica. Consultar asesor fiscal de inmediato.',
                'montoRiesgo'  => $montoEnRiesgo,
                'evidencia'    => [],
            ];
            $riesgo['conteo']['alto']  = ($riesgo['conteo']['alto']  ?? 0) + 1;
            $riesgo['conteo']['total'] = ($riesgo['conteo']['total'] ?? 0) + 1;
        }

        foreach ($satListas['incumplidos'] as $rfcEnLista => $registro) {
            $riesgo['alertas'][] = [
                'nivel'        => 'medio',
                'codigo'       => 'INC-001',
                'categoria'    => 'Contribuyente en Lista 69 (Incumplido)',
                'descripcion'  => "El RFC {$rfcEnLista} ({$registro->nombre}) aparece en la lista de contribuyentes con incumplimientos (Art. 69). Supuesto: " . ($registro->supuesto ?? 'N/D') . ".",
                'impacto'      => 'Riesgo reputacional y posible cuestionamiento de operaciones por parte del SAT.',
                'recomendacion'=> 'Solicitar opinión de cumplimiento actualizada y aclaración al contribuyente.',
                'montoRiesgo'  => 0,
                'evidencia'    => [],
            ];
            $riesgo['conteo']['medio'] = ($riesgo['conteo']['medio'] ?? 0) + 1;
            $riesgo['conteo']['total'] = ($riesgo['conteo']['total'] ?? 0) + 1;
        }

        // Reordenar alertas: alto primero, luego medio, luego bajo
        usort($riesgo['alertas'], function ($a, $b) {
            $orden = ['alto' => 0, 'medio' => 1, 'bajo' => 2];
            return ($orden[$a['nivel']] ?? 9) <=> ($orden[$b['nivel']] ?? 9);
        });

        return view('analisis-fiscal.dashboard', compact(
            'rfc', 'fi', 'ff',
            'riesgo', 'resumen', 'simulacion', 'conciliacion', 'concentracion', 'checklist',
            'satListas', 'satEstado'
        ));
    }

    // -----------------------------------------------------------------------
    // HELPERS INTERNOS
    // -----------------------------------------------------------------------

    /**
     * Elimina documentos duplicados del mismo UUID (puede ocurrir cuando MongoDB
     * almacena el mismo CFDI más de una vez). Se conserva la primera ocurrencia.
     */
    private function deduplicarPorUuid(array $docs): array
    {
        $vistos = [];
        $result = [];
        foreach ($docs as $doc) {
            $uuid = $doc['uuid'] ?? '';
            if ($uuid === '' || !isset($vistos[$uuid])) {
                $result[] = $doc;
                if ($uuid !== '') {
                    $vistos[$uuid] = true;
                }
            }
        }
        return $result;
    }

    // -----------------------------------------------------------------------
    // NORMALIZACIÓN DE DOCUMENTOS
    // -----------------------------------------------------------------------

    private function normalizar($doc, bool $esEmitida): array
    {
        $comp      = (array)($doc->comprobante ?? []);
        $emisor    = (array)($comp['cfdi:emisor']   ?? []);
        $receptor  = (array)($comp['cfdi:receptor'] ?? []);
        $tfd       = (array)($comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? []);
        $impuestos = (array)($comp['cfdi:impuestos'] ?? []);
        $tipo      = strtoupper($comp['@tipodecomprobante'] ?? '');

        // ── Impuestos ────────────────────────────────────────────────────
        [$iva16, $iva0] = $this->extraerIVA($impuestos);
        [$isrRet, $ivaRet] = $this->extraerRetenciones($impuestos);

        // ── UUID del complemento de pago ─────────────────────────────────
        [$uuidsRel, $importesPag] = ($tipo === 'P')
            ? $this->extraerUuidsPago($comp)
            : [[], []];

        // _id ES el folio fiscal/UUID en MongoDB — usar como fuente canónica.
        // tfd['@uuid'] es fallback por si algún documento no tiene _id legible.
        $uuid  = strtolower((string)($doc->_id ?? $tfd['@uuid'] ?? ''));
        $fecha = substr(str_replace('T', ' ', $comp['@fecha'] ?? ''), 0, 10);
        // Con hora: sólo la usa la hoja de documentos del Excel de alertas;
        // en pantalla las tablas siguen mostrando el día.
        $fechaHora = str_replace('T', ' ', substr($comp['@fecha'] ?? '', 0, 19));

        return [
            'uuid'              => $uuid,
            'fecha'             => $fecha,
            'fecha_hora'        => $fechaHora,
            'serie'             => $comp['@serie']  ?? '',
            'folio'             => $comp['@folio']  ?? '',
            'tipo'              => $tipo,
            'rfcEmisor'         => strtoupper($emisor['@rfc'] ?? ''),
            'rfcReceptor'       => strtoupper($receptor['@rfc'] ?? ''),
            'nombreReceptor'    => $receptor['@nombre'] ?? '',
            'nombreEmisor'      => $emisor['@nombre']   ?? '',
            // Para tipo P el @total del comprobante es siempre 0;
            // el importe real está en los nodos pago/@monto (= suma de @imppagado por docto).
            'subtotal'          => $tipo === 'P' ? array_sum($importesPag) : (float)($comp['@subtotal'] ?? 0),
            'total'             => $tipo === 'P' ? array_sum($importesPag) : (float)($comp['@total']    ?? 0),
            'descuento'         => (float)($comp['@descuento'] ?? 0),
            'metodoPago'        => strtoupper($comp['@metodopago'] ?? ''),
            'formaPago'         => $comp['@formapago'] ?? '',
            'usoCFDI'           => $comp['@usocfdi']   ?? '',
            'status'            => $doc->{'@estadosat'} ?? 'Vigente',
            'iva16'             => $iva16,
            'iva0'              => $iva0,
            'isrRet'            => $isrRet,
            'ivaRet'            => $ivaRet,
            'uuidsRelacionados' => $uuidsRel,
            'importesPagados'   => $importesPag,
            // @pagos = true indica que el backend ya verificó que todos los documentos
            // relacionados (anticipos, aplicaciones, complementos, NC) cubren el monto.
            'ppd_cubierto'      => ($tipo === 'I' && strtoupper($comp['@metodopago'] ?? '') === 'PPD')
                                    ? ($doc->{'@pagos'} === true)
                                    : null,
            'conceptosHash'     => $this->hashConceptos($comp['cfdi:conceptos'] ?? []),
        ];
    }

    /**
     * Genera un hash canónico del nodo cfdi:conceptos para comparación de duplicados.
     * Normaliza cada concepto a claveProdServ|descripcion|cantidad|valorUnitario,
     * ordena la lista y aplica md5 para obtener una huella compacta.
     */
    private function hashConceptos(mixed $nodoConceptos): string
    {
        $lista = (array)($nodoConceptos['cfdi:concepto'] ?? []);
        if (empty($lista)) return '';

        // Concepto único viene como array asociativo; múltiples como lista indexada
        if (isset($lista['@claveprodserv'])) {
            $lista = [$lista];
        }

        $partes = [];
        foreach ($lista as $c) {
            $c = (array)$c;
            $partes[] = implode('|', [
                strtoupper($c['@claveprodserv'] ?? ''),
                strtolower(trim($c['@descripcion'] ?? '')),
                number_format((float)($c['@cantidad']      ?? 0), 6, '.', ''),
                number_format((float)($c['@valorunitario'] ?? 0), 6, '.', ''),
            ]);
        }
        sort($partes); // orden canónico independiente de la secuencia en el XML
        return md5(implode(';', $partes));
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
        $isrRet = 0.0;
        $ivaRet = 0.0;
        if (empty($retData)) return [$isrRet, $ivaRet];

        if (isset($retData['@impuesto'])) $retData = [$retData];
        foreach ((array)$retData as $r) {
            if (($r['@impuesto'] ?? '') === '001') $isrRet += (float)($r['@importe'] ?? 0);
            if (($r['@impuesto'] ?? '') === '002') $ivaRet += (float)($r['@importe'] ?? 0);
        }
        return [$isrRet, $ivaRet];
    }

    private function extraerUuidsPago(array $comp): array
    {
        $uuids    = [];
        $importes = [];
        $complemento = $comp['cfdi:complemento'] ?? [];

        $versiones = [
            ['pagos' => 'pago20:pagos', 'pago' => 'pago20:pago', 'docto' => 'pago20:doctorelacionado'],
            ['pagos' => 'pago10:pagos', 'pago' => 'pago10:pago', 'docto' => 'pago10:doctorelacionado'],
        ];

        foreach ($versiones as $v) {
            $pagosNode = $complemento[$v['pagos']] ?? null;
            if (!$pagosNode) continue;

            $pagoList = $pagosNode[$v['pago']] ?? [];
            if (empty($pagoList)) break;

            // Normalizar a lista
            if (isset($pagoList['@fechapago']) || isset($pagoList['@monto'])) {
                $pagoList = [$pagoList];
            }

            foreach ((array)$pagoList as $pago) {
                $doctos = $pago[$v['docto']] ?? [];
                if (empty($doctos)) continue;
                if (isset($doctos['@iddocumento'])) $doctos = [$doctos];
                foreach ((array)$doctos as $d) {
                    if (!isset($d['@iddocumento'])) continue;
                    $uuids[]    = strtolower($d['@iddocumento']);
                    $importes[] = (float)($d['@imppagado'] ?? 0);
                }
            }
            break; // Encontramos la versión, parar
        }

        return [$uuids, $importes];
    }

    // -----------------------------------------------------------------------
    // CÓMPUTOS ANALÍTICOS
    // -----------------------------------------------------------------------

    private function computarResumen(array $emitidas, array $recibidas): array
    {
        $eVig  = array_filter($emitidas,  fn($d) => $d['status'] === 'Vigente');
        $eCan  = array_filter($emitidas,  fn($d) => $d['status'] === 'Cancelado');
        $rVig  = array_filter($recibidas, fn($d) => $d['status'] === 'Vigente');

        $eI    = array_filter($eVig, fn($d) => $d['tipo'] === 'I');
        $eE    = array_filter($eVig, fn($d) => $d['tipo'] === 'E');
        $eP    = array_filter($eVig, fn($d) => $d['tipo'] === 'P');
        $eN    = array_filter($eVig, fn($d) => $d['tipo'] === 'N');
        $rI    = array_filter($rVig, fn($d) => $d['tipo'] === 'I');

        return [
            // Emitidas
            'emit_total'    => count($emitidas),
            'emit_vigentes' => count($eVig),
            'emit_cancel'   => count($eCan),
            'emit_I_count'  => count($eI),
            'emit_I_monto'  => array_sum(array_column($eI, 'total')),
            'emit_E_count'  => count($eE),
            'emit_E_monto'  => array_sum(array_column($eE, 'total')),
            'emit_P_count'  => count($eP),
            'emit_P_monto'  => array_sum(array_column($eP, 'total')),
            'emit_N_count'  => count($eN),
            // Recibidas
            'rec_total'     => count($recibidas),
            'rec_vigentes'  => count($rVig),
            'rec_I_count'   => count($rI),
            'rec_I_monto'   => array_sum(array_column($rI, 'total')),
            // Neto
            'neto_ingresos' => array_sum(array_column($eI, 'total')) - array_sum(array_column($eE, 'total')),
        ];
    }

    private function computarSimulacion(array $emitidas, array $recibidas): array
    {
        // IVA base devengado (facturas vigentes tipo I emitidas)
        $eI_vig  = array_filter($emitidas,  fn($d) => $d['tipo'] === 'I' && $d['status'] === 'Vigente');
        $rI_vig  = array_filter($recibidas, fn($d) => $d['tipo'] === 'I' && $d['status'] === 'Vigente');

        $iva16_trasl  = array_sum(array_column($eI_vig, 'iva16'));
        $iva0_trasl   = array_sum(array_column($eI_vig, 'iva0'));
        $iva16_acred  = array_sum(array_column($rI_vig, 'iva16'));
        $iva0_acred   = array_sum(array_column($rI_vig, 'iva0'));

        $ivaRetClientes   = array_sum(array_column($eI_vig, 'ivaRet'));
        $ivaRetProveed    = array_sum(array_column($rI_vig, 'ivaRet'));
        $isrRetClientes   = array_sum(array_column($eI_vig, 'isrRet'));

        $ivaNeto = $iva16_trasl - $iva16_acred - $ivaRetClientes;

        $ingresosAcum = array_sum(array_column($eI_vig, 'subtotal'));
        $deducciones  = array_sum(array_column($rI_vig, 'subtotal'));
        $utilidad     = max(0, $ingresosAcum - $deducciones);

        return [
            'iva' => [
                'trasladado_16'      => $iva16_trasl,
                'trasladado_0'       => $iva0_trasl,
                'total_trasladado'   => $iva16_trasl + $iva0_trasl,
                'acreditable_16'     => $iva16_acred,
                'acreditable_0'      => $iva0_acred,
                'total_acreditable'  => $iva16_acred + $iva0_acred,
                'retenido_clientes'  => $ivaRetClientes,
                'retenido_proveed'   => $ivaRetProveed,
                'neto'               => $ivaNeto,
                'posicion'           => $ivaNeto >= 0 ? 'a_pagar' : 'a_favor',
            ],
            'isr' => [
                'ingresos_acum'      => $ingresosAcum,
                'deducciones'        => $deducciones,
                'utilidad'           => $utilidad,
                'isr_estimado_30'    => $utilidad * 0.30,
                'isr_retenido'       => $isrRetClientes,
                'isr_neto'           => max(0, $utilidad * 0.30 - $isrRetClientes),
            ],
            'nota' => 'Estimación base devengado para persona moral (30%). No incluye pérdidas de ejercicios anteriores ni pagos provisionales previos. Consulte a su contador para la determinación definitiva.',
        ];
    }

    private function computarConciliacion(array $emitidas): array
    {
        // ppd_cubierto ya viene resuelto desde normalizar() via el campo @pagos del backend
        $ppdVig = array_values(array_filter($emitidas, fn($d) =>
            $d['tipo'] === 'I' && $d['metodoPago'] === 'PPD' && $d['status'] === 'Vigente'
        ));
        $pueVig = array_values(array_filter($emitidas, fn($d) =>
            $d['tipo'] === 'I' && $d['metodoPago'] === 'PUE' && $d['status'] === 'Vigente'
        ));

        $ppd_cubiertos = array_values(array_filter($ppdVig, fn($d) => $d['ppd_cubierto'] === true));
        $ppd_sin       = array_values(array_filter($ppdVig, fn($d) => $d['ppd_cubierto'] === false));

        return [
            'pue_count'            => count($pueVig),
            'pue_monto'            => array_sum(array_column($pueVig, 'total')),
            'ppd_count'            => count($ppdVig),
            'ppd_monto'            => array_sum(array_column($ppdVig, 'total')),
            'ppd_cubiertos'        => count($ppd_cubiertos),
            'ppd_monto_cub'        => array_sum(array_column($ppd_cubiertos, 'total')),
            'ppd_sin'              => count($ppd_sin),
            'ppd_monto_sin'        => array_sum(array_column($ppd_sin, 'total')),
            // cobrado_complementos = monto total de las facturas PPD ya cubiertas
            'cobrado_complementos' => array_sum(array_column($ppd_cubiertos, 'total')),
            'pendiente_cobrar'     => array_sum(array_column($ppd_sin, 'total')),
            'detalle_sin'          => array_slice($ppd_sin, 0, 10),
        ];
    }

    private function computarConcentracion(array $emitidas, array $recibidas): array
    {
        // Top 5 clientes
        $rfcsGenericos = ['XAXX010101000', 'XEXX010101000'];
        $eI = array_filter($emitidas, fn($d) => $d['tipo'] === 'I' && $d['status'] === 'Vigente');
        $totalE = array_sum(array_column($eI, 'total'));
        $clientes = [];
        foreach ($eI as $d) {
            $rfc = strtoupper(trim($d['rfcReceptor'] ?? '')) ?: 'SIN-RFC';
            // Para RFC genérico, agrupar por nombre del receptor en lugar del RFC
            $key = in_array($rfc, $rfcsGenericos)
                ? ($rfc . '||' . strtoupper(trim($d['nombreReceptor'] ?? 'SIN-NOMBRE')))
                : $rfc;
            $clientes[$key]['rfc']    = $rfc;
            $clientes[$key]['nombre'] = $clientes[$key]['nombre'] ?? ($d['nombreReceptor'] ?: $rfc);
            $clientes[$key]['count']  = ($clientes[$key]['count'] ?? 0) + 1;
            $clientes[$key]['total']  = ($clientes[$key]['total'] ?? 0) + $d['total'];
        }
        usort($clientes, fn($a, $b) => $b['total'] <=> $a['total']);
        $topClientes = array_slice(array_values($clientes), 0, 5);
        foreach ($topClientes as &$c) {
            $c['pct'] = $totalE > 0 ? round($c['total'] / $totalE * 100, 1) : 0;
        }

        // Top 5 proveedores
        $rI = array_filter($recibidas, fn($d) => $d['tipo'] === 'I' && $d['status'] === 'Vigente');
        $totalR = array_sum(array_column($rI, 'total'));
        $proveedores = [];
        foreach ($rI as $d) {
            $rfc = $d['rfcEmisor'] ?: 'SIN-RFC';
            $proveedores[$rfc]['rfc']    = $rfc;
            $proveedores[$rfc]['nombre'] = $proveedores[$rfc]['nombre'] ?? $d['nombreEmisor'];
            $proveedores[$rfc]['count']  = ($proveedores[$rfc]['count'] ?? 0) + 1;
            $proveedores[$rfc]['total']  = ($proveedores[$rfc]['total'] ?? 0) + $d['total'];
        }
        usort($proveedores, fn($a, $b) => $b['total'] <=> $a['total']);
        $topProveedores = array_slice(array_values($proveedores), 0, 5);
        foreach ($topProveedores as &$p) {
            $p['pct'] = $totalR > 0 ? round($p['total'] / $totalR * 100, 1) : 0;
        }

        return [
            'clientes'        => $topClientes,
            'total_clientes'  => $totalE,
            'proveedores'     => $topProveedores,
            'total_proveed'   => $totalR,
        ];
    }

    private function generarChecklist(array $riesgo, array $simulacion, array $conciliacion): array
    {
        $items = [];

        // Basado en alertas activas
        $codigos = array_column($riesgo['alertas'], 'codigo');

        $items[] = [
            'ok'     => !in_array('PPD-001', $codigos) && !in_array('PPD-002', $codigos),
            'accion' => 'Emitir complementos de pago de todas las facturas PPD cobradas en el periodo.',
            'nivel'  => 'alto',
        ];
        $items[] = [
            'ok'     => $conciliacion['ppd_sin'] === 0,
            'accion' => 'Verificar facturas PPD sin complemento: ' . $conciliacion['ppd_sin'] . ' pendiente(s) ($' . number_format($conciliacion['ppd_monto_sin'], 0) . ').',
            'nivel'  => 'alto',
        ];
        $items[] = [
            'ok'     => !in_array('CANC-001', $codigos),
            'accion' => 'Documentar motivo de cancelaciones (tasa alta detectada). Preparar expediente de materialidad.',
            'nivel'  => 'alto',
        ];
        $items[] = [
            'ok'     => !in_array('DUP-001', $codigos),
            'accion' => 'Revisar y cancelar posibles facturas duplicadas antes de declarar.',
            'nivel'  => 'medio',
        ];
        $items[] = [
            'ok'     => !in_array('MET-001', $codigos),
            'accion' => 'Corregir facturas con inconsistencia método/forma de pago (PPD + Efectivo).',
            'nivel'  => 'medio',
        ];
        $items[] = [
            'ok'     => !in_array('DEDU-001', $codigos),
            'accion' => 'Solicitar complementos de pago a proveedores con facturas PPD sin soporte.',
            'nivel'  => 'medio',
        ];
        $items[] = [
            'ok'     => true,  // Always remind
            'accion' => sprintf(
                'Verificar proveedores principales en lista 69-B del SAT (sat.gob.mx/cs). IVA acreditable estimado: $%s.',
                number_format($simulacion['iva']['total_acreditable'], 0)
            ),
            'nivel'  => 'medio',
        ];
        $items[] = [
            'ok'     => true,
            'accion' => sprintf(
                'Calcular y enterar IVA mensual. Estimación base devengado: $%s (%s).',
                number_format(abs($simulacion['iva']['neto']), 0),
                $simulacion['iva']['posicion'] === 'a_pagar' ? 'A PAGAR al SAT' : 'A FAVOR del contribuyente'
            ),
            'nivel'  => 'bajo',
        ];
        $items[] = [
            'ok'     => true,
            'accion' => sprintf(
                'Calcular pago provisional ISR. Utilidad estimada: $%s → ISR est. $%s (tasa 30%%).',
                number_format($simulacion['isr']['utilidad'], 0),
                number_format($simulacion['isr']['isr_estimado_30'], 0)
            ),
            'nivel'  => 'bajo',
        ];
        $items[] = [
            'ok'     => true,
            'accion' => 'Cruzar información con DIOT (proveedores). Reportar IVA pagado a cada proveedor.',
            'nivel'  => 'bajo',
        ];

        return $items;
    }
}

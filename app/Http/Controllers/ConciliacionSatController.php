<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Carbon\Carbon;
use App\Models\Empresa;
use App\Models\Emitida;
use App\Models\EmitidaMetadata;
use App\Models\Recibida;
use App\Models\RecibidaMetadata;
use MongoDB\BSON\Regex as BsonRegex;

class ConciliacionSatController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'active']);
        $this->middleware('permission:conciliacion-sat');
    }

    // -----------------------------------------------------------------------
    // FORMULARIO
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

        $hoy = Carbon::now();
        $ayer = $hoy->copy()->subDay();
        $fi  = ($hoy->day > 15)
            ? $hoy->copy()->startOfMonth()->toDateString()
            : $hoy->copy()->subMonthNoOverflow()->startOfMonth()->toDateString();
        $ff  = $ayer->toDateString();

        $resumenEmpresas = [];
        $fiTime = $fi . 'T00:00:00';
        $ffTime = $ff . 'T23:59:59';

        foreach ($empresasDisponibles as $empresa) {
            $rfc = $empresa->rfc;

            Config::set('database.connections.mongodb.database', $rfc);
            app('db')->purge('mongodb');

            $xmlEmit = Emitida::where([
                'comprobante.cfdi:emisor.@rfc' => $rfc,
                'comprobante.@fecha'           => ['$gte' => $fiTime, '$lte' => $ffTime],
            ])->count();

            $metaEmit = EmitidaMetadata::where([
                'RfcEmisor'    => $rfc,
                'FechaEmision' => ['$gte' => $fi, '$lte' => $ffTime],
            ])->count();

            $xmlRec = Recibida::where([
                'comprobante.cfdi:receptor.@rfc' => $rfc,
                'comprobante.@fecha'             => ['$gte' => $fiTime, '$lte' => $ffTime],
                '@estadosat'                     => ['$not' => new BsonRegex('cancel', 'i')],
            ])->count();

            $metaRec = RecibidaMetadata::where([
                'RfcReceptor'  => $rfc,
                'FechaEmision' => ['$gte' => $fi, '$lte' => $ffTime],
                'Estatus'      => ['$not' => new BsonRegex('cancel', 'i')],
            ])->count();

            // Fecha del CFDI emitido y recibido más reciente del período (XML o Metadata)
            $ultimoXmlEmit = $xmlEmit > 0 ? Emitida::where([
                'comprobante.cfdi:emisor.@rfc' => $rfc,
                'comprobante.@fecha'           => ['$gte' => $fiTime, '$lte' => $ffTime],
            ])->orderBy('comprobante.@fecha', 'desc')->first(['comprobante.@fecha'])?->comprobante['@fecha'] ?? null : null;

            $ultimoMetaEmit = $metaEmit > 0 ? EmitidaMetadata::where([
                'RfcEmisor'    => $rfc,
                'FechaEmision' => ['$gte' => $fi, '$lte' => $ffTime],
            ])->orderBy('FechaEmision', 'desc')->first(['FechaEmision'])?->FechaEmision : null;

            $ultimoXmlRec = $xmlRec > 0 ? Recibida::where([
                'comprobante.cfdi:receptor.@rfc' => $rfc,
                'comprobante.@fecha'             => ['$gte' => $fiTime, '$lte' => $ffTime],
                '@estadosat'                     => ['$not' => new BsonRegex('cancel', 'i')],
            ])->orderBy('comprobante.@fecha', 'desc')->first(['comprobante.@fecha'])?->comprobante['@fecha'] ?? null : null;

            $ultimoMetaRec = $metaRec > 0 ? RecibidaMetadata::where([
                'RfcReceptor'  => $rfc,
                'FechaEmision' => ['$gte' => $fi, '$lte' => $ffTime],
                'Estatus'      => ['$not' => new BsonRegex('cancel', 'i')],
            ])->orderBy('FechaEmision', 'desc')->first(['FechaEmision'])?->FechaEmision : null;

            $masReciente = fn(...$fechas) => collect($fechas)->filter()->map(fn($f) => Carbon::parse($f))->max();

            $diffEmit = abs($xmlEmit - $metaEmit);
            $diffRec  = abs($xmlRec  - $metaRec);

            $maxEmit   = max($xmlEmit, $metaEmit, 1);
            $maxRec    = max($xmlRec,  $metaRec,  1);
            $pctDifEmit = round($diffEmit / $maxEmit * 100, 1);
            $pctDifRec  = round($diffRec  / $maxRec  * 100, 1);

            $estadoEmit = $diffEmit === 0 ? 'ok' : ($pctDifEmit <= 5 ? 'warn' : 'alert');
            $estadoRec  = $diffRec === 0 ? 'ok' : ($pctDifRec  <= 5 ? 'warn' : 'alert');

            $estadoGeneral = ($estadoEmit === 'alert' || $estadoRec === 'alert') ? 'alert'
                           : (($estadoEmit === 'warn'  || $estadoRec === 'warn')  ? 'warn'  : 'ok');

            $resumenEmpresas[] = [
                'rfc'          => $rfc,
                'razonsocial'  => $empresa->razonsocial,
                'xmlEmit'      => $xmlEmit,
                'metaEmit'     => $metaEmit,
                'xmlRec'       => $xmlRec,
                'metaRec'      => $metaRec,
                'diffEmit'     => $diffEmit,
                'diffRec'      => $diffRec,
                'estadoEmit'   => $estadoEmit,
                'estadoRec'    => $estadoRec,
                'estadoGeneral'=> $estadoGeneral,
                'ultimoEmit'   => $masReciente($ultimoXmlEmit, $ultimoMetaEmit),
                'ultimoRec'    => $masReciente($ultimoXmlRec, $ultimoMetaRec),
            ];
        }

        usort($resumenEmpresas, function ($a, $b) {
            $ord = ['alert' => 0, 'warn' => 1, 'ok' => 2];
            return $ord[$a['estadoGeneral']] <=> $ord[$b['estadoGeneral']];
        });

        $totalAlertas = collect($resumenEmpresas)->where('estadoGeneral', 'alert')->count();
        $totalWarns   = collect($resumenEmpresas)->where('estadoGeneral', 'warn')->count();

        return view('conciliacion-sat.report', compact(
            'empresasDisponibles', 'resumenEmpresas', 'fi', 'ff', 'totalAlertas', 'totalWarns'
        ));
    }

    // -----------------------------------------------------------------------
    // DASHBOARD
    // -----------------------------------------------------------------------

    public function viewDashboard(Request $request)
    {
        set_time_limit(600);
        ini_set('memory_limit', '512M');

        $request->validate([
            'rfc'           => 'required|string',
            'fecha_inicial' => 'required|date',
            'fecha_final'   => 'required|date|after_or_equal:fecha_inicial',
            'tipo'          => 'required|in:emitidas,recibidas,ambas',
        ]);

        $rfc  = strtoupper(trim($request->rfc));
        $fi   = Carbon::parse($request->fecha_inicial)->toDateString();
        $ff   = Carbon::parse($request->fecha_final)->toDateString();
        $tipo = $request->tipo;

        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        $resultadoEmitidas  = ($tipo === 'ambas' || $tipo === 'emitidas')
            ? $this->conciliar($rfc, $fi, $ff, 'emitidas')
            : $this->resultadoVacio();

        $resultadoRecibidas = ($tipo === 'ambas' || $tipo === 'recibidas')
            ? $this->conciliar($rfc, $fi, $ff, 'recibidas')
            : $this->resultadoVacio();

        $resumen = $this->calcularResumen($resultadoEmitidas, $resultadoRecibidas);

        return view('conciliacion-sat.dashboard', compact(
            'rfc', 'fi', 'ff', 'tipo',
            'resultadoEmitidas', 'resultadoRecibidas', 'resumen'
        ));
    }

    // -----------------------------------------------------------------------
    // LÓGICA PRINCIPAL DE CONCILIACIÓN
    // -----------------------------------------------------------------------

    /**
     * Concilia XMLs vs Metadata para un tipo (emitidas|recibidas).
     * Retorna arrays indexados por UUID para acceso O(1).
     */
    private function conciliar(string $rfc, string $fi, string $ff, string $tipo): array
    {
        // ── 1. Cargar XMLs ────────────────────────────────────────────────
        [$xmlModel, $metaModel, $rfcFiltro] = $tipo === 'emitidas'
            ? [new Emitida, new EmitidaMetadata, ['comprobante.cfdi:emisor.@rfc' => $rfc]]
            : [new Recibida, new RecibidaMetadata, ['comprobante.cfdi:receptor.@rfc' => $rfc]];

        $xmlCursor = $xmlModel::where(array_merge($rfcFiltro, [
            'comprobante.@fecha' => [
                '$gte' => $fi . 'T00:00:00',
                '$lte' => $ff . 'T23:59:59',
            ],
        ]))->select([
            '_id',
            'comprobante.@fecha', 'comprobante.@total',
            'comprobante.@tipodecomprobante', 'comprobante.@metodopago', 'comprobante.@formapago',
            'comprobante.@serie', 'comprobante.@folio',
            'comprobante.cfdi:emisor.@rfc', 'comprobante.cfdi:emisor.@nombre',
            'comprobante.cfdi:receptor.@rfc', 'comprobante.cfdi:receptor.@nombre',
            'comprobante.cfdi:conceptos',
            'comprobante.cfdi:complemento',
            '@estadosat', '@fechadecancelacion',
        ])->cursor();

        // ── 2. Indexar XMLs ───────────────────────────────────────────────
        $xmlIndex = [];
        foreach ($xmlCursor as $doc) {
            $comp = (array)($doc->comprobante ?? []);
            $uuid = strtolower((string)$doc->_id);
            if (!$uuid) continue;

            $tipoComp = strtoupper($comp['@tipodecomprobante'] ?? '');

            // Monto real — complementos de pago suman el @monto de cada nodo pago
            $total = (float)($comp['@total'] ?? 0);
            if ($tipoComp === 'P') {
                $complemento = (array)($comp['cfdi:complemento'] ?? []);
                $pagosNode   = $complemento['pago10:pagos']['pago10:pago']
                            ?? $complemento['pago20:pagos']['pago20:pago']
                            ?? null;
                if ($pagosNode !== null) {
                    $pagosArr = isset($pagosNode['@monto'])
                        ? [(array)$pagosNode]
                        : array_map(fn($p) => (array)$p, (array)$pagosNode);
                    $total = array_sum(array_column($pagosArr, '@monto'));
                }
            }

            // Primer concepto
            $conceptoNode = $comp['cfdi:conceptos']['cfdi:concepto'] ?? [];
            if (is_array($conceptoNode) && isset($conceptoNode['@descripcion'])) {
                $primerConcepto = $conceptoNode['@descripcion'];
            } elseif (is_array($conceptoNode) && count($conceptoNode) > 0) {
                $primerConcepto = ((array)($conceptoNode[0] ?? []))['@descripcion'] ?? '';
            } else {
                $primerConcepto = '';
            }

            $serie = $comp['@serie'] ?? '';
            $folio = $comp['@folio'] ?? '';

            $xmlIndex[$uuid] = [
                'uuid'            => $uuid,
                'fecha'           => substr($comp['@fecha'] ?? '', 0, 10),
                'total'           => $total,
                'rfcEmisor'       => strtoupper($comp['cfdi:emisor']['@rfc']   ?? ($comp['cfdi:emisor.@rfc']   ?? '')),
                'nombreEmisor'    => $comp['cfdi:emisor']['@nombre'] ?? ($comp['cfdi:emisor.@nombre'] ?? ''),
                'rfcReceptor'     => strtoupper($comp['cfdi:receptor']['@rfc'] ?? ($comp['cfdi:receptor.@rfc'] ?? '')),
                'nombreReceptor'  => $comp['cfdi:receptor']['@nombre'] ?? ($comp['cfdi:receptor.@nombre'] ?? ''),
                'tipoComprobante' => $tipoComp,
                'metodoPago'      => strtoupper($comp['@metodopago'] ?? ''),
                'formaPago'       => $comp['@formapago'] ?? '',
                'serieFolio'      => trim($serie . ($folio !== '' ? '-' . $folio : ''), '-'),
                'concepto'        => mb_strimwidth($primerConcepto, 0, 80, '…'),
                'estatusXml'      => strtolower($doc['@estadosat'] ?? 'vigente') === 'cancelado' ? 'Cancelado' : 'Vigente',
                'fechaCancelXml'  => substr($doc['@fechadecancelacion'] ?? '', 0, 10),
            ];
        }

        // ── 3. Cargar Metadata ────────────────────────────────────────────
        $metaFiltro = $tipo === 'emitidas'
            ? ['RfcEmisor' => $rfc]
            : ['RfcReceptor' => $rfc];

        $metaCursor = $metaModel::where(array_merge($metaFiltro, [
            'FechaEmision' => ['$gte' => $fi, '$lte' => $ff . 'T23:59:59'],
        ]))->select([
            '_id', 'RfcEmisor', 'NombreEmisor', 'RfcReceptor', 'NombreReceptor',
            'FechaEmision', 'Monto', 'Estatus', 'FechaCancelacion', 'EfectoComprobante',
        ])->cursor();

        // ── 4. Indexar Metadata ───────────────────────────────────────────
        $metaIndex = [];
        foreach ($metaCursor as $meta) {
            $uuid = strtolower((string)$meta->_id);
            if (!$uuid) continue;

            $metaIndex[$uuid] = [
                'uuid'            => $uuid,
                'fecha'           => substr($meta->FechaEmision ?? '', 0, 10),
                'total'           => (float)($meta->Monto ?? 0),
                'rfcEmisor'       => strtoupper($meta->RfcEmisor  ?? ''),
                'rfcReceptor'     => strtoupper($meta->RfcReceptor ?? ''),
                'nombreEmisor'    => $meta->NombreEmisor  ?? '',
                'nombreReceptor'  => $meta->NombreReceptor ?? '',
                'tipoComprobante' => strtoupper($meta->EfectoComprobante ?? ''),
                'estatusMeta'     => str_contains(strtolower($meta->Estatus ?? ''), 'cancel') ? 'Cancelado' : 'Vigente',
                'fechaCancelMeta' => substr($meta->FechaCancelacion ?? '', 0, 10),
            ];
        }

        // ── 5. Cruzar ─────────────────────────────────────────────────────
        $conciliados     = [];
        $soloenXml       = [];
        $soloenMeta      = [];
        $conDiferencias  = [];
        $porMes          = [];
        $tiposDiferencia = ['monto' => 0, 'estatus' => 0, 'fecha' => 0, 'rfc' => 0];

        $uuidsVistos = array_unique(array_merge(array_keys($xmlIndex), array_keys($metaIndex)));

        foreach ($uuidsVistos as $uuid) {
            $xml  = $xmlIndex[$uuid]  ?? null;
            $meta = $metaIndex[$uuid] ?? null;

            if ($xml && !$meta) {
                $soloenXml[] = $xml;
                continue;
            }
            if ($meta && !$xml) {
                $soloenMeta[] = $meta;
                continue;
            }

            // Ambos existen — detectar diferencias
            $diffs = [];

            // Complementos de pago: Metadata siempre reporta Monto=0 — omitir comparación de monto
            if ($xml['tipoComprobante'] !== 'P') {
                $deltaTotal = abs($xml['total'] - $meta['total']);
                if ($deltaTotal > 0.10) {
                    $diffs['monto'] = ['xml' => $xml['total'], 'meta' => $meta['total'], 'delta' => $deltaTotal];
                    $tiposDiferencia['monto']++;
                }
            }
            if ($xml['estatusXml'] !== $meta['estatusMeta']) {
                $diffs['estatus'] = ['xml' => $xml['estatusXml'], 'meta' => $meta['estatusMeta']];
                $tiposDiferencia['estatus']++;
            }
            if ($xml['fecha'] && $meta['fecha'] && $xml['fecha'] !== $meta['fecha']) {
                $diffs['fecha'] = ['xml' => $xml['fecha'], 'meta' => $meta['fecha']];
                $tiposDiferencia['fecha']++;
            }
            if ($xml['rfcEmisor'] && $meta['rfcEmisor'] && $xml['rfcEmisor'] !== $meta['rfcEmisor']) {
                $diffs['rfcEmisor'] = ['xml' => $xml['rfcEmisor'], 'meta' => $meta['rfcEmisor']];
                $tiposDiferencia['rfc']++;
            }
            if ($xml['rfcReceptor'] && $meta['rfcReceptor'] && $xml['rfcReceptor'] !== $meta['rfcReceptor']) {
                $diffs['rfcReceptor'] = ['xml' => $xml['rfcReceptor'], 'meta' => $meta['rfcReceptor']];
                $tiposDiferencia['rfc']++;
            }

            $registro = array_merge($xml, [
                'estatusMeta'     => $meta['estatusMeta'],
                'totalMeta'       => $meta['total'],
                'fechaMeta'       => $meta['fecha'],
                'diferencias'     => $diffs,
            ]);

            if (empty($diffs)) {
                $conciliados[] = $registro;
            } else {
                $conDiferencias[] = $registro;
            }

            // Acumular por mes
            $mes = substr($xml['fecha'], 0, 7);
            if ($mes) {
                $porMes[$mes] ??= ['xml' => 0, 'meta' => 0, 'conciliados' => 0, 'diferencias' => 0];
                $porMes[$mes]['xml']++;
                $porMes[$mes]['meta']++;
                if (empty($diffs)) $porMes[$mes]['conciliados']++;
                else               $porMes[$mes]['diferencias']++;
            }
        }

        // Acumular solo-xml y solo-meta en porMes
        foreach ($soloenXml as $d) {
            $mes = substr($d['fecha'], 0, 7);
            if ($mes) { $porMes[$mes] ??= ['xml' => 0, 'meta' => 0, 'conciliados' => 0, 'diferencias' => 0]; $porMes[$mes]['xml']++; }
        }
        foreach ($soloenMeta as $d) {
            $mes = substr($d['fecha'], 0, 7);
            if ($mes) { $porMes[$mes] ??= ['xml' => 0, 'meta' => 0, 'conciliados' => 0, 'diferencias' => 0]; $porMes[$mes]['meta']++; }
        }

        ksort($porMes);

        $totalXml  = count($xmlIndex);
        $totalMeta = count($metaIndex);
        $pctConc   = ($totalXml + $totalMeta) > 0
            ? round(count($conciliados) * 2 / ($totalXml + $totalMeta) * 100, 1)
            : 100;

        return compact(
            'totalXml', 'totalMeta',
            'conciliados', 'conDiferencias', 'soloenXml', 'soloenMeta',
            'porMes', 'tiposDiferencia', 'pctConc'
        );
    }

    private function resultadoVacio(): array
    {
        return [
            'totalXml' => 0, 'totalMeta' => 0, 'pctConc' => 100,
            'conciliados' => [], 'conDiferencias' => [], 'soloenXml' => [], 'soloenMeta' => [],
            'porMes' => [], 'tiposDiferencia' => ['monto' => 0, 'estatus' => 0, 'fecha' => 0, 'rfc' => 0],
        ];
    }

    private function calcularResumen(array $emit, array $rec): array
    {
        return [
            'totalXmlEmitidas'      => $emit['totalXml'],
            'totalMetaEmitidas'     => $emit['totalMeta'],
            'totalXmlRecibidas'     => $rec['totalXml'],
            'totalMetaRecibidas'    => $rec['totalMeta'],
            'conciliadosEmitidas'   => count($emit['conciliados']),
            'conciliadosRecibidas'  => count($rec['conciliados']),
            'difEmitidas'           => count($emit['conDiferencias']),
            'difRecibidas'          => count($rec['conDiferencias']),
            'soloXmlEmitidas'       => count($emit['soloenXml']),
            'soloXmlRecibidas'      => count($rec['soloenXml']),
            'soloMetaEmitidas'      => count($emit['soloenMeta']),
            'soloMetaRecibidas'     => count($rec['soloenMeta']),
            'pctEmitidas'           => $emit['pctConc'],
            'pctRecibidas'          => $rec['pctConc'],
        ];
    }
}

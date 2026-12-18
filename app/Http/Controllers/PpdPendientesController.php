<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Carbon\Carbon;
use App\Models\Recibida;
use App\Models\Empresa;
use App\Exports\PpdPendientesExport;
use Maatwebsite\Excel\Facades\Excel;

class PpdPendientesController extends Controller
{
    // -----------------------------------------------------------------------
    // Estatus de factura
    // -----------------------------------------------------------------------
    const LIQUIDADO     = 'Liquidado';
    const PARCIAL       = 'Parcialmente Pagado';
    const PENDIENTE     = 'Pendiente';
    const INCONSISTENTE = 'Inconsistente';

    // Buckets de antigüedad
    const BUCKET_0_30   = '0-30 días';
    const BUCKET_31_60  = '31-60 días';
    const BUCKET_61_90  = '61-90 días';
    const BUCKET_90_MAS = '+90 días';

    public function __construct()
    {
        $this->middleware(['auth', 'active']);
        $this->middleware('permission:ppd-pendientes');
    }

    // -----------------------------------------------------------------------
    // Formulario de parámetros
    // -----------------------------------------------------------------------

    public function showReport()
    {
        $empresasDisponibles = $this->getEmpresasAccesibles();

        return view('ppd-pendientes.report', compact('empresasDisponibles'));
    }

    // -----------------------------------------------------------------------
    // Dashboard multiempresa
    // -----------------------------------------------------------------------

    public function viewDashboard(Request $request)
    {
        ini_set('memory_limit', '512M');
        set_time_limit(300);

        $request->validate([
            'fecha_inicial'  => 'required|date',
            'fecha_final'    => 'required|date|after_or_equal:fecha_inicial',
            'umbral_dias'    => 'required|integer|in:30,60,90',
        ]);

        $fi           = Carbon::parse($request->fecha_inicial)->toDateString();
        $ff           = Carbon::parse($request->fecha_final)->toDateString();
        $umbralDias   = (int) $request->umbral_dias;
        $soloPendientes = $request->boolean('solo_pendientes', false);

        // Empresas seleccionadas
        $todasEmpresas = $this->getEmpresasAccesibles();
        $rfcsSeleccionados = $request->input('empresas', []);

        if (empty($rfcsSeleccionados) || in_array('todas', $rfcsSeleccionados)) {
            $empresasAnalizar = $todasEmpresas;
        } else {
            $empresasAnalizar = $todasEmpresas->filter(
                fn($e) => in_array(strtoupper($e->rfc), array_map('strtoupper', $rfcsSeleccionados))
            )->values();
        }

        if ($empresasAnalizar->isEmpty()) {
            return back()->withErrors(['empresas' => 'No hay empresas disponibles para analizar.']);
        }

        // ----------------------------------------------------------------
        // Procesar cada empresa y acumular facturas
        // ----------------------------------------------------------------
        $todasFacturas = [];

        foreach ($empresasAnalizar as $empresa) {
            $rfc = strtoupper($empresa->rfc);

            foreach ($this->obtenerFacturasPPD($rfc, $fi, $ff) as $factura) {
                $row = $this->normalizarFactura($factura, $empresa);
                if ($soloPendientes && $row['estatus'] === self::LIQUIDADO) {
                    continue;
                }
                $todasFacturas[] = $row;
            }
        }

        // ----------------------------------------------------------------
        // Estadísticas globales y por proveedor
        // ----------------------------------------------------------------
        $resumenGlobal    = $this->computarResumenGlobal($todasFacturas, $umbralDias);
        $porProveedor     = $this->agruparPorProveedor($todasFacturas);
        $porEmpresa       = $this->agruparPorEmpresa($todasFacturas);
        $rankingProveedores = $this->rankingProveedores($porProveedor);
        $distribucionAging  = $this->calcularDistribucionAging($todasFacturas);

        // Top 10 proveedores críticos (mayor monto pendiente)
        $topProveedores = array_slice($rankingProveedores, 0, 10);

        // Guardar parámetros en sesión para la exportación
        session([
            'ppd_pendientes_params' => [
                'fi'           => $fi,
                'ff'           => $ff,
                'umbral_dias'  => $umbralDias,
                'empresas'     => $empresasAnalizar->pluck('razonsocial', 'rfc')->toArray(),
            ],
        ]);

        return view('ppd-pendientes.dashboard', compact(
            'fi', 'ff', 'umbralDias', 'soloPendientes',
            'empresasAnalizar',
            'todasFacturas',
            'resumenGlobal',
            'porProveedor',
            'porEmpresa',
            'rankingProveedores',
            'topProveedores',
            'distribucionAging'
        ));
    }

    // -----------------------------------------------------------------------
    // Exportación a Excel
    // -----------------------------------------------------------------------

    public function exportarExcel(Request $request)
    {
        ini_set('memory_limit', '512M');
        set_time_limit(300);

        $request->validate([
            'fecha_inicial'  => 'required|date',
            'fecha_final'    => 'required|date|after_or_equal:fecha_inicial',
            'umbral_dias'    => 'required|integer|in:30,60,90',
        ]);

        $fi          = Carbon::parse($request->fecha_inicial)->toDateString();
        $ff          = Carbon::parse($request->fecha_final)->toDateString();
        $umbralDias  = (int) $request->umbral_dias;
        $soloPendientes = $request->boolean('solo_pendientes', false);

        $todasEmpresas = $this->getEmpresasAccesibles();
        $rfcsSeleccionados = $request->input('empresas', []);

        if (empty($rfcsSeleccionados) || in_array('todas', $rfcsSeleccionados)) {
            $empresasAnalizar = $todasEmpresas;
        } else {
            $empresasAnalizar = $todasEmpresas->filter(
                fn($e) => in_array(strtoupper($e->rfc), array_map('strtoupper', $rfcsSeleccionados))
            )->values();
        }

        $todasFacturas = [];

        foreach ($empresasAnalizar as $empresa) {
            $rfc = strtoupper($empresa->rfc);

            foreach ($this->obtenerFacturasPPD($rfc, $fi, $ff) as $factura) {
                $row = $this->normalizarFactura($factura, $empresa);
                if ($soloPendientes && $row['estatus'] === self::LIQUIDADO) {
                    continue;
                }
                $todasFacturas[] = $row;
            }
        }

        $porProveedor = $this->agruparPorProveedor($todasFacturas);
        $porEmpresa   = $this->agruparPorEmpresa($todasFacturas);
        $resumenGlobal = $this->computarResumenGlobal($todasFacturas, $umbralDias);

        $nombreArchivo = 'PPD_Pendientes_' . $fi . '_al_' . $ff . '.xlsx';

        return Excel::download(
            new PpdPendientesExport($todasFacturas, $porProveedor, $porEmpresa, $resumenGlobal, $fi, $ff, $umbralDias),
            $nombreArchivo
        );
    }

    // -----------------------------------------------------------------------
    // Consultas MongoDB
    // -----------------------------------------------------------------------

    private function obtenerFacturasPPD(string $rfc, string $fi, string $ff)
    {
        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        return Recibida::where([
            'comprobante.cfdi:receptor.@rfc'        => $rfc,
            'comprobante.@tipodecomprobante'         => 'I',
            'comprobante.@metodopago'                => 'PPD',
            'comprobante.@fecha'                     => [
                '$gte' => $fi . 'T00:00:00',
                '$lte' => $ff . 'T23:59:59',
            ],
        ])->orderBy('comprobante.@fecha', 'asc')->cursor();
    }

    // -----------------------------------------------------------------------
    // Normalización de factura
    // -----------------------------------------------------------------------

    private function normalizarFactura($factura, $empresa): array
    {
        $comp     = (array) ($factura->comprobante ?? []);
        $emisor   = (array) ($comp['cfdi:emisor']   ?? []);

        $uuid         = strtolower((string) ($factura->_id ?? ''));
        $total        = (float) ($comp['@total']    ?? 0);
        $moneda       = $comp['@moneda']    ?? 'MXN';
        $tipoCambio   = (float) ($comp['@tipocambio'] ?? 1.0);
        $fechaEmision = substr($comp['@fecha'] ?? '', 0, 10);
        $estadoSat    = $factura->{'@estadosat'} ?? 'Vigente';

        // Campos pre-calculados por el proceso de verificación del backend
        $pagosFlag       = $factura->{'@pagos'} === true;
        $totalPagado     = isset($factura->{'@pagado'})     ? (float) $factura->{'@pagado'}     : 0.0;
        $diferenciaDoc   = isset($factura->{'@diferencia'}) ? (float) $factura->{'@diferencia'} : null;
        $ultimoPago      = $factura->{'@pagosultimo'} ?? null;
        $uuidsRelacionan = (array) ($factura->{'@uuidsquerelacionan'} ?? []);

        // Saldo pendiente: usar @diferencia si está disponible, sino total - @pagado
        if ($diferenciaDoc !== null) {
            $saldoPendiente = round($diferenciaDoc, 2);
            if (abs($saldoPendiente) < 0.01) $saldoPendiente = 0.0;
        } else {
            $saldoPendiente = round($total - $totalPagado, 2);
            if (abs($saldoPendiente) < 0.01) $saldoPendiente = 0.0;
        }

        // Determinar estatus
        $estatus = $this->determinarEstatus($total, $totalPagado, $saldoPendiente, $estadoSat, $pagosFlag);

        // Calcular días sin REP y bucket de antigüedad
        $diasSinRep = Carbon::parse($fechaEmision)->diffInDays(Carbon::now());
        $bucket     = $this->calcularBucket($diasSinRep);

        return [
            'uuid'             => $uuid,
            'empresa_rfc'      => strtoupper($empresa->rfc),
            'empresa_nombre'   => $empresa->razonsocial,
            'rfc_proveedor'    => strtoupper($emisor['@rfc'] ?? ''),
            'nombre_proveedor' => $emisor['@nombre'] ?? '',
            'fecha_emision'    => $fechaEmision,
            'moneda'           => $moneda,
            'tipo_cambio'      => $tipoCambio,
            'total'            => $total,
            'total_pagado'     => $totalPagado,
            'saldo_pendiente'  => max(0, $saldoPendiente),
            'estatus'          => $estatus,
            'estado_sat'       => $estadoSat,
            'dias_sin_rep'     => $diasSinRep,
            'bucket'           => $bucket,
            'ultimo_pago'      => $ultimoPago,
            'num_complementos' => count($uuidsRelacionan),
            'serie_folio'      => ($comp['@serie'] ?? '') . (($comp['@folio'] ?? '') !== '' ? '-' . $comp['@folio'] : ''),
            'forma_pago'       => $comp['@formapago'] ?? '',
        ];
    }

    private function determinarEstatus(
        float $total, float $totalPagado, float $saldoPendiente,
        string $estadoSat, bool $pagosFlag
    ): string {
        if (strtolower($estadoSat) === 'cancelado') {
            return self::LIQUIDADO;
        }
        if ($pagosFlag) {
            return self::LIQUIDADO;
        }
        if ($totalPagado > ($total + 0.10)) {
            return self::INCONSISTENTE;
        }
        if ($saldoPendiente <= 0.01) {
            return self::LIQUIDADO;
        }
        if ($totalPagado > 0.01) {
            return self::PARCIAL;
        }
        return self::PENDIENTE;
    }

    private function calcularBucket(int $dias): string
    {
        if ($dias <= 30)  return self::BUCKET_0_30;
        if ($dias <= 60)  return self::BUCKET_31_60;
        if ($dias <= 90)  return self::BUCKET_61_90;
        return self::BUCKET_90_MAS;
    }

    // -----------------------------------------------------------------------
    // Resumen global
    // -----------------------------------------------------------------------

    private function computarResumenGlobal(array $facturas, int $umbral): array
    {
        $totalFacturado = 0.0;
        $totalPagado    = 0.0;
        $totalPendiente = 0.0;
        $liquidados     = 0;
        $parciales      = 0;
        $pendientes     = 0;
        $inconsistentes = 0;
        $criticas       = 0; // pendientes que superan el umbral

        foreach ($facturas as $f) {
            if (strtolower($f['estado_sat']) === 'cancelado') {
                $liquidados++;
                continue;
            }
            $totalFacturado += $f['total'];
            $totalPagado    += $f['total_pagado'];
            $totalPendiente += $f['saldo_pendiente'];

            switch ($f['estatus']) {
                case self::LIQUIDADO:     $liquidados++;     break;
                case self::PARCIAL:       $parciales++;      break;
                case self::PENDIENTE:     $pendientes++;     break;
                case self::INCONSISTENTE: $inconsistentes++; break;
            }

            if (in_array($f['estatus'], [self::PENDIENTE, self::PARCIAL]) && $f['dias_sin_rep'] > $umbral) {
                $criticas++;
            }
        }

        $rfcProveedores = array_unique(array_column($facturas, 'rfc_proveedor'));
        $rfcEmpresas    = array_unique(array_column($facturas, 'empresa_rfc'));

        return [
            'total_facturas'   => count($facturas),
            'total_facturado'  => $totalFacturado,
            'total_pagado'     => $totalPagado,
            'total_pendiente'  => $totalPendiente,
            'liquidados'       => $liquidados,
            'parciales'        => $parciales,
            'pendientes'       => $pendientes,
            'inconsistentes'   => $inconsistentes,
            'criticas'         => $criticas,
            'num_proveedores'  => count($rfcProveedores),
            'num_empresas'     => count($rfcEmpresas),
        ];
    }

    // -----------------------------------------------------------------------
    // Agrupaciones
    // -----------------------------------------------------------------------

    private function agruparPorProveedor(array $facturas): array
    {
        $mapa = [];

        foreach ($facturas as $f) {
            $rfc = $f['rfc_proveedor'];
            if (!isset($mapa[$rfc])) {
                $mapa[$rfc] = [
                    'rfc_proveedor'     => $rfc,
                    'nombre_proveedor'  => $f['nombre_proveedor'],
                    'total_facturas'    => 0,
                    'facturas_pendientes' => 0,
                    'facturas_parciales'  => 0,
                    'facturas_liquidadas' => 0,
                    'monto_facturado'   => 0.0,
                    'monto_pendiente'   => 0.0,
                    'dias_pendiente'    => [],
                    'bucket_0_30'       => 0,
                    'bucket_31_60'      => 0,
                    'bucket_61_90'      => 0,
                    'bucket_90_mas'     => 0,
                    'empresas'          => [],
                ];
            }

            $mapa[$rfc]['total_facturas']++;
            $mapa[$rfc]['monto_facturado'] += $f['total'];
            $mapa[$rfc]['monto_pendiente'] += $f['saldo_pendiente'];

            if (!in_array($f['empresa_rfc'], $mapa[$rfc]['empresas'])) {
                $mapa[$rfc]['empresas'][] = $f['empresa_rfc'];
            }

            switch ($f['estatus']) {
                case self::PENDIENTE:
                    $mapa[$rfc]['facturas_pendientes']++;
                    $mapa[$rfc]['dias_pendiente'][] = $f['dias_sin_rep'];
                    $this->incrementarBucket($mapa[$rfc], $f['bucket']);
                    break;
                case self::PARCIAL:
                    $mapa[$rfc]['facturas_parciales']++;
                    $mapa[$rfc]['dias_pendiente'][] = $f['dias_sin_rep'];
                    $this->incrementarBucket($mapa[$rfc], $f['bucket']);
                    break;
                case self::LIQUIDADO:
                    $mapa[$rfc]['facturas_liquidadas']++;
                    break;
            }
        }

        // Calcular antigüedad promedio y número de empresas
        foreach ($mapa as &$prov) {
            $prov['antiguedad_promedio'] = !empty($prov['dias_pendiente'])
                ? round(array_sum($prov['dias_pendiente']) / count($prov['dias_pendiente']), 0)
                : 0;
            $prov['num_empresas'] = count($prov['empresas']);
            unset($prov['dias_pendiente']);
        }

        // Ordenar por monto pendiente descendente
        uasort($mapa, fn($a, $b) => $b['monto_pendiente'] <=> $a['monto_pendiente']);

        return array_values($mapa);
    }

    private function agruparPorEmpresa(array $facturas): array
    {
        $mapa = [];

        foreach ($facturas as $f) {
            $rfc = $f['empresa_rfc'];
            if (!isset($mapa[$rfc])) {
                $mapa[$rfc] = [
                    'empresa_rfc'         => $rfc,
                    'empresa_nombre'      => $f['empresa_nombre'],
                    'total_facturas'      => 0,
                    'facturas_pendientes' => 0,
                    'facturas_parciales'  => 0,
                    'facturas_liquidadas' => 0,
                    'monto_facturado'     => 0.0,
                    'monto_pendiente'     => 0.0,
                    'num_proveedores'     => 0,
                    'rfcs_proveedores'    => [],
                ];
            }

            $mapa[$rfc]['total_facturas']++;
            $mapa[$rfc]['monto_facturado'] += $f['total'];
            $mapa[$rfc]['monto_pendiente'] += $f['saldo_pendiente'];

            if (!in_array($f['rfc_proveedor'], $mapa[$rfc]['rfcs_proveedores'])) {
                $mapa[$rfc]['rfcs_proveedores'][] = $f['rfc_proveedor'];
            }

            switch ($f['estatus']) {
                case self::PENDIENTE: $mapa[$rfc]['facturas_pendientes']++; break;
                case self::PARCIAL:   $mapa[$rfc]['facturas_parciales']++;  break;
                case self::LIQUIDADO: $mapa[$rfc]['facturas_liquidadas']++; break;
            }
        }

        foreach ($mapa as &$emp) {
            $emp['num_proveedores'] = count($emp['rfcs_proveedores']);
            unset($emp['rfcs_proveedores']);
        }

        uasort($mapa, fn($a, $b) => $b['monto_pendiente'] <=> $a['monto_pendiente']);

        return array_values($mapa);
    }

    private function rankingProveedores(array $porProveedor): array
    {
        // Ya viene ordenado por monto_pendiente desc desde agruparPorProveedor
        return $porProveedor;
    }

    private function calcularDistribucionAging(array $facturas): array
    {
        $dist = [
            self::BUCKET_0_30   => ['facturas' => 0, 'monto' => 0.0],
            self::BUCKET_31_60  => ['facturas' => 0, 'monto' => 0.0],
            self::BUCKET_61_90  => ['facturas' => 0, 'monto' => 0.0],
            self::BUCKET_90_MAS => ['facturas' => 0, 'monto' => 0.0],
        ];

        foreach ($facturas as $f) {
            if (!in_array($f['estatus'], [self::PENDIENTE, self::PARCIAL])) continue;
            $b = $f['bucket'];
            if (!isset($dist[$b])) continue;
            $dist[$b]['facturas']++;
            $dist[$b]['monto'] += $f['saldo_pendiente'];
        }

        return $dist;
    }

    private function incrementarBucket(array &$prov, string $bucket): void
    {
        switch ($bucket) {
            case self::BUCKET_0_30:   $prov['bucket_0_30']++;   break;
            case self::BUCKET_31_60:  $prov['bucket_31_60']++;  break;
            case self::BUCKET_61_90:  $prov['bucket_61_90']++;  break;
            case self::BUCKET_90_MAS: $prov['bucket_90_mas']++; break;
        }
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function getEmpresasAccesibles()
    {
        return auth()->user()
            ->sucursales()
            ->with('empresa')
            ->get()
            ->filter(fn($s) => $s->empresa !== null)
            ->map(fn($s) => $s->empresa)
            ->unique('id')
            ->sortBy('razonsocial')
            ->values();
    }
}

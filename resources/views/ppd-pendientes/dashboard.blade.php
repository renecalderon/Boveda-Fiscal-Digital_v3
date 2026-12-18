@extends('layouts.app')

@section('features')
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-responsive/css/responsive.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-buttons/css/buttons.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/chart.js/Chart.min.css') }}">
    <style>
        .badge-liquidado     { background-color: #28a745; color:#fff; }
        .badge-parcial       { background-color: #ffc107; color:#212529; }
        .badge-pendiente     { background-color: #dc3545; color:#fff; }
        .badge-inconsistente { background-color: #343a40; color:#fff; }
        .table-sm th, .table-sm td { padding:0.3rem !important; font-size:0.78rem !important; white-space:nowrap !important; }
        .dt-buttons { margin-bottom: 0.5rem !important; }
        .card-kpi .inner h3 { font-size: 1.6rem; font-weight: 700; }
        .rank-badge { display:inline-block; width:24px; height:24px; border-radius:50%; line-height:24px;
                      text-align:center; font-size:0.72rem; font-weight:700; }
        .rank-1 { background:#f39c12; color:#fff; }
        .rank-2 { background:#7f8c8d; color:#fff; }
        .rank-3 { background:#cd6155; color:#fff; }
        .rank-n { background:#3498db; color:#fff; }
        .bucket-bar { height: 8px; border-radius: 4px; }
    </style>
@endsection

@php
    $totalPend  = $resumenGlobal['pendientes'] + $resumenGlobal['parciales'];
    $pctPend    = $resumenGlobal['total_facturas'] > 0
        ? round($totalPend / $resumenGlobal['total_facturas'] * 100, 1)
        : 0;
    $pctLiq     = $resumenGlobal['total_facturas'] > 0
        ? round($resumenGlobal['liquidados'] / $resumenGlobal['total_facturas'] * 100, 1)
        : 0;

    $periodoLabel = \Carbon\Carbon::parse($fi)->format('d/m/Y') . ' — ' . \Carbon\Carbon::parse($ff)->format('d/m/Y');
@endphp

@section('content')
<div class="content-wrapper">

    {{-- ================================================================
         HEADER
         ================================================================ --}}
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-7">
                    <h4 class="m-0 text-dark">
                        <i class="fas fa-exclamation-triangle text-warning mr-2"></i>
                        PPD Pendientes de Pago — Vista Corporativa
                    </h4>
                    <small class="text-muted">
                        Periodo: <strong>{{ $periodoLabel }}</strong> &nbsp;|&nbsp;
                        Umbral crítico: <strong>{{ $umbralDias }} días</strong> &nbsp;|&nbsp;
                        {{ $empresasAnalizar->count() }} empresa(s) analizada(s)
                    </small>
                </div>
                <div class="col-sm-5 text-right">
                    <a href="{{ route('ppd-pendientes.report') }}" class="btn btn-sm btn-default">
                        <i class="fas fa-arrow-left mr-1"></i>Nuevo Análisis
                    </a>
                    <button onclick="window.print()" class="btn btn-sm btn-secondary ml-1">
                        <i class="fas fa-print mr-1"></i>Imprimir
                    </button>
                    <form action="{{ route('ppd-pendientes.excel') }}" method="POST" style="display:inline">
                        @csrf
                        <input type="hidden" name="fecha_inicial"   value="{{ $fi }}">
                        <input type="hidden" name="fecha_final"     value="{{ $ff }}">
                        <input type="hidden" name="umbral_dias"     value="{{ $umbralDias }}">
                        @if($soloPendientes)
                            <input type="hidden" name="solo_pendientes" value="1">
                        @endif
                        @foreach($empresasAnalizar as $emp)
                            <input type="hidden" name="empresas[]" value="{{ $emp->rfc }}">
                        @endforeach
                        <button type="submit" class="btn btn-sm btn-success ml-1">
                            <i class="fas fa-file-excel mr-1"></i>Excel
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">

        @if(empty($todasFacturas))
            <div class="alert alert-info">
                <i class="fas fa-info-circle mr-2"></i>
                No se encontraron CFDIs con método de pago <strong>PPD</strong> en el periodo y empresas seleccionados.
            </div>
        @else

        {{-- ================================================================
             1. KPIs GLOBALES
             ================================================================ --}}
        <div class="row">
            <div class="col-xl-2 col-md-4 col-6">
                <div class="small-box bg-info">
                    <div class="inner">
                        <h3>{{ number_format($resumenGlobal['total_facturas']) }}</h3>
                        <p>CFDIs PPD</p>
                    </div>
                    <div class="icon"><i class="fas fa-file-invoice"></i></div>
                </div>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <div class="small-box bg-primary">
                    <div class="inner">
                        <h3>${{ number_format($resumenGlobal['total_facturado'], 0) }}</h3>
                        <p>Total Facturado</p>
                    </div>
                    <div class="icon"><i class="fas fa-file-invoice-dollar"></i></div>
                </div>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <div class="small-box {{ $resumenGlobal['total_pendiente'] > 0 ? 'bg-danger' : 'bg-teal' }}">
                    <div class="inner">
                        <h3>${{ number_format($resumenGlobal['total_pendiente'], 0) }}</h3>
                        <p>Monto Pendiente</p>
                    </div>
                    <div class="icon"><i class="fas fa-clock"></i></div>
                </div>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <div class="small-box bg-warning">
                    <div class="inner">
                        <h3>{{ $resumenGlobal['pendientes'] }}</h3>
                        <p>Sin Ningún REP</p>
                    </div>
                    <div class="icon"><i class="fas fa-exclamation-circle"></i></div>
                </div>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <div class="small-box bg-orange">
                    <div class="inner">
                        <h3>{{ $resumenGlobal['parciales'] }}</h3>
                        <p>Saldo Insoluto</p>
                    </div>
                    <div class="icon"><i class="fas fa-adjust"></i></div>
                </div>
            </div>
            <div class="col-xl-2 col-md-4 col-6">
                <div class="small-box {{ $resumenGlobal['criticas'] > 0 ? 'bg-danger' : 'bg-success' }}">
                    <div class="inner">
                        <h3>{{ $resumenGlobal['criticas'] }}</h3>
                        <p>Críticas (&gt;{{ $umbralDias }}d)</p>
                    </div>
                    <div class="icon"><i class="fas fa-fire"></i></div>
                </div>
            </div>
        </div>

        {{-- Indicadores adicionales --}}
        <div class="row mb-3">
            <div class="col-md-3 col-6">
                <div class="info-box">
                    <span class="info-box-icon bg-purple elevation-1"><i class="fas fa-building"></i></span>
                    <div class="info-box-content">
                        <span class="info-box-text">Empresas</span>
                        <span class="info-box-number">{{ $resumenGlobal['num_empresas'] }}</span>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="info-box">
                    <span class="info-box-icon bg-teal elevation-1"><i class="fas fa-handshake"></i></span>
                    <div class="info-box-content">
                        <span class="info-box-text">Proveedores únicos</span>
                        <span class="info-box-number">{{ $resumenGlobal['num_proveedores'] }}</span>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="info-box">
                    <span class="info-box-icon bg-success elevation-1"><i class="fas fa-check-circle"></i></span>
                    <div class="info-box-content">
                        <span class="info-box-text">Liquidadas</span>
                        <span class="info-box-number">{{ $resumenGlobal['liquidados'] }} ({{ $pctLiq }}%)</span>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-6">
                <div class="info-box">
                    <span class="info-box-icon bg-danger elevation-1"><i class="fas fa-times-circle"></i></span>
                    <div class="info-box-content">
                        <span class="info-box-text">Pendientes + Parciales</span>
                        <span class="info-box-number">{{ $totalPend }} ({{ $pctPend }}%)</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- ================================================================
             2. GRÁFICAS
             ================================================================ --}}
        <div class="row">
            {{-- Gráfica: Distribución por antigüedad --}}
            <div class="col-md-5">
                <div class="card card-outline card-warning">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="fas fa-chart-pie mr-2"></i>Distribución por Antigüedad
                        </h3>
                        <div class="card-tools">
                            <small class="text-muted">Solo facturas pendientes/parciales</small>
                        </div>
                    </div>
                    <div class="card-body" style="position:relative;height:260px">
                        <canvas id="chartAging"></canvas>
                    </div>
                    {{-- Leyenda manual con montos --}}
                    <div class="card-footer p-2">
                        <div class="row text-center">
                            @foreach($distribucionAging as $label => $data)
                                @php
                                    $colors = ['0-30 días'=>'#28a745','31-60 días'=>'#ffc107','61-90 días'=>'#fd7e14','+90 días'=>'#dc3545'];
                                    $bg = $colors[$label] ?? '#6c757d';
                                @endphp
                                <div class="col-3">
                                    <span style="display:inline-block;width:12px;height:12px;background:{{ $bg }};border-radius:2px"></span>
                                    <small><strong>{{ $label }}</strong><br>
                                    {{ $data['facturas'] }} docs<br>
                                    ${{ number_format($data['monto'], 0) }}</small>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            {{-- Gráfica: Top 10 proveedores --}}
            <div class="col-md-7">
                <div class="card card-outline card-danger">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="fas fa-chart-bar mr-2"></i>Top 10 Proveedores por Monto Pendiente
                        </h3>
                    </div>
                    <div class="card-body" style="position:relative;height:320px">
                        <canvas id="chartTopProveedores"></canvas>
                    </div>
                </div>
            </div>
        </div>

        {{-- ================================================================
             3. RANKING DE PROVEEDORES
             ================================================================ --}}
        <div class="card card-outline card-danger">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="fas fa-sort-amount-down mr-2"></i>Ranking de Proveedores
                    <span class="badge badge-danger ml-2">{{ count($porProveedor) }} proveedores</span>
                </h3>
                <div class="card-tools">
                    <button type="button" class="btn btn-tool" data-card-widget="collapse">
                        <i class="fas fa-minus"></i>
                    </button>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table id="tablaProveedores" class="table table-sm table-hover table-bordered mb-0">
                        <thead class="thead-dark">
                            <tr>
                                <th>#</th>
                                <th>RFC Proveedor</th>
                                <th>Nombre</th>
                                <th>Facturas</th>
                                <th>Pendientes</th>
                                <th>Parciales</th>
                                <th>Monto Facturado</th>
                                <th>Monto Pendiente</th>
                                <th>Antig. Prom.</th>
                                <th>0-30d</th>
                                <th>31-60d</th>
                                <th>61-90d</th>
                                <th>+90d</th>
                                <th>Empresas</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rankingProveedores as $i => $p)
                                @php
                                    $rankClass = $i === 0 ? 'rank-1' : ($i === 1 ? 'rank-2' : ($i === 2 ? 'rank-3' : 'rank-n'));
                                    $esCritico = $p['facturas_pendientes'] > 0 || $p['facturas_parciales'] > 0;
                                @endphp
                                <tr class="{{ $esCritico && $p['antiguedad_promedio'] > $umbralDias ? 'table-danger' : '' }}">
                                    <td>
                                        <span class="rank-badge {{ $rankClass }}">{{ $i + 1 }}</span>
                                    </td>
                                    <td><small class="text-monospace">{{ $p['rfc_proveedor'] }}</small></td>
                                    <td style="max-width:180px;overflow:hidden;text-overflow:ellipsis">
                                        {{ $p['nombre_proveedor'] }}
                                    </td>
                                    <td class="text-center">{{ $p['total_facturas'] }}</td>
                                    <td class="text-center">
                                        @if($p['facturas_pendientes'] > 0)
                                            <span class="badge badge-danger">{{ $p['facturas_pendientes'] }}</span>
                                        @else
                                            <span class="text-muted">0</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if($p['facturas_parciales'] > 0)
                                            <span class="badge badge-warning">{{ $p['facturas_parciales'] }}</span>
                                        @else
                                            <span class="text-muted">0</span>
                                        @endif
                                    </td>
                                    <td class="text-right">${{ number_format($p['monto_facturado'], 2) }}</td>
                                    <td class="text-right font-weight-bold {{ $p['monto_pendiente'] > 0 ? 'text-danger' : '' }}">
                                        ${{ number_format($p['monto_pendiente'], 2) }}
                                    </td>
                                    <td class="text-center {{ $p['antiguedad_promedio'] > $umbralDias ? 'text-danger font-weight-bold' : '' }}">
                                        {{ $p['antiguedad_promedio'] }}d
                                    </td>
                                    <td class="text-center">
                                        @if($p['bucket_0_30'] > 0)
                                            <span class="badge" style="background:#28a745;color:#fff">{{ $p['bucket_0_30'] }}</span>
                                        @else —
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if($p['bucket_31_60'] > 0)
                                            <span class="badge" style="background:#ffc107;color:#212529">{{ $p['bucket_31_60'] }}</span>
                                        @else —
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if($p['bucket_61_90'] > 0)
                                            <span class="badge" style="background:#fd7e14;color:#fff">{{ $p['bucket_61_90'] }}</span>
                                        @else —
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if($p['bucket_90_mas'] > 0)
                                            <span class="badge badge-danger">{{ $p['bucket_90_mas'] }}</span>
                                        @else —
                                        @endif
                                    </td>
                                    <td class="text-center">{{ $p['num_empresas'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="table-secondary font-weight-bold">
                                <td colspan="6" class="text-right">Totales:</td>
                                <td class="text-right">${{ number_format($resumenGlobal['total_facturado'], 2) }}</td>
                                <td class="text-right text-danger">${{ number_format($resumenGlobal['total_pendiente'], 2) }}</td>
                                <td colspan="6"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        {{-- ================================================================
             4. RESUMEN POR EMPRESA
             ================================================================ --}}
        <div class="card card-outline card-success">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="fas fa-building mr-2"></i>Resumen por Empresa
                    <span class="badge badge-success ml-2">{{ count($porEmpresa) }} empresa(s)</span>
                </h3>
                <div class="card-tools">
                    <button type="button" class="btn btn-tool" data-card-widget="collapse">
                        <i class="fas fa-minus"></i>
                    </button>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table id="tablaEmpresas" class="table table-sm table-hover table-bordered mb-0">
                        <thead class="thead-dark">
                            <tr>
                                <th>RFC</th>
                                <th>Empresa</th>
                                <th>Total Facturas</th>
                                <th>Pendientes</th>
                                <th>Parciales</th>
                                <th>Liquidadas</th>
                                <th>Monto Facturado</th>
                                <th>Monto Pendiente</th>
                                <th>% Pendiente</th>
                                <th>Proveedores</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($porEmpresa as $e)
                                @php
                                    $pct = $e['monto_facturado'] > 0
                                        ? round($e['monto_pendiente'] / $e['monto_facturado'] * 100, 1)
                                        : 0;
                                @endphp
                                <tr>
                                    <td><small class="text-monospace">{{ $e['empresa_rfc'] }}</small></td>
                                    <td>{{ $e['empresa_nombre'] }}</td>
                                    <td class="text-center">{{ $e['total_facturas'] }}</td>
                                    <td class="text-center">
                                        @if($e['facturas_pendientes'] > 0)
                                            <span class="badge badge-danger">{{ $e['facturas_pendientes'] }}</span>
                                        @else <span class="text-muted">0</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if($e['facturas_parciales'] > 0)
                                            <span class="badge badge-warning">{{ $e['facturas_parciales'] }}</span>
                                        @else <span class="text-muted">0</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <span class="badge badge-success">{{ $e['facturas_liquidadas'] }}</span>
                                    </td>
                                    <td class="text-right">${{ number_format($e['monto_facturado'], 2) }}</td>
                                    <td class="text-right font-weight-bold {{ $e['monto_pendiente'] > 0 ? 'text-danger' : '' }}">
                                        ${{ number_format($e['monto_pendiente'], 2) }}
                                    </td>
                                    <td class="text-center">
                                        <div class="progress" style="height:14px;min-width:60px">
                                            <div class="progress-bar {{ $pct > 50 ? 'bg-danger' : ($pct > 20 ? 'bg-warning' : 'bg-success') }}"
                                                style="width:{{ $pct }}%">
                                                {{ $pct }}%
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-center">{{ $e['num_proveedores'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- ================================================================
             5. DETALLE DE FACTURAS
             ================================================================ --}}
        <div class="card card-outline card-primary">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="fas fa-list-alt mr-2"></i>Detalle de Facturas PPD
                    <span class="badge badge-primary ml-2">{{ count($todasFacturas) }} registros</span>
                </h3>
                <div class="card-tools">
                    <button type="button" class="btn btn-tool" data-card-widget="collapse">
                        <i class="fas fa-minus"></i>
                    </button>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table id="tablaDetalle" class="table table-sm table-hover table-bordered mb-0">
                        <thead class="thead-dark">
                            <tr>
                                <th>#</th>
                                <th style="width:36px">P</th>
                                <th style="width:36px">X</th>
                                <th style="width:36px">R</th>
                                <th>Folio Fiscal (UUID)</th>
                                <th>Empresa</th>
                                <th>RFC Proveedor</th>
                                <th>Proveedor</th>
                                <th>Fecha</th>
                                <th>Serie-Folio</th>
                                <th>Total</th>
                                <th>Pagado</th>
                                <th>Pendiente</th>
                                <th>Estatus</th>
                                <th>Estado SAT</th>
                                <th>Días sin REP</th>
                                <th>Antigüedad</th>
                                <th>REPs</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($todasFacturas as $f)
                                @php
                                    $estatusBadge = match($f['estatus']) {
                                        'Liquidado'            => 'badge-liquidado',
                                        'Parcialmente Pagado'  => 'badge-parcial',
                                        'Pendiente'            => 'badge-pendiente',
                                        default                => 'badge-inconsistente',
                                    };
                                    $bucketColor = match($f['bucket']) {
                                        '0-30 días'  => '#28a745',
                                        '31-60 días' => '#ffc107',
                                        '61-90 días' => '#fd7e14',
                                        '+90 días'   => '#dc3545',
                                        default      => '#6c757d',
                                    };
                                    $rowClass  = ($f['estatus'] === 'Pendiente' && $f['dias_sin_rep'] > $umbralDias)
                                        ? 'table-danger'
                                        : (($f['estatus'] === 'Parcialmente Pagado' && $f['dias_sin_rep'] > $umbralDias) ? 'table-warning' : '');
                                    $uuidMayus = strtoupper($f['uuid']);
                                    $fParts    = explode('-', $f['fecha_emision']);
                                    $fYear     = $fParts[0] ?? date('Y');
                                    $fMonth    = $fParts[1] ?? date('m');
                                    $fUrlPdf   = route('cfdi.proxy', [$f['empresa_rfc'], 'RecibidasSAT', $fYear, $fMonth, $f['uuid'].'.pdf']);
                                    $fUrlXml   = route('cfdi.proxy', [$f['empresa_rfc'], 'RecibidasSAT', $fYear, $fMonth, $f['uuid'].'.xml']);
                                @endphp
                                <tr class="{{ $rowClass }}">
                                    <td class="text-center">{{ $loop->iteration }}</td>
                                    <td>
                                        <button onclick="abrirVisor('{{ $fUrlPdf }}','pdf','{{ $uuidMayus }}')" class="btn btn-xs btn-danger px-1 py-0"><i class="fas fa-file-pdf"></i></button>
                                    </td>
                                    <td>
                                        <button onclick="abrirVisor('{{ $fUrlXml }}','xml','{{ $uuidMayus }}')" class="btn btn-xs btn-success px-1 py-0"><i class="fas fa-file-code"></i></button>
                                    </td>
                                    <td>
                                        <button onclick="abrirRedDocumentos('{{ $f['empresa_rfc'] }}','{{ $f['uuid'] }}','recibidas')" class="btn btn-xs btn-warning px-1 py-0" title="Red de documentos"><i class="fab fa-hubspot"></i></button>
                                    </td>
                                    <td>
                                        <span class="text-monospace" style="font-size:0.70rem;letter-spacing:0.02em">{{ $uuidMayus }}</span>
                                        <button type="button" class="btn btn-xs btn-default ml-1 btn-copy-uuid"
                                            data-uuid="{{ $uuidMayus }}"
                                            title="Copiar UUID">
                                            <i class="fas fa-copy fa-xs"></i>
                                        </button>
                                    </td>
                                    <td>
                                        <small class="text-monospace">{{ $f['empresa_rfc'] }}</small>
                                    </td>
                                    <td><small class="text-monospace">{{ $f['rfc_proveedor'] }}</small></td>
                                    <td style="max-width:150px;overflow:hidden;text-overflow:ellipsis">
                                        <small>{{ $f['nombre_proveedor'] }}</small>
                                    </td>
                                    <td>{{ $f['fecha_emision'] }}</td>
                                    <td>{{ $f['serie_folio'] ?: '—' }}</td>
                                    <td class="text-right">${{ number_format($f['total'], 2) }}</td>
                                    <td class="text-right">${{ number_format($f['total_pagado'], 2) }}</td>
                                    <td class="text-right font-weight-bold {{ $f['saldo_pendiente'] > 0 ? 'text-danger' : '' }}">
                                        ${{ number_format($f['saldo_pendiente'], 2) }}
                                    </td>
                                    <td>
                                        <span class="badge {{ $estatusBadge }}">{{ $f['estatus'] }}</span>
                                    </td>
                                    <td>
                                        <span class="badge {{ strtolower($f['estado_sat']) === 'vigente' ? 'badge-success' : 'badge-secondary' }}">
                                            {{ $f['estado_sat'] }}
                                        </span>
                                    </td>
                                    <td class="text-center {{ $f['dias_sin_rep'] > $umbralDias ? 'font-weight-bold text-danger' : '' }}">
                                        {{ $f['dias_sin_rep'] }}
                                    </td>
                                    <td>
                                        <span class="badge" style="background:{{ $bucketColor }};color:{{ in_array($f['bucket'],['31-60 días']) ? '#212529':'#fff' }}">
                                            {{ $f['bucket'] }}
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        @if($f['num_complementos'] > 0)
                                            <span class="badge badge-info">{{ $f['num_complementos'] }}</span>
                                        @else
                                            <span class="badge badge-secondary">0</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        @endif
        </div>{{-- /container-fluid --}}
    </div>{{-- /content --}}
</div>{{-- /content-wrapper --}}

@include('components.modal-red-documentos')

{{-- Modal visor PDF / XML --}}
<div class="modal fade" id="modalVisorCFDI" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-xl" role="document" style="max-width:92vw">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title">
                    <i class="fas fa-file mr-2" id="modalIcono"></i>
                    <span id="modalTitulo">Documento</span>
                </h5>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body p-0" id="modalCuerpo" style="min-height:75vh"></div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script src="{{ asset('adminlte/plugins/datatables/jquery.dataTables.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-bs4/js/dataTables.bootstrap4.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-responsive/js/dataTables.responsive.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-responsive/js/responsive.bootstrap4.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-buttons/js/dataTables.buttons.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-buttons/js/buttons.bootstrap4.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/jszip/jszip.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-buttons/js/buttons.html5.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-buttons/js/buttons.print.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/chart.js/Chart.bundle.min.js') }}"></script>

<script>
$(document).ready(function () {

    var dtLang = {
        search: 'Buscar:', lengthMenu: 'Mostrar _MENU_ registros',
        info: 'Mostrando _START_ a _END_ de _TOTAL_ registros',
        paginate: { previous: 'Anterior', next: 'Siguiente' },
        zeroRecords: 'No se encontraron registros'
    };

    // ── DataTable: Ranking Proveedores ──────────────────────────────────────
    $('#tablaProveedores').DataTable({
        responsive: false,
        autoWidth: false,
        scrollX: true,
        pageLength: 25,
        order: [[7, 'desc']],
        language: dtLang,
    });

    // ── DataTable: Por Empresa ──────────────────────────────────────────────
    $('#tablaEmpresas').DataTable({
        responsive: false,
        autoWidth: false,
        scrollX: true,
        pageLength: 25,
        order: [[7, 'desc']],
        language: dtLang,
    });

    // ── DataTable: Detalle de Facturas ──────────────────────────────────────
    $('#tablaDetalle').DataTable({
        responsive: false,
        autoWidth: false,
        scrollX: true,
        pageLength: 50,
        order: [[15, 'desc']],
        language: dtLang,
        columnDefs: [
            { targets: [1, 2, 3], orderable: false, searchable: false }
        ]
    });

    // ── Gráfica: Distribución por Antigüedad ───────────────────────────────
    @php
        $agingLabels    = array_values(array_keys($distribucionAging));
        $agingFacts     = array_values(array_map(fn($d) => $d['facturas'], $distribucionAging));
        $agingMontos    = array_values(array_map(fn($d) => round($d['monto'], 2), $distribucionAging));
        $agingColors    = ['#28a745','#ffc107','#fd7e14','#dc3545'];
        $agingMontosFmt = array_values(array_map(fn($m) => '$' . number_format($m, 2), $agingMontos));
    @endphp

    var ctxAging = document.getElementById('chartAging').getContext('2d');
    new Chart(ctxAging, {
        type: 'doughnut',
        data: {
            labels: @json($agingLabels),
            datasets: [{
                data: @json($agingFacts),
                backgroundColor: @json($agingColors),
                borderWidth: 2,
                borderColor: '#fff'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            legend: { display: false },
            tooltips: {
                callbacks: {
                    label: function(tooltipItem, data) {
                        var montos = @json($agingMontosFmt);
                        var val = data.datasets[0].data[tooltipItem.index];
                        var label = data.labels[tooltipItem.index];
                        return label + ': ' + val + ' docs — ' + montos[tooltipItem.index];
                    }
                }
            }
        }
    });

    // ── Gráfica: Top 10 Proveedores ────────────────────────────────────────
    @php
        $top10 = array_slice($topProveedores, 0, 10);
        $top10Labels  = array_map(fn($p) => strlen($p['nombre_proveedor']) > 20
            ? substr($p['nombre_proveedor'], 0, 18) . '...'
            : $p['nombre_proveedor'], $top10);
        $top10Pending = array_values(array_map(fn($p) => round($p['monto_pendiente'], 2), $top10));
        $top10Paid    = array_values(array_map(fn($p) => round(max(0, $p['monto_facturado'] - $p['monto_pendiente']), 2), $top10));
        $top10Labels  = array_values($top10Labels);
    @endphp

    var ctxTop = document.getElementById('chartTopProveedores').getContext('2d');
    new Chart(ctxTop, {
        type: 'bar',
        data: {
            labels: @json($top10Labels),
            datasets: [
                {
                    label: 'Pendiente',
                    data: @json($top10Pending),
                    backgroundColor: 'rgba(220,53,69,0.85)',
                    borderColor: '#dc3545',
                    borderWidth: 1
                },
                {
                    label: 'Pagado',
                    data: @json($top10Paid),
                    backgroundColor: 'rgba(40,167,69,0.65)',
                    borderColor: '#28a745',
                    borderWidth: 1
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            legend: { position: 'top' },
            scales: {
                xAxes: [{
                    stacked: true,
                    ticks: {
                        fontSize: 10,
                        maxRotation: 45,
                        minRotation: 30
                    }
                }],
                yAxes: [{
                    stacked: true,
                    ticks: {
                        beginAtZero: true,
                        callback: function(value) {
                            if (value >= 1000000) return '$' + (value/1000000).toFixed(1) + 'M';
                            if (value >= 1000)    return '$' + (value/1000).toFixed(0) + 'k';
                            return '$' + value;
                        }
                    }
                }]
            },
            tooltips: {
                callbacks: {
                    label: function(tooltipItem, data) {
                        var v = data.datasets[tooltipItem.datasetIndex].data[tooltipItem.index];
                        var lbl = data.datasets[tooltipItem.datasetIndex].label;
                        return lbl + ': $' + v.toLocaleString('es-MX', {minimumFractionDigits: 2});
                    }
                }
            }
        }
    });

    // ── Visor PDF / XML ───────────────────────────────────────────────────────
    window.abrirVisor = function(url, tipo, uuid) {
        const $modal  = $('#modalVisorCFDI');
        const $cuerpo = $('#modalCuerpo');
        const $titulo = $('#modalTitulo');
        const $icono  = $('#modalIcono');
        $cuerpo.html('<div class="text-center py-5"><div class="spinner-border text-primary"></div><p class="mt-2 text-muted">Cargando...</p></div>');
        $modal.modal('show');
        if (tipo === 'pdf') {
            $icono.attr('class', 'fas fa-file-pdf text-danger mr-2');
            $titulo.text('PDF — ' + uuid);
            $cuerpo.html(`<embed src="${url}" type="application/pdf" width="100%" height="100%" style="min-height:75vh;display:block">`);
        } else {
            $icono.attr('class', 'fas fa-file-code text-success mr-2');
            $titulo.text('XML — ' + uuid);
            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.text(); })
                .then(xml => {
                    const escaped = xml.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
                    $cuerpo.html(barraDescargaXml(xml, uuid) + `<div style="overflow:auto;max-height:75vh;background:#1e1e1e;padding:16px"><pre style="color:#d4d4d4;font-size:.75rem;margin:0;white-space:pre-wrap;word-break:break-all">${escaped}</pre></div>`);
                })
                .catch(err => { $cuerpo.html(`<div class="alert alert-danger m-3"><i class="fas fa-exclamation-triangle mr-1"></i>${err.message}</div>`); });
        }
    };
    $('#modalVisorCFDI').on('hidden.bs.modal', function () { $('#modalCuerpo').html(''); });

    // ── Copiar UUID al portapapeles ─────────────────────────────────────────
    $(document).on('click', '.btn-copy-uuid', function() {
        var uuid = $(this).data('uuid');
        if (navigator.clipboard) {
            navigator.clipboard.writeText(uuid).then(function() {
                toastr.success('UUID copiado al portapapeles', '', {timeOut: 1500});
            });
        } else {
            var $tmp = $('<input>').val(uuid).appendTo('body').select();
            document.execCommand('copy');
            $tmp.remove();
            toastr.success('UUID copiado al portapapeles', '', {timeOut: 1500});
        }
    });
    // ── Reajustar cabeceras de tablas scrollX al redimensionar ─────────────────
    $(window).on('resize', function () {
        $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
    });

});
</script>
@endsection

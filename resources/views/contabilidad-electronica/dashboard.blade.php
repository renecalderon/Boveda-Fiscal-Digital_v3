@extends('layouts.app')

@section('features')
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-responsive/css/responsive.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-buttons/css/buttons.bootstrap4.min.css') }}">
    <style>
        .badge-critico   { background-color: #dc3545; color:#fff; }
        .badge-medio     { background-color: #fd7e14; color:#fff; }
        .badge-bajo      { background-color: #17a2b8; color:#fff; }
        .hallazgo-critico { border-left: 4px solid #dc3545 !important; }
        .hallazgo-medio   { border-left: 4px solid #fd7e14 !important; }
        .hallazgo-bajo    { border-left: 4px solid #17a2b8 !important; }
        .table-sm th, .table-sm td { padding: 0.3rem !important; font-size: 0.8rem !important; }
        .var-pos  { color: #28a745; font-weight: 600; }
        .var-neg  { color: #dc3545; font-weight: 600; }
        .var-alto { color: #fd7e14; font-weight: 700; }
        .status-banner { padding: 1rem 1.25rem; border-radius: 4px; margin-bottom: 1rem; }
        .dt-buttons { margin-bottom: 0.5rem !important; }
        .tag-tipo { font-size: 0.7rem; padding: 2px 6px; border-radius: 3px;
                    background: #e9ecef; color: #495057; }
    </style>
@endsection

@php
    $cat      = $resultado['catalogo'];
    $bal      = $resultado['balanza'];
    $resumen  = $resultado['resumen'];
    $estatus  = $resultado['estatus'];
    $hallazgos = $resultado['hallazgos'];
    $hayAnterior = $resultado['balanzaAnterior'] !== null;

    $iconEstatus  = $estatus === 'correcto'      ? '✅' : ($estatus === 'observaciones' ? '⚠️' : '❌');
    $textoEstatus = $estatus === 'correcto'      ? 'Correcto — Sin incidencias detectadas'
                  : ($estatus === 'observaciones' ? 'Con observaciones — Revisar hallazgos medios/bajos'
                  : 'Con errores — Se detectaron incidencias críticas');
    $colorBanner  = $estatus === 'correcto'      ? 'success'
                  : ($estatus === 'observaciones' ? 'warning'
                  : 'danger');

    $nombreMes = [
        '01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril',
        '05'=>'Mayo','06'=>'Junio','07'=>'Julio','08'=>'Agosto',
        '09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre',
        '13'=>'Anual',
    ];
    $periodoLabel = ($nombreMes[$bal['mes']] ?? 'Mes ' . $bal['mes']) . ' ' . $bal['anio'];
@endphp

@section('content')
<div class="content-wrapper">
    {{-- Header --}}
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-8">
                    <h4 class="m-0 text-dark">
                        Contabilidad Electrónica SAT
                        <span class="badge badge-teal ml-2" style="font-size:0.75rem">{{ $bal['rfc'] }}</span>
                    </h4>
                    <small class="text-muted">
                        Periodo: <strong>{{ $periodoLabel }}</strong>
                        &nbsp;|&nbsp; Versión XML: <strong>{{ $bal['version'] ?: 'No especificada' }}</strong>
                        &nbsp;|&nbsp; TipoEnvio: <strong>{{ $bal['tipoEnvio'] ?: 'N/A' }}</strong>
                        @if($hayAnterior)
                            &nbsp;|&nbsp; <span class="badge badge-info">Con periodo anterior</span>
                        @endif
                    </small>
                </div>
                <div class="col-sm-4 text-right">
                    <a href="{{ route('contabilidad-electronica.report') }}" class="btn btn-sm btn-default">
                        <i class="fas fa-arrow-left mr-1"></i>Nueva validación
                    </a>
                    <a href="{{ route('contabilidad-electronica.exportar') }}" class="btn btn-sm btn-success ml-1">
                        <i class="fas fa-file-excel mr-1"></i>Exportar Excel
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">

            {{-- ================================================================
                 Banner de Estatus General
                 ================================================================ --}}
            <div class="alert alert-{{ $colorBanner }} status-banner">
                <h5 class="mb-0">
                    {{ $iconEstatus }} <strong>Estatus General:</strong> {{ $textoEstatus }}
                </h5>
            </div>

            {{-- ================================================================
                 Tarjetas Resumen Ejecutivo
                 ================================================================ --}}
            <div class="row">
                <div class="col-md-3 col-sm-6">
                    <div class="small-box bg-teal">
                        <div class="inner">
                            <h4>{{ $resumen['totalCatalogo'] }}</h4>
                            <p>Cuentas en Catálogo</p>
                        </div>
                        <div class="icon"><i class="fas fa-list-ol"></i></div>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6">
                    <div class="small-box bg-info">
                        <div class="inner">
                            <h4>{{ $resumen['totalBalanza'] }}</h4>
                            <p>Cuentas en Balanza</p>
                        </div>
                        <div class="icon"><i class="fas fa-balance-scale"></i></div>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6">
                    <div class="small-box {{ $resumen['criticos'] > 0 ? 'bg-danger' : 'bg-success' }}">
                        <div class="inner">
                            <h4>{{ $resumen['criticos'] }}</h4>
                            <p>Incidencias Críticas</p>
                        </div>
                        <div class="icon"><i class="fas fa-exclamation-circle"></i></div>
                    </div>
                </div>
                <div class="col-md-3 col-sm-6">
                    <div class="small-box {{ $resumen['medios'] > 0 ? 'bg-warning' : 'bg-success' }}">
                        <div class="inner">
                            <h4>{{ $resumen['medios'] }}</h4>
                            <p>Incidencias Medias</p>
                        </div>
                        <div class="icon"><i class="fas fa-exclamation-triangle"></i></div>
                    </div>
                </div>
            </div>

            {{-- Fila de sumas de balanza --}}
            <div class="row mb-3">
                <div class="col-md-4">
                    <div class="info-box">
                        <span class="info-box-icon bg-teal"><i class="fas fa-arrow-up"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Suma Debe (declarada)</span>
                            <span class="info-box-number">${{ number_format($bal['sumaDebe'], 2) }}</span>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="info-box">
                        <span class="info-box-icon bg-teal"><i class="fas fa-arrow-down"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Suma Haber (declarada)</span>
                            <span class="info-box-number">${{ number_format($bal['sumaHaber'], 2) }}</span>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    @php $difBalance = abs($bal['sumaDebe'] - $bal['sumaHaber']); @endphp
                    <div class="info-box {{ $difBalance > 0.05 ? 'bg-danger text-white' : '' }}">
                        <span class="info-box-icon {{ $difBalance > 0.05 ? 'bg-danger' : 'bg-success' }}">
                            <i class="fas fa-{{ $difBalance > 0.05 ? 'times' : 'check' }}"></i>
                        </span>
                        <div class="info-box-content">
                            <span class="info-box-text">Diferencia Debe - Haber</span>
                            <span class="info-box-number {{ $difBalance > 0.05 ? 'text-white' : 'text-success' }}">
                                ${{ number_format($difBalance, 2) }}
                                {{ $difBalance <= 0.05 ? '✅' : '❌' }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ================================================================
                 Indicadores de Calidad: % consistentes + impacto en montos
                 ================================================================ --}}
            @php
                $cuentasConHallazgo = count(array_unique(array_filter(array_column($hallazgos, 'cuenta'))));
                $pctConsistentes    = $resumen['totalBalanza'] > 0
                    ? round(($resumen['totalBalanza'] - $cuentasConHallazgo) / $resumen['totalBalanza'] * 100, 1)
                    : 100.0;
                $impactoTotal = 0.0;
                if ($hayAnterior) {
                    foreach ($tablaBalanza as $fila) {
                        if ($fila['saldoFinAnt'] !== null && abs($fila['saldoIni'] - $fila['saldoFinAnt']) > 0.05) {
                            $impactoTotal += abs($fila['saldoIni'] - $fila['saldoFinAnt']);
                        }
                    }
                }
                $colorPct = $pctConsistentes >= 95 ? 'success' : ($pctConsistentes >= 80 ? 'warning' : 'danger');
            @endphp
            <div class="row mb-3">
                <div class="col-md-4">
                    <div class="info-box">
                        <span class="info-box-icon bg-{{ $colorPct }}">
                            <i class="fas fa-percent"></i>
                        </span>
                        <div class="info-box-content">
                            <span class="info-box-text">Cuentas sin Incidencias</span>
                            <span class="info-box-number text-{{ $colorPct }}">
                                {{ $pctConsistentes }}%
                            </span>
                            <span class="progress-description">
                                {{ $resumen['totalBalanza'] - $cuentasConHallazgo }} de {{ $resumen['totalBalanza'] }} cuentas OK
                            </span>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="info-box">
                        <span class="info-box-icon bg-{{ $resumen['total'] > 0 ? ($resumen['criticos'] > 0 ? 'danger' : 'warning') : 'success' }}">
                            <i class="fas fa-bug"></i>
                        </span>
                        <div class="info-box-content">
                            <span class="info-box-text">Total Incidencias</span>
                            <span class="info-box-number">{{ $resumen['total'] }}</span>
                            <span class="progress-description">
                                @if($resumen['criticos'] > 0)
                                    <span class="text-danger">{{ $resumen['criticos'] }} críticas</span>
                                @endif
                                @if($resumen['medios'] > 0)
                                    &nbsp;<span style="color:#fd7e14">{{ $resumen['medios'] }} medias</span>
                                @endif
                                @if($resumen['informativos'] > 0)
                                    &nbsp;<span class="text-info">{{ $resumen['informativos'] }} informativas</span>
                                @endif
                                @if($resumen['total'] === 0) Sin incidencias ✅ @endif
                            </span>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="info-box {{ $impactoTotal > 0 ? 'bg-danger text-white' : '' }}">
                        <span class="info-box-icon {{ $impactoTotal > 0 ? 'bg-danger' : 'bg-secondary' }}">
                            <i class="fas fa-dollar-sign"></i>
                        </span>
                        <div class="info-box-content">
                            <span class="info-box-text {{ $impactoTotal > 0 ? 'text-white' : '' }}">
                                Impacto Discontinuidades
                                @if(!$hayAnterior)
                                    <small class="d-block">(requiere balanza anterior)</small>
                                @endif
                            </span>
                            <span class="info-box-number {{ $impactoTotal > 0 ? 'text-white' : 'text-muted' }}">
                                @if($hayAnterior)
                                    ${{ number_format($impactoTotal, 2) }}
                                    {{ $impactoTotal <= 0.05 ? '✅' : '❌' }}
                                @else
                                    N/D
                                @endif
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ================================================================
                 Resumen por tipo de cuenta (Activo, Pasivo, Capital…)
                 ================================================================ --}}
            @if(!empty($resumenTipos))
            <div class="card card-outline card-teal">
                <div class="card-header py-2">
                    <h3 class="card-title"><i class="fas fa-chart-bar mr-1"></i>Resumen por Tipo de Cuenta (CodAgrup SAT)</h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-minus"></i></button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Tipo de Cuenta</th>
                                <th>Cód. Agrup.</th>
                                <th class="text-right">Cuentas</th>
                                <th class="text-right">Saldo Final</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($resumenTipos as $prefijo => $grupo)
                            <tr>
                                <td>{{ $grupo['label'] }}</td>
                                <td><span class="tag-tipo">{{ $prefijo }}xx</span></td>
                                <td class="text-right">{{ $grupo['cuentas'] }}</td>
                                <td class="text-right {{ $grupo['saldoFin'] < 0 ? 'text-danger' : '' }}">
                                    ${{ number_format($grupo['saldoFin'], 2) }}
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @endif

            {{-- ================================================================
                 Hallazgos Detallados
                 ================================================================ --}}
            <div class="card card-outline {{ $resumen['criticos'] > 0 ? 'card-danger' : ($resumen['medios'] > 0 ? 'card-warning' : 'card-success') }}">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-exclamation-triangle mr-1"></i>
                        Hallazgos Detallados
                        <span class="badge badge-{{ $resumen['criticos'] > 0 ? 'danger' : 'secondary' }} ml-2">
                            {{ $resumen['total'] }} total
                        </span>
                        @if($resumen['criticos'] > 0)
                            <span class="badge badge-danger ml-1">{{ $resumen['criticos'] }} críticos</span>
                        @endif
                        @if($resumen['medios'] > 0)
                            <span class="badge" style="background:#fd7e14;color:#fff" class="ml-1">{{ $resumen['medios'] }} medios</span>
                        @endif
                        @if($resumen['informativos'] > 0)
                            <span class="badge badge-info ml-1">{{ $resumen['informativos'] }} informativos</span>
                        @endif
                    </h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-minus"></i></button>
                    </div>
                </div>
                <div class="card-body p-0">
                    @if(empty($hallazgos))
                        <div class="alert alert-success m-3">
                            <i class="fas fa-check-circle mr-2"></i>
                            No se detectaron incidencias. La contabilidad electrónica cumple con las validaciones del Anexo 24.
                        </div>
                    @else
                        <div class="table-responsive">
                            <table id="tbl-hallazgos" class="table table-sm table-hover table-bordered mb-0">
                                <thead class="thead-dark">
                                    <tr>
                                        <th>Código</th>
                                        <th>Nivel</th>
                                        <th>Tipo</th>
                                        <th>Cuenta</th>
                                        <th>Descripción</th>
                                        <th>Recomendación</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($hallazgos as $h)
                                    <tr class="hallazgo-{{ $h['nivel'] }}">
                                        <td><code>{{ $h['codigo'] }}</code></td>
                                        <td>
                                            <span class="badge badge-{{ $h['nivel'] }}">
                                                {{ strtoupper($h['nivel']) }}
                                            </span>
                                        </td>
                                        <td><span class="tag-tipo">{{ $h['tipo'] }}</span></td>
                                        <td>{{ $h['cuenta'] ?: '—' }}</td>
                                        <td>{{ $h['descripcion'] }}</td>
                                        <td class="text-muted">{{ $h['recomendacion'] }}</td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            {{-- ================================================================
                 Tabla de Cuentas con Variaciones
                 ================================================================ --}}
            <div class="card card-outline card-secondary">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-table mr-1"></i>Balanza de Comprobación — Detalle por Cuenta
                    </h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-minus"></i></button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table id="tbl-balanza" class="table table-sm table-hover table-bordered mb-0">
                            <thead class="thead-dark">
                                <tr>
                                    <th>Num. Cta</th>
                                    <th>Descripción</th>
                                    <th>Nivel</th>
                                    <th>Natur</th>
                                    <th>CodAgrup</th>
                                    <th class="text-right">Saldo Inicial</th>
                                    <th class="text-right">Debe</th>
                                    <th class="text-right">Haber</th>
                                    <th class="text-right">Saldo Final</th>
                                    <th class="text-right">Var. %</th>
                                    @if($hayAnterior)
                                    <th class="text-right">S. Final Ant.</th>
                                    <th class="text-right">Var. Periodo %</th>
                                    @endif
                                    <th>Catálogo</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($tablaBalanza as $fila)
                                @php
                                    $varCls   = abs($fila['varInterna']) > 200 ? 'var-alto'
                                              : ($fila['varInterna'] > 0 ? 'var-pos' : ($fila['varInterna'] < 0 ? 'var-neg' : ''));
                                    $varPCls  = ($fila['varPeriodo'] !== null && abs($fila['varPeriodo']) > 200)
                                              ? 'var-alto'
                                              : (($fila['varPeriodo'] ?? 0) > 0 ? 'var-pos' : (($fila['varPeriodo'] ?? 0) < 0 ? 'var-neg' : ''));
                                @endphp
                                <tr class="{{ !$fila['enCatalogo'] ? 'table-danger' : '' }}">
                                    <td><strong>{{ $fila['numCta'] }}</strong></td>
                                    <td>{{ $fila['desc'] ?: '—' }}</td>
                                    <td class="text-center">{{ $fila['nivel'] }}</td>
                                    <td class="text-center">
                                        @if($fila['natur'])
                                            <span class="badge badge-{{ $fila['natur'] === 'D' ? 'primary' : 'success' }}">
                                                {{ $fila['natur'] }}
                                            </span>
                                        @else —
                                        @endif
                                    </td>
                                    <td>{{ $fila['codAgrup'] ?: '—' }}</td>
                                    <td class="text-right">{{ number_format($fila['saldoIni'], 2) }}</td>
                                    <td class="text-right">{{ number_format($fila['debe'], 2) }}</td>
                                    <td class="text-right">{{ number_format($fila['haber'], 2) }}</td>
                                    <td class="text-right {{ $fila['saldoFin'] < 0 ? 'text-danger font-weight-bold' : '' }}">
                                        {{ number_format($fila['saldoFin'], 2) }}
                                    </td>
                                    <td class="text-right {{ $varCls }}">
                                        {{ $fila['varInterna'] > 0 ? '+' : '' }}{{ number_format($fila['varInterna'], 1) }}%
                                    </td>
                                    @if($hayAnterior)
                                    <td class="text-right">
                                        {{ $fila['saldoFinAnt'] !== null ? number_format($fila['saldoFinAnt'], 2) : '—' }}
                                    </td>
                                    <td class="text-right {{ $varPCls }}">
                                        @if($fila['varPeriodo'] !== null)
                                            {{ $fila['varPeriodo'] > 0 ? '+' : '' }}{{ number_format($fila['varPeriodo'], 1) }}%
                                        @else —
                                        @endif
                                    </td>
                                    @endif
                                    <td class="text-center">
                                        @if($fila['enCatalogo'])
                                            <i class="fas fa-check text-success"></i>
                                        @else
                                            <i class="fas fa-times text-danger" title="No está en catálogo"></i>
                                        @endif
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                            @php
                                $t_debe   = 0; $t_haber  = 0;
                                $t_i_acre = 0; $t_i_deud = 0;
                                $t_f_acre = 0; $t_f_deud = 0;
                                $t_i_nega = 0; $t_i_posi = 0;
                                $t_f_nega = 0; $t_f_posi = 0;
                                foreach ($tablaBalanza as $fila) {
                                    $t_debe  += $fila['debe'];
                                    $t_haber += $fila['haber'];
                                    if ($fila['natur'] === 'A') { $t_i_acre += $fila['saldoIni']; $t_f_acre += $fila['saldoFin']; }
                                    if ($fila['natur'] === 'D') { $t_i_deud += $fila['saldoIni']; $t_f_deud += $fila['saldoFin']; }
                                    if ($fila['saldoIni'] < 0)  $t_i_nega += $fila['saldoIni']; else $t_i_posi += $fila['saldoIni'];
                                    if ($fila['saldoFin'] < 0)  $t_f_nega += $fila['saldoFin']; else $t_f_posi += $fila['saldoFin'];
                                }
                                $errAD1 = ($t_i_acre != 0 || $t_i_deud != 0) && abs(round($t_i_acre,2)) != abs(round($t_i_deud,2));
                                $errAD2 = round($t_debe,2) != round($t_haber,2);
                                $errAD3 = ($t_f_acre != 0 || $t_f_deud != 0) && abs(round($t_f_acre,2)) != abs(round($t_f_deud,2));
                                $errNP1 = ($t_i_nega != 0 || $t_i_posi != 0) && abs(round($t_i_nega,2)) != abs(round($t_i_posi,2));
                                $errNP2 = ($t_f_nega != 0 || $t_f_posi != 0) && abs(round($t_f_nega,2)) != abs(round($t_f_posi,2));
                                $extraCols = $hayAnterior ? 2 : 0;
                            @endphp
                            <tfoot>
                                {{-- Fila 1: Suma por Naturaleza Acreedora (A) / Deudora (D) --}}
                                <tr class="{{ ($errAD1 || $errAD2 || $errAD3) ? 'table-danger' : 'table-success' }}">
                                    <td rowspan="2" class="text-center align-middle font-weight-bold text-muted">

                                    </td>
                                    <td rowspan="2" class="text-right align-middle font-weight-bold">
                                        Suma
                                    </td>
                                    <td class="text-center font-weight-bold">
                                        <span class="badge badge-success">A</span><br>
                                        <span class="badge badge-primary">D</span>
                                    </td>
                                    <td colspan="2"></td>
                                    {{-- Saldo Inicial A / D --}}
                                    <td class="text-right">
                                        @if($t_i_acre != 0 || $t_i_deud != 0)
                                            <span class="{{ $errAD1 ? 'text-danger font-weight-bold' : '' }}">
                                                {{ number_format($t_i_acre, 2) }}<br>
                                                {{ number_format($t_i_deud, 2) }}
                                            </span>
                                        @endif
                                    </td>
                                    {{-- Debe total (rowspan 2) --}}
                                    <td rowspan="2" class="text-right align-middle font-weight-bold {{ $errAD2 ? 'text-danger' : 'text-success' }}">
                                        {{ number_format($t_debe, 2) }}
                                    </td>
                                    {{-- Haber total (rowspan 2) --}}
                                    <td rowspan="2" class="text-right align-middle font-weight-bold {{ $errAD2 ? 'text-danger' : 'text-success' }}">
                                        {{ number_format($t_haber, 2) }}
                                    </td>
                                    {{-- Saldo Final A / D --}}
                                    <td class="text-right">
                                        @if($t_f_acre != 0 || $t_f_deud != 0)
                                            <span class="{{ $errAD3 ? 'text-danger font-weight-bold' : '' }}">
                                                {{ number_format($t_f_acre, 2) }}<br>
                                                {{ number_format($t_f_deud, 2) }}
                                            </span>
                                        @endif
                                    </td>
                                    {{-- Var %, columnas opcionales, Catálogo --}}
                                    <td></td>
                                    @if($hayAnterior)<td></td><td></td>@endif
                                    <td class="{{ ($errAD1 || $errAD2 || $errAD3) ? 'text-danger font-weight-bold' : 'text-success' }}">
                                        <small>
                                            @if($errAD1) ⚠ Saldo inicial no cuadra (A≠D).<br>@endif
                                            @if($errAD2) ⚠ Debe ≠ Haber.<br>@endif
                                            @if($errAD3) ⚠ Saldo final no cuadra (A≠D).<br>@endif
                                            @if(!$errAD1 && !$errAD2 && !$errAD3) ✅ OK @endif
                                        </small>
                                    </td>
                                </tr>
                                {{-- Fila 2: Suma por signo Negativo (-) / Positivo (+) --}}
                                <tr class="{{ ($errNP1 || $errNP2) ? 'table-warning' : 'table-success' }}">
                                    <td class="text-center font-weight-bold text-lg">
                                        <span class="text-danger">−</span><br>
                                        <span class="text-success">+</span>
                                    </td>
                                    <td colspan="2"></td>
                                    {{-- Saldo Inicial - / + --}}
                                    <td class="text-right">
                                        @if($t_i_nega != 0 || $t_i_posi != 0)
                                            <span class="{{ $errNP1 ? 'text-danger font-weight-bold' : '' }}">
                                                {{ number_format($t_i_nega, 2) }}<br>
                                                {{ number_format($t_i_posi, 2) }}
                                            </span>
                                        @endif
                                    </td>
                                    {{-- Saldo Final - / + --}}
                                    <td class="text-right">
                                        @if($t_f_nega != 0 || $t_f_posi != 0)
                                            <span class="{{ $errNP2 ? 'text-danger font-weight-bold' : '' }}">
                                                {{ number_format($t_f_nega, 2) }}<br>
                                                {{ number_format($t_f_posi, 2) }}
                                            </span>
                                        @endif
                                    </td>
                                    {{-- Var %, columnas opcionales, Catálogo --}}
                                    <td></td>
                                    @if($hayAnterior)<td></td><td></td>@endif
                                    <td class="{{ ($errNP1 || $errNP2) ? 'text-warning font-weight-bold' : 'text-success' }}">
                                        <small>
                                            @if($errNP1) ⚠ Saldo inicial no cuadra (−≠+).<br>@endif
                                            @if($errNP2) ⚠ Saldo final no cuadra (−≠+).<br>@endif
                                            @if(!$errNP1 && !$errNP2) ✅ OK @endif
                                        </small>
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            {{-- ================================================================
                 Recomendaciones agrupadas por tipo
                 ================================================================ --}}
            @if(!empty($hallazgos))
            <div class="card card-outline card-primary">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-clipboard-list mr-1"></i>Recomendaciones por Área</h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-minus"></i></button>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row">
                        @foreach($hallazgosPorTipo as $tipo => $items)
                        @php
                            $criticosGrupo = count(array_filter($items, fn($i) => $i['nivel'] === 'critico'));
                            $colorGrupo    = $criticosGrupo > 0 ? 'danger' : (count(array_filter($items, fn($i) => $i['nivel'] === 'medio')) > 0 ? 'warning' : 'info');
                        @endphp
                        <div class="col-md-6 mb-3">
                            <div class="card card-{{ $colorGrupo }} card-outline mb-0">
                                <div class="card-header py-2">
                                    <h3 class="card-title" style="font-size:0.9rem">
                                        <i class="fas fa-tag mr-1"></i>{{ $tipo }}
                                        <span class="badge badge-{{ $colorGrupo }} ml-1">{{ count($items) }}</span>
                                    </h3>
                                </div>
                                <div class="card-body p-2">
                                    <ul class="list-unstyled mb-0">
                                        @foreach($items as $item)
                                        <li class="mb-2" style="border-bottom:1px solid #f0f0f0;padding-bottom:6px">
                                            <span class="badge badge-{{ $item['nivel'] }} mr-1">{{ $item['codigo'] }}</span>
                                            @if($item['cuenta'])
                                                <code style="font-size:0.75rem">{{ $item['cuenta'] }}</code>
                                            @endif
                                            <div class="text-muted small mt-1">{{ $item['recomendacion'] }}</div>
                                        </li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>
            </div>
            @endif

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
<script src="{{ asset('adminlte/plugins/datatables-buttons/js/buttons.html5.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-buttons/js/buttons.print.min.js') }}"></script>
<script>
$(function () {
    var dtLang = {
        sProcessing:     'Procesando...',
        sLengthMenu:     'Mostrar _MENU_ registros',
        sZeroRecords:    'No se encontraron resultados',
        sEmptyTable:     'Ningún dato disponible en esta tabla',
        sInfo:           'Mostrando registros del _START_ al _END_ de un total de _TOTAL_ registros',
        sInfoEmpty:      'Mostrando registros del 0 al 0 de un total de 0 registros',
        sInfoFiltered:   '(filtrado de un total de _MAX_ registros)',
        sSearch:         'Buscar:',
        sUrl:            '',
        oPaginate: {
            sFirst:    'Primero',
            sLast:     'Último',
            sNext:     'Siguiente',
            sPrevious: 'Anterior'
        },
        oAria: {
            sSortAscending:  ': Activar para ordenar la columna de manera ascendente',
            sSortDescending: ': Activar para ordenar la columna de manera descendente'
        }
    };

    // Tabla de hallazgos
    $('#tbl-hallazgos').DataTable({
        responsive: true,
        autoWidth: false,
        language: dtLang,
        order: [[1, 'asc']],
        pageLength: 25,
        dom: 'Bfrtip',
        buttons: [
            { extend: 'excel', text: '<i class="fas fa-file-excel mr-1"></i>Excel', className: 'btn btn-success btn-sm' },
            { extend: 'print', text: '<i class="fas fa-print mr-1"></i>Imprimir', className: 'btn btn-secondary btn-sm' },
        ],
        columnDefs: [
            { targets: [4, 5], orderable: false }
        ]
    });

    // Tabla de balanza
    $('#tbl-balanza').DataTable({
        responsive: false,
        autoWidth: false,
        scrollX: true,
        language: dtLang,
        order: [[0, 'asc']],
        pageLength: 50,
        dom: 'Bfrtip',
        buttons: [
            { extend: 'excel', text: '<i class="fas fa-file-excel mr-1"></i>Excel', className: 'btn btn-success btn-sm' },
        ],
    });
});
</script>
@endsection

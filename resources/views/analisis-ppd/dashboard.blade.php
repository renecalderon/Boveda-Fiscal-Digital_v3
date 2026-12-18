@extends('layouts.app')

@section('features')
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-responsive/css/responsive.bootstrap4.min.css') }}">
    <style>
        .badge-liquidado    { background-color: #28a745; color:#fff; }
        .badge-parcial      { background-color: #ffc107; color:#212529; }
        .badge-pendiente    { background-color: #dc3545; color:#fff; }
        .badge-inconsistente{ background-color: #343a40; color:#fff; }
        .table-sm th, .table-sm td { padding:0.3rem !important; font-size:0.78rem !important; white-space:nowrap !important; }
        .dt-buttons { margin-bottom: 0.5rem !important; }
        .alerta-alto   { border-left: 4px solid #dc3545 !important; }
        .alerta-medio  { border-left: 4px solid #ffc107 !important; }
        .alerta-bajo   { border-left: 4px solid #17a2b8 !important; }
        .progress-bar-liquidado    { background-color: #28a745; }
        .progress-bar-parcial      { background-color: #ffc107; }
        .progress-bar-pendiente    { background-color: #dc3545; }
        .progress-bar-inconsistente{ background-color: #343a40; }
    </style>
@endsection

@php
    $labelTipo  = $tipoAnalisis === 'emitidas' ? 'Clientes (Cuentas por Cobrar)' : 'Proveedores (Cuentas por Pagar)';
    $totalFact  = $resumen['totalFacturas'];
@endphp

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-8">
                    <h4 class="m-0 text-dark">
                        Análisis PPD &mdash; {{ $nombreEmpresa ?? $rfc }}
                        <span class="badge badge-{{ $tipoAnalisis === 'emitidas' ? 'primary' : 'success' }} ml-2" style="font-size:0.75rem">{{ $labelTipo }}</span>
                    </h4>
                    <small class="text-muted">
                        RFC: <strong>{{ $rfc }}</strong> &nbsp;|&nbsp;
                        Periodo: <strong>{{ \Carbon\Carbon::parse($fi)->format('d/m/Y') }}</strong> al
                        <strong>{{ \Carbon\Carbon::parse($ff)->format('d/m/Y') }}</strong>
                    </small>
                </div>
                <div class="col-sm-4 text-right">
                    <a href="{{ route('analisis-ppd.report') }}" class="btn btn-sm btn-default">
                        <i class="fas fa-arrow-left mr-1"></i>Nuevo Análisis
                    </a>
                    <button onclick="window.print()" class="btn btn-sm btn-secondary ml-1">
                        <i class="fas fa-print mr-1"></i>Imprimir
                    </button>
                    <form action="{{ route('analisis-ppd.excel') }}" method="POST" style="display:inline">
                        @csrf
                        <input type="hidden" name="rfc"           value="{{ $rfc }}">
                        <input type="hidden" name="fecha_inicial" value="{{ $fi }}">
                        <input type="hidden" name="fecha_final"   value="{{ $ff }}">
                        <input type="hidden" name="tipo_analisis" value="{{ $tipoAnalisis }}">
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

            @if(empty($facturas))
                <div class="alert alert-info">
                    <i class="fas fa-info-circle mr-2"></i>No se encontraron CFDIs con método de pago <strong>PPD</strong> en el periodo seleccionado.
                </div>
            @else

            {{-- ================================================================
                 1. RESUMEN EJECUTIVO
                 ================================================================ --}}
            <div class="row">
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box bg-info">
                        <div class="inner">
                            <h4>{{ $resumen['totalFacturas'] }}</h4>
                            <p>CFDIs PPD</p>
                        </div>
                        <div class="icon"><i class="fas fa-file-invoice"></i></div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box bg-primary">
                        <div class="inner">
                            <h4>${{ number_format($resumen['totalFacturado'], 0) }}</h4>
                            <p>Total Facturado</p>
                        </div>
                        <div class="icon"><i class="fas fa-file-invoice-dollar"></i></div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box bg-success">
                        <div class="inner">
                            <h4>${{ number_format($resumen['totalPagado'], 0) }}</h4>
                            <p>Total Pagado</p>
                        </div>
                        <div class="icon"><i class="fas fa-check-circle"></i></div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box {{ $resumen['totalPendiente'] > 0 ? 'bg-danger' : 'bg-teal' }}">
                        <div class="inner">
                            <h4>${{ number_format($resumen['totalPendiente'], 0) }}</h4>
                            <p>Saldo Pendiente</p>
                        </div>
                        <div class="icon"><i class="fas fa-hourglass-half"></i></div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box {{ count($alertas) > 0 ? 'bg-danger' : 'bg-success' }}">
                        <div class="inner">
                            <h4>{{ count($alertas) }}</h4>
                            <p>Alertas Fiscales</p>
                        </div>
                        <div class="icon"><i class="fas fa-exclamation-triangle"></i></div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box bg-secondary">
                        <div class="inner">
                            <h4>{{ $resumen['inconsistentes'] }}</h4>
                            <p>Inconsistentes</p>
                        </div>
                        <div class="icon"><i class="fas fa-exclamation-circle"></i></div>
                    </div>
                </div>
            </div>

            {{-- Distribución de estatus --}}
            <div class="row mb-3">
                <div class="col-md-8">
                    <div class="card card-outline card-secondary">
                        <div class="card-header py-2">
                            <h3 class="card-title"><i class="fas fa-chart-pie mr-1"></i>Distribución por Estatus</h3>
                        </div>
                        <div class="card-body py-3">
                            <div class="row text-center mb-2">
                                <div class="col-3">
                                    <span class="badge badge-success p-2">{{ $resumen['liquidados'] }}</span>
                                    <div class="text-muted small mt-1">Liquidados</div>
                                </div>
                                <div class="col-3">
                                    <span class="badge badge-warning p-2 text-dark">{{ $resumen['parciales'] }}</span>
                                    <div class="text-muted small mt-1">Parciales</div>
                                </div>
                                <div class="col-3">
                                    <span class="badge badge-danger p-2">{{ $resumen['pendientes'] }}</span>
                                    <div class="text-muted small mt-1">Pendientes</div>
                                </div>
                                <div class="col-3">
                                    <span class="badge badge-dark p-2">{{ $resumen['inconsistentes'] }}</span>
                                    <div class="text-muted small mt-1">Inconsistentes</div>
                                </div>
                            </div>
                            @if($totalFact > 0)
                            <div class="progress" style="height:18px">
                                @if($resumen['liquidados'] > 0)
                                <div class="progress-bar progress-bar-liquidado" style="width:{{ round($resumen['liquidados']/$totalFact*100) }}%" title="Liquidados: {{ $resumen['liquidados'] }}">
                                    {{ round($resumen['liquidados']/$totalFact*100) }}%
                                </div>
                                @endif
                                @if($resumen['parciales'] > 0)
                                <div class="progress-bar progress-bar-parcial" style="width:{{ round($resumen['parciales']/$totalFact*100) }}%" title="Parciales: {{ $resumen['parciales'] }}">
                                    {{ round($resumen['parciales']/$totalFact*100) }}%
                                </div>
                                @endif
                                @if($resumen['pendientes'] > 0)
                                <div class="progress-bar progress-bar-pendiente" style="width:{{ round($resumen['pendientes']/$totalFact*100) }}%" title="Pendientes: {{ $resumen['pendientes'] }}">
                                    {{ round($resumen['pendientes']/$totalFact*100) }}%
                                </div>
                                @endif
                                @if($resumen['inconsistentes'] > 0)
                                <div class="progress-bar progress-bar-inconsistente" style="width:{{ round($resumen['inconsistentes']/$totalFact*100) }}%" title="Inconsistentes: {{ $resumen['inconsistentes'] }}">
                                    {{ round($resumen['inconsistentes']/$totalFact*100) }}%
                                </div>
                                @endif
                            </div>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card card-outline card-secondary">
                        <div class="card-header py-2">
                            <h3 class="card-title"><i class="fas fa-percentage mr-1"></i>Nivel de Cobranza</h3>
                        </div>
                        <div class="card-body py-3 text-center">
                            @php
                                $pct = $resumen['totalFacturado'] > 0
                                    ? round($resumen['totalPagado'] / $resumen['totalFacturado'] * 100, 1)
                                    : 0;
                            @endphp
                            <div style="font-size:2.5rem; font-weight:700; color: {{ $pct >= 90 ? '#28a745' : ($pct >= 50 ? '#ffc107' : '#dc3545') }}">
                                {{ $pct }}%
                            </div>
                            <small class="text-muted">Porcentaje liquidado del total facturado</small>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ================================================================
                 2. ALERTAS FISCALES
                 ================================================================ --}}
            @if(count($alertas) > 0)
            <div class="card card-danger card-outline">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-exclamation-triangle mr-2 text-danger"></i>
                        Alertas Fiscales
                        <span class="badge badge-danger ml-2">{{ count($alertas) }}</span>
                    </h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-minus"></i></button>
                    </div>
                </div>
                <div class="card-body p-0">
                    @php
                        $factMap   = array_column($facturas, null, 'uuid');
                        $colAlerta = $tipoAnalisis === 'emitidas' ? 'EmitidasSAT' : 'RecibidasSAT';
                    @endphp
                    <table class="table table-sm table-bordered mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th style="width:80px">Código</th>
                                <th style="width:70px">Nivel</th>
                                <th style="width:50px">P</th>
                                <th style="width:50px">X</th>
                                <th>UUID Factura</th>
                                <th>RFC</th>
                                <th>Nombre</th>
                                <th>Concepto</th>
                                <th class="text-right" style="width:120px">Monto</th>
                                <th>Descripción</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($alertas as $a)
                            @php
                                $aFact    = $factMap[$a['uuid']] ?? null;
                                $aFParts  = explode('-', $aFact['fecha'] ?? '');
                                $aYear    = $aFParts[0] ?? date('Y');
                                $aMonth   = $aFParts[1] ?? date('m');
                                $aUuid    = $a['uuid'];
                                $aUrlPdf  = $aFact ? route('cfdi.proxy', [$rfc, $colAlerta, $aYear, $aMonth, $aUuid.'.pdf']) : null;
                                $aUrlXml  = $aFact ? route('cfdi.proxy', [$rfc, $colAlerta, $aYear, $aMonth, $aUuid.'.xml']) : null;
                                $aNombre  = $tipoAnalisis === 'emitidas'
                                    ? ($aFact['nombreReceptor'] ?? '—')
                                    : ($aFact['nombreEmisor']   ?? '—');
                                $aRfc     = $tipoAnalisis === 'emitidas'
                                    ? ($aFact['rfcReceptor'] ?? $a['rfc'])
                                    : ($aFact['rfcEmisor']   ?? $a['rfc']);
                                $aConcepto = $aFact['concepto'] ?? '—';
                            @endphp
                            <tr class="alerta-{{ $a['nivel'] }}">
                                <td><code>{{ $a['codigo'] }}</code></td>
                                <td>
                                    @if($a['nivel'] === 'alto')
                                        <span class="badge badge-danger">Alto</span>
                                    @elseif($a['nivel'] === 'medio')
                                        <span class="badge badge-warning text-dark">Medio</span>
                                    @else
                                        <span class="badge badge-info">Bajo</span>
                                    @endif
                                </td>
                                <td>
                                    @if($aUrlPdf)
                                        <button onclick="abrirVisor('{{ $aUrlPdf }}','pdf','{{ strtoupper($aUuid) }}')" class="btn btn-xs btn-danger px-1 py-0"><i class="fas fa-file-pdf"></i></button>
                                    @endif
                                </td>
                                <td>
                                    @if($aUrlXml)
                                        <button onclick="abrirVisor('{{ $aUrlXml }}','xml','{{ strtoupper($aUuid) }}')" class="btn btn-xs btn-success px-1 py-0"><i class="fas fa-file-code"></i></button>
                                    @endif
                                </td>
                                <td class="text-monospace" style="font-size:0.7rem">{{ strtoupper($a['uuid']) }}</td>
                                <td>{{ $aRfc }}</td>
                                <td style="max-width:180px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis" title="{{ $aNombre }}">{{ $aNombre }}</td>
                                <td style="max-width:220px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis" title="{{ $aConcepto }}">{{ $aConcepto }}</td>
                                <td class="text-right">${{ number_format($a['monto'], 2) }}</td>
                                <td>{{ $a['mensaje'] }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @endif

            {{-- ================================================================
                 3. DETALLE POR FACTURA
                 ================================================================ --}}
            <div class="card card-primary card-outline">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-table mr-2"></i>Detalle por CFDI PPD
                    </h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-minus"></i></button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table id="tablaFacturasPPD" class="table table-bordered table-striped table-sm mb-0 w-100">
                            <thead class="thead-dark">
                                <tr>
                                    <th>#</th>
                                    <th>P</th>
                                    <th>X</th>
                                    <th>R</th>
                                    <th>Estatus</th>
                                    <th>Fecha</th>
                                    <th>Serie-Folio</th>
                                    <th>UUID</th>
                                    <th>RFC Emisor</th>
                                    <th>Nombre Emisor</th>
                                    <th>RFC Receptor</th>
                                    <th>Nombre Receptor</th>
                                    <th>Moneda</th>
                                    <th class="text-right">Total</th>
                                    <th class="text-right">Pagado</th>
                                    <th class="text-right">NC</th>
                                    <th class="text-right">Saldo</th>
                                    <th>Último Pago</th>
                                    <th># Pagos</th>
                                    <th># NC</th>
                                    <th>Estado SAT</th>
                                    <th>Observaciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($facturas as $i => $f)
                                @php
                                    $colPpd  = $tipoAnalisis === 'emitidas' ? 'EmitidasSAT' : 'RecibidasSAT';
                                    $fParts  = explode('-', $f['fecha']);
                                    $fYear   = $fParts[0] ?? date('Y');
                                    $fMonth  = $fParts[1] ?? date('m');
                                    $fUuid   = $f['uuid'];
                                    $fUrlPdf = $fUuid ? route('cfdi.proxy', [$rfc, $colPpd, $fYear, $fMonth, $fUuid.'.pdf']) : null;
                                    $fUrlXml = $fUuid ? route('cfdi.proxy', [$rfc, $colPpd, $fYear, $fMonth, $fUuid.'.xml']) : null;
                                @endphp
                                <tr>
                                    <td>{{ $i + 1 }}</td>
                                    <td>
                                        @if($fUrlPdf)
                                            <button onclick="abrirVisor('{{ $fUrlPdf }}','pdf','{{ $fUuid }}')" class="btn btn-xs btn-danger px-1 py-0"><i class="fas fa-file-pdf"></i></button>
                                        @endif
                                    </td>
                                    <td>
                                        @if($fUrlXml)
                                            <button onclick="abrirVisor('{{ $fUrlXml }}','xml','{{ $fUuid }}')" class="btn btn-xs btn-success px-1 py-0"><i class="fas fa-file-code"></i></button>
                                        @endif
                                    </td>
                                    <td>
                                        @if($fUuid)
                                            <button onclick="abrirRedDocumentos('{{ $rfc }}','{{ $fUuid }}','{{ $tipoAnalisis }}')" class="btn btn-xs btn-warning px-1 py-0" title="Red de documentos"><i class="fab fa-hubspot"></i></button>
                                        @endif
                                    </td>
                                    <td>
                                        @php
                                            $badgeMap = [
                                                'Liquidado'             => 'badge-success',
                                                'Parcialmente Pagado'   => 'badge-warning text-dark',
                                                'Pendiente'             => 'badge-danger',
                                                'Inconsistente'         => 'badge-dark',
                                            ];
                                            $badgeClass = $badgeMap[$f['estatus']] ?? 'badge-secondary';
                                        @endphp
                                        <span class="badge {{ $badgeClass }}">{{ $f['estatus'] }}</span>
                                    </td>
                                    <td>{{ $f['fecha'] }}</td>
                                    <td>{{ $f['serie'] }}</td>
                                    <td class="text-xs"><code>{{ strtoupper($f['uuid']) }}</code></td>
                                    <td>{{ $f['rfcEmisor'] }}</td>
                                    <td>{{ $f['nombreEmisor'] }}</td>
                                    <td>{{ $f['rfcReceptor'] }}</td>
                                    <td>{{ $f['nombreReceptor'] }}</td>
                                    <td>{{ $f['moneda'] }}</td>
                                    <td class="text-right">${{ number_format($f['total'], 2) }}</td>
                                    <td class="text-right text-success">${{ number_format($f['totalPagado'], 2) }}</td>
                                    <td class="text-right text-info">${{ number_format($f['totalNC'], 2) }}</td>
                                    <td class="text-right {{ $f['saldoPendiente'] > 0 ? 'text-danger font-weight-bold' : 'text-success' }}">
                                        ${{ number_format($f['saldoPendiente'], 2) }}
                                    </td>
                                    <td>{{ $f['ultimoPago'] ?? '—' }}</td>
                                    <td class="text-center">{{ count($f['pagos']) }}</td>
                                    <td class="text-center">{{ count($f['notasCredito']) }}</td>
                                    <td>
                                        @if(strtolower($f['estadoSat']) === 'cancelado')
                                            <span class="badge badge-danger">Cancelado</span>
                                        @else
                                            <span class="badge badge-success">Vigente</span>
                                        @endif
                                    </td>
                                    <td class="text-wrap" style="min-width:200px; max-width:300px">
                                        @if(!empty($f['observaciones']))
                                            <ul class="pl-3 mb-0" style="font-size:0.7rem">
                                                @foreach($f['observaciones'] as $obs)
                                                    <li>{{ $obs }}</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- ================================================================
                 4. DETALLE DE PAGOS (expandible)
                 ================================================================ --}}
            @php
                $facturasConPagos = array_filter($facturas, fn($f) => !empty($f['pagos']));
            @endphp
            @if(!empty($facturasConPagos))
            <div class="card card-success card-outline collapsed-card">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-money-check-alt mr-2"></i>Detalle de Complementos de Pago
                        <span class="badge badge-success ml-2">{{ array_sum(array_map(fn($f) => count($f['pagos']), $facturas)) }}</span>
                    </h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-plus"></i></button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table id="tablaPagos" class="table table-bordered table-striped table-sm mb-0 w-100">
                            <thead class="thead-dark">
                                <tr>
                                    <th>UUID Factura</th>
                                    <th>UUID Complemento</th>
                                    <th>P</th>
                                    <th>X</th>
                                    <th>Fecha Complemento</th>
                                    <th>Fecha Pago</th>
                                    <th>Forma de Pago</th>
                                    <th class="text-right">Saldo Anterior</th>
                                    <th class="text-right">Imp. Pagado</th>
                                    <th class="text-right">Saldo Insoluto</th>
                                    <th>Estado Complemento</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($facturas as $f)
                                    @foreach($f['pagos'] as $p)
                                    @php
                                        $colPPD2  = $tipoAnalisis === 'emitidas' ? 'EmitidasSAT' : 'RecibidasSAT';
                                        $pParts   = explode('-', $p['fechaComplemento']);
                                        $pYear    = $pParts[0] ?? date('Y');
                                        $pMonth   = $pParts[1] ?? date('m');
                                        $pUuid    = $p['uuidComplemento'];
                                        $pUrlPdf  = $pUuid ? route('cfdi.proxy', [$rfc, $colPPD2, $pYear, $pMonth, $pUuid.'.pdf']) : null;
                                        $pUrlXml  = $pUuid ? route('cfdi.proxy', [$rfc, $colPPD2, $pYear, $pMonth, $pUuid.'.xml']) : null;
                                    @endphp
                                    <tr>
                                        <td class="text-monospace" style="font-size:0.68rem">{{ strtoupper($f['uuid']) }}</td>
                                        <td class="text-monospace" style="font-size:0.68rem">{{ strtoupper($p['uuidComplemento']) }}</td>
                                        <td>
                                            @if($pUrlPdf)
                                                <button onclick="abrirVisor('{{ $pUrlPdf }}','pdf','{{ strtoupper($pUuid) }}')" class="btn btn-xs btn-danger px-1 py-0"><i class="fas fa-file-pdf"></i></button>
                                            @endif
                                        </td>
                                        <td>
                                            @if($pUrlXml)
                                                <button onclick="abrirVisor('{{ $pUrlXml }}','xml','{{ strtoupper($pUuid) }}')" class="btn btn-xs btn-success px-1 py-0"><i class="fas fa-file-code"></i></button>
                                            @endif
                                        </td>
                                        <td>{{ $p['fechaComplemento'] }}</td>
                                        <td>{{ $p['fechaPago'] }}</td>
                                        <td>{{ $p['formaDePagoP'] }}</td>
                                        <td class="text-right">${{ number_format($p['saldoAnt'], 2) }}</td>
                                        <td class="text-right text-success">${{ number_format($p['impPagado'], 2) }}</td>
                                        <td class="text-right {{ $p['saldoInsol'] > 0 ? 'text-danger' : 'text-success' }}">${{ number_format($p['saldoInsol'], 2) }}</td>
                                        <td>
                                            @if(strtolower($p['estadoSat']) === 'cancelado')
                                                <span class="badge badge-danger">Cancelado</span>
                                            @else
                                                <span class="badge badge-success">Vigente</span>
                                            @endif
                                        </td>
                                    </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            @endif

            {{-- ================================================================
                 5. NOTAS DE CRÉDITO
                 ================================================================ --}}
            @php
                $facturasConNC = array_filter($facturas, fn($f) => !empty($f['notasCredito']));
            @endphp
            @if(!empty($facturasConNC))
            <div class="card card-info card-outline collapsed-card">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-file-minus mr-2"></i>Notas de Crédito Relacionadas
                        <span class="badge badge-info ml-2">{{ array_sum(array_map(fn($f) => count($f['notasCredito']), $facturas)) }}</span>
                    </h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-plus"></i></button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table id="tablaNC" class="table table-bordered table-striped table-sm mb-0 w-100">
                            <thead class="thead-dark">
                                <tr>
                                    <th>UUID Factura</th>
                                    <th>P</th>
                                    <th>X</th>
                                    <th>UUID Nota de Crédito</th>
                                    <th>Fecha NC</th>
                                    <th>Tipo Relación</th>
                                    <th class="text-right">Total NC</th>
                                    <th>Estado SAT</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($facturas as $f)
                                    @foreach($f['notasCredito'] as $nc)
                                    @php
                                        $colNC    = $tipoAnalisis === 'emitidas' ? 'EmitidasSAT' : 'RecibidasSAT';
                                        $ncParts  = explode('-', $nc['fecha']);
                                        $ncYear   = $ncParts[0] ?? date('Y');
                                        $ncMonth  = $ncParts[1] ?? date('m');
                                        $ncUuid   = $nc['uuid'];
                                        $ncUrlPdf = $ncUuid ? route('cfdi.proxy', [$rfc, $colNC, $ncYear, $ncMonth, $ncUuid.'.pdf']) : null;
                                        $ncUrlXml = $ncUuid ? route('cfdi.proxy', [$rfc, $colNC, $ncYear, $ncMonth, $ncUuid.'.xml']) : null;
                                    @endphp
                                    <tr>
                                        <td class="text-monospace" style="font-size:0.68rem">{{ strtoupper($f['uuid']) }}</td>
                                        <td>
                                            @if($ncUrlPdf)
                                                <button onclick="abrirVisor('{{ $ncUrlPdf }}','pdf','{{ $ncUuid }}')" class="btn btn-xs btn-danger px-1 py-0"><i class="fas fa-file-pdf"></i></button>
                                            @endif
                                        </td>
                                        <td>
                                            @if($ncUrlXml)
                                                <button onclick="abrirVisor('{{ $ncUrlXml }}','xml','{{ $ncUuid }}')" class="btn btn-xs btn-success px-1 py-0"><i class="fas fa-file-code"></i></button>
                                            @endif
                                        </td>
                                        <td class="text-monospace" style="font-size:0.68rem">{{ strtoupper($nc['uuid']) }}</td>
                                        <td>{{ $nc['fecha'] }}</td>
                                        <td><span class="badge badge-secondary">{{ $nc['tipoRelacion'] }}</span></td>
                                        <td class="text-right text-info">${{ number_format($nc['total'], 2) }}</td>
                                        <td>
                                            @if(strtolower($nc['estadoSat']) === 'cancelado')
                                                <span class="badge badge-danger">Cancelado</span>
                                            @else
                                                <span class="badge badge-success">Vigente</span>
                                            @endif
                                        </td>
                                    </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            @endif

            @endif {{-- end if !empty($facturas) --}}

        </div>
    </div>
</div>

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
<script>
$(document).ready(function () {

    var dtLang = {
        search: "Buscar:", lengthMenu: "Mostrar _MENU_ registros",
        info: "Mostrando _START_ a _END_ de _TOTAL_ registros",
        infoEmpty: "Sin registros",
        paginate: { previous: "Anterior", next: "Siguiente" },
        zeroRecords: "No se encontraron registros"
    };

    var dtBase = {
        responsive: false,
        autoWidth: false,
        scrollX: true,
        paging: true,
        pageLength: 15,
        language: dtLang
    };

    if ($('#tablaFacturasPPD').length) {
        $('#tablaFacturasPPD').DataTable(Object.assign({}, dtBase, {
            columnDefs: [{ orderable: false, targets: [1, 2, 3] }],
            order: [[4, 'asc'], [5, 'asc']]
        }));
    }
    if ($('#tablaPagos').length) {
        $('#tablaPagos').DataTable(Object.assign({}, dtBase, {
            columnDefs: [{ orderable: false, targets: [2, 3] }],
            order: [[4, 'asc']]
        }));
    }
    if ($('#tablaNC').length) {
        $('#tablaNC').DataTable(Object.assign({}, dtBase, {
            columnDefs: [{ orderable: false, targets: [1, 2] }],
            order: [[4, 'asc']]
        }));
    }

    // Re-ajustar columnas al expandir cards
    $(document).on('expanded.lte.cardwidget', function () {
        setTimeout(function () {
            if ($.fn.DataTable.isDataTable('#tablaPagos')) $('#tablaPagos').DataTable().columns.adjust().draw(false);
            if ($.fn.DataTable.isDataTable('#tablaNC'))    $('#tablaNC').DataTable().columns.adjust().draw(false);
        }, 100);
    });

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
});
</script>
@endsection

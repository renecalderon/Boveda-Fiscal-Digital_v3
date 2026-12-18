@extends('layouts.app')

@section('features')
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-responsive/css/responsive.bootstrap4.min.css') }}">
    <style>
        .badge-correcto  { background-color: #28a745; color:#fff; }
        .badge-observado { background-color: #ffc107; color:#212529; }
        .badge-riesgo    { background-color: #dc3545; color:#fff; }
        .badge-cancelado { background-color: #6c757d; color:#fff; }
        .table-sm th, .table-sm td { padding:0.3rem !important; font-size:0.78rem !important; white-space:nowrap !important; }
        .alerta-alto   { border-left: 4px solid #dc3545 !important; }
        .alerta-medio  { border-left: 4px solid #ffc107 !important; }
        .alerta-bajo   { border-left: 4px solid #17a2b8 !important; }
        .progress-bar-correcto  { background-color: #28a745; }
        .progress-bar-observado { background-color: #ffc107; }
        .progress-bar-riesgo    { background-color: #dc3545; }
        .progress-bar-cancelado { background-color: #6c757d; }
        .dataTables_wrapper .dataTables_length,
        .dataTables_wrapper .dataTables_filter { margin-top: 0.75rem; }
    </style>
@endsection

@php
    $totalCfdis = $resumen['totalCfdis'];
    $tipoAnalisis = $tipoAnalisis ?? 'emitidas';
    $esEmit       = $tipoAnalisis === 'emitidas';
    $colProxy     = $esEmit ? 'EmitidasSAT' : 'RecibidasSAT';
    $labelTipo    = $esEmit ? 'Clientes (Ingreso percibido)' : 'Proveedores (IVA acreditable / retenciones)';
    $labelContraparte = $esEmit ? 'Receptor' : 'Emisor';
@endphp

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-8">
                    <h4 class="m-0 text-dark">
                        Análisis PUE {{ $esEmit ? 'Emitidas' : 'Recibidas' }} &mdash; {{ $nombreEmpresa ?? $rfc }}
                        <span class="badge badge-{{ $esEmit ? 'primary' : 'success' }} ml-2" style="font-size:0.75rem">{{ $labelTipo }}</span>
                    </h4>
                    <small class="text-muted">
                        RFC: <strong>{{ $rfc }}</strong> &nbsp;|&nbsp;
                        Periodo: <strong>{{ \Carbon\Carbon::parse($fi)->format('d/m/Y') }}</strong> al
                        <strong>{{ \Carbon\Carbon::parse($ff)->format('d/m/Y') }}</strong>
                    </small>
                </div>
                <div class="col-sm-4 text-right">
                    <a href="{{ route('analisis-pue.report') }}" class="btn btn-sm btn-default">
                        <i class="fas fa-arrow-left mr-1"></i>Nuevo Análisis
                    </a>
                    <button onclick="window.print()" class="btn btn-sm btn-secondary ml-1">
                        <i class="fas fa-print mr-1"></i>Imprimir
                    </button>
                    <form action="{{ route('analisis-pue.excel') }}" method="POST" style="display:inline">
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
                    <i class="fas fa-info-circle mr-2"></i>No se encontraron CFDIs {{ $esEmit ? 'emitidos' : 'recibidos' }} con método de pago <strong>PUE</strong> en el periodo seleccionado.
                </div>
            @else

            {{-- ================================================================
                 1. RESUMEN EJECUTIVO
                 ================================================================ --}}
            <div class="row">
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box bg-info">
                        <div class="inner">
                            <h4>{{ $resumen['totalCfdis'] }}</h4>
                            <p>CFDIs PUE</p>
                        </div>
                        <div class="icon"><i class="fas fa-file-invoice"></i></div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box bg-primary">
                        <div class="inner">
                            <h4>${{ number_format($resumen['totalIngresoPue'], 0) }}</h4>
                            <p>Ingreso PUE</p>
                        </div>
                        <div class="icon"><i class="fas fa-file-invoice-dollar"></i></div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box {{ $resumen['conForma99'] > 0 ? 'bg-danger' : 'bg-success' }}">
                        <div class="inner">
                            <h4>{{ $resumen['conForma99'] }}</h4>
                            <p>Forma "99 Por definir"</p>
                        </div>
                        <div class="icon"><i class="fas fa-question-circle"></i></div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box {{ $resumen['honorariosResico'] > 0 ? 'bg-warning' : 'bg-teal' }}">
                        <div class="inner">
                            <h4>{{ $resumen['honorariosResico'] }}</h4>
                            <p>Honorarios/RESICO c/retención observada</p>
                        </div>
                        <div class="icon"><i class="fas fa-user-tie"></i></div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box {{ $resumen['anticiposAbiertos'] > 0 ? 'bg-danger' : 'bg-teal' }}">
                        <div class="inner">
                            <h4>{{ $resumen['anticiposAbiertos'] }}<small class="ml-1" style="font-size:0.9rem">/ {{ $resumen['anticipos'] }}</small></h4>
                            <p>Anticipos sin aplicar</p>
                        </div>
                        <div class="icon"><i class="fas fa-hand-holding-usd"></i></div>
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
            </div>

            {{-- Distribución de consistencia --}}
            <div class="row mb-3">
                <div class="col-md-8">
                    <div class="card card-outline card-secondary">
                        <div class="card-header py-2">
                            <h3 class="card-title"><i class="fas fa-chart-pie mr-1"></i>Consistencia Fiscal</h3>
                        </div>
                        <div class="card-body py-3">
                            <div class="row text-center mb-2">
                                <div class="col-3">
                                    <span class="badge badge-success p-2">{{ $resumen['correctos'] }}</span>
                                    <div class="text-muted small mt-1">Correctos</div>
                                </div>
                                <div class="col-3">
                                    <span class="badge badge-warning p-2 text-dark">{{ $resumen['observados'] }}</span>
                                    <div class="text-muted small mt-1">Observados</div>
                                </div>
                                <div class="col-3">
                                    <span class="badge badge-danger p-2">{{ $resumen['riesgo'] }}</span>
                                    <div class="text-muted small mt-1">En Riesgo</div>
                                </div>
                                <div class="col-3">
                                    <span class="badge badge-secondary p-2">{{ $resumen['cancelados'] }}</span>
                                    <div class="text-muted small mt-1">Cancelados</div>
                                </div>
                            </div>
                            @if($totalCfdis > 0)
                            <div class="progress" style="height:18px">
                                @if($resumen['correctos'] > 0)
                                <div class="progress-bar progress-bar-correcto" style="width:{{ round($resumen['correctos']/$totalCfdis*100) }}%" title="Correctos: {{ $resumen['correctos'] }}">
                                    {{ round($resumen['correctos']/$totalCfdis*100) }}%
                                </div>
                                @endif
                                @if($resumen['observados'] > 0)
                                <div class="progress-bar progress-bar-observado" style="width:{{ round($resumen['observados']/$totalCfdis*100) }}%" title="Observados: {{ $resumen['observados'] }}">
                                    {{ round($resumen['observados']/$totalCfdis*100) }}%
                                </div>
                                @endif
                                @if($resumen['riesgo'] > 0)
                                <div class="progress-bar progress-bar-riesgo" style="width:{{ round($resumen['riesgo']/$totalCfdis*100) }}%" title="Riesgo: {{ $resumen['riesgo'] }}">
                                    {{ round($resumen['riesgo']/$totalCfdis*100) }}%
                                </div>
                                @endif
                                @if($resumen['cancelados'] > 0)
                                <div class="progress-bar progress-bar-cancelado" style="width:{{ round($resumen['cancelados']/$totalCfdis*100) }}%" title="Cancelados: {{ $resumen['cancelados'] }}">
                                    {{ round($resumen['cancelados']/$totalCfdis*100) }}%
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
                            <h3 class="card-title"><i class="fas fa-coins mr-1"></i>Retenciones e Ingreso en Riesgo</h3>
                        </div>
                        <div class="card-body py-2">
                            <table class="table table-sm mb-0">
                                <tr><td>ISR retenido (total)</td><td class="text-right text-success">${{ number_format($resumen['isrRetTotal'], 2) }}</td></tr>
                                <tr><td>IVA retenido (total)</td><td class="text-right text-success">${{ number_format($resumen['ivaRetTotal'], 2) }}</td></tr>
                                <tr><td>Anticipos sin aplicar</td><td class="text-right text-danger">${{ number_format($resumen['anticiposAbiertosMonto'], 2) }}</td></tr>
                                <tr class="font-weight-bold"><td>Ingreso en riesgo</td><td class="text-right text-danger">${{ number_format($resumen['montoEnRiesgo'], 2) }}</td></tr>
                            </table>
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
                        $factMap = array_column($facturas, null, 'uuid');
                    @endphp
                    <table id="tablaAlertas" class="table table-sm table-bordered mb-0 w-100">
                        <thead class="thead-light">
                            <tr>
                                <th style="width:80px">Código</th>
                                <th style="width:70px">Nivel</th>
                                <th style="width:50px">P</th>
                                <th style="width:50px">X</th>
                                <th>UUID</th>
                                <th>RFC {{ $labelContraparte }}</th>
                                <th>Nombre</th>
                                <th>Concepto</th>
                                <th class="text-right" style="width:120px">Monto</th>
                                <th>Descripción</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($alertas as $a)
                            @php
                                $aFact   = $factMap[$a['uuid']] ?? null;
                                $aParts  = explode('-', $aFact['fecha'] ?? '');
                                $aYear   = $aParts[0] ?? date('Y');
                                $aMonth  = $aParts[1] ?? date('m');
                                $aUuid   = $a['uuid'];
                                $aUrlPdf = $aFact ? route('cfdi.proxy', [$rfc, $colProxy, $aYear, $aMonth, $aUuid.'.pdf']) : null;
                                $aUrlXml = $aFact ? route('cfdi.proxy', [$rfc, $colProxy, $aYear, $aMonth, $aUuid.'.xml']) : null;
                                $aNombre   = $aFact ? ($esEmit ? $aFact['nombreReceptor'] : $aFact['nombreEmisor']) : '—';
                                $aRfc      = $aFact ? ($esEmit ? $aFact['rfcReceptor'] : $aFact['rfcEmisor']) : $a['rfc'];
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
                                <td class="text-wrap" style="min-width:240px; white-space:normal !important">{{ $a['mensaje'] }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @endif

            {{-- ================================================================
                 3. DETALLE POR CFDI
                 ================================================================ --}}
            <div class="card card-primary card-outline">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-table mr-2"></i>Detalle por CFDI PUE
                    </h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-minus"></i></button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table id="tablaFacturasPUE" class="table table-bordered table-striped table-sm mb-0 w-100">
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
                                    <th>RFC {{ $labelContraparte }}</th>
                                    <th>Nombre {{ $labelContraparte }}</th>
                                    <th>Rég. Emisor</th>
                                    <th>Forma Pago</th>
                                    <th>Tipo</th>
                                    <th class="text-right">Subtotal</th>
                                    <th class="text-right">IVA 16%</th>
                                    <th class="text-right">ISR Ret.</th>
                                    <th class="text-right">IVA Ret.</th>
                                    <th class="text-right">Total</th>
                                    <th>Estado SAT</th>
                                    <th>Observaciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($facturas as $i => $f)
                                @php
                                    $fParts  = explode('-', $f['fecha']);
                                    $fYear   = $fParts[0] ?? date('Y');
                                    $fMonth  = $fParts[1] ?? date('m');
                                    $fUuid   = $f['uuid'];
                                    $fUrlPdf = $fUuid ? route('cfdi.proxy', [$rfc, $colProxy, $fYear, $fMonth, $fUuid.'.pdf']) : null;
                                    $fUrlXml = $fUuid ? route('cfdi.proxy', [$rfc, $colProxy, $fYear, $fMonth, $fUuid.'.xml']) : null;
                                    $fRfcContra    = $esEmit ? $f['rfcReceptor'] : $f['rfcEmisor'];
                                    $fNombreContra = $esEmit ? $f['nombreReceptor'] : $f['nombreEmisor'];
                                    $badgeMap = [
                                        'Correcto'  => 'badge-success',
                                        'Observado' => 'badge-warning text-dark',
                                        'Riesgo'    => 'badge-danger',
                                        'Cancelado' => 'badge-secondary',
                                    ];
                                    $badgeClass = $badgeMap[$f['estatus']] ?? 'badge-secondary';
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
                                    <td><span class="badge {{ $badgeClass }}">{{ $f['estatus'] }}</span></td>
                                    <td>{{ $f['fecha'] }}</td>
                                    <td>{{ $f['serie'] }}</td>
                                    <td class="text-xs"><code>{{ strtoupper($f['uuid']) }}</code></td>
                                    <td>{{ $fRfcContra }}</td>
                                    <td style="max-width:180px; overflow:hidden; text-overflow:ellipsis" title="{{ $fNombreContra }}">{{ $fNombreContra }}</td>
                                    <td>{{ $f['regimenEmisor'] }}</td>
                                    <td>
                                        {{ $f['formaPago'] }}
                                        @if($f['formaPago'] === '99')<i class="fas fa-exclamation-circle text-danger ml-1" title="Por definir"></i>@endif
                                    </td>
                                    <td>
                                        @if($f['esAnticipo'])<span class="badge badge-info">Anticipo</span>@endif
                                        @if($f['esResico'])<span class="badge badge-purple">RESICO</span>@endif
                                        @if($f['esHonorario'] && !$f['esResico'])<span class="badge badge-light border">Honorario</span>@endif
                                        @if($f['esGlobal'])<span class="badge badge-secondary">Global</span>@endif
                                    </td>
                                    <td class="text-right">${{ number_format($f['subtotal'], 2) }}</td>
                                    <td class="text-right">${{ number_format($f['iva16'], 2) }}</td>
                                    <td class="text-right text-success">${{ number_format($f['isrRet'], 2) }}</td>
                                    <td class="text-right text-success">${{ number_format($f['ivaRet'], 2) }}</td>
                                    <td class="text-right font-weight-bold">${{ number_format($f['total'], 2) }}</td>
                                    <td>
                                        @if(strtolower($f['estadoSat']) === 'cancelado')
                                            <span class="badge badge-danger">Cancelado</span>
                                        @else
                                            <span class="badge badge-success">Vigente</span>
                                        @endif
                                    </td>
                                    <td class="text-wrap" style="min-width:220px; max-width:320px; white-space:normal !important">
                                        @if(!empty($f['alertas']))
                                            <ul class="pl-3 mb-0" style="font-size:0.7rem">
                                                @foreach($f['alertas'] as $obs)
                                                    <li><code>{{ $obs['codigo'] }}</code> {{ $obs['mensaje'] }}</li>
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
                 4. CICLO DE ANTICIPOS (expandible)
                 ================================================================ --}}
            @php
                $anticipos = array_filter($facturas, fn($f) => $f['esAnticipo']);
            @endphp
            @if(!empty($anticipos))
            <div class="card card-info card-outline collapsed-card">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-hand-holding-usd mr-2"></i>Ciclo de Anticipos
                        <span class="badge badge-info ml-2">{{ count($anticipos) }}</span>
                    </h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-plus"></i></button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table id="tablaAnticipos" class="table table-bordered table-striped table-sm mb-0 w-100">
                            <thead class="thead-dark">
                                <tr>
                                    <th>UUID Anticipo</th>
                                    <th>Fecha</th>
                                    <th>RFC {{ $labelContraparte }}</th>
                                    <th class="text-right">Total</th>
                                    <th>Forma Pago</th>
                                    <th># Aplicaciones</th>
                                    <th>UUID Aplicación (TR07)</th>
                                    <th>Fecha Aplicación</th>
                                    <th>Estatus</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($anticipos as $f)
                                    @if(empty($f['aplicaciones']))
                                    <tr>
                                        <td class="text-monospace" style="font-size:0.68rem">{{ strtoupper($f['uuid']) }}</td>
                                        <td>{{ $f['fecha'] }}</td>
                                        <td>{{ $esEmit ? $f['rfcReceptor'] : $f['rfcEmisor'] }}</td>
                                        <td class="text-right">${{ number_format($f['total'], 2) }}</td>
                                        <td>{{ $f['formaPago'] }}</td>
                                        <td class="text-center text-danger font-weight-bold">0</td>
                                        <td colspan="2" class="text-danger"><i class="fas fa-exclamation-triangle mr-1"></i>Sin aplicar</td>
                                        <td><span class="badge badge-danger">Abierto</span></td>
                                    </tr>
                                    @else
                                        @foreach($f['aplicaciones'] as $ap)
                                        <tr>
                                            <td class="text-monospace" style="font-size:0.68rem">{{ strtoupper($f['uuid']) }}</td>
                                            <td>{{ $f['fecha'] }}</td>
                                            <td>{{ $esEmit ? $f['rfcReceptor'] : $f['rfcEmisor'] }}</td>
                                            <td class="text-right">${{ number_format($f['total'], 2) }}</td>
                                            <td>{{ $f['formaPago'] }}</td>
                                            <td class="text-center">{{ count($f['aplicaciones']) }}</td>
                                            <td class="text-monospace" style="font-size:0.68rem">{{ strtoupper($ap['uuid']) }}</td>
                                            <td class="{{ ($ap['fecha'] && $ap['fecha'] < $f['fecha']) ? 'text-danger font-weight-bold' : '' }}">
                                                {{ $ap['fecha'] ?: '—' }}
                                                @if($ap['fecha'] && $ap['fecha'] < $f['fecha'])<i class="fas fa-exclamation-circle ml-1" title="Aplicación anterior a la emisión del anticipo"></i>@endif
                                            </td>
                                            <td><span class="badge badge-success">Aplicado</span></td>
                                        </tr>
                                        @endforeach
                                    @endif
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

    if ($('#tablaAlertas').length) {
        $('#tablaAlertas').DataTable(Object.assign({}, dtBase, {
            pageLength: 10,
            columnDefs: [{ orderable: false, targets: [2, 3] }],
            order: [[1, 'asc']]
        }));
    }
    if ($('#tablaFacturasPUE').length) {
        $('#tablaFacturasPUE').DataTable(Object.assign({}, dtBase, {
            columnDefs: [{ orderable: false, targets: [1, 2, 3] }],
            order: [[5, 'asc']]
        }));
    }
    if ($('#tablaAnticipos').length) {
        $('#tablaAnticipos').DataTable(Object.assign({}, dtBase, {
            order: [[1, 'asc']]
        }));
    }

    $(document).on('expanded.lte.cardwidget', function () {
        setTimeout(function () {
            if ($.fn.DataTable.isDataTable('#tablaAnticipos')) $('#tablaAnticipos').DataTable().columns.adjust().draw(false);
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

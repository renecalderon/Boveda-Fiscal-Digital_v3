@extends('layouts.app')

@section('features')
{{-- DataTables --}}
<link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
<style>
    .kpi-card       { border-left: 4px solid; border-radius: 4px; }
    .kpi-green      { border-color: #28a745; }
    .kpi-yellow     { border-color: #ffc107; }
    .kpi-red        { border-color: #dc3545; }
    .kpi-blue       { border-color: #007bff; }
    .badge-xml      { background:#17a2b8; color:#fff; }
    .badge-meta     { background:#6f42c1; color:#fff; }
    .diff-pill      { display:inline-block; padding:1px 6px; border-radius:999px; font-size:0.73rem; margin:1px; }
    .diff-monto     { background:#fff3cd; border:1px solid #ffc107; color:#856404; }
    .diff-estatus   { background:#f8d7da; border:1px solid #f5c6cb; color:#721c24; }
    .diff-fecha     { background:#cce5ff; border:1px solid #b8daff; color:#004085; }
    .diff-rfc       { background:#e2e3e5; border:1px solid #d6d8db; color:#383d41; }
    #tabla-emitidas_wrapper, #tabla-recibidas_wrapper,
    #tabla-solo-xml-e_wrapper, #tabla-solo-meta-e_wrapper,
    #tabla-solo-xml-r_wrapper, #tabla-solo-meta-r_wrapper   { overflow-x:auto; }
    .nav-tabs-custom .nav-link { font-size:0.85rem; }
    .pct-bar        { height:22px; border-radius:4px; font-size:0.78rem; font-weight:600; color:#fff; line-height:22px; transition:width .6s; }
</style>
@endsection

@section('content')
<div class="content-wrapper">
    {{-- Header --}}
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2 align-items-center">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">Conciliación SAT — XML vs Metadata</h4>
                    <small class="text-muted">
                        {{ strtoupper($rfc) }} &nbsp;|&nbsp;
                        {{ $fi }} al {{ $ff }} &nbsp;|&nbsp;
                        @if($tipo === 'ambas') Emitidas y Recibidas
                        @elseif($tipo === 'emitidas') Solo Emitidas
                        @else Solo Recibidas
                        @endif
                    </small>
                </div>
                <div class="col-sm-6 text-right">
                    <a href="{{ route('conciliacion-sat.report') }}" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-arrow-left mr-1"></i>Nueva consulta
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">

            {{-- ═══════════════════════════════════════════════════════════════
                 SECCIÓN 1: KPIs RESUMEN
            ════════════════════════════════════════════════════════════════ --}}
            @php
                $res = $resumen;
                $tipos = ($tipo === 'ambas') ? ['emitidas', 'recibidas'] : [$tipo];
            @endphp

            @foreach ($tipos as $t)
            @php
                $sufijo   = ucfirst($t);
                $totalXml = $res["totalXml{$sufijo}"];
                $totalMeta= $res["totalMeta{$sufijo}"];
                $conc     = $res["conciliados{$sufijo}"];
                $dif      = $res["dif{$sufijo}"];
                $sxml     = $res["soloXml{$sufijo}"];
                $smeta    = $res["soloMeta{$sufijo}"];
                $pct      = $res["pct{$sufijo}"];
                $resultado= $t === 'emitidas' ? $resultadoEmitidas : $resultadoRecibidas;
                $colorBar = $pct >= 95 ? '#28a745' : ($pct >= 80 ? '#ffc107' : '#dc3545');
            @endphp
            <div class="row">
                <div class="col-12">
                    <h5 class="text-uppercase text-muted font-weight-bold mb-2" style="font-size:0.8rem; letter-spacing:.08em">
                        <i class="{{ $t === 'emitidas' ? 'fas fa-file-invoice text-success' : 'fas fa-file-import text-warning' }} mr-1"></i>
                        {{ $t === 'emitidas' ? 'Facturas Emitidas' : 'Facturas Recibidas' }}
                    </h5>
                </div>
                {{-- KPI: XML --}}
                <div class="col-lg-2 col-md-4 col-6 mb-2">
                    <div class="card kpi-card kpi-blue p-2 mb-0 shadow-sm">
                        <div class="text-muted" style="font-size:0.72rem">XMLs cargados</div>
                        <div class="h4 mb-0 font-weight-bold text-primary">{{ number_format($totalXml) }}</div>
                    </div>
                </div>
                {{-- KPI: Metadata --}}
                <div class="col-lg-2 col-md-4 col-6 mb-2">
                    <div class="card kpi-card kpi-blue p-2 mb-0 shadow-sm">
                        <div class="text-muted" style="font-size:0.72rem">Metadata SAT</div>
                        <div class="h4 mb-0 font-weight-bold" style="color:#6f42c1">{{ number_format($totalMeta) }}</div>
                    </div>
                </div>
                {{-- KPI: Conciliados --}}
                <div class="col-lg-2 col-md-4 col-6 mb-2">
                    <div class="card kpi-card kpi-green p-2 mb-0 shadow-sm">
                        <div class="text-muted" style="font-size:0.72rem">Conciliados</div>
                        <div class="h4 mb-0 font-weight-bold text-success">{{ number_format($conc) }}</div>
                    </div>
                </div>
                {{-- KPI: Diferencias --}}
                <div class="col-lg-2 col-md-4 col-6 mb-2">
                    <div class="card kpi-card {{ $dif > 0 ? 'kpi-yellow' : 'kpi-green' }} p-2 mb-0 shadow-sm">
                        <div class="text-muted" style="font-size:0.72rem">Con diferencias</div>
                        <div class="h4 mb-0 font-weight-bold {{ $dif > 0 ? 'text-warning' : 'text-success' }}">{{ number_format($dif) }}</div>
                    </div>
                </div>
                {{-- KPI: Solo XML --}}
                <div class="col-lg-2 col-md-4 col-6 mb-2">
                    <div class="card kpi-card {{ $sxml > 0 ? 'kpi-red' : 'kpi-green' }} p-2 mb-0 shadow-sm">
                        <div class="text-muted" style="font-size:0.72rem">Solo en XML</div>
                        <div class="h4 mb-0 font-weight-bold {{ $sxml > 0 ? 'text-danger' : 'text-success' }}">{{ number_format($sxml) }}</div>
                    </div>
                </div>
                {{-- KPI: Solo Metadata --}}
                <div class="col-lg-2 col-md-4 col-6 mb-2">
                    <div class="card kpi-card {{ $smeta > 0 ? 'kpi-red' : 'kpi-green' }} p-2 mb-0 shadow-sm">
                        <div class="text-muted" style="font-size:0.72rem">Solo en Metadata</div>
                        <div class="h4 mb-0 font-weight-bold {{ $smeta > 0 ? 'text-danger' : 'text-success' }}">{{ number_format($smeta) }}</div>
                    </div>
                </div>
            </div>
            {{-- Barra porcentaje --}}
            <div class="row mb-3">
                <div class="col-12">
                    <div class="d-flex align-items-center">
                        <small class="text-muted mr-2" style="white-space:nowrap">% Conciliación:</small>
                        <div class="flex-grow-1 bg-light border rounded" style="height:22px; overflow:hidden">
                            <div class="pct-bar" style="width:{{ $pct }}%; background:{{ $colorBar }}; padding:0 8px">
                                {{ $pct }}%
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Tabs por tipo --}}
            <div class="card shadow-sm mb-4">
                <div class="card-header p-0 border-bottom-0">
                    <ul class="nav nav-tabs" id="tabs-{{ $t }}" role="tablist">
                        <li class="nav-item">
                            <a class="nav-link active" data-toggle="tab" href="#tab-dif-{{ $t }}">
                                <i class="fas fa-exclamation-triangle text-warning mr-1"></i>
                                Con diferencias <span class="badge badge-warning ml-1">{{ $dif }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" data-toggle="tab" href="#tab-sxml-{{ $t }}">
                                <i class="fas fa-times-circle text-danger mr-1"></i>
                                Solo en XML <span class="badge badge-danger ml-1">{{ $sxml }}</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" data-toggle="tab" href="#tab-smeta-{{ $t }}">
                                <i class="fas fa-ghost text-secondary mr-1"></i>
                                Solo en Metadata <span class="badge badge-secondary ml-1">{{ $smeta }}</span>
                            </a>
                        </li>
                        {{-- TAB: Conciliados (oculto para optimizar carga) --}}
                    </ul>
                </div>
                <div class="card-body p-2">
                    <div class="tab-content">

                        {{-- TAB: Con diferencias --}}
                        <div class="tab-pane fade show active" id="tab-dif-{{ $t }}">
                            @if(count($resultado['conDiferencias']) === 0)
                                <div class="alert alert-success mb-0"><i class="fas fa-check-circle mr-1"></i>Sin diferencias en el período.</div>
                            @else
                            <div class="table-responsive">
                            <table id="tabla-dif-{{ $t }}" class="table table-sm table-hover table-bordered mb-0" style="font-size:0.78rem; width:100%">
                                <thead class="thead-dark">
                                    <tr>
                                        <th>Tipo</th><th>Método</th><th>F.Pago</th>
                                        <th>Fecha</th><th>SerieFolio</th><th>Folio Fiscal</th>
                                        <th>RFC Emisor</th><th>Nombre Emisor</th><th>RFC Receptor</th><th>Nombre Receptor</th><th>Concepto</th>
                                        <th class="text-right">Total XML</th><th class="text-right">Total Meta</th>
                                        <th>Est. XML</th><th>Est. Meta</th><th>Diferencias</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($resultado['conDiferencias'] as $d)
                                    <tr>
                                        <td class="text-center font-weight-bold">{{ $d['tipoComprobante'] }}</td>
                                        <td class="text-center">{{ $d['metodoPago'] ?? '' }}</td>
                                        <td class="text-center">{{ $d['formaPago'] ?? '' }}</td>
                                        <td style="white-space:nowrap">{{ $d['fecha'] }}</td>
                                        <td style="white-space:nowrap">{{ $d['serieFolio'] ?? '' }}</td>
                                        <td style="font-size:0.65rem; white-space:nowrap">{{ strtoupper($d['uuid']) }}</td>
                                        <td style="font-size:0.7rem">{{ $d['rfcEmisor'] }}</td>
                                        <td style="font-size:0.7rem; max-width:130px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap" title="{{ $d['nombreEmisor'] ?? '' }}">{{ $d['nombreEmisor'] ?? '' }}</td>
                                        <td style="font-size:0.7rem">{{ $d['rfcReceptor'] }}</td>
                                        <td style="font-size:0.7rem; max-width:130px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap" title="{{ $d['nombreReceptor'] ?? '' }}">{{ $d['nombreReceptor'] ?? '' }}</td>
                                        <td style="font-size:0.7rem; max-width:160px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap" title="{{ $d['concepto'] ?? '' }}">{{ $d['concepto'] ?? '' }}</td>
                                        <td class="text-right">{{ number_format($d['total'],2) }}</td>
                                        <td class="text-right {{ isset($d['diferencias']['monto']) ? 'table-warning font-weight-bold' : '' }}">
                                            {{ number_format($d['totalMeta'] ?? $d['total'],2) }}
                                        </td>
                                        <td class="text-center">
                                            <span class="badge {{ $d['estatusXml'] === 'Vigente' ? 'badge-success' : 'badge-danger' }}">
                                                {{ $d['estatusXml'] }}
                                            </span>
                                        </td>
                                        <td class="text-center {{ isset($d['diferencias']['estatus']) ? 'table-danger' : '' }}">
                                            <span class="badge {{ ($d['estatusMeta'] ?? '') === 'Vigente' ? 'badge-success' : 'badge-danger' }}">
                                                {{ $d['estatusMeta'] ?? '—' }}
                                            </span>
                                        </td>
                                        <td>
                                            @if(isset($d['diferencias']['monto']))
                                                <span class="diff-pill diff-monto">Monto Δ{{ number_format($d['diferencias']['monto']['delta'],2) }}</span>
                                            @endif
                                            @if(isset($d['diferencias']['estatus']))
                                                <span class="diff-pill diff-estatus">Estatus</span>
                                            @endif
                                            @if(isset($d['diferencias']['fecha']))
                                                <span class="diff-pill diff-fecha">Fecha</span>
                                            @endif
                                            @if(isset($d['diferencias']['rfcEmisor']) || isset($d['diferencias']['rfcReceptor']))
                                                <span class="diff-pill diff-rfc">RFC</span>
                                            @endif
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            </div>
                            @endif
                        </div>

                        {{-- TAB: Solo en XML --}}
                        <div class="tab-pane fade" id="tab-sxml-{{ $t }}">
                            @if(count($resultado['soloenXml']) === 0)
                                <div class="alert alert-success mb-0"><i class="fas fa-check-circle mr-1"></i>Todos los XMLs tienen metadata asociada.</div>
                            @else
                            <div class="table-responsive">
                            <table id="tabla-sxml-{{ $t }}" class="table table-sm table-hover table-bordered mb-0" style="font-size:0.78rem; width:100%">
                                <thead class="thead-dark">
                                    <tr>
                                        <th>Tipo</th><th>Método</th><th>F.Pago</th>
                                        <th>Fecha</th><th>SerieFolio</th><th>Folio Fiscal</th>
                                        <th>RFC Emisor</th><th>Nombre Emisor</th><th>RFC Receptor</th><th>Nombre Receptor</th><th>Concepto</th>
                                        <th class="text-right">Total</th><th>Estatus</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($resultado['soloenXml'] as $d)
                                    <tr class="table-danger">
                                        <td class="text-center font-weight-bold">{{ $d['tipoComprobante'] }}</td>
                                        <td class="text-center">{{ $d['metodoPago'] ?? '' }}</td>
                                        <td class="text-center">{{ $d['formaPago'] ?? '' }}</td>
                                        <td style="white-space:nowrap">{{ $d['fecha'] }}</td>
                                        <td style="white-space:nowrap">{{ $d['serieFolio'] ?? '' }}</td>
                                        <td style="font-size:0.65rem; white-space:nowrap">{{ strtoupper($d['uuid']) }}</td>
                                        <td style="font-size:0.7rem">{{ $d['rfcEmisor'] }}</td>
                                        <td style="font-size:0.7rem; max-width:130px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap" title="{{ $d['nombreEmisor'] ?? '' }}">{{ $d['nombreEmisor'] ?? '' }}</td>
                                        <td style="font-size:0.7rem">{{ $d['rfcReceptor'] }}</td>
                                        <td style="font-size:0.7rem; max-width:130px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap" title="{{ $d['nombreReceptor'] ?? '' }}">{{ $d['nombreReceptor'] ?? '' }}</td>
                                        <td style="font-size:0.7rem; max-width:160px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap" title="{{ $d['concepto'] ?? '' }}">{{ $d['concepto'] ?? '' }}</td>
                                        <td class="text-right">{{ number_format($d['total'],2) }}</td>
                                        <td class="text-center">
                                            <span class="badge {{ $d['estatusXml'] === 'Vigente' ? 'badge-success' : 'badge-danger' }}">
                                                {{ $d['estatusXml'] }}
                                            </span>
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            </div>
                            @endif
                        </div>

                        {{-- TAB: Solo en Metadata --}}
                        <div class="tab-pane fade" id="tab-smeta-{{ $t }}">
                            @if(count($resultado['soloenMeta']) === 0)
                                <div class="alert alert-success mb-0"><i class="fas fa-check-circle mr-1"></i>Toda la metadata tiene XML asociado.</div>
                            @else
                            <div class="table-responsive">
                            <table id="tabla-smeta-{{ $t }}" class="table table-sm table-hover table-bordered mb-0" style="font-size:0.78rem; width:100%">
                                <thead class="thead-dark">
                                    <tr>
                                        <th>Tipo</th><th>Fecha</th><th>Folio Fiscal</th>
                                        <th>Emisor</th><th>Nombre Emisor</th>
                                        <th>Receptor</th><th>Nombre Receptor</th>
                                        <th class="text-right">Monto</th><th>Estatus</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($resultado['soloenMeta'] as $d)
                                    <tr class="table-warning">
                                        <td class="text-center font-weight-bold">{{ $d['tipoComprobante'] }}</td>
                                        <td style="white-space:nowrap">{{ $d['fecha'] }}</td>
                                        <td style="font-size:0.65rem; white-space:nowrap">{{ strtoupper($d['uuid']) }}</td>
                                        <td style="font-size:0.7rem">{{ $d['rfcEmisor'] }}</td>
                                        <td style="font-size:0.7rem; max-width:130px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap" title="{{ $d['nombreEmisor'] ?? '' }}">{{ $d['nombreEmisor'] ?? '' }}</td>
                                        <td style="font-size:0.7rem">{{ $d['rfcReceptor'] }}</td>
                                        <td style="font-size:0.7rem; max-width:130px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap" title="{{ $d['nombreReceptor'] ?? '' }}">{{ $d['nombreReceptor'] ?? '' }}</td>
                                        <td class="text-right">{{ number_format($d['total'],2) }}</td>
                                        <td class="text-center">
                                            <span class="badge {{ $d['estatusMeta'] === 'Vigente' ? 'badge-success' : 'badge-danger' }}">
                                                {{ $d['estatusMeta'] }}
                                            </span>
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            </div>
                            @endif
                        </div>

                        {{-- TAB: Conciliados (omitido) --}}

                    </div>{{-- /.tab-content --}}
                </div>
            </div>{{-- /.card tabs --}}

            {{-- Evolución mensual --}}
            @if(count($resultado['porMes']) > 0)
            <div class="card shadow-sm mb-4">
                <div class="card-header py-2">
                    <h6 class="card-title mb-0">
                        <i class="fas fa-chart-bar mr-1"></i>
                        Evolución mensual — {{ $t === 'emitidas' ? 'Emitidas' : 'Recibidas' }}
                    </h6>
                </div>
                <div class="card-body p-2">
                    <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Mes</th>
                                <th class="text-center"><span class="badge badge-xml">XMLs</span></th>
                                <th class="text-center"><span class="badge badge-meta">Metadata</span></th>
                                <th class="text-center text-success">Conciliados</th>
                                <th class="text-center text-warning">Con Dif.</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($resultado['porMes'] as $mes => $m)
                            <tr>
                                <td class="font-weight-bold">{{ $mes }}</td>
                                <td class="text-center">{{ number_format($m['xml']) }}</td>
                                <td class="text-center">{{ number_format($m['meta']) }}</td>
                                <td class="text-center text-success font-weight-bold">{{ number_format($m['conciliados']) }}</td>
                                <td class="text-center {{ $m['diferencias'] > 0 ? 'text-warning font-weight-bold' : '' }}">
                                    {{ number_format($m['diferencias']) }}
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                    </div>
                </div>
            </div>
            @endif

            {{-- Tipos de diferencia --}}
            @if(array_sum($resultado['tiposDiferencia']) > 0)
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card shadow-sm">
                        <div class="card-header py-2">
                            <h6 class="card-title mb-0">
                                <i class="fas fa-tags mr-1"></i>
                                Tipos de diferencia detectados — {{ $t === 'emitidas' ? 'Emitidas' : 'Recibidas' }}
                            </h6>
                        </div>
                        <div class="card-body p-3">
                            <div class="row">
                                @php $td = $resultado['tiposDiferencia']; @endphp
                                <div class="col-md-3 col-6 mb-2">
                                    <div class="diff-pill diff-monto d-block text-center p-2" style="font-size:0.85rem">
                                        <strong>{{ $td['monto'] }}</strong> diferencias de <b>Monto</b>
                                    </div>
                                </div>
                                <div class="col-md-3 col-6 mb-2">
                                    <div class="diff-pill diff-estatus d-block text-center p-2" style="font-size:0.85rem">
                                        <strong>{{ $td['estatus'] }}</strong> diferencias de <b>Estatus</b>
                                    </div>
                                </div>
                                <div class="col-md-3 col-6 mb-2">
                                    <div class="diff-pill diff-fecha d-block text-center p-2" style="font-size:0.85rem">
                                        <strong>{{ $td['fecha'] }}</strong> diferencias de <b>Fecha</b>
                                    </div>
                                </div>
                                <div class="col-md-3 col-6 mb-2">
                                    <div class="diff-pill diff-rfc d-block text-center p-2" style="font-size:0.85rem">
                                        <strong>{{ $td['rfc'] }}</strong> diferencias de <b>RFC</b>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            @endif

            <hr class="my-3">
            @endforeach
            {{-- /foreach tipos --}}

        </div>{{-- /.container-fluid --}}
    </div>{{-- /.content --}}
</div>{{-- /.content-wrapper --}}
@endsection

@section('scripts')
<script src="{{ asset('adminlte/plugins/datatables/jquery.dataTables.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-bs4/js/dataTables.bootstrap4.min.js') }}"></script>
<script>
$(function () {
    var dtOpts = {
        language: @json(config('datatables.lang', [])),
        pageLength: 25,
        scrollX: true,
        order: [[1, 'asc']],
    };

    // Init all visible tables
    $('[id^="tabla-dif-"], [id^="tabla-sxml-"], [id^="tabla-smeta-"], [id^="tabla-conc-"]').each(function () {
        var $t = $(this);
        // Only init visible ones (active tabs); lazy-init the rest on tab show
        if ($t.closest('.tab-pane').hasClass('active')) {
            $t.DataTable(dtOpts);
        }
    });

    // Lazy init on tab show
    $('a[data-toggle="tab"]').on('shown.bs.tab', function (e) {
        var targetId = $(e.target).attr('href');
        $(targetId).find('table[id^="tabla-"]').each(function () {
            if (!$.fn.DataTable.isDataTable(this)) {
                $(this).DataTable(dtOpts);
            } else {
                $(this).DataTable().columns.adjust();
            }
        });
    });
});
</script>
@endsection

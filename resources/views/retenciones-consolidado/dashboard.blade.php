@extends('layouts.app')

@section('features')
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-responsive/css/responsive.bootstrap4.min.css') }}">
@endsection
@section('content')

<div class="content-wrapper">

    {{-- ── Encabezado ── --}}
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-8">
                    <h4 class="m-0 text-dark">Retenciones Consolidadas — {{ $nombreEmpresa }}</h4>
                    <small class="text-muted">
                        RFC: <strong>{{ $rfc }}</strong> &nbsp;|&nbsp;
                        Periodo: <strong>{{ \Carbon\Carbon::parse($fi)->format('d/m/Y') }}</strong>
                        al <strong>{{ \Carbon\Carbon::parse($ff)->format('d/m/Y') }}</strong> &nbsp;|&nbsp;
                        Perspectiva: <strong>{{ ucfirst($tipoAnalisis) }}</strong>
                    </small>
                </div>
                <div class="col-sm-4 text-right">
                    <a href="{{ route('retenciones-consolidado.report') }}" class="btn btn-sm btn-default">
                        <i class="fas fa-arrow-left mr-1"></i>Nuevo Reporte
                    </a>
                    {{-- Exportar Excel --}}
                    <form method="POST" action="{{ route('retenciones-consolidado.excel') }}" class="d-inline">
                        @csrf
                        <input type="hidden" name="rfc"           value="{{ $rfc }}">
                        <input type="hidden" name="fecha_inicial" value="{{ $fi }}">
                        <input type="hidden" name="fecha_final"   value="{{ $ff }}">
                        <input type="hidden" name="tipo_analisis" value="{{ $tipoAnalisis }}">
                        <button type="submit" class="btn btn-sm btn-success ml-1">
                            <i class="fas fa-file-excel mr-1"></i>Exportar Excel
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">

            {{-- ══════════════════════════════════════════════════════════
                 1. TARJETAS DE RESUMEN GENERAL
                 ══════════════════════════════════════════════════════════ --}}
            <div class="row">
                {{-- Total líneas --}}
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box bg-info">
                        <div class="inner">
                            <h4>{{ number_format($resumen['totalVigentes']) }}</h4>
                            <p>Líneas Vigentes</p>
                        </div>
                        <div class="icon"><i class="fas fa-list"></i></div>
                    </div>
                </div>
                {{-- PUE --}}
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box bg-teal">
                        <div class="inner">
                            <h4>{{ number_format($resumen['totalPUE']) }}</h4>
                            <p>Líneas PUE</p>
                        </div>
                        <div class="icon"><i class="fas fa-file-invoice"></i></div>
                    </div>
                </div>
                {{-- PPD --}}
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box bg-navy">
                        <div class="inner">
                            <h4>{{ number_format($resumen['totalPPD']) }}</h4>
                            <p>Complementos PPD</p>
                        </div>
                        <div class="icon"><i class="fas fa-receipt"></i></div>
                    </div>
                </div>
                {{-- ISR --}}
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box bg-warning">
                        <div class="inner">
                            <h4>${{ number_format($resumen['isrTotal'], 2) }}</h4>
                            <p>ISR Total</p>
                        </div>
                        <div class="icon"><i class="fas fa-hand-holding-usd"></i></div>
                    </div>
                </div>
                {{-- IVA --}}
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box bg-orange">
                        <div class="inner">
                            <h4>${{ number_format($resumen['ivaTotal'], 2) }}</h4>
                            <p>IVA Total</p>
                        </div>
                        <div class="icon"><i class="fas fa-percent"></i></div>
                    </div>
                </div>
                {{-- Total retenciones --}}
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box bg-danger">
                        <div class="inner">
                            <h4>${{ number_format($resumen['totalRetenciones'], 2) }}</h4>
                            <p>Total Retenciones</p>
                        </div>
                        <div class="icon"><i class="fas fa-balance-scale"></i></div>
                    </div>
                </div>
            </div>

            {{-- ══════════════════════════════════════════════════════════
                 2. DESGLOSE PUE vs PPD
                 ══════════════════════════════════════════════════════════ --}}
            <div class="row">
                <div class="col-md-6">
                    <div class="card card-outline card-teal">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-file-invoice mr-1"></i>PUE — Retención en emisión</h3>
                        </div>
                        <div class="card-body p-0">
                            <table class="table table-sm table-bordered mb-0">
                                <tbody>
                                    <tr>
                                        <td class="font-weight-bold">Líneas</td>
                                        <td class="text-right">{{ number_format($resumen['totalPUE']) }}</td>
                                    </tr>
                                    <tr>
                                        <td class="font-weight-bold">Base Gravable</td>
                                        <td class="text-right">${{ number_format($resumen['isrPUE'] > 0 || $resumen['ivaPUE'] > 0 ? array_sum(array_column(array_filter($lineas, fn($l) => $l['fuente']==='PUE'), 'baseGravable')) : 0, 2) }}</td>
                                    </tr>
                                    <tr class="table-warning">
                                        <td class="font-weight-bold">ISR Retenido PUE</td>
                                        <td class="text-right">${{ number_format($resumen['isrPUE'], 2) }}</td>
                                    </tr>
                                    <tr class="table-orange">
                                        <td class="font-weight-bold">IVA Retenido PUE</td>
                                        <td class="text-right">${{ number_format($resumen['ivaPUE'], 2) }}</td>
                                    </tr>
                                    <tr class="table-danger">
                                        <td class="font-weight-bold">Subtotal PUE</td>
                                        <td class="text-right">${{ number_format($resumen['isrPUE'] + $resumen['ivaPUE'], 2) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card card-outline card-navy">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-receipt mr-1"></i>PPD — Retención en pago</h3>
                        </div>
                        <div class="card-body p-0">
                            <table class="table table-sm table-bordered mb-0">
                                <tbody>
                                    <tr>
                                        <td class="font-weight-bold">Complementos</td>
                                        <td class="text-right">{{ number_format($resumen['totalPPD']) }}</td>
                                    </tr>
                                    <tr>
                                        <td class="font-weight-bold">Base Gravable</td>
                                        <td class="text-right">${{ number_format($resumen['isrPPD'] > 0 || $resumen['ivaPPD'] > 0 ? array_sum(array_column(array_filter($lineas, fn($l) => $l['fuente']==='Complemento de Pago'), 'baseGravable')) : 0, 2) }}</td>
                                    </tr>
                                    <tr class="table-warning">
                                        <td class="font-weight-bold">ISR Retenido PPD</td>
                                        <td class="text-right">${{ number_format($resumen['isrPPD'], 2) }}</td>
                                    </tr>
                                    <tr class="table-orange">
                                        <td class="font-weight-bold">IVA Retenido PPD</td>
                                        <td class="text-right">${{ number_format($resumen['ivaPPD'], 2) }}</td>
                                    </tr>
                                    <tr class="table-danger">
                                        <td class="font-weight-bold">Subtotal PPD</td>
                                        <td class="text-right">${{ number_format($resumen['isrPPD'] + $resumen['ivaPPD'], 2) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ══════════════════════════════════════════════════════════
                 3. ALERTAS FISCALES
                 ══════════════════════════════════════════════════════════ --}}
            @if(count($alertas) > 0)
            <div class="card card-danger card-outline">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-exclamation-triangle mr-1"></i>
                        Alertas Fiscales ({{ count($alertas) }})
                    </h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-tool" data-card-widget="collapse">
                            <i class="fas fa-minus"></i>
                        </button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="thead-dark">
                            <tr>
                                <th style="width:70px">Nivel</th>
                                <th style="width:80px">Código</th>
                                <th>Tipo</th>
                                <th>RFC</th>
                                <th>Nombre</th>
                                <th>Fecha</th>
                                <th>Detalle</th>
                                <th>Acción recomendada</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($alertas as $a)
                            <tr class="{{ $a['nivel'] === 'alto' ? 'table-danger' : ($a['nivel'] === 'medio' ? 'table-warning' : 'table-light') }}">
                                <td>
                                    <span class="badge badge-{{ $a['nivel'] === 'alto' ? 'danger' : ($a['nivel'] === 'medio' ? 'warning' : 'secondary') }}">
                                        {{ strtoupper($a['nivel']) }}
                                    </span>
                                </td>
                                <td><code>{{ $a['codigo'] }}</code></td>
                                <td>{{ $a['tipo'] }}</td>
                                <td><code>{{ $a['rfc'] }}</code></td>
                                <td>{{ $a['nombre'] }}</td>
                                <td>{{ $a['fecha'] }}</td>
                                <td><small>{{ $a['detalle'] }}</small></td>
                                <td><small class="text-muted">{{ $a['accion'] }}</small></td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @endif

            {{-- ══════════════════════════════════════════════════════════
                 4. TABLA DETALLE
                 ══════════════════════════════════════════════════════════ --}}
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-table mr-1"></i>
                        Detalle de Retenciones
                        @if($resumenFiltrado['total'] !== $resumen['totalLineas'])
                            <span class="badge badge-info ml-2">{{ $resumenFiltrado['total'] }} de {{ $resumen['totalLineas'] }} filtradas</span>
                        @else
                            <span class="badge badge-secondary ml-2">{{ $resumen['totalLineas'] }} líneas</span>
                        @endif
                    </h3>
                </div>
                <div class="card-body p-0">
                    @if(count($lineas) === 0)
                        <div class="alert alert-info m-3">
                            <i class="fas fa-info-circle mr-1"></i>
                            No se encontraron retenciones con los parámetros indicados.
                        </div>
                    @else
                    <div class="table-responsive">
                        <table class="table table-sm table-hover table-bordered mb-0" id="tabla-retenciones">
                            <thead class="thead-dark">
                                <tr>
                                    <th>#</th>
                                    <th>P</th>
                                    <th>X</th>
                                    <th>R</th>
                                    <th>UUID</th>
                                    <th>Fuente</th>
                                    <th>Método</th>
                                    <th>F. Emisión</th>
                                    <th>F. Materialización</th>
                                    <th>RFC Contraparte</th>
                                    <th>Nombre</th>
                                    <th>PF/PM</th>
                                    <th class="text-right">Base Grav.</th>
                                    <th class="text-right">ISR Ret.</th>
                                    <th class="text-right">IVA Ret.</th>
                                    <th>Estado SAT</th>
                                    <th>UUID Factura PPD</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($lineas as $i => $l)
                                @php
                                    $lFecha  = explode('-', substr($l['fechaEmision'], 0, 10));
                                    $lUuid   = $l['uuid'] ?? '';
                                    $colRC   = $tipoAnalisis === 'emitidas' ? 'EmitidasSAT' : 'RecibidasSAT';
                                    $lUrlPdf = $lUuid ? route('cfdi.proxy', [$rfc, $colRC, $lFecha[0] ?? date('Y'), $lFecha[1] ?? date('m'), $lUuid.'.pdf']) : null;
                                    $lUrlXml = $lUuid ? route('cfdi.proxy', [$rfc, $colRC, $lFecha[0] ?? date('Y'), $lFecha[1] ?? date('m'), $lUuid.'.xml']) : null;
                                @endphp
                                <tr class="{{ strtolower($l['estadoSat']) === 'cancelado' ? 'text-muted bg-light' : '' }}">
                                    <td>{{ $i + 1 }}</td>
                                    <td>
                                        @if($lUrlPdf)
                                            <button onclick="abrirVisor('{{ $lUrlPdf }}','pdf','{{ strtoupper($lUuid) }}')" class="btn btn-xs btn-danger px-1 py-0"><i class="fas fa-file-pdf"></i></button>
                                        @endif
                                    </td>
                                    <td>
                                        @if($lUrlXml)
                                            <button onclick="abrirVisor('{{ $lUrlXml }}','xml','{{ strtoupper($lUuid) }}')" class="btn btn-xs btn-success px-1 py-0"><i class="fas fa-file-code"></i></button>
                                        @endif
                                    </td>
                                    <td>
                                        @if($lUuid)
                                            <button onclick="abrirRedDocumentos('{{ $rfc }}','{{ $lUuid }}','{{ $tipoAnalisis }}')" class="btn btn-xs btn-warning px-1 py-0" title="Red de documentos"><i class="fab fa-hubspot"></i></button>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="text-monospace" style="font-size:0.68rem">{{ strtoupper($l['uuid']) }}</span>
                                        <button type="button" class="btn btn-xs btn-default ml-1 btn-copy-uuid"
                                            data-uuid="{{ strtoupper($l['uuid']) }}"
                                            title="Copiar UUID">
                                            <i class="fas fa-copy fa-xs"></i>
                                        </button>
                                    </td>
                                    <td>
                                        @if($l['fuente'] === 'PUE')
                                            <span class="badge badge-success">PUE</span>
                                        @else
                                            <span class="badge badge-primary">Comp. PPD</span>
                                        @endif
                                    </td>
                                    <td>{{ $l['metodoPago'] }}</td>
                                    <td>{{ $l['fechaEmision'] }}</td>
                                    <td>
                                        @if($l['fechaMaterializacion'] !== $l['fechaEmision'])
                                            <strong class="text-primary">{{ $l['fechaMaterializacion'] }}</strong>
                                        @else
                                            {{ $l['fechaMaterializacion'] }}
                                        @endif
                                    </td>
                                    <td><code>{{ $l['rfcContraparte'] }}</code></td>
                                    <td>{{ $l['nombreContraparte'] }}</td>
                                    <td>
                                        <span class="badge badge-{{ ($l['esPF'] ?? false) ? 'warning' : 'secondary' }}">
                                            {{ ($l['esPF'] ?? false) ? 'PF' : 'PM' }}
                                        </span>
                                    </td>
                                    <td class="text-right">
                                        @if($l['baseGravable'] > 0)
                                            ${{ number_format($l['baseGravable'], 2) }}
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="text-right {{ $l['isrRet'] > 0 ? 'text-warning font-weight-bold' : 'text-muted' }}">
                                        @if($l['isrRet'] > 0)
                                            ${{ number_format($l['isrRet'], 2) }}
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="text-right {{ $l['ivaRet'] > 0 ? 'text-orange font-weight-bold' : 'text-muted' }}">
                                        @if($l['ivaRet'] > 0)
                                            ${{ number_format($l['ivaRet'], 2) }}
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>
                                        @if(strtolower($l['estadoSat']) === 'cancelado')
                                            <span class="badge badge-danger">Cancelado</span>
                                        @else
                                            <span class="badge badge-success">Vigente</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if(!empty($l['uuidFacturaPPD']))
                                            <small class="text-monospace text-info" style="font-size:0.68rem">{{ strtoupper($l['uuidFacturaPPD']) }}</small>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="bg-light font-weight-bold">
                                <tr>
                                    <td colspan="12" class="text-right">TOTALES (vigentes):</td>
                                    <td class="text-right">${{ number_format($resumenFiltrado['baseTotal'], 2) }}</td>
                                    <td class="text-right text-warning">${{ number_format($resumenFiltrado['isrTotal'], 2) }}</td>
                                    <td class="text-right text-orange">${{ number_format($resumenFiltrado['ivaTotal'], 2) }}</td>
                                    <td colspan="2"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    @endif
                </div>
            </div>

            {{-- ══════════════════════════════════════════════════════════
                 5. TABLA POR CONTRAPARTE
                 ══════════════════════════════════════════════════════════ --}}
            @if(count($contraparte) > 0)
            <div class="card card-outline card-success">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-users mr-1"></i>
                        Retenciones por Contraparte ({{ count($contraparte) }})
                    </h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-tool" data-card-widget="collapse">
                            <i class="fas fa-minus"></i>
                        </button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover table-bordered mb-0">
                            <thead class="thead-dark">
                                <tr>
                                    <th>RFC</th>
                                    <th>Nombre</th>
                                    <th>PF/PM</th>
                                    <th class="text-center">Ops.</th>
                                    <th class="text-center">PUE</th>
                                    <th class="text-center">PPD</th>
                                    <th class="text-right">Base Grav.</th>
                                    <th class="text-right">ISR</th>
                                    <th class="text-right">IVA</th>
                                    <th class="text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($contraparte as $g)
                                <tr>
                                    <td><code>{{ $g['rfc'] }}</code></td>
                                    <td>{{ $g['nombre'] }}</td>
                                    <td>
                                        <span class="badge badge-{{ ($g['esPF'] ?? false) ? 'warning' : 'secondary' }}">
                                            {{ ($g['esPF'] ?? false) ? 'PF' : 'PM' }}
                                        </span>
                                    </td>
                                    <td class="text-center">{{ $g['conteo'] }}</td>
                                    <td class="text-center">{{ $g['conteoPUE'] > 0 ? $g['conteoPUE'] : '—' }}</td>
                                    <td class="text-center">{{ $g['conteoPPD'] > 0 ? $g['conteoPPD'] : '—' }}</td>
                                    <td class="text-right">${{ number_format($g['baseGravable'], 2) }}</td>
                                    <td class="text-right font-weight-bold text-warning">${{ number_format($g['isrRet'], 2) }}</td>
                                    <td class="text-right font-weight-bold text-orange">${{ number_format($g['ivaRet'], 2) }}</td>
                                    <td class="text-right font-weight-bold">${{ number_format($g['isrRet'] + $g['ivaRet'], 2) }}</td>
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
<script>
$(document).ready(function () {

    var dtLang = {
        search: 'Buscar:', lengthMenu: 'Mostrar _MENU_ registros',
        info: 'Mostrando _START_ a _END_ de _TOTAL_ registros',
        paginate: { previous: 'Anterior', next: 'Siguiente' },
        zeroRecords: 'No se encontraron registros'
    };

    if ($('#tabla-retenciones').length) {
        $('#tabla-retenciones').DataTable({
            responsive: false,
            autoWidth: false,
            scrollX: true,
            pageLength: 25,
            order: [[8, 'asc']],
            columnDefs: [{ orderable: false, targets: [1, 2, 3] }],
            language: dtLang,
        });
    }

    // ── Copiar UUID al portapapeles ─────────────────────────────────────
    $(document).on('click', '.btn-copy-uuid', function () {
        var uuid = $(this).data('uuid');
        if (navigator.clipboard) {
            navigator.clipboard.writeText(uuid).then(function () {
                toastr.success('UUID copiado al portapapeles', '', { timeOut: 1500 });
            });
        } else {
            var $tmp = $('<input>').val(uuid).appendTo('body').select();
            document.execCommand('copy');
            $tmp.remove();
            toastr.success('UUID copiado al portapapeles', '', { timeOut: 1500 });
        }
    });

    // ── Reajustar columnas al redimensionar ────────────────────────────
    $(window).on('resize', function () {
        $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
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

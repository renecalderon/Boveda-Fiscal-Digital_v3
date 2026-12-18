@extends('layouts.app')

@section('features')
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-responsive/css/responsive.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-buttons/css/buttons.bootstrap4.min.css') }}">
    <style>
        .table-sm th, .table-sm td {
            padding: 0.25rem 0.4rem !important;
            font-size: 0.76rem !important;
            white-space: nowrap !important;
        }
        .badge-vigente   { background:#28a745; color:#fff; }
        .badge-cancelado { background:#dc3545; color:#fff; }
        .badge-tipoO     { background:#007bff; color:#fff; }
        .badge-tipoE     { background:#fd7e14; color:#fff; }
        .dt-buttons .btn { font-size: .75rem !important; }
        td.alerta { background:#fff3cd !important; }
    </style>
@endsection

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-7">
                    <h4 class="m-0 text-dark">
                        <i class="fas fa-file-invoice-dollar text-success mr-2"></i>Recibos de Nómina — {{ $nombreEmpresa }}
                    </h4>
                    <small class="text-muted">
                        RFC: <strong>{{ strtoupper($filtros['rfc']) }}</strong> &nbsp;|&nbsp;
                        Periodo ({{ $periodo['tipo'] }}): <strong>{{ $periodo['inicial'] }} al {{ $periodo['final'] }}</strong>
                        @if(!empty($filtros['tipo_nomina'])) &nbsp;|&nbsp; Tipo: <strong>{{ $filtros['tipo_nomina'] == 'O' ? 'Ordinaria' : 'Extraordinaria' }}</strong> @endif
                        @if(!empty($filtros['estado_sat'])) &nbsp;|&nbsp; Estado: <strong>{{ $filtros['estado_sat'] }}</strong> @endif
                        @foreach(['tipo_percepcion' => 'Tipo percepción', 'concepto_percepcion' => 'Concepto percepción', 'tipo_deduccion' => 'Tipo deducción', 'concepto_deduccion' => 'Concepto deducción'] as $clave => $etiqueta)
                            @if(!empty($filtros[$clave])) &nbsp;|&nbsp; {{ $etiqueta }}: <strong>{{ $filtros[$clave] }}</strong> @endif
                        @endforeach
                    </small>
                </div>
                <div class="col-sm-5 text-right">
                    <a href="{{ route('analisis-nomina.report') }}" class="btn btn-sm btn-default">
                        <i class="fas fa-arrow-left mr-1"></i>Nueva Consulta
                    </a>
                    <form action="{{ route('analisis-nomina.dashboard') }}" method="POST" style="display:inline">
                        @csrf
                        @foreach($filtros as $k => $v)
                            @if(!empty($v)) <input type="hidden" name="{{ $k }}" value="{{ $v }}"> @endif
                        @endforeach
                        <button class="btn btn-sm btn-info ml-1">
                            <i class="fas fa-chart-bar mr-1"></i>Dashboard
                        </button>
                    </form>
                    <form action="{{ route('analisis-nomina.excel') }}" method="POST" style="display:inline">
                        @csrf
                        @foreach($filtros as $k => $v)
                            @if(!empty($v)) <input type="hidden" name="{{ $k }}" value="{{ $v }}"> @endif
                        @endforeach
                        <button class="btn btn-sm btn-success ml-1">
                            <i class="fas fa-file-excel mr-1"></i>Excel
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="card card-outline card-success">
                <div class="card-body p-1">
                    <table id="tabla-nomina" class="table table-bordered table-sm table-hover w-100">
                        <thead>
                            <tr class="bg-success text-white">
                                <th>Fecha</th>
                                <th>Serie/Folio</th>
                                <th>Empleado</th>
                                <th>Depto / Puesto</th>
                                <th>Tipo</th>
                                <th>Fecha Pago</th>
                                <th>Días</th>
                                <th class="text-right">Percepciones</th>
                                <th class="text-right">Deducciones</th>
                                <th class="text-right">ISR</th>
                                <th class="text-right">Neto</th>
                                <th>Estado</th>
                                <th>Arch.</th>
                            </tr>
                        </thead>
                        <tfoot>
                            <tr class="font-weight-bold bg-light">
                                <th colspan="7" class="text-right">Totales:</th>
                                <th class="text-right" id="foot-percepciones">—</th>
                                <th class="text-right" id="foot-deducciones">—</th>
                                <th class="text-right" id="foot-isr">—</th>
                                <th class="text-right" id="foot-neto">—</th>
                                <th colspan="2"></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Modal visor PDF / XML --}}
<div class="modal fade" id="modalVisorNomina" tabindex="-1" role="dialog" aria-labelledby="modalVisorNominaLabel">
    <div class="modal-dialog modal-xl" role="document" style="max-width:92vw">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title" id="modalVisorNominaLabel">
                    <i class="fas fa-file mr-2" id="modalNominaIcono"></i>
                    <span id="modalNominaTitulo">Documento</span>
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-0" id="modalNominaCuerpo" style="min-height:75vh">
                {{-- Contenido inyectado por JS --}}
            </div>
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
<script>
(function () {
    'use strict';

    const FILTROS = @json($filtros);
    const URL_API = '{{ route("analisis-nomina.api") }}';
    const FMT = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });

    function fmt(v) { return FMT.format(parseFloat(v) || 0); }
    function esc(s) {
        return String(s || '')
            .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    const table = $('#tabla-nomina').DataTable({
        serverSide: true,
        processing: true,
        responsive: false,
        scrollX: true,
        pageLength: 25,
        lengthMenu: [[25, 50, 100, 250], [25, 50, 100, 250]],
        language: {
            url: '//cdn.datatables.net/plug-ins/1.13.6/i18n/es-ES.json',
            processing: '<i class="fas fa-spinner fa-spin mr-2"></i>Cargando…',
        },
        ajax: {
            url: URL_API,
            type: 'GET',
            data: function (d) {
                Object.assign(d, FILTROS);
            },
            error: function (xhr) {
                const msg = xhr.responseJSON?.message ?? 'Error al cargar datos.';
                $('#tabla-nomina tbody').html('<tr><td colspan="13" class="text-center text-danger">' + esc(msg) + '</td></tr>');
            },
        },
        columns: [
            // 0 fecha
            { data: 'fecha', render: d => (d || '').substring(0, 10) },
            // 1 serie/folio
            { data: 'serie', render: (d, t, r) => esc((r.serie || '') + (r.folio ? '-' + r.folio : '')) },
            // 2 empleado
            {
                data: 'nombre_receptor',
                render: (d, t, r) =>
                    '<div class="small font-weight-bold">' + esc(d) + '</div>' +
                    '<div class="text-muted" style="font-size:.7rem;font-family:monospace">' + esc(r.rfc_receptor) + '</div>'
            },
            // 3 depto/puesto
            {
                data: 'departamento',
                render: (d, t, r) =>
                    '<div class="small">' + esc(d) + '</div>' +
                    '<div class="text-muted" style="font-size:.7rem">' + esc(r.puesto) + '</div>'
            },
            // 4 tipo
            {
                data: 'tipo_nomina',
                render: d => '<span class="badge badge-tipo' + esc(d) + '">' + esc(d == 'O' ? 'Ord.' : (d == 'E' ? 'Ext.' : d)) + '</span>'
            },
            // 5 fecha pago
            { data: 'fecha_pago', render: d => (d || '').substring(0, 10) },
            // 6 días
            { data: 'dias_pagados', className: 'text-right' },
            // 7 percepciones
            { data: 'total_percepciones', className: 'text-right', render: d => fmt(d) },
            // 8 deducciones
            { data: 'total_deducciones', className: 'text-right', render: d => fmt(d) },
            // 9 ISR
            { data: 'isr_retenido', className: 'text-right', render: d => fmt(d) },
            // 10 neto
            { data: 'sueldo_neto', className: 'text-right font-weight-bold', render: d => fmt(d) },
            // 11 estado
            {
                data: 'estado_sat',
                render: d => {
                    const lower = (d || '').toLowerCase();
                    return '<span class="badge badge-' + (lower === 'cancelado' ? 'cancelado' : 'vigente') + '">' + esc(d) + '</span>';
                }
            },
            // 12 archivos
            {
                data: 'url_xml',
                orderable: false,
                render: (d, t, r) => {
                    let btns = '';
                    if (r.url_pdf) {
                        btns += '<button onclick="abrirVisorNomina(\'' + r.url_pdf.replace(/'/g,"\\x27") + '\',\'pdf\',\'' + esc(r.uuid) + '\')" class="btn btn-xs btn-danger px-1 py-0 mr-1" title="Ver PDF"><i class="fas fa-file-pdf"></i></button>';
                    }
                    if (d) {
                        btns += '<button onclick="abrirVisorNomina(\'' + d.replace(/'/g,"\\x27") + '\',\'xml\',\'' + esc(r.uuid) + '\')" class="btn btn-xs btn-secondary px-1 py-0" title="Ver XML"><i class="fas fa-file-code"></i></button>';
                    }
                    return btns || '<span class="text-muted">—</span>';
                }
            },
        ],
        order: [[0, 'asc']],
        footerCallback: function (tfoot, data, start, end, display) {
            // Totales de la página actual (data contiene los registros renderizados)
            let totalPerc = 0, totalDed = 0, totalIsr = 0, totalNeto = 0;
            data.forEach(function (r) {
                totalPerc += parseFloat(r.total_percepciones) || 0;
                totalDed  += parseFloat(r.total_deducciones)  || 0;
                totalIsr  += parseFloat(r.isr_retenido)       || 0;
                totalNeto += parseFloat(r.sueldo_neto)        || 0;
            });
            $('#foot-percepciones').text(fmt(totalPerc));
            $('#foot-deducciones').text(fmt(totalDed));
            $('#foot-isr').text(fmt(totalIsr));
            $('#foot-neto').text(fmt(totalNeto));
        },
    });

}());

// ─────────────────────────────────────────────
// Visor modal PDF / XML
// ─────────────────────────────────────────────
window.abrirVisorNomina = function(url, tipo, uuid) {
    const $modal  = $('#modalVisorNomina');
    const $cuerpo = $('#modalNominaCuerpo');
    const $titulo = $('#modalNominaTitulo');
    const $icono  = $('#modalNominaIcono');

    $cuerpo.html('<div class="text-center py-5"><div class="spinner-border text-primary"></div><p class="mt-2 text-muted">Cargando…</p></div>');
    $modal.modal('show');

    if (tipo === 'pdf') {
        $icono.attr('class', 'fas fa-file-pdf text-danger mr-2');
        $titulo.text('PDF — ' + uuid);
        $cuerpo.html('<embed src="' + url + '" type="application/pdf" width="100%" height="100%" style="min-height:75vh;display:block">');
    } else {
        $icono.attr('class', 'fas fa-file-code text-success mr-2');
        $titulo.text('XML — ' + uuid);
        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function(r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.text();
            })
            .then(function(xml) {
                const escaped = xml
                    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                $cuerpo.html(
                    '<div style="overflow:auto;max-height:75vh;background:#1e1e1e;padding:16px">' +
                    '<pre style="color:#d4d4d4;font-size:.75rem;margin:0;white-space:pre-wrap;word-break:break-all">' + escaped + '</pre>' +
                    '</div>'
                );
            })
            .catch(function(err) {
                $cuerpo.html('<div class="alert alert-danger m-3"><i class="fas fa-exclamation-triangle mr-1"></i>No se pudo cargar el archivo: ' + err.message + '</div>');
            });
    }
};

$('#modalVisorNomina').on('hidden.bs.modal', function () {
    $('#modalNominaCuerpo').html('');
});
</script>
@endsection

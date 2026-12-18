@extends('layouts.app')

@section('features')
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-responsive/css/responsive.bootstrap4.min.css') }}">
    <style>
        .table-sm th, .table-sm td {
            padding: 0.3rem !important;
            font-size: 0.8rem !important;
            white-space: nowrap !important;
        }
    </style>
@endsection

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">Facturas Recibidas &mdash; {{ $rfc }}</h4>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item"><a href="{{ route('recibidas.report') }}">Reporte Recibidas</a></li>
                        <li class="breadcrumb-item active">Tabla</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">

            {{-- Resumen --}}
            <div class="row mb-3">
                <div class="col-lg-4 col-6">
                    <div class="small-box bg-info">
                        <div class="inner">
                            <h3>{{ $facturas->count() }}</h3>
                            <p>Facturas encontradas</p>
                        </div>
                        <div class="icon"><i class="fas fa-file-invoice"></i></div>
                        <div class="small-box-footer">
                            Del {{ $fecha_inicial }} al {{ $fecha_final }}
                        </div>
                    </div>
                </div>
                <div class="col-lg-4 col-6">
                    <div class="small-box bg-success">
                        <div class="inner">
                            <h3>${{ number_format($facturas->sum(fn($f) => floatval($f->comprobante['@total'] ?? 0)), 2) }}</h3>
                            <p>Total acumulado</p>
                        </div>
                        <div class="icon"><i class="fas fa-dollar-sign"></i></div>
                        <div class="small-box-footer">&nbsp;</div>
                    </div>
                </div>
                <div class="col-lg-4 col-6">
                    <div class="small-box bg-warning">
                        <div class="inner">
                            <h3>${{ number_format($facturas->sum(fn($f) => floatval($f->comprobante['@subtotal'] ?? 0)), 2) }}</h3>
                            <p>Subtotal acumulado</p>
                        </div>
                        <div class="icon"><i class="fas fa-calculator"></i></div>
                        <div class="small-box-footer">&nbsp;</div>
                    </div>
                </div>
            </div>

            {{-- Tabla --}}
            <div class="row">
                <div class="col-12">
                    <div class="card card-primary card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-table mr-2"></i>Listado de Facturas
                            </h3>
                            <div class="card-tools">
                                <a href="{{ route('recibidas.report') }}" class="btn btn-sm btn-default">
                                    <i class="fas fa-arrow-left mr-1"></i>Nuevo Reporte
                                </a>
                                <form action="{{ route('recibidas.generate') }}" method="POST" class="d-inline">
                                    @csrf
                                    @foreach($filtros as $k => $v)
                                        @if(is_array($v))
                                            @foreach($v as $item)
                                                <input type="hidden" name="{{ $k }}[]" value="{{ $item }}">
                                            @endforeach
                                        @elseif($v !== null && $v !== '')
                                            <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                                        @endif
                                    @endforeach
                                    <button type="submit" class="btn btn-sm btn-success ml-1">
                                        <i class="fas fa-file-excel mr-1"></i>Exportar Excel
                                    </button>
                                </form>
                            </div>
                        </div>
                        <div class="card-body p-0 pt-3">
                            <div class="table-responsive">
                                <table id="tablaRecibidas" class="table table-bordered table-striped table-sm mb-0 w-100">
                                    <thead>
                                        <tr>
                                            @include('recibidas._columnas_header')
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($facturas as $factura)
                                            <tr>
                                                @include('recibidas._columnas_row')
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

{{-- Modal visor PDF / XML --}}
<div class="modal fade" id="modalVisorCFDI" tabindex="-1" role="dialog" aria-labelledby="modalVisorLabel">
    <div class="modal-dialog modal-xl" role="document" style="max-width:92vw">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title" id="modalVisorLabel">
                    <i class="fas fa-file mr-2" id="modalIcono"></i>
                    <span id="modalTitulo">Documento</span>
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-0" id="modalCuerpo" style="min-height:75vh">
                {{-- Contenido inyectado por JS --}}
            </div>
        </div>
    </div>
</div>

@include('components.modal-red-documentos')
@endsection

@section('scripts')
<script src="{{ asset('adminlte/plugins/datatables/jquery.dataTables.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-bs4/js/dataTables.bootstrap4.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-responsive/js/dataTables.responsive.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-responsive/js/responsive.bootstrap4.min.js') }}"></script>
<script>
$(document).ready(function () {
    $('#tablaRecibidas').DataTable({
        responsive: false,
        autoWidth: false,
        scrollX: true,
        paging: true,
        columnDefs: [
            { orderable: false, targets: [1, 2, 3] }  // P, X y R no son ordenables
        ],
        language: {
            search: "Buscar:",
            lengthMenu: "Mostrar _MENU_ registros",
            info: "Mostrando _START_ a _END_ de _TOTAL_ registros",
            paginate: { previous: "Anterior", next: "Siguiente" },
            zeroRecords: "No se encontraron registros"
        },
        order: [[5, 'asc']]  // Metodo (desplazado por columnas P, X y R)
    });

    // ----------------------------------------------------------------
    // Visor modal PDF / XML
    // ----------------------------------------------------------------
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
                .then(r => {
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    return r.text();
                })
                .then(xml => {
                    const escaped = xml
                        .replace(/&/g, '&amp;')
                        .replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;');
                    $cuerpo.html(
                        barraDescargaXml(xml, uuid) + `<div style="overflow:auto;max-height:75vh;background:#1e1e1e;padding:16px">
                            <pre style="color:#d4d4d4;font-size:.75rem;margin:0;white-space:pre-wrap;word-break:break-all">${escaped}</pre>
                        </div>`
                    );
                })
                .catch(err => {
                    $cuerpo.html(`<div class="alert alert-danger m-3"><i class="fas fa-exclamation-triangle mr-1"></i>No se pudo cargar el archivo: ${err.message}</div>`);
                });
        }
    };

    $('#modalVisorCFDI').on('hidden.bs.modal', function () {
        $('#modalCuerpo').html('');
    });
});
</script>
@endsection

@extends('layouts.app')

@section('features')
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-responsive/css/responsive.bootstrap4.min.css') }}">
@endsection

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6"><h4 class="m-0">Declaraciones SAT</h4></div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Inicio</a></li>
                        <li class="breadcrumb-item active">Declaraciones SAT</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
            @if (session('warning'))<div class="alert alert-warning">{{ session('warning') }}</div>@endif

            <div class="card card-primary card-outline collapsed-card">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-filter mr-2"></i>Filtros</h3>
                    <div class="card-tools"><button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-plus"></i></button></div>
                </div>
                <div class="card-body">
                    <form id="formFiltros">
                        <div class="row">
                            <div class="col-md-3 form-group">
                                <label for="empresa_id">Empresa</label>
                                <select id="empresa_id" class="form-control select2">
                                    <option value="">Todas las empresas autorizadas</option>
                                    @foreach($empresas as $empresa)
                                        <option value="{{ $empresa->id }}">{{ $empresa->razonsocial }} — {{ $empresa->rfc }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2 form-group"><label for="ejercicio">Ejercicio</label><input id="ejercicio" type="number" min="1900" max="9999" class="form-control"></div>
                            <div class="col-md-2 form-group">
                                <label for="periodo">Mes</label>
                                <select id="periodo" class="form-control"><option value="">Todos</option>@for($mes = 1; $mes <= 12; $mes++)<option value="{{ $mes }}">{{ $mes }}</option>@endfor</select>
                            </div>
                            <div class="col-md-3 form-group">
                                <label for="tipo_declaracion">Tipo de declaración</label>
                                <select id="tipo_declaracion" class="form-control"><option value="">Todos</option>@foreach(config('declaraciones.tipos_declaracion') as $clave => $etiqueta)<option value="{{ $clave }}">{{ $etiqueta }}</option>@endforeach</select>
                            </div>
                            <div class="col-md-2 form-group">
                                <label for="tipo_presentacion">Presentación</label>
                                <select id="tipo_presentacion" class="form-control"><option value="">Todas</option>@foreach(config('declaraciones.tipos_presentacion') as $clave => $etiqueta)<option value="{{ $clave }}">{{ $etiqueta }}</option>@endforeach</select>
                            </div>
                            <div class="col-md-3 form-group">
                                <label for="estado_extraccion">Estado de procesamiento</label>
                                <select id="estado_extraccion" class="form-control">
                                    <option value="">Todos</option><option value="pendiente">Pendiente</option><option value="procesando">Procesando</option><option value="procesada">Procesada</option><option value="pendiente_revision">Pendiente de revisión</option><option value="error">Error</option>
                                </select>
                            </div>
                            <div class="col-md-3 form-group">
                                <label for="estado_pago">Estado de pago</label>
                                <select id="estado_pago" class="form-control">
                                    <option value="">Todos</option><option value="sin_evidencia">Sin evidencia</option><option value="pendiente_acreditar">Pendiente de acreditar</option><option value="pagado">Pagado</option><option value="no_aplica">No aplica</option>
                                </select>
                            </div>
                            <div class="col-md-6 form-group d-flex align-items-end">
                                <button class="btn btn-primary mr-2" type="submit"><i class="fas fa-search mr-1"></i>Aplicar</button>
                                <button class="btn btn-default" id="limpiarFiltros" type="button">Limpiar</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card card-primary card-outline">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-file-invoice mr-2"></i>Declaraciones registradas</h3>
                    <div class="card-tools">
                        @can('declaraciones-sat-exportar')<a href="{{ route('declaraciones-sat.exportar') }}" id="exportarDeclaraciones" class="btn btn-sm btn-success"><i class="fas fa-file-excel mr-1"></i>Excel</a>@endcan
                        @can('declaraciones-sat-cargar')
                            <a href="{{ route('declaraciones-sat.create') }}" class="btn btn-sm btn-primary"><i class="fas fa-upload mr-1"></i>Cargar documentos</a>
                        @endcan
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table id="tablaDeclaraciones" class="table table-bordered table-striped table-sm w-100">
                            <thead><tr><th>Empresa / RFC</th><th>Ejercicio</th><th>Periodo</th><th>Tipo de declaración</th><th>Presentación</th><th>Fecha de presentación</th><th>Número de operación</th><th>Impuestos</th><th>Importe a cargo</th><th>Cantidad a pagar</th><th>Estado de pago</th><th>Procesamiento</th><th>Documentos</th><th>Acciones</th></tr></thead>
                        </table>
                    </div>
                </div>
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
<script>
$(function () {
    const esc = valor => $('<div>').text(valor ?? '').html();
    const texto = valor => esc(valor || 'Pendiente de extracción');
    const dinero = valor => valor ? '$' + esc(valor) : '—';
    const badgesPago = {sin_evidencia: 'secondary', pendiente_acreditar: 'warning', pagado: 'success', no_aplica: 'info'};
    const badgesExtraccion = {pendiente: 'secondary', procesando: 'info', procesada: 'success', pendiente_revision: 'warning', error: 'danger'};
    const tabla = $('#tablaDeclaraciones').DataTable({
        processing: true,
        serverSide: true,
        scrollX: true,
        pageLength: 25,
        order: [[5, 'desc']],
        ajax: {
            url: '{{ route('declaraciones-sat.datos') }}',
            data: function (data) {
                ['empresa_id', 'ejercicio', 'periodo', 'tipo_declaracion', 'tipo_presentacion', 'estado_extraccion', 'estado_pago'].forEach(function (campo) {
                    data[campo] = $('#' + campo).val();
                });
            }
        },
        columnDefs: [{orderable: false, targets: [7, 12, 13]}],
        columns: [
            {data: null, render: d => '<strong>' + esc(d.empresa) + '</strong><br><small>' + esc(d.rfc) + '</small>'},
            {data: 'ejercicio'},
            {data: 'periodo'},
            {data: 'tipo_declaracion', render: texto},
            {data: null, render: d => '<span class="badge badge-' + (d.tipo_presentacion === 'Complementaria' ? 'warning' : 'secondary') + '">' + esc(d.tipo_presentacion) + '</span>'},
            {data: 'fecha_presentacion', render: texto},
            {data: 'numero_operacion', render: texto},
            {data: 'impuestos', render: texto},
            {data: 'total_cargo', render: dinero},
            {data: 'total_pagar', render: dinero},
            {data: 'estado_pago', render: valor => '<span class="badge badge-' + (badgesPago[valor] || 'secondary') + '">' + esc((valor || 'sin_evidencia').replaceAll('_', ' ')) + '</span>'},
            {data: 'estado_extraccion', render: valor => '<span class="badge badge-' + (badgesExtraccion[valor] || 'secondary') + '">' + esc((valor || 'pendiente').replaceAll('_', ' ')) + '</span>'},
            {data: 'documentos', render: valor => '<span class="badge badge-info">' + esc(valor) + '</span>'},
            {data: null, render: d => '<a class="btn btn-xs btn-primary" href="' + esc(d.url) + '"><i class="fas fa-eye mr-1"></i>Detalle</a>'}
        ],
        language: {search: 'Buscar:', lengthMenu: 'Mostrar _MENU_ registros', info: 'Mostrando _START_ a _END_ de _TOTAL_ registros', infoFiltered: '(filtrados de _MAX_)', processing: 'Consultando declaraciones...', paginate: {previous: 'Anterior', next: 'Siguiente'}, zeroRecords: 'No se encontraron declaraciones'}
    });

    $('#formFiltros').on('submit', function (event) { event.preventDefault(); tabla.draw(); });
    $('#exportarDeclaraciones').on('click', function (event) {
        event.preventDefault();
        window.location.href = '{{ route('declaraciones-sat.exportar') }}?' + $('#formFiltros').serialize();
    });
    $('#limpiarFiltros').on('click', function () {
        $('#formFiltros')[0].reset();
        $('#formFiltros .select2').val('').trigger('change');
        tabla.draw();
    });
});
</script>
@endsection

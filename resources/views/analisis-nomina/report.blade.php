@extends('layouts.app')

@section('features')
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/select2/css/select2.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css') }}">
@endsection

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">
                        <i class="fas fa-file-invoice-dollar mr-2 text-success"></i>Análisis de Recibos de Nómina
                    </h4>
                    <small class="text-muted">Consulta, análisis y exportación de CFDIs de nómina almacenados en MongoDB</small>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item active">Análisis de Nómina</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="row justify-content-center">
                <div class="col-md-9">
                    <div class="card card-success card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-sliders-h mr-2"></i>Parámetros de Consulta
                            </h3>
                        </div>
                        <div class="card-body">

                            @if($errors->any())
                                <div class="alert alert-danger alert-dismissible">
                                    <button type="button" class="close" data-dismiss="alert">&times;</button>
                                    <ul class="mb-0">
                                        @foreach($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <form method="POST" id="form-nomina">
                                @csrf

                                {{-- Empresa --}}
                                <div class="form-group">
                                    <label for="rfc">Empresa / RFC</label>
                                    <select name="rfc" id="rfc" class="form-control select2" style="width:100%" required>
                                        <option value="">Seleccione una empresa…</option>
                                        @foreach($empresasDisponibles as $empresa)
                                            <option value="{{ $empresa->rfc }}" {{ old('rfc') == $empresa->rfc ? 'selected' : '' }}>
                                                {{ $empresa->razonsocial }} ({{ $empresa->rfc }})
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                {{-- Fechas de emisión --}}
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="fecha_inicial">Fecha Inicial de Emisión</label>
                                            <input type="date" name="fecha_inicial" id="fecha_inicial"
                                                class="form-control" value="{{ old('fecha_inicial') }}">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="fecha_final">Fecha Final de Emisión</label>
                                            <input type="date" name="fecha_final" id="fecha_final"
                                                class="form-control" value="{{ old('fecha_final') }}">
                                        </div>
                                    </div>
                                </div>

                                {{-- Fechas de pago (@fechapago del complemento de nómina) --}}
                                <div class="row">
                                    <div class="col-md-12">
                                        <p class="text-muted mb-2" style="font-size:.85rem">
                                            <i class="fas fa-info-circle mr-1"></i>
                                            Capture <strong>uno u otro</strong> par de fechas: al llenar las de
                                            <strong>Emisión</strong> se desactivan las de <strong>Pago</strong> y viceversa.
                                            La fecha de pago es la <code>@fechapago</code> del recibo, que puede caer en un
                                            mes distinto al de emisión.
                                        </p>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="fecha_pago_inicial">Fecha Inicial de Pago</label>
                                            <input type="date" name="fecha_pago_inicial" id="fecha_pago_inicial"
                                                class="form-control" value="{{ old('fecha_pago_inicial') }}">
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="fecha_pago_final">Fecha Final de Pago</label>
                                            <input type="date" name="fecha_pago_final" id="fecha_pago_final"
                                                class="form-control" value="{{ old('fecha_pago_final') }}">
                                        </div>
                                    </div>
                                </div>

                                {{-- Filtros adicionales (colapsables) --}}
                                <div class="card card-body bg-light mb-3 p-2">
                                    <a class="text-muted small" data-toggle="collapse" href="#filtros-avanzados">
                                        <i class="fas fa-filter mr-1"></i>Filtros adicionales <i class="fas fa-chevron-down"></i>
                                    </a>
                                    <div class="collapse mt-2" id="filtros-avanzados">
                                        <div class="row">
                                            <div class="col-md-4">
                                                <div class="form-group mb-2">
                                                    <label class="small">Tipo Nómina</label>
                                                    <select name="tipo_nomina" class="form-control form-control-sm">
                                                        <option value="">Todas</option>
                                                        <option value="O" {{ old('tipo_nomina') == 'O' ? 'selected' : '' }}>Ordinaria (O)</option>
                                                        <option value="E" {{ old('tipo_nomina') == 'E' ? 'selected' : '' }}>Extraordinaria (E)</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group mb-2">
                                                    <label class="small">Estado SAT</label>
                                                    <select name="estado_sat" class="form-control form-control-sm">
                                                        <option value="">Todos</option>
                                                        <option value="Vigente"   {{ old('estado_sat') == 'Vigente'   ? 'selected' : '' }}>Vigente</option>
                                                        <option value="Cancelado" {{ old('estado_sat') == 'Cancelado' ? 'selected' : '' }}>Cancelado</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group mb-2">
                                                    <label class="small">RFC Empleado</label>
                                                    <input type="text" name="rfc_receptor" class="form-control form-control-sm"
                                                        placeholder="RFC del empleado" value="{{ old('rfc_receptor') }}" maxlength="13">
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group mb-2">
                                                    <label class="small">Nombre Empleado</label>
                                                    <input type="text" name="nombre_receptor" class="form-control form-control-sm"
                                                        placeholder="Nombre parcial" value="{{ old('nombre_receptor') }}" maxlength="200">
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group mb-2">
                                                    <label class="small">Departamento</label>
                                                    <input type="text" name="departamento" class="form-control form-control-sm"
                                                        placeholder="Nombre parcial" value="{{ old('departamento') }}" maxlength="200">
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group mb-2">
                                                    <label class="small">Puesto</label>
                                                    <input type="text" name="puesto" class="form-control form-control-sm"
                                                        placeholder="Nombre parcial" value="{{ old('puesto') }}" maxlength="200">
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group mb-2">
                                                    <label class="small">Tipo de Percepción</label>
                                                    <input type="text" name="tipo_percepcion" class="form-control form-control-sm"
                                                        placeholder="Clave SAT, ej. 001" value="{{ old('tipo_percepcion') }}" maxlength="10">
                                                </div>
                                            </div>
                                            <div class="col-md-8">
                                                <div class="form-group mb-2">
                                                    <label class="small">Concepto de Percepción</label>
                                                    <input type="text" name="concepto_percepcion" class="form-control form-control-sm"
                                                        placeholder="Concepto parcial, ej. Vacaciones" value="{{ old('concepto_percepcion') }}" maxlength="200">
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group mb-2">
                                                    <label class="small">Tipo de Deducción</label>
                                                    <input type="text" name="tipo_deduccion" class="form-control form-control-sm"
                                                        placeholder="Clave SAT, ej. 002" value="{{ old('tipo_deduccion') }}" maxlength="10">
                                                </div>
                                            </div>
                                            <div class="col-md-8">
                                                <div class="form-group mb-2">
                                                    <label class="small">Concepto de Deducción</label>
                                                    <input type="text" name="concepto_deduccion" class="form-control form-control-sm"
                                                        placeholder="Concepto parcial, ej. IMSS" value="{{ old('concepto_deduccion') }}" maxlength="200">
                                                </div>
                                            </div>
                                            <div class="col-md-12">
                                                <div class="form-group mb-0">
                                                    <label class="small">UUID específico</label>
                                                    <input type="text" name="uuid" class="form-control form-control-sm"
                                                        placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"
                                                        value="{{ old('uuid') }}" maxlength="36" style="font-family:monospace">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Botones de acción --}}
                                <div class="text-right">
                                    <button type="submit"
                                        formaction="{{ route('analisis-nomina.tabla') }}"
                                        class="btn btn-primary">
                                        <i class="fas fa-table mr-1"></i>Ver Tabla
                                    </button>
                                    <button type="submit"
                                        formaction="{{ route('analisis-nomina.dashboard') }}"
                                        class="btn btn-info ml-2">
                                        <i class="fas fa-chart-bar mr-1"></i>Dashboard
                                    </button>
                                    <button type="submit"
                                        formaction="{{ route('analisis-nomina.excel') }}"
                                        class="btn btn-success ml-2">
                                        <i class="fas fa-file-excel mr-1"></i>Exportar Excel
                                    </button>
                                </div>
                            </form>

                        </div>
                    </div>

                    {{-- Información sobre el módulo --}}
                    <div class="row">
                        <div class="col-md-4">
                            <div class="info-box">
                                <span class="info-box-icon bg-success"><i class="fas fa-table"></i></span>
                                <div class="info-box-content">
                                    <span class="info-box-text">Ver Tabla</span>
                                    <span class="info-box-number small text-muted">Consulta paginada con DataTables server-side. Soporta grandes volúmenes.</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="info-box">
                                <span class="info-box-icon bg-info"><i class="fas fa-chart-bar"></i></span>
                                <div class="info-box-content">
                                    <span class="info-box-text">Dashboard</span>
                                    <span class="info-box-number small text-muted">KPIs, gráficas mensuales y distribución por departamento.</span>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="info-box">
                                <span class="info-box-icon bg-warning"><i class="fas fa-file-excel"></i></span>
                                <div class="info-box-content">
                                    <span class="info-box-text">Exportar Excel</span>
                                    <span class="info-box-number small text-muted">Descarga con hoja de resumen + detalle con formato moneda y autofilters.</span>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script src="{{ asset('adminlte/plugins/select2/js/select2.full.min.js') }}"></script>
<script>
$(function () {
    $('.select2').select2({ theme: 'bootstrap4' });

    // Emisión y fecha de pago son excluyentes: al capturar un par se desactiva el
    // otro. Los inputs deshabilitados no se envían, así que el servidor recibe
    // sólo el criterio elegido.
    var $emision = $('#fecha_inicial, #fecha_final');
    var $pago    = $('#fecha_pago_inicial, #fecha_pago_final');

    function sincronizarFiltrosFecha() {
        var hayPago    = $pago.filter(function () { return this.value; }).length > 0;
        var hayEmision = $emision.filter(function () { return this.value; }).length > 0;

        $emision.prop('disabled', hayPago).toggleClass('bg-light', hayPago);
        $pago.prop('disabled', !hayPago && hayEmision).toggleClass('bg-light', !hayPago && hayEmision);
    }

    $emision.add($pago).on('change input', sincronizarFiltrosFecha);
    sincronizarFiltrosFecha();
});
</script>
@endsection

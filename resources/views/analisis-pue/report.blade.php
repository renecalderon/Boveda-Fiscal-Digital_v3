@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">Análisis de CFDI PUE Emitidas</h4>
                    <small class="text-muted">Consistencia del ingreso percibido: forma de pago, honorarios/RESICO y ciclo de anticipos</small>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item active">Análisis PUE</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="row justify-content-center">
                <div class="col-md-7">
                    <div class="card card-teal card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-search-dollar mr-2"></i>Parámetros del Análisis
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

                            <form action="{{ route('analisis-pue.dashboard') }}" method="POST">
                                @csrf

                                <div class="form-group">
                                    <label for="rfc">Empresa / RFC</label>
                                    <select name="rfc" id="rfc" class="form-control select2" style="width:100%" required>
                                        <option value="">Seleccione una empresa...</option>
                                        @foreach($empresasDisponibles as $empresa)
                                            <option value="{{ $empresa->rfc }}" {{ old('rfc') == $empresa->rfc ? 'selected' : '' }}>
                                                {{ $empresa->razonsocial }} ({{ $empresa->rfc }})
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="fecha_inicial">Fecha Inicial de Emisión</label>
                                            <input type="date" name="fecha_inicial" id="fecha_inicial"
                                                class="form-control" value="{{ old('fecha_inicial') }}" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="fecha_final">Fecha Final de Emisión</label>
                                            <input type="date" name="fecha_final" id="fecha_final"
                                                class="form-control" value="{{ old('fecha_final') }}" required>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label>Tipo de Análisis</label>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="card card-body bg-light mb-0 h-100">
                                                <div class="icheck-primary">
                                                    <input type="radio" id="tipo_emitidas" name="tipo_analisis"
                                                        value="emitidas" {{ old('tipo_analisis', 'emitidas') == 'emitidas' ? 'checked' : '' }}>
                                                    <label for="tipo_emitidas">
                                                        <i class="fas fa-file-upload mr-1 text-primary"></i>
                                                        <strong>Emitidas (Clientes)</strong><br>
                                                        <small class="text-muted">Ingreso percibido: PUE que mi empresa emitió a sus clientes</small>
                                                    </label>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="card card-body bg-light mb-0 h-100">
                                                <div class="icheck-success">
                                                    <input type="radio" id="tipo_recibidas" name="tipo_analisis"
                                                        value="recibidas" {{ old('tipo_analisis') == 'recibidas' ? 'checked' : '' }}>
                                                    <label for="tipo_recibidas">
                                                        <i class="fas fa-file-download mr-1 text-success"></i>
                                                        <strong>Recibidas (Proveedores)</strong><br>
                                                        <small class="text-muted">IVA acreditable y retenciones: PUE recibidos de proveedores</small>
                                                    </label>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="callout callout-info py-2 mb-3">
                                    <small class="text-muted">
                                        <i class="fas fa-info-circle mr-1 text-primary"></i>
                                        Analiza CFDI de ingreso (tipo I) con método de pago
                                        <strong>PUE</strong> (Pago en Una sola Exhibición) en el periodo seleccionado.
                                    </small>
                                </div>

                                <div class="text-right mt-3">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-search-dollar mr-1"></i>Analizar
                                    </button>
                                    <button type="submit" formaction="{{ route('analisis-pue.excel') }}" class="btn btn-success ml-2">
                                        <i class="fas fa-file-excel mr-1"></i>Exportar Excel
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    {{-- Leyenda de criterios --}}
                    <div class="card card-secondary card-outline mt-3">
                        <div class="card-header p-2">
                            <h3 class="card-title"><i class="fas fa-info-circle mr-1"></i>Qué vigila este análisis</h3>
                            <div class="card-tools">
                                <button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-plus"></i></button>
                            </div>
                        </div>
                        <div class="card-body" style="display:none">
                            <div class="row text-center mb-2">
                                <div class="col-3"><span class="badge badge-success p-2">Correcto</span><br><small>Sin observaciones</small></div>
                                <div class="col-3"><span class="badge badge-warning p-2 text-dark">Observado</span><br><small>Alerta media/baja</small></div>
                                <div class="col-3"><span class="badge badge-danger p-2">Riesgo</span><br><small>Alerta alta</small></div>
                                <div class="col-3"><span class="badge badge-secondary p-2">Cancelado</span><br><small>Estado SAT</small></div>
                            </div>
                            <hr>
                            <ul class="mb-0" style="font-size:0.8rem">
                                <li><strong>Consistencia método/forma:</strong> PUE con forma "99 Por definir" (debió ser PPD), efectivo &gt; $2,000, factura global.</li>
                                <li><strong>Honorarios y RESICO:</strong> honorarios PF a PM sin ISR/IVA retenido; RESICO (626) con retención distinta a 1.25%.</li>
                                <li><strong>Anticipos:</strong> anticipos sin aplicar (sin egreso TipoRelacion 07) y desfase de fechas entre el anticipo y su aplicación.</li>
                                <li><strong>Otros:</strong> cancelaciones, y moneda extranjera con tipo de cambio sospechoso.</li>
                            </ul>
                            <hr>
                            <small class="text-muted">
                                Nota: el PUE no genera complemento de pago, por lo que la fecha de cobro se asume igual a la
                                de emisión. El cruce de fechas del anticipo se verifica contra su CFDI de aplicación (TipoRelacion 07),
                                buscado en un rango de ±12 meses.
                            </small>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
$(document).ready(function () {
    $('.select2').select2({ theme: 'bootstrap4', placeholder: 'Seleccione una empresa...', allowClear: true });
});
</script>
@endsection

@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">Análisis de CFDI PPD, Anticipos y Saldos</h4>
                    <small class="text-muted">Conciliación de cuentas por cobrar/pagar, complementos de pago y saldos insolutos</small>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item active">Análisis PPD</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="row justify-content-center">
                <div class="col-md-7">
                    <div class="card card-purple card-outline">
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

                            <form action="{{ route('analisis-ppd.dashboard') }}" method="POST">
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
                                                        <small class="text-muted">Cuentas por cobrar: facturas que mi empresa emitió con PPD</small>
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
                                                        <small class="text-muted">Cuentas por pagar: facturas recibidas de proveedores con PPD</small>
                                                    </label>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="text-right mt-3">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-search-dollar mr-1"></i>Analizar
                                    </button>
                                    <button type="submit" formaction="{{ route('analisis-ppd.excel') }}" class="btn btn-success ml-2">
                                        <i class="fas fa-file-excel mr-1"></i>Exportar Excel
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    {{-- Leyenda de estatus --}}
                    <div class="card card-secondary card-outline mt-3">
                        <div class="card-header p-2">
                            <h3 class="card-title"><i class="fas fa-info-circle mr-1"></i>Criterios de clasificación</h3>
                            <div class="card-tools">
                                <button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-plus"></i></button>
                            </div>
                        </div>
                        <div class="card-body" style="display:none">
                            <div class="row text-center">
                                <div class="col-3"><span class="badge badge-success p-2">Liquidado</span><br><small>Saldo = 0</small></div>
                                <div class="col-3"><span class="badge badge-warning p-2">Parcial</span><br><small>Pagos parciales, saldo &gt; 0</small></div>
                                <div class="col-3"><span class="badge badge-danger p-2">Pendiente</span><br><small>Sin ningún pago</small></div>
                                <div class="col-3"><span class="badge badge-dark p-2">Inconsistente</span><br><small>Pagos exceden el total</small></div>
                            </div>
                            <hr>
                            <small class="text-muted">
                                Los complementos de pago se buscan en un rango de ±12 meses del periodo para capturar
                                pagos anticipados o tardíos. Las notas de crédito se descuentan del saldo pendiente.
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

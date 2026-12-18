@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">Determinación de Impuestos</h4>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item active">Determinación de Impuestos</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-md-8">
                    <div class="card card-primary card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-balance-scale mr-2"></i>Generar Determinación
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

                            <form method="POST">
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
                                            <label for="ejercicio">Ejercicio</label>
                                            <select name="ejercicio" id="ejercicio" class="form-control" required>
                                                @for($y = $ejercicioActual; $y >= $ejercicioActual - 6; $y--)
                                                    <option value="{{ $y }}" {{ (int) old('ejercicio', $ejercicioActual) === $y ? 'selected' : '' }}>{{ $y }}</option>
                                                @endfor
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="mes">Mes</label>
                                            @php $meses = ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre']; @endphp
                                            <select name="mes" id="mes" class="form-control" required>
                                                @foreach($meses as $i => $nombre)
                                                    <option value="{{ $i + 1 }}" {{ (int) old('mes', $mesActual) === $i + 1 ? 'selected' : '' }}>{{ $nombre }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                <div class="card-footer text-right">
                                    <button type="submit" formaction="{{ route('determinacion-impuestos.dashboard') }}" class="btn btn-primary">
                                        <i class="fas fa-chart-bar mr-1"></i>Ver Dashboard
                                    </button>
                                    <button type="submit" formaction="{{ route('determinacion-impuestos.excel') }}" class="btn btn-success ml-2">
                                        <i class="fas fa-file-excel mr-1"></i>Exportar Excel
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card card-info card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-info-circle mr-1"></i>¿Qué incluye?</h3>
                        </div>
                        <div class="card-body p-2">
                            <ul class="list-unstyled mb-0" style="font-size:0.85rem">
                                <li><i class="fas fa-check text-success mr-1"></i>Ingresos para ISR (mes y acumulado ene→mes)</li>
                                <li><i class="fas fa-check text-success mr-1"></i>Reporte de cancelaciones del periodo</li>
                                <li><i class="fas fa-check text-success mr-1"></i>Flujo para IVA (trasladado y acreditable)</li>
                                <li><i class="fas fa-check text-success mr-1"></i>Deducciones por uso de CFDI</li>
                                <li><i class="fas fa-check text-success mr-1"></i>Retenciones por flujo (ISR e IVA)</li>
                                <li><i class="fas fa-check text-success mr-1"></i>Excel con 5 hojas</li>
                            </ul>
                            <hr class="my-2">
                            <p class="text-muted mb-0" style="font-size:0.78rem">
                                Los meses previos del ejercicio se leen de acumulados guardados; el mes
                                consultado se recalcula. El ISAN y la separación de seminuevos se
                                integran cuando esté disponible la vista MSSQL.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

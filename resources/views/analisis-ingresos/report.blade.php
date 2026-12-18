@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">Análisis de Ingresos</h4>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item active">Análisis de Ingresos</li>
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
                                <i class="fas fa-chart-line mr-2"></i>Generar Análisis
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
                                            <label for="fecha_inicial">Fecha Inicial</label>
                                            <input type="date" name="fecha_inicial" id="fecha_inicial" class="form-control" value="{{ old('fecha_inicial') }}" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="fecha_final">Fecha Final</label>
                                            <input type="date" name="fecha_final" id="fecha_final" class="form-control" value="{{ old('fecha_final') }}" required>
                                        </div>
                                    </div>
                                </div>
                                <div class="card-footer text-right">
                                    <button type="submit" formaction="{{ route('analisis-ingresos.dashboard') }}" class="btn btn-primary">
                                        <i class="fas fa-chart-bar mr-1"></i>Ver Dashboard
                                    </button>
                                    <button type="submit" formaction="{{ route('analisis-ingresos.excel') }}" class="btn btn-success ml-2">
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
                            <h3 class="card-title"><i class="fas fa-info-circle mr-1"></i>¿Qué incluye este análisis?</h3>
                        </div>
                        <div class="card-body p-2">
                            <ul class="list-unstyled mb-0" style="font-size:0.85rem">
                                <li><i class="fas fa-check text-success mr-1"></i>KPIs de facturación del periodo</li>
                                <li><i class="fas fa-check text-success mr-1"></i>Desglose vigentes vs cancelados por tipo</li>
                                <li><i class="fas fa-check text-success mr-1"></i>Cuadro de impuestos (IVA 16%, 0%, ISR ret, IVA ret)</li>
                                <li><i class="fas fa-check text-success mr-1"></i>Análisis PUE vs PPD y forma de cobro</li>
                                <li><i class="fas fa-check text-success mr-1"></i>Evolución mensual de ingresos</li>
                                <li><i class="fas fa-check text-success mr-1"></i>Top 15 clientes por facturación</li>
                                <li><i class="fas fa-check text-success mr-1"></i>Excel con 5 hojas analíticas</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">Refacturaciones (Sustitución)</h4>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item active">Refacturaciones</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-md-8">
                    <div class="card card-danger card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-sync-alt mr-2"></i>Verificación de Refacturaciones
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
                                    <button type="submit" formaction="{{ route('refacturaciones-emitidas.dashboard') }}" class="btn btn-danger">
                                        <i class="fas fa-table mr-1"></i>Ver Reporte
                                    </button>
                                    <button type="submit" formaction="{{ route('refacturaciones-emitidas.excel') }}" class="btn btn-success ml-2">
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
                            <h3 class="card-title"><i class="fas fa-info-circle mr-1"></i>¿Qué verifica este reporte?</h3>
                        </div>
                        <div class="card-body p-2">
                            <p style="font-size:0.85rem" class="mb-2">
                                Detecta los CFDI emitidos en el periodo que <strong>sustituyen</strong> a un comprobante
                                previo (tipo de relación <strong>04 — Sustitución de los CFDI previos</strong>) y comprueba
                                que el CFDI sustituido esté realmente <strong>cancelado</strong> en el SAT.
                            </p>
                            <ul class="list-unstyled mb-0" style="font-size:0.85rem">
                                <li><i class="fas fa-check-circle text-success mr-1"></i><strong>Correcto:</strong> el sustituido está cancelado</li>
                                <li><i class="fas fa-exclamation-triangle text-danger mr-1"></i><strong>Error:</strong> el sustituido sigue vigente (ingreso duplicado)</li>
                                <li><i class="fas fa-question-circle text-warning mr-1"></i><strong>Sin verificar:</strong> el sustituido no se localizó en la bóveda</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

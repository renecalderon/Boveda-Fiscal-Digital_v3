@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">Conciliación SAT — XML vs Metadata</h4>
                    <small class="text-muted">Valida la integridad de CFDIs almacenados contra la metadata descargada del SAT</small>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item active">Conciliación SAT</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            @include('partials.home-dashboard')

            <div class="row justify-content-center">
                <div class="col-md-7">
                    <div class="card card-primary card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-balance-scale mr-2"></i>Parámetros de Conciliación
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

                            <form action="{{ route('conciliacion-sat.dashboard') }}" method="POST">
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
                                            <input type="date" name="fecha_inicial" id="fecha_inicial"
                                                class="form-control @error('fecha_inicial') is-invalid @enderror"
                                                value="{{ old('fecha_inicial', date('Y-m-01')) }}" required>
                                            @error('fecha_inicial')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="fecha_final">Fecha Final</label>
                                            <input type="date" name="fecha_final" id="fecha_final"
                                                class="form-control @error('fecha_final') is-invalid @enderror"
                                                value="{{ old('fecha_final', date('Y-m-d')) }}" required>
                                            @error('fecha_final')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label>Tipo de documentos a conciliar</label>
                                    <div class="row">
                                        <div class="col-md-4">
                                            <div class="custom-control custom-radio">
                                                <input type="radio" name="tipo" id="tipo-ambas" value="ambas"
                                                    class="custom-control-input" {{ old('tipo','ambas') === 'ambas' ? 'checked' : '' }}>
                                                <label class="custom-control-label font-weight-bold" for="tipo-ambas">
                                                    <i class="fas fa-exchange-alt text-primary mr-1"></i>Emitidas y Recibidas
                                                </label>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="custom-control custom-radio">
                                                <input type="radio" name="tipo" id="tipo-emitidas" value="emitidas"
                                                    class="custom-control-input" {{ old('tipo') === 'emitidas' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="tipo-emitidas">
                                                    <i class="fas fa-file-invoice text-success mr-1"></i>Solo Emitidas
                                                </label>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="custom-control custom-radio">
                                                <input type="radio" name="tipo" id="tipo-recibidas" value="recibidas"
                                                    class="custom-control-input" {{ old('tipo') === 'recibidas' ? 'checked' : '' }}>
                                                <label class="custom-control-label" for="tipo-recibidas">
                                                    <i class="fas fa-file-import text-warning mr-1"></i>Solo Recibidas
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group mb-0 text-right">
                                    <button type="submit" class="btn btn-primary btn-lg">
                                        <i class="fas fa-balance-scale mr-2"></i>Ejecutar Conciliación
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                {{-- Panel informativo --}}
                <div class="col-md-5">
                    <div class="card card-info card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-info-circle mr-1"></i>¿Qué valida este módulo?</h3>
                        </div>
                        <div class="card-body" style="font-size:0.87rem">
                            <table class="table table-sm table-bordered mb-0">
                                <thead class="thead-dark">
                                    <tr><th>Validación</th><th>Fuente</th></tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td><i class="fas fa-check text-success mr-1"></i>CFDIs conciliados</td>
                                        <td>XML <i class="fas fa-arrows-alt-h"></i> Metadata</td>
                                    </tr>
                                    <tr>
                                        <td><i class="fas fa-exclamation-triangle text-warning mr-1"></i>Diferencias de monto (≥ $0.10)</td>
                                        <td>XML vs Metadata</td>
                                    </tr>
                                    <tr>
                                        <td><i class="fas fa-exclamation-triangle text-warning mr-1"></i>Diferencias de estatus (vigente/cancelado)</td>
                                        <td>XML vs Metadata</td>
                                    </tr>
                                    <tr>
                                        <td><i class="fas fa-exclamation-triangle text-warning mr-1"></i>Diferencias de fecha</td>
                                        <td>XML vs Metadata</td>
                                    </tr>
                                    <tr>
                                        <td><i class="fas fa-exclamation-triangle text-warning mr-1"></i>Diferencias de RFC</td>
                                        <td>XML vs Metadata</td>
                                    </tr>
                                    <tr>
                                        <td><i class="fas fa-times text-danger mr-1"></i>CFDIs solo en XML (sin metadata)</td>
                                        <td>XML</td>
                                    </tr>
                                    <tr>
                                        <td><i class="fas fa-times text-danger mr-1"></i>CFDIs solo en Metadata (sin XML)</td>
                                        <td>Metadata SAT</td>
                                    </tr>
                                </tbody>
                            </table>
                            <div class="mt-2 text-muted" style="font-size:0.78rem">
                                <i class="fas fa-key mr-1"></i>Llave de cruce: <strong>UUID (_id)</strong><br>
                                <i class="fas fa-database mr-1"></i>XML: <code>EmitidasSAT / RecibidasSAT</code><br>
                                <i class="fas fa-database mr-1"></i>Metadata: <code>EmitidasSATMetadata / RecibidasSATMetadata</code>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

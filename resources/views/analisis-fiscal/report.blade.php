@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">Auditoría Preventiva Fiscal</h4>
                    <small class="text-muted">Análisis de riesgos antes de declaraciones mensuales</small>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item active">Auditoría Preventiva</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-md-7">
                    <div class="card card-danger card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-shield-alt mr-2"></i>Parámetros del Análisis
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

                            <form action="{{ route('analisis-fiscal.dashboard') }}" method="POST">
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
                                                   class="form-control" value="{{ old('fecha_inicial') }}" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="fecha_final">Fecha Final</label>
                                            <input type="date" name="fecha_final" id="fecha_final"
                                                   class="form-control" value="{{ old('fecha_final') }}" required>
                                        </div>
                                    </div>
                                </div>
                                <div class="card-footer text-right">
                                    <button type="submit" class="btn btn-danger">
                                        <i class="fas fa-search mr-1"></i>Ejecutar Análisis de Riesgo
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="col-md-5">
                    <div class="card card-warning card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-list-check mr-1"></i>¿Qué detecta este módulo?</h3>
                        </div>
                        <div class="card-body p-2" style="font-size:0.82rem">
                            <div class="mb-2"><span class="badge badge-danger">ALTO</span></div>
                            <ul class="mb-2 pl-3">
                                <li>Tasa de cancelación > 20% de facturas de ingreso</li>
                                <li>Facturas PPD con +60 días sin complemento de pago</li>
                                <li>Un cliente concentra > 60% de los ingresos</li>
                            </ul>
                            <div class="mb-2"><span class="badge badge-warning">MEDIO</span></div>
                            <ul class="mb-2 pl-3">
                                <li>Facturas PPD con 30-60 días sin complemento</li>
                                <li>Posibles CFDIs duplicados</li>
                                <li>Inconsistencia método/forma de pago (PPD+Efectivo)</li>
                                <li>Gastos deducibles sin soporte de pago</li>
                                <li>Cancelaciones extemporáneas (> 30 días)</li>
                            </ul>
                            <div class="mb-2"><span class="badge badge-info">BAJO</span></div>
                            <ul class="mb-0 pl-3">
                                <li>Montos estadísticamente atípicos (±2.5σ)</li>
                                <li>Alta concentración en un proveedor (> 70%)</li>
                            </ul>
                        </div>
                    </div>
                    <div class="card card-info card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-calculator mr-1"></i>Simulación incluida</h3>
                        </div>
                        <div class="card-body p-2" style="font-size:0.82rem">
                            <ul class="mb-0 pl-3">
                                <li>IVA trasladado vs acreditable estimado</li>
                                <li>IVA neto a pagar / a favor del periodo</li>
                                <li>ISR provisional estimado (base devengado 30%)</li>
                                <li>Conciliación PUE vs PPD vs Cobrado</li>
                                <li>Score fiscal del contribuyente (0-100)</li>
                                <li>Checklist pre-declaración personalizado</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

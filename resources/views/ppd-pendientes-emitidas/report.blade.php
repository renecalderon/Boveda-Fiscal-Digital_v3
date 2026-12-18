@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">
                        <i class="fas fa-exclamation-triangle text-warning mr-2"></i>
                        Análisis Corporativo — PPD Pendientes de Cobro
                    </h4>
                    <small class="text-muted">
                        Identificación multiempresa de facturas PPD emitidas sin complemento de pago (REP)
                    </small>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item active">PPD Pendientes Emitidas</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="row justify-content-center">
                <div class="col-md-9">
                    <div class="card card-warning card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-sliders-h mr-2"></i>Parámetros del Análisis Corporativo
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

                            <form action="{{ route('ppd-pendientes-emitidas.dashboard') }}" method="POST" id="formAnalisis">
                                @csrf

                                {{-- Empresas --}}
                                <div class="form-group">
                                    <label for="empresas">
                                        <i class="fas fa-building mr-1"></i>Empresas a analizar
                                    </label>
                                    <select name="empresas[]" id="empresas" class="form-control select2"
                                        style="width:100%" multiple>
                                        <option value="todas" selected>— Todas las empresas —</option>
                                        @foreach($empresasDisponibles as $empresa)
                                            <option value="{{ $empresa->rfc }}">
                                                {{ $empresa->razonsocial }} ({{ $empresa->rfc }})
                                            </option>
                                        @endforeach
                                    </select>
                                    <small class="text-muted">
                                        Seleccione una o varias. Si no selecciona ninguna o elige "Todas", se analizarán todas.
                                    </small>
                                </div>

                                {{-- Rango de fechas --}}
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="fecha_inicial">
                                                <i class="fas fa-calendar-alt mr-1"></i>Fecha Inicial de Emisión
                                            </label>
                                            <input type="date" name="fecha_inicial" id="fecha_inicial"
                                                class="form-control" value="{{ old('fecha_inicial') }}" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="fecha_final">
                                                <i class="fas fa-calendar-alt mr-1"></i>Fecha Final de Emisión
                                            </label>
                                            <input type="date" name="fecha_final" id="fecha_final"
                                                class="form-control" value="{{ old('fecha_final') }}" required>
                                        </div>
                                    </div>
                                </div>

                                {{-- Umbral y filtros --}}
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="umbral_dias">
                                                <i class="fas fa-hourglass-half mr-1"></i>Umbral de antigüedad crítica
                                            </label>
                                            <select name="umbral_dias" id="umbral_dias" class="form-control" required>
                                                <option value="30" {{ old('umbral_dias', '30') == '30' ? 'selected' : '' }}>
                                                    30 días — Alerta temprana
                                                </option>
                                                <option value="60" {{ old('umbral_dias') == '60' ? 'selected' : '' }}>
                                                    60 días — Riesgo medio
                                                </option>
                                                <option value="90" {{ old('umbral_dias') == '90' ? 'selected' : '' }}>
                                                    90 días — Riesgo alto
                                                </option>
                                            </select>
                                            <small class="text-muted">Número de días sin REP que se considera crítico.</small>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label class="d-block">&nbsp;</label>
                                            <div class="card card-body bg-light pt-2 pb-2">
                                                <div class="icheck-warning">
                                                    <input type="checkbox" id="solo_pendientes" name="solo_pendientes"
                                                        value="1" {{ old('solo_pendientes') ? 'checked' : '' }}>
                                                    <label for="solo_pendientes">
                                                        <i class="fas fa-filter mr-1"></i>
                                                        <strong>Mostrar solo facturas sin liquidar</strong><br>
                                                        <small class="text-muted">Excluye facturas completamente cobradas.</small>
                                                    </label>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Información orientativa --}}
                                <div class="callout callout-info">
                                    <h6><i class="fas fa-info-circle mr-1"></i>¿Qué analiza este módulo?</h6>
                                    <ul class="mb-0 small">
                                        <li>Facturas PPD (Pago en Parcialidades o Diferido) <strong>emitidas</strong> a clientes.</li>
                                        <li>Detecta facturas sin ningún Complemento de Pago (REP) emitido.</li>
                                        <li>Identifica facturas con pagos parciales y saldo insoluto pendiente de cobro.</li>
                                        <li>Consolida la información de todas las empresas del corporativo.</li>
                                        <li>Genera ranking de clientes con mayor saldo pendiente.</li>
                                    </ul>
                                </div>

                                <div class="row mt-3">
                                    <div class="col-12 d-flex justify-content-end">
                                        <button type="submit" class="btn btn-warning btn-lg" id="btnAnalizar">
                                            <i class="fas fa-search-dollar mr-2"></i>Ejecutar Análisis
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    {{-- Descripción del módulo --}}
                    <div class="row">
                        <div class="col-md-4">
                            <div class="info-box">
                                <span class="info-box-icon bg-danger elevation-1">
                                    <i class="fas fa-exclamation-triangle"></i>
                                </span>
                                <div class="info-box-content">
                                    <span class="info-box-text">Riesgo Fiscal</span>
                                    <span class="info-box-number" style="font-size:0.9rem">
                                        REP no emitido
                                    </span>
                                    <span class="progress-description" style="font-size:0.75rem">
                                        Cobros sin complemento de pago timbrado
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="info-box">
                                <span class="info-box-icon bg-warning elevation-1">
                                    <i class="fas fa-users"></i>
                                </span>
                                <div class="info-box-content">
                                    <span class="info-box-text">Multiempresa</span>
                                    <span class="info-box-number" style="font-size:0.9rem">
                                        Vista consolidada
                                    </span>
                                    <span class="progress-description" style="font-size:0.75rem">
                                        Analiza todo el corporativo en un solo reporte
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="info-box">
                                <span class="info-box-icon bg-info elevation-1">
                                    <i class="fas fa-file-excel"></i>
                                </span>
                                <div class="info-box-content">
                                    <span class="info-box-text">Exportable</span>
                                    <span class="info-box-number" style="font-size:0.9rem">
                                        4 hojas Excel
                                    </span>
                                    <span class="progress-description" style="font-size:0.75rem">
                                        Resumen, ranking, por empresa y detalle
                                    </span>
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
<script>
$(document).ready(function () {
    $('#empresas').select2({
        theme: 'bootstrap4',
        placeholder: 'Seleccione empresas...',
        allowClear: true,
    });

    // Deshabilitar opciones individuales cuando se selecciona "todas"
    $('#empresas').on('change', function () {
        const vals = $(this).val() || [];
        if (vals.includes('todas') && vals.length > 1) {
            // Deseleccionar las específicas si se elige "todas"
            $(this).val(['todas']).trigger('change.select2');
        }
    });

    $('#formAnalisis').on('submit', function () {
        $('#btnAnalizar').prop('disabled', true)
            .html('<i class="fas fa-spinner fa-spin mr-2"></i>Analizando...');
    });
});
</script>
@endsection

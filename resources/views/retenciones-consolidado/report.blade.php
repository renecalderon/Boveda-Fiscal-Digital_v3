@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">Retenciones Consolidadas</h4>
                    <small class="text-muted">ISR e IVA — PUE y Complementos de Pago (PPD) en una sola vista</small>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item active">Retenciones Consolidadas</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="row justify-content-center">
                <div class="col-md-8">
                    <div class="card card-primary card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-layer-group mr-2"></i>Parámetros del Reporte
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

                            <form action="{{ route('retenciones-consolidado.dashboard') }}" method="POST">
                                @csrf

                                {{-- Empresa --}}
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

                                {{-- Tipo de análisis --}}
                                <div class="form-group">
                                    <label>Perspectiva</label>
                                    <div>
                                        <div class="custom-control custom-radio custom-control-inline">
                                            <input type="radio" id="tipo_recibidas" name="tipo_analisis" value="recibidas"
                                                   class="custom-control-input"
                                                   {{ old('tipo_analisis', 'recibidas') === 'recibidas' ? 'checked' : '' }}>
                                            <label class="custom-control-label" for="tipo_recibidas">
                                                Recibidas <small class="text-muted">(empresa como receptor/pagador)</small>
                                            </label>
                                        </div>
                                        <div class="custom-control custom-radio custom-control-inline">
                                            <input type="radio" id="tipo_emitidas" name="tipo_analisis" value="emitidas"
                                                   class="custom-control-input"
                                                   {{ old('tipo_analisis') === 'emitidas' ? 'checked' : '' }}>
                                            <label class="custom-control-label" for="tipo_emitidas">
                                                Emitidas <small class="text-muted">(empresa como emisor)</small>
                                            </label>
                                        </div>
                                    </div>
                                </div>

                                {{-- Rango de fechas --}}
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

                                {{-- Filtros opcionales --}}
                                <div class="card card-default collapsed-card">
                                    <div class="card-header">
                                        <h3 class="card-title"><i class="fas fa-filter mr-1"></i>Filtros adicionales</h3>
                                        <div class="card-tools">
                                            <button type="button" class="btn btn-tool" data-card-widget="collapse">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label for="fuente">Fuente</label>
                                                    <select name="fuente" id="fuente" class="form-control">
                                                        <option value="todos" {{ old('fuente','todos')==='todos' ? 'selected' : '' }}>Todos</option>
                                                        <option value="PUE"   {{ old('fuente')==='PUE'   ? 'selected' : '' }}>Solo PUE</option>
                                                        <option value="PPD"   {{ old('fuente')==='PPD'   ? 'selected' : '' }}>Solo Complementos PPD</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label for="tipo_impuesto">Tipo impuesto</label>
                                                    <select name="tipo_impuesto" id="tipo_impuesto" class="form-control">
                                                        <option value="todos" {{ old('tipo_impuesto','todos')==='todos' ? 'selected' : '' }}>ISR + IVA</option>
                                                        <option value="isr"   {{ old('tipo_impuesto')==='isr'   ? 'selected' : '' }}>Solo ISR</option>
                                                        <option value="iva"   {{ old('tipo_impuesto')==='iva'   ? 'selected' : '' }}>Solo IVA</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label for="rfc_contraparte">RFC Contraparte</label>
                                                    <input type="text" name="rfc_contraparte" id="rfc_contraparte"
                                                           class="form-control text-uppercase" maxlength="13"
                                                           placeholder="Ej. XAXX010101000"
                                                           value="{{ old('rfc_contraparte') }}">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="callout callout-primary mt-2 mb-0 py-2">
                                    <small>
                                        <i class="fas fa-info-circle mr-1"></i>
                                        Consolida retenciones de <strong>CFDIs PUE</strong> (materialización al emitir) y
                                        <strong>Complementos de Pago PPD</strong> (materialización al pagar).
                                        Los CFDIs tipo I con PPD <em>no</em> se duplican: solo aparece el complemento de pago.
                                    </small>
                                </div>

                                <div class="card-footer text-right mt-3 px-0 pb-0">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-layer-group mr-1"></i>Generar Reporte
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

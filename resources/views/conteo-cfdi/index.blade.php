@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">Conteo de CFDIs por mes</h4>
                    <small class="text-muted">Cuenta los CFDIs emitidos o recibidos, por empresa y mes, en el periodo que definas</small>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item active">Conteo de CFDIs</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="row justify-content-center">
                <div class="col-md-9">
                    <div class="card card-primary card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-file-invoice mr-2"></i>Parámetros del reporte</h3>
                        </div>
                        <div class="card-body">
                            @if ($errors->any())
                                <div class="alert alert-danger alert-dismissible">
                                    <button type="button" class="close" data-dismiss="alert">&times;</button>
                                    <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                                </div>
                            @endif

                            <form action="{{ route('conteo-cfdi.generar') }}" method="POST" id="form-conteo">
                                @csrf
                                <input type="hidden" name="export" id="export-flag" value="0">
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label>Tipo de CFDI</label>
                                            <select name="tipo" class="form-control select2" style="width:100%">
                                                <option value="emitidos" {{ old('tipo', $tipo ?? 'emitidos') === 'emitidos' ? 'selected' : '' }}>Emitidos</option>
                                                <option value="recibidos" {{ old('tipo', $tipo ?? '') === 'recibidos' ? 'selected' : '' }}>Recibidos</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-8">
                                        <div class="form-group">
                                            <label>Empresa</label>
                                            <select name="rfc" class="form-control select2" style="width:100%">
                                                <option value="">Todas las empresas</option>
                                                @foreach ($empresas as $empresa)
                                                    <option value="{{ $empresa->rfc }}" {{ (string) old('rfc', $rfcSel ?? '') === (string) $empresa->rfc ? 'selected' : '' }}>
                                                        {{ $empresa->razonsocial }} ({{ $empresa->rfc }})
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label>Fecha inicial</label>
                                            <input type="date" name="fecha_inicio" class="form-control"
                                                value="{{ old('fecha_inicio', $fi ?? date('Y-01-01')) }}" required>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label>Fecha final</label>
                                            <input type="date" name="fecha_fin" class="form-control"
                                                value="{{ old('fecha_fin', $ff ?? date('Y-m-d')) }}" required>
                                        </div>
                                    </div>
                                    <div class="col-md-4 d-flex align-items-end">
                                        <div class="form-group w-100">
                                            <button type="submit" class="btn btn-primary btn-block" onclick="document.getElementById('export-flag').value='0'">
                                                <i class="fas fa-search"></i> Generar
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            @isset($filas)
                <div class="row justify-content-center">
                    <div class="col-md-12">
                        <div class="card card-outline card-success">
                            <div class="card-header">
                                <h3 class="card-title">
                                    <i class="fas fa-table mr-2"></i>
                                    CFDIs {{ ucfirst($tipo) }} — {{ $fi }} a {{ $ff }}
                                </h3>
                                <div class="card-tools">
                                    <button type="submit" form="form-conteo" class="btn btn-success btn-sm"
                                        onclick="document.getElementById('export-flag').value='1'">
                                        <i class="fas fa-file-excel"></i> Exportar a Excel
                                    </button>
                                </div>
                            </div>
                            <div class="card-body table-responsive p-0">
                                <table class="table table-hover table-sm text-nowrap mb-0">
                                    <thead>
                                        <tr>
                                            <th>Empresa</th>
                                            <th>RFC</th>
                                            @foreach ($meses as $m)
                                                <th class="text-right">{{ $m }}</th>
                                            @endforeach
                                            <th class="text-right">Total</th>
                                            <th class="text-right">Promedio mensual</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @php $totCol = array_fill_keys($meses, 0); $granTotal = 0; @endphp
                                        @forelse ($filas as $f)
                                            <tr>
                                                <td>{{ $f['razonsocial'] }}</td>
                                                <td>{{ $f['rfc'] }}</td>
                                                @foreach ($meses as $m)
                                                    @php $totCol[$m] += $f['meses'][$m]; @endphp
                                                    <td class="text-right">{{ number_format($f['meses'][$m]) }}</td>
                                                @endforeach
                                                <td class="text-right"><strong>{{ number_format($f['total']) }}</strong></td>
                                                <td class="text-right">{{ number_format($f['total'] / max(1, count($meses)), 1) }}</td>
                                                @php $granTotal += $f['total']; @endphp
                                            </tr>
                                        @empty
                                            <tr><td colspan="{{ count($meses) + 4 }}" class="text-center text-muted">Sin resultados.</td></tr>
                                        @endforelse
                                    </tbody>
                                    @if (count($filas))
                                        <tfoot>
                                            <tr class="bg-light">
                                                <th colspan="2">TOTAL</th>
                                                @foreach ($meses as $m)
                                                    <th class="text-right">{{ number_format($totCol[$m]) }}</th>
                                                @endforeach
                                                <th class="text-right">{{ number_format($granTotal) }}</th>
                                                <th class="text-right">{{ number_format($granTotal / max(1, count($meses)), 1) }}</th>
                                            </tr>
                                        </tfoot>
                                    @endif
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            @endisset
        </div>
    </div>
</div>
@endsection

@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6"><h4 class="m-0">Matriz de cumplimiento documental</h4></div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('declaraciones-sat.dashboard') }}">Declaraciones SAT</a></li>
                        <li class="breadcrumb-item active">Matriz documental</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="card card-primary card-outline">
                <div class="card-body">
                    <form method="GET" action="{{ route('declaraciones-sat.matriz') }}">
                        <div class="row">
                            <div class="col-md-5">
                                <label for="empresa_id">Empresa</label>
                                <select name="empresa_id" id="empresa_id" class="form-control select2">
                                    <option value="">Todas las empresas autorizadas</option>
                                    @foreach($empresas as $empresa)
                                        <option value="{{ $empresa->id }}" @selected(($filtros['empresa_id'] ?? null) === $empresa->id)>{{ $empresa->razonsocial }} — {{ $empresa->rfc }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label for="ejercicio">Ejercicio</label>
                                <input type="number" name="ejercicio" id="ejercicio" class="form-control" min="1900" max="9999" value="{{ $filtros['ejercicio'] }}" required>
                            </div>
                            <div class="col-md-4 d-flex align-items-end">
                                <button class="btn btn-primary mr-2"><i class="fas fa-filter mr-1"></i>Aplicar</button>
                                <a class="btn btn-default" href="{{ route('declaraciones-sat.matriz') }}">Limpiar</a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="alert alert-info">
                <i class="fas fa-info-circle mr-1"></i>
                La matriz representa únicamente el estado de la documentación registrada en la Bóveda. “Sin archivo” no acredita por sí solo un incumplimiento fiscal.
            </div>

            <div class="card card-info card-outline">
                <div class="card-header">
                    <h3 class="card-title">Empresas y periodos — {{ $resultado['ejercicio'] }}</h3>
                    <div class="card-tools"><a href="{{ route('declaraciones-sat.index') }}" class="btn btn-sm btn-primary">Ir al listado</a></div>
                </div>
                <div class="card-body table-responsive">
                    @php($meses = [1 => 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'])
                    <table class="table table-bordered table-sm text-nowrap">
                        <thead>
                            <tr>
                                <th>Empresa</th>
                                @foreach($meses as $mes)<th class="text-center">{{ $mes }}</th>@endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($resultado['filas'] as $fila)
                                <tr>
                                    <td><strong>{{ $fila['empresa']->razonsocial }}</strong><br><small class="text-muted">{{ $fila['empresa']->rfc }}</small></td>
                                    @foreach($fila['periodos'] as $periodo => $celda)
                                        <td class="text-center" title="{{ $celda['descripcion'] }} Declaraciones: {{ $celda['declaraciones'] }}. Documentos: {{ $celda['documentos'] }}.">
                                            @if($celda['declaracion_id'])
                                                <a href="{{ route('declaraciones-sat.show', $celda['declaracion_id']) }}" class="badge badge-{{ $celda['clase'] }}" title="Consultar evidencia. {{ $celda['descripcion'] }}">{{ $celda['etiqueta'] }}</a>
                                            @else
                                                <span class="badge badge-{{ $celda['clase'] }}">{{ $celda['etiqueta'] }}</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr><td colspan="13" class="text-center text-muted">No hay empresas autorizadas para mostrar.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="card-footer">
                    <span class="badge badge-success">OK</span> Documentación y acuse procesados
                    <span class="badge badge-warning ml-2">Complementaria</span> Presentación complementaria
                    <span class="badge badge-info ml-2">Procesando</span> Extracción en curso
                    <span class="badge badge-danger ml-2">Revisar</span> Error o revisión pendiente
                    <span class="badge badge-secondary ml-2">Sin archivo</span> Sin declaración registrada
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

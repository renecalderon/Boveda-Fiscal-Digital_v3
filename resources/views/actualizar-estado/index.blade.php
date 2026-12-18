@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">Actualizar estado</h4>
                    <small class="text-muted">Consulta al SAT los CFDIs cancelados y actualiza Estado / Fecha de Cancelación</small>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item active">Actualizar estado</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="row justify-content-center">
                <div class="col-md-8">

                    @if(session('success'))
                        <div class="alert alert-success alert-dismissible">
                            <button type="button" class="close" data-dismiss="alert">&times;</button>
                            <i class="fas fa-check-circle mr-1"></i>{{ session('success') }}
                        </div>
                    @endif
                    @if(session('error'))
                        <div class="alert alert-danger alert-dismissible">
                            <button type="button" class="close" data-dismiss="alert">&times;</button>
                            <i class="fas fa-exclamation-triangle mr-1"></i>{{ session('error') }}
                        </div>
                    @endif

                    <div class="card card-primary card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-sync-alt mr-2"></i>Parámetros</h3>
                        </div>
                        <div class="card-body">
                            @if($errors->any())
                                <div class="alert alert-danger">
                                    <ul class="mb-0">
                                        @foreach($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <form action="{{ route('actualizar-estado.procesar') }}" method="POST">
                                @csrf
                                <div class="form-group">
                                    <label for="rfc">Empresa / RFC</label>
                                    <select name="rfc" id="rfc" class="form-control select2" style="width:100%" required>
                                        <option value="">Seleccione una empresa...</option>
                                        @foreach($empresasDisponibles as $empresa)
                                            @php $tieneCred = in_array(strtoupper($empresa->rfc), $rfcsConCredencial, true); @endphp
                                            <option value="{{ $empresa->rfc }}" {{ old('rfc') == $empresa->rfc ? 'selected' : '' }} {{ $tieneCred ? '' : 'disabled' }}>
                                                {{ $empresa->razonsocial }} ({{ $empresa->rfc }}){{ $tieneCred ? '' : ' — sin credencial FIEL' }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <small class="form-text text-muted">Solo se pueden procesar los RFC con una credencial FIEL cargada.</small>
                                </div>

                                <div class="form-group">
                                    <label class="d-block">Tipo de comprobantes</label>
                                    @php $tiposSel = old('tipos', ['Emitidas', 'Recibidas']); @endphp
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="checkbox" name="tipos[]" id="tipoEmitidas" value="Emitidas" {{ in_array('Emitidas', $tiposSel) ? 'checked' : '' }}>
                                        <label class="form-check-label" for="tipoEmitidas">Emitidas</label>
                                    </div>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="checkbox" name="tipos[]" id="tipoRecibidas" value="Recibidas" {{ in_array('Recibidas', $tiposSel) ? 'checked' : '' }}>
                                        <label class="form-check-label" for="tipoRecibidas">Recibidas</label>
                                    </div>
                                    <small class="form-text text-muted">Puedes seleccionar uno o ambos.</small>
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

                                <div class="callout callout-info mt-2 mb-0 py-2">
                                    <small>
                                        <i class="fas fa-info-circle mr-1"></i>
                                        Consulta al SAT los CFDIs <strong>Cancelados</strong> del rango y actualiza <strong>Estado</strong> y <strong>Fecha de Cancelación</strong>;
                                        después normaliza el <strong>Estado</strong> restante a <strong>Vigente</strong> (cuando falta o no es Vigente/Cancelado).
                                        Ambas fases corren en segundo plano: los <strong>Cancelados</strong> se reportan primero y la normalización termina aparte.
                                    </small>
                                </div>

                                <div class="card-footer text-right mt-3 px-0 pb-0">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-play mr-1"></i>Actualizar estado
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div class="card card-secondary card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-history mr-2"></i>Ejecuciones recientes</h3>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-sm table-hover mb-0">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>RFC</th>
                                            <th>Tipo</th>
                                            <th>Periodo</th>
                                            <th>Estado</th>
                                            <th class="text-right">Normalizados</th>
                                            <th class="text-right">Cancelados</th>
                                            <th>Detalle</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($ejecuciones as $ej)
                                            <tr data-ejecucion="{{ $ej->id }}"
                                                data-url="{{ route('actualizar-estado.estado', $ej) }}"
                                                data-pendiente="{{ $ej->isPendiente() ? '1' : '0' }}">
                                                <td class="font-monospace">{{ $ej->rfc }}</td>
                                                <td>{{ $ej->tipo }}</td>
                                                <td><small>{{ optional($ej->fecha_inicial)->toDateString() }} → {{ optional($ej->fecha_final)->toDateString() }}</small></td>
                                                <td class="col-estado">
                                                    @include('actualizar-estado._badge', ['status' => $ej->status])
                                                </td>
                                                <td class="text-right col-normalizados">{{ $ej->normalizados }}</td>
                                                <td class="text-right col-cancelados">{{ $ej->cancelados }}</td>
                                                <td><small class="text-muted col-mensaje">{{ $ej->mensaje }}</small></td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="7" class="text-center text-muted py-3">Aún no hay ejecuciones.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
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
$(function () {
    $('#rfc').select2({
        theme: 'bootstrap4',
        placeholder: 'Seleccione una empresa...',
        width: '100%',
    });
});

document.addEventListener('DOMContentLoaded', function () {
    const badges = {
        pending:      '<span class="badge badge-secondary"><i class="fas fa-clock mr-1"></i>En cola</span>',
        processing:   '<span class="badge badge-info"><i class="fas fa-spinner fa-spin mr-1"></i>Procesando</span>',
        normalizando: '<span class="badge badge-info"><i class="fas fa-spinner fa-spin mr-1"></i>Normalizando</span>',
        completed:    '<span class="badge badge-success"><i class="fas fa-check mr-1"></i>Completado</span>',
        failed:       '<span class="badge badge-danger"><i class="fas fa-times mr-1"></i>Error</span>',
    };

    document.querySelectorAll('tr[data-pendiente="1"]').forEach(function (row) {
        const url = row.getAttribute('data-url');
        const timer = setInterval(function () {
            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => r.ok ? r.json() : Promise.reject(r.status))
                .then(function (d) {
                    row.querySelector('.col-estado').innerHTML = badges[d.status] || d.status;
                    row.querySelector('.col-normalizados').textContent = d.normalizados;
                    row.querySelector('.col-cancelados').textContent = d.cancelados;
                    row.querySelector('.col-mensaje').textContent = d.mensaje || '';
                    if (d.status === 'completed' || d.status === 'failed') {
                        clearInterval(timer);
                    }
                })
                .catch(function () { /* reintentar en el próximo tick */ });
        }, 4000);
    });
});
</script>
@endsection

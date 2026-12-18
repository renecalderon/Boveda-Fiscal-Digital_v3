@extends('layouts.app')

@section('content')
    @php
        $historial = $solicitud->historial()->orderBy('secuencia')->get();
        $acuses = $solicitud->acuses()->orderByDesc('obtenido_at')->get();
        $motivos = \App\Services\Sw\SwCancelacionesService::MOTIVOS;
    @endphp
    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-8">
                        <h4 class="m-0 text-dark">Expediente de cancelación</h4>
                        <code>{{ $solicitud->uuid }}</code>
                    </div>
                    <div class="col-sm-4">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('cancelaciones-cfdi.index') }}">Cancelaciones CFDI</a></li>
                            <li class="breadcrumb-item active">Expediente</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <div class="content">
            <div class="container-fluid">
                @if(session('status'))
                    <div class="alert alert-success"><i class="fas fa-check-circle mr-1"></i>{{ session('status') }}</div>
                @endif

                <div class="card card-primary card-outline">
                    <div class="card-header">
                        <h3 class="card-title">Información de la solicitud</h3>
                        <span class="badge {{ \App\Services\Cancelaciones\EstadoSolicitudCancelacion::clase($solicitud->estado_solicitud) }} float-right">{{ \App\Services\Cancelaciones\EstadoSolicitudCancelacion::etiqueta($solicitud->estado_solicitud) }}</span>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-4"><strong>Empresa</strong><br>{{ $solicitud->empresa->razonsocial ?? 'Empresa asignada' }}<br><span class="text-muted">{{ $solicitud->rfc }}</span></div>
                            <div class="col-md-4"><strong>Motivo</strong><br>{{ $motivos[$solicitud->motivo] ?? $solicitud->motivo }}</div>
                            <div class="col-md-4"><strong>Solicitada</strong><br>{{ optional($solicitud->solicitado_at)->format('d/m/Y H:i:s') ?: '—' }}</div>
                            @if($solicitud->uuid_sustituto)
                                <div class="col-md-6 mt-3"><strong>UUID sustituto</strong><br><code>{{ $solicitud->uuid_sustituto }}</code></div>
                            @endif
                            <div class="col-md-3 mt-3"><strong>Estado CFDI SAT</strong><br>{{ $solicitud->estado_cfdi_sat ?: 'Sin confirmar' }}</div>
                            <div class="col-md-3 mt-3"><strong>Proceso de cancelación</strong><br>{{ $solicitud->estatus_cancelacion_sat ?: '—' }}</div>
                            <div class="col-md-3 mt-3"><strong>Código de respuesta</strong><br>{{ $solicitud->codigo_respuesta ?: '—' }}</div>
                            <div class="col-md-3 mt-3"><strong>Comunicación</strong><br>{{ ucfirst(str_replace('_', ' ', $solicitud->estado_comunicacion)) }}</div>
                            <div class="col-md-4 mt-3"><strong>Última consulta</strong><br>{{ optional($solicitud->ultima_consulta_at)->format('d/m/Y H:i:s') ?: '—' }}</div>
                            <div class="col-md-4 mt-3"><strong>Próxima consulta</strong><br>{{ optional($solicitud->proxima_consulta_at)->format('d/m/Y H:i:s') ?: '—' }}</div>
                            <div class="col-md-4 mt-3"><strong>Intentos registrados</strong><br>{{ $solicitud->intentos }}</div>
                        </div>
                        @if($solicitud->mensaje_respuesta)
                            <div class="alert alert-secondary mt-3 mb-0">{{ $solicitud->mensaje_respuesta }}</div>
                        @endif
                        @if($solicitud->ultimo_error)
                            <div class="alert alert-warning mt-3 mb-0"><strong>Último error:</strong> {{ $solicitud->ultimo_error }}</div>
                        @endif
                    </div>
                    @can('cancelaciones-pendientes')
                        <div class="card-footer">
                            <form method="POST" action="{{ route('cancelaciones-cfdi.consultar', $solicitud) }}">
                                @csrf
                                <button class="btn btn-outline-primary" type="submit"><i class="fas fa-sync-alt mr-1"></i>Encolar consulta al SAT</button>
                                <span class="text-muted small ml-2">Una consulta no equivale a una nueva solicitud de cancelación.</span>
                            </form>
                        </div>
                    @endcan
                </div>

                <div class="row">
                    <div class="col-lg-6">
                        <div class="card">
                            <div class="card-header"><h3 class="card-title"><i class="fas fa-file-code mr-2"></i>Acuses y evidencias</h3></div>
                            <div class="card-body table-responsive p-0">
                                <table class="table mb-0">
                                    <thead><tr><th>Tipo</th><th>Origen</th><th>Obtenido</th><th>Integridad</th><th></th></tr></thead>
                                    <tbody>
                                        @forelse($acuses as $acuse)
                                            <tr>
                                                <td>{{ str_replace('_', ' ', ucfirst($acuse->tipo)) }}</td>
                                                <td>{{ strtoupper($acuse->origen) }}</td>
                                                <td>{{ optional($acuse->obtenido_at)->format('d/m/Y H:i') ?: '—' }}</td>
                                                <td><small>SHA-256<br><code>{{ substr($acuse->sha256, 0, 16) }}…</code></small></td>
                                                <td>
                                                    @can('download', $acuse)
                                                        <a class="btn btn-outline-primary btn-sm" target="_blank" rel="noopener" href="{{ route('cancelaciones-cfdi.acuses.show', $acuse) }}"><i class="fas fa-eye mr-1"></i>Ver</a>
                                                    @endcan
                                                </td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="5" class="text-center text-muted py-4">No hay acuses almacenados para esta solicitud.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="card">
                            <div class="card-header"><h3 class="card-title">Respuesta SAT registrada</h3></div>
                            <div class="card-body">
                                @if($solicitud->respuesta_sat)
                                    <pre class="small bg-light p-3 rounded" style="white-space:pre-wrap">{{ json_encode($solicitud->respuesta_sat, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                @else
                                    <p class="text-muted mb-0">Todavía no hay una respuesta estructurada del servicio de cancelación.</p>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><h3 class="card-title"><i class="fas fa-history mr-2"></i>Historial inalterable</h3></div>
                    <div class="card-body table-responsive p-0">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>#</th><th>Fecha</th><th>Acción</th><th>Estado anterior</th><th>Estado nuevo</th><th>Origen</th><th>Usuario</th><th>Datos</th></tr></thead>
                            <tbody>
                                @forelse($historial as $evento)
                                    <tr>
                                        <td>{{ $evento->secuencia }}</td>
                                        <td>{{ optional($evento->fecha)->format('d/m/Y H:i:s') ?: '—' }}</td>
                                        <td>{{ str_replace('_', ' ', $evento->accion) }}</td>
                                        <td>{{ $evento->estado_anterior ? \App\Services\Cancelaciones\EstadoSolicitudCancelacion::etiqueta($evento->estado_anterior) : '—' }}</td>
                                        <td>{{ $evento->estado_nuevo ? \App\Services\Cancelaciones\EstadoSolicitudCancelacion::etiqueta($evento->estado_nuevo) : '—' }}</td>
                                        <td>{{ $evento->origen }}</td>
                                        <td>{{ $evento->usuario->name ?? 'Proceso' }}</td>
                                        <td>@if($evento->datos)<small>{{ json_encode($evento->datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</small>@else—@endif</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="text-center text-muted py-4">No hay eventos registrados.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

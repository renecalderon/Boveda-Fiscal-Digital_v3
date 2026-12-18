@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    @include('notificaciones-pld._encabezado', [
        'titulo'    => 'Folio ' . $notificacion->folio_sat,
        'subtitulo' => ucfirst($notificacion->seccion) . ' · ' . ($notificacion->empresa?->razonsocial ?? $notificacion->rfc),
    ])

    <div class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-lg-8">

                    <div class="card card-primary card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-envelope-open-text mr-2"></i>Información del SPPLD</h3>
                            <div class="card-tools">
                                <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('notificaciones-pld.index') }}" class="btn btn-tool"><i class="fas fa-arrow-left"></i> Volver</a>
                            </div>
                        </div>
                        <div class="card-body">
                            <dl class="row mb-0">
                                <dt class="col-sm-4">Empresa</dt>
                                <dd class="col-sm-8">{{ $notificacion->empresa?->razonsocial }} <span class="text-monospace">({{ $notificacion->rfc }})</span></dd>
                                <dt class="col-sm-4">Tipo</dt>
                                <dd class="col-sm-8">{{ ucfirst($notificacion->seccion) }}</dd>
                                <dt class="col-sm-4">Folio SAT</dt>
                                <dd class="col-sm-8 text-monospace">{{ $notificacion->folio_sat }}</dd>
                                <dt class="col-sm-4">Remitente</dt>
                                <dd class="col-sm-8">{{ $notificacion->remitente ?? '—' }}</dd>
                                <dt class="col-sm-4">Asunto</dt>
                                <dd class="col-sm-8">{{ $notificacion->asunto ?? '—' }}</dd>
                                <dt class="col-sm-4">Fecha de emisión</dt>
                                <dd class="col-sm-8">{{ $notificacion->fecha_emision?->format('d/m/Y') ?? ($notificacion->metadata['fecha_texto'] ?? '—') }}</dd>
                                <dt class="col-sm-4">Detectada en Bóveda</dt>
                                <dd class="col-sm-8">
                                    {{ $notificacion->detectada_at?->format('d/m/Y H:i') ?? '—' }}
                                    @if ($notificacion->primeraSincronizacion)
                                        <small class="text-muted">(consulta #{{ $notificacion->primera_sincronizacion_id }})</small>
                                    @endif
                                </dd>
                                <dt class="col-sm-4">Última vez listada en el SAT</dt>
                                <dd class="col-sm-8">
                                    {{ $notificacion->vista_sat_at?->format('d/m/Y H:i') ?? '—' }}
                                    @if ($notificacion->ultimaSincronizacion)
                                        <small class="text-muted">(consulta #{{ $notificacion->ultima_sincronizacion_id }})</small>
                                    @endif
                                </dd>
                                <dt class="col-sm-4">Estado de lectura SAT</dt>
                                <dd class="col-sm-8">
                                    <span class="text-muted">No informado por el SPPLD.</span>
                                    @if ($notificacion->ultimaSincronizacion?->aviso_pendientes !== null)
                                        <br><small>En la consulta #{{ $notificacion->ultima_sincronizacion_id }} el portal mostraba
                                            «{{ $notificacion->ultimaSincronizacion->aviso_pendientes ? 'Tiene notificaciones pendientes' : 'sin aviso de pendientes' }}» (aviso general de la empresa).</small>
                                    @endif
                                </dd>
                            </dl>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header"><h3 class="card-title"><i class="fas fa-file-alt mr-2"></i>Contenido</h3></div>
                        <div class="card-body">
                            @if ($notificacion->contenido)
                                <div style="white-space: pre-wrap">{{ $notificacion->contenido }}</div>
                            @else
                                <p class="text-muted mb-0">
                                    <i class="fas fa-info-circle mr-1"></i>
                                    El documento principal sólo se obtiene con el botón <strong>«Abrir»</strong> del SPPLD, que registra la notificación
                                    como vista en el SAT. Bóveda Fiscal no lo abre automáticamente; consulta los adjuntos o ingresa al
                                    <a href="https://sppld.sat.gob.mx/" target="_blank" rel="noopener">portal SPPLD</a>.
                                </p>
                            @endif
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header"><h3 class="card-title"><i class="fas fa-paperclip mr-2"></i>Archivos adjuntos</h3></div>
                        <div class="card-body p-0">
                            <table class="table table-sm mb-0">
                                <tbody>
                                    @forelse ($notificacion->documentos as $doc)
                                        <tr>
                                            <td>
                                                @if ($doc->documento)
                                                    <a href="{{ route('notificaciones-pld.descargar', $doc) }}"><i class="fas fa-download mr-1"></i>{{ $doc->nombre_original }}</a>
                                                @else
                                                    <span class="text-muted"><i class="fas fa-clock mr-1"></i>{{ $doc->nombre_original }}</span>
                                                @endif
                                            </td>
                                            <td class="text-nowrap text-right">
                                                @if ($doc->documento)
                                                    <small class="text-muted">{{ number_format($doc->documento->tamano / 1024, 0) }} KB</small>
                                                @elseif ($doc->vacio_en_sat_at)
                                                    <small class="text-muted" title="{{ $doc->error_descarga }}"><i class="fas fa-ban"></i> Vacío en el SAT</small>
                                                @elseif ($doc->error_descarga)
                                                    <small class="text-danger" title="{{ $doc->error_descarga }}"><i class="fas fa-exclamation-triangle"></i> No descargado</small>
                                                @else
                                                    <small class="text-muted">Pendiente de descarga</small>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td class="text-muted text-center py-3">Esta notificación no tiene adjuntos en el SPPLD.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="card-footer py-1"><small class="text-muted">Descargar la copia guardada en Bóveda no contacta al SAT ni altera el estado oficial.</small></div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card card-outline card-warning">
                        <div class="card-header"><h3 class="card-title"><i class="fas fa-tasks mr-2"></i>Revisión interna</h3></div>
                        <div class="card-body">
                            <p class="mb-2">
                                <span class="badge {{ $notificacion->estado_revision->badge() }}">{{ $notificacion->estado_revision->etiqueta() }}</span>
                                @if ($notificacion->revisada_at)
                                    <small class="text-muted d-block">por {{ $notificacion->revisor?->name ?? 'Sistema' }}, {{ $notificacion->revisada_at->format('d/m/Y H:i') }}</small>
                                @endif
                            </p>
                            @can('pld-notificaciones-revisar')
                                <form method="POST" action="{{ route('notificaciones-pld.actualizar-estado', $notificacion) }}">
                                    @csrf @method('PATCH')
                                    <div class="form-group">
                                        <select name="estado_revision" class="form-control select2" style="width:100%">
                                            @foreach (\App\Enums\EstadoRevisionPld::cases() as $estado)
                                                <option value="{{ $estado->value }}" @selected($notificacion->estado_revision === $estado)>{{ $estado->etiqueta() }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <textarea name="notas_revision" rows="4" maxlength="5000" class="form-control form-control-sm" placeholder="Notas de seguimiento">{{ old('notas_revision', $notificacion->notas_revision) }}</textarea>
                                    </div>
                                    @error('estado_revision')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                                    <button class="btn btn-warning btn-sm btn-block"><i class="fas fa-save mr-1"></i>Guardar estado interno</button>
                                    <small class="text-muted d-block mt-2">No modifica nada en el SAT.</small>
                                </form>
                            @else
                                @if ($notificacion->notas_revision)
                                    <div class="small" style="white-space: pre-wrap">{{ $notificacion->notas_revision }}</div>
                                @endif
                            @endcan
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header"><h3 class="card-title"><i class="fas fa-user-clock mr-2"></i>Historial de consultas</h3></div>
                        <div class="card-body p-0" style="max-height: 420px; overflow-y: auto">
                            <table class="table table-sm mb-0">
                                <tbody>
                                    @forelse ($accesos as $a)
                                        <tr>
                                            <td class="text-nowrap"><small>{{ \Illuminate\Support\Carbon::parse($a->created_at)->format('d/m/Y H:i') }}</small></td>
                                            <td><small>{{ $a->user?->name ?? 'Sistema' }}</small></td>
                                            <td><small>
                                                {{ ['ver' => 'Consultó', 'descargar' => 'Descargó', 'cambiar_estado' => 'Cambió estado', 'reenviar_aviso' => 'Reenvió aviso'][$a->accion] ?? $a->accion }}
                                                @if ($a->detalle)<span class="text-muted">· {{ \Illuminate\Support\Str::limit($a->detalle, 60) }}</span>@endif
                                            </small></td>
                                        </tr>
                                    @empty
                                        <tr><td class="text-muted text-center py-3"><small>Sin registros.</small></td></tr>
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
@endsection

@section('scripts')
    @include('notificaciones-pld._select2')
@endsection

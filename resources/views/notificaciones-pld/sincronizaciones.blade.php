@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    @include('notificaciones-pld._encabezado', [
        'titulo'    => 'Consultas al SAT',
        'subtitulo' => 'Evidencia de cada consulta al buzón de Notificaciones del SPPLD',
    ])

    <div class="content">
        <div class="container-fluid">
            <div class="row">
                @can('pld-notificaciones-sincronizar')
                    <div class="col-lg-4">
                        <div class="card card-primary card-outline">
                            <div class="card-header"><h3 class="card-title"><i class="fas fa-sync-alt mr-2"></i>Consultar ahora</h3></div>
                            <div class="card-body">
                                @if ($errors->any())
                                    <div class="alert alert-danger py-2"><small>{{ $errors->first() }}</small></div>
                                @endif
                                @if ($sincronizables->isEmpty())
                                    <p class="text-muted mb-0"><small>Ninguna de tus empresas está habilitada para consultar el SPPLD
                                        (requiere e.firma activa y la casilla <em>Consultar buzón PLD</em> marcada en Empresas).</small></p>
                                @else
                                    <form method="POST" action="{{ route('notificaciones-pld.sincronizar') }}">
                                        @csrf
                                        <div class="form-group">
                                            <label class="small mb-1">Empresa</label>
                                            <select name="empresa_id" class="form-control select2" style="width:100%" required>
                                                @foreach ($sincronizables as $e)
                                                    <option value="{{ $e->id }}" @selected(old('empresa_id') == $e->id)>{{ $e->razonsocial }} ({{ $e->rfc }})</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="callout callout-danger py-2 px-3 mb-2">
                                            <small>
                                                Según el SPPLD, <strong>«se considerarán por efectuadas las notificaciones el día en que consultes este módulo»</strong>.
                                                Esta consulta inicia sesión con la e.firma de la empresa, lee el listado, descarga los adjuntos nuevos y cierra sesión.
                                                No abre ninguna notificación.
                                            </small>
                                        </div>
                                        <div class="custom-control custom-checkbox mb-3">
                                            <input type="checkbox" class="custom-control-input" id="confirmo" name="confirmo" value="1" required>
                                            <label class="custom-control-label small" for="confirmo">Entiendo que esta consulta tiene efectos legales de notificación para la empresa.</label>
                                        </div>
                                        <button class="btn btn-primary btn-sm btn-block"><i class="fas fa-play mr-1"></i>Consultar el buzón PLD</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                @endcan

                <div class="@can('pld-notificaciones-sincronizar') col-lg-8 @else col-12 @endcan">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-history mr-2"></i>Historial</h3>
                            <div class="card-tools">
                                <form method="GET" class="form-inline">
                                    <select name="empresa_id" class="form-control select2" style="width:220px" data-autosubmit="1">
                                        <option value="">Todas las empresas</option>
                                        @foreach ($empresas as $e)
                                            <option value="{{ $e->id }}" @selected(request('empresa_id') == $e->id)>{{ $e->rfc }}</option>
                                        @endforeach
                                    </select>
                                </form>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-sm table-hover mb-0">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>#</th>
                                            <th>RFC</th>
                                            <th>Consulta al SAT</th>
                                            <th>Origen</th>
                                            <th>Estado</th>
                                            <th class="text-right" title="Comunicados / Oficios">Listadas</th>
                                            <th class="text-right">Nuevas</th>
                                            <th class="text-right" title="Adjuntos descargados">Adj.</th>
                                            <th title="Aviso «Tiene notificaciones pendientes»">Pend.</th>
                                            <th>Aviso correo</th>
                                            <th>Detalle</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($sincronizaciones as $s)
                                            <tr data-url="{{ route('notificaciones-pld.estado', $s) }}" data-pendiente="{{ $s->estado->terminada() ? 0 : 1 }}">
                                                <td>{{ $s->id }}</td>
                                                <td class="text-monospace">{{ $s->rfc }}</td>
                                                <td class="text-nowrap col-consulta">{{ $s->consulta_sat_at?->format('d/m/Y H:i:s') ?? '—' }}</td>
                                                <td><small>{{ $s->origen === 'programada' ? 'Programada' : ($s->user?->name ?? 'Manual') }}</small></td>
                                                <td class="col-estado"><span class="badge {{ $s->estado->badge() }}">{{ $s->estado->etiqueta() }}</span></td>
                                                <td class="text-right col-listadas">{{ $s->comunicados_encontrados }} / {{ $s->oficios_encontrados }}</td>
                                                <td class="text-right col-nuevas">{{ $s->notificaciones_nuevas }}</td>
                                                <td class="text-right col-adjuntos">{{ $s->adjuntos_descargados }}</td>
                                                <td>{{ $s->aviso_pendientes === null ? '—' : ($s->aviso_pendientes ? 'Sí' : 'No') }}</td>
                                                <td class="text-nowrap">
                                                    @if ($s->aviso_enviado_at)
                                                        <span class="text-success" title="{{ implode(', ', $s->aviso_destinatarios ?? []) }}"><i class="fas fa-envelope"></i> {{ $s->aviso_enviado_at->format('d/m H:i') }}</span>
                                                    @elseif ($s->aviso_resultado && $s->notificaciones_nuevas > 0)
                                                        <span class="text-muted" title="{{ $s->aviso_resultado }}"><i class="fas fa-envelope-open"></i> No enviado</span>
                                                    @else
                                                        <span class="text-muted">—</span>
                                                    @endif
                                                    @can('pld-notificaciones-sincronizar')
                                                        @if ($s->notificaciones_nuevas > 0)
                                                            <form method="POST" action="{{ route('notificaciones-pld.reenviar-aviso', $s) }}" class="d-inline"
                                                                  onsubmit="return confirm('¿Reenviar por correo el aviso de las {{ $s->notificaciones_nuevas }} notificaciones nuevas de la consulta #{{ $s->id }}?')">
                                                                @csrf
                                                                <button class="btn btn-link btn-sm p-0 ml-1" title="Reenviar aviso"><i class="fas fa-paper-plane"></i></button>
                                                            </form>
                                                        @endif
                                                    @endcan
                                                </td>
                                                <td>
                                                    <small class="text-muted col-mensaje">{{ \Illuminate\Support\Str::limit($s->mensaje_error, 120) }}</small>
                                                    @can('pld-notificaciones-sincronizar')
                                                        @if ($s->evidencia_ruta)
                                                            <a href="{{ route('notificaciones-pld.evidencia', $s) }}" class="ml-1" title="Descargar copia del listado del SAT (SHA-256 {{ $s->evidencia_sha256 }})"><i class="fas fa-file-download"></i></a>
                                                        @endif
                                                    @endcan
                                                </td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="11" class="text-center text-muted py-4">Aún no hay consultas al SAT.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        @if ($sincronizaciones->hasPages())
                            <div class="card-footer clearfix"><div class="float-right">{{ $sincronizaciones->links() }}</div></div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
@include('notificaciones-pld._select2')
<script>
    // Sondea las consultas que siguen en cola o en proceso hasta que terminan.
    document.querySelectorAll('tr[data-pendiente="1"]').forEach(function (row) {
        const timer = setInterval(function () {
            fetch(row.dataset.url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => r.ok ? r.json() : Promise.reject(r.status))
                .then(function (d) {
                    const badge = document.createElement('span');
                    badge.className = 'badge ' + d.badge;
                    badge.textContent = d.etiqueta;
                    row.querySelector('.col-estado').replaceChildren(badge);
                    row.querySelector('.col-consulta').textContent = d.consulta_sat || '—';
                    row.querySelector('.col-listadas').textContent = d.comunicados + ' / ' + d.oficios;
                    row.querySelector('.col-nuevas').textContent = d.nuevas;
                    row.querySelector('.col-adjuntos').textContent = d.adjuntos;
                    row.querySelector('.col-mensaje').textContent = d.mensaje || '';
                    if (d.terminada) {
                        clearInterval(timer);
                        setTimeout(() => window.location.reload(), 800);
                    }
                })
                .catch(() => clearInterval(timer));
        }, 4000);
    });
</script>
@endsection

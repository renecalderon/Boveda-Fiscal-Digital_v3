<div>
    @php
        use App\Services\Sw\SwCancelacionesService as Svc;
    @endphp

    {{-- Selector de empresa + acción de consulta --}}
    <div class="card card-warning card-outline">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-ban mr-2"></i>Solicitudes de cancelación recibidas</h3>
            @if($pacAmbiente && $pacAmbiente !== 'prod')
                <span class="badge badge-secondary float-right">{{ $pacNombre }} · Ambiente: {{ strtoupper($pacAmbiente) }}</span>
            @endif
        </div>
        <div class="card-body">
            <div class="form-row align-items-end">
                <div class="col-md-6">
                    <label for="rfc">Empresa / RFC</label>
                    <select wire:model.live="rfc" id="rfc" class="form-control">
                        <option value="">Todas las empresas</option>
                        @foreach($empresas as $e)
                            <option value="{{ $e['rfc'] }}">{{ $e['nombre'] }} ({{ $e['rfc'] }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <button wire:click="consultar" wire:loading.attr="disabled" class="btn btn-warning btn-block">
                        <span wire:loading.remove wire:target="consultar"><i class="fas fa-sync-alt mr-1"></i>Consultar {{ $pacNombre }}</span>
                        <span wire:loading wire:target="consultar"><i class="fas fa-spinner fa-spin mr-1"></i>Consultando...</span>
                    </button>
                </div>
            </div>

            <p class="text-muted small mt-2 mb-0">
                <i class="fas fa-info-circle mr-1"></i>
                Tienes hasta <strong>72 horas</strong> desde la solicitud para responder; sin respuesta, el SAT da la cancelación por <strong>aceptada</strong>.
            </p>
        </div>
    </div>

    <div class="nav nav-pills mb-3">
        <button type="button" wire:click="cambiarVista('pendientes')"
                class="nav-link {{ $vista === 'pendientes' ? 'active' : '' }}">
            Pendientes
        </button>
        <button type="button" wire:click="cambiarVista('historial')"
                class="nav-link {{ $vista === 'historial' ? 'active' : '' }}">
            Historial y acuses
        </button>
    </div>

    {{-- Mensajes --}}
    @if($exito)
        <div class="alert alert-success alert-dismissible">
            <button type="button" class="close" wire:click="$set('exito', null)">&times;</button>
            <i class="fas fa-check-circle mr-1"></i>{{ $exito }}
        </div>
    @endif

    @php $nombres = collect($empresas)->pluck('nombre', 'rfc'); @endphp
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">
                {{ $vista === 'historial' ? 'Historial de respuestas' : 'Pendientes de respuesta' }}
                <span class="badge badge-warning">{{ $pendientes->count() }}</span>
                @if($rfc === '')
                    <small class="text-muted ml-1">(todas las empresas)</small>
                @endif
            </h3>
        </div>
        <div class="card-body table-responsive p-0">
            <table class="table table-hover text-nowrap">
                <thead>
                    <tr>
                        <th>Empresa (Receptor)</th>
                        <th>UUID</th>
                        <th>Emisor (Proveedor)</th>
                        <th>Serie-Folio</th>
                        <th class="text-right">Total</th>
                        <th>Motivo</th>
                        <th>Solicitada</th>
                        <th>Sustituye a</th>
                        <th class="text-center">{{ $vista === 'historial' ? 'Respuesta y acuse' : 'Acción' }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($pendientes as $p)
                        <tr wire:key="pend-{{ $p->id }}">
                            <td>
                                {{ $nombres[$p->rfc_receptor] ?? '—' }}
                                <br><small class="text-muted">{{ $p->rfc_receptor }}</small>
                            </td>
                            <td><code>{{ $p->uuid }}</code></td>
                            <td>
                                {{ $p->nombre_emisor ?: '—' }}
                                <br><small class="text-muted">{{ $p->rfc_emisor }}</small>
                            </td>
                            <td>{{ trim(($p->serie ?? '').' '.($p->folio ?? '')) ?: '—' }}</td>
                            <td class="text-right">{{ $p->total !== null ? '$'.number_format($p->total, 2) : '—' }}</td>
                            <td><small>{{ Svc::etiquetaMotivo($p->motivo) }}</small></td>
                            <td>{{ optional($p->fecha_solicitud)->format('d/m/Y H:i') ?: '—' }}</td>
                            <td>{{ $p->folio_sustitucion ? Str::limit($p->folio_sustitucion, 12) : '—' }}</td>
                            <td class="text-center">
                                @if($vista === 'pendientes')
                                    @can('cancelaciones-recibidas-aceptar')
                                        <button class="btn btn-success btn-sm" wire:click="pedirConfirmacion('{{ $p->uuid }}','aceptar','{{ $p->rfc_receptor }}')">
                                            <i class="fas fa-check"></i> Aceptar
                                        </button>
                                    @endcan
                                    @can('cancelaciones-recibidas-rechazar')
                                        <button class="btn btn-outline-danger btn-sm" wire:click="pedirConfirmacion('{{ $p->uuid }}','rechazar','{{ $p->rfc_receptor }}')">
                                            <i class="fas fa-times"></i> Rechazar
                                        </button>
                                    @endcan
                                    @cannot('cancelaciones-recibidas-aceptar')
                                        @cannot('cancelaciones-recibidas-rechazar')
                                            <span class="text-muted">Sólo consulta</span>
                                        @endcannot
                                    @endcannot
                                @else
                                    @if($p->estatus === 'aceptada')
                                        <span class="badge badge-success">Aceptada</span>
                                    @elseif($p->estatus === 'rechazada')
                                        <span class="badge badge-danger">Rechazada</span>
                                    @else
                                        <span class="badge badge-secondary">Expirada</span>
                                    @endif
                                    <br><small>{{ optional($p->respondido_at)->format('d/m/Y H:i') ?: '—' }}</small>
                                    @if($p->acuse)
                                        <br>
                                        @can('cancelaciones-acuses-descargar')
                                            <a href="{{ route('cancelaciones-recibidas.acuse', $p) }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-xs mt-1">
                                                <i class="fas fa-file-code"></i> Ver acuse
                                            </a>
                                        @endcan
                                        @if(data_get($p->acuse_raw, 'almacenamiento_error'))
                                            <br><small class="text-warning">Respaldo local; S3 pendiente.</small>
                                        @endif
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">
                                <i class="fas fa-info-circle mr-1"></i>
                                {{ $vista === 'historial' ? 'Aún no hay respuestas registradas.' : 'No hay solicitudes de cancelación pendientes.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Modal de confirmación --}}
    @if($confirmUuid)
        <div class="modal fade show" style="display:block; background:rgba(0,0,0,.5)" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header {{ $confirmAccion === 'aceptar' ? 'bg-success' : 'bg-danger' }}">
                        <h5 class="modal-title text-white">
                            {{ $confirmAccion === 'aceptar' ? 'Aceptar cancelación' : 'Rechazar cancelación' }}
                        </h5>
                        <button type="button" class="close text-white" wire:click="cancelarConfirmacion">&times;</button>
                    </div>
                    <div class="modal-body">
                        @if($confirmAccion === 'aceptar')
                            <p>Vas a <strong>aceptar</strong> la cancelación del CFDI:</p>
                        @else
                            <p>Vas a <strong>rechazar</strong> la cancelación del CFDI:</p>
                        @endif
                        <p class="mb-0"><code>{{ $confirmUuid }}</code></p>
                        <p class="text-muted small mt-2 mb-0">Esta acción se envía al SAT a través de {{ $pacNombre }} y queda registrada.</p>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-secondary" wire:click="cancelarConfirmacion">Cancelar</button>
                        <button class="btn {{ $confirmAccion === 'aceptar' ? 'btn-success' : 'btn-danger' }}"
                                wire:click="confirmar" wire:loading.attr="disabled" wire:target="confirmar">
                            <span wire:loading.remove wire:target="confirmar">Confirmar</span>
                            <span wire:loading wire:target="confirmar"><i class="fas fa-spinner fa-spin mr-1"></i>Enviando...</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal de error --}}
    @if($error)
        <div class="modal fade show" style="display:block; background:rgba(0,0,0,.5)" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-danger">
                        <h5 class="modal-title text-white"><i class="fas fa-exclamation-triangle mr-2"></i>Error</h5>
                        <button type="button" class="close text-white" wire:click="$set('error', null)">&times;</button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-0">{{ $error }}</p>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-secondary" wire:click="$set('error', null)">Cerrar</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>

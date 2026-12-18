<div>
    @php
        $estados = [
            '' => 'Todos los estados',
            \App\Models\SolicitudCancelacion::EN_PROCESO => 'En proceso',
            \App\Models\SolicitudCancelacion::RESULTADO_DESCONOCIDO => 'Resultado desconocido',
            \App\Models\SolicitudCancelacion::CANCELADA => 'Cancelada',
            \App\Models\SolicitudCancelacion::PLAZO_VENCIDO => 'Cancelada por plazo vencido',
            \App\Models\SolicitudCancelacion::RECHAZADA => 'Solicitud rechazada',
        ];
        $motivos = ['' => 'Todos los motivos', '01' => '01 - Errores con relación', '02' => '02 - Errores sin relación', '03' => '03 - Operación no realizada', '04' => '04 - Factura global'];
        $nombresEmpresas = collect($empresas)->pluck('nombre', 'id');
    @endphp

    <div class="card card-primary card-outline">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-clipboard-list mr-2"></i>Seguimiento de solicitudes emitidas</h3>
        </div>
        <div class="card-body">
            <div class="form-row">
                <div class="form-group col-lg-3 col-md-6">
                    <label for="cancelacion-empresa">Empresa</label>
                    <select id="cancelacion-empresa" class="form-control" wire:model.live="empresaId">
                        <option value="">Todas las empresas</option>
                        @foreach($empresas as $empresa)
                            <option value="{{ $empresa['id'] }}">{{ $empresa['nombre'] }} ({{ $empresa['rfc'] }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-lg-2 col-md-6">
                    <label for="cancelacion-estado">Estado</label>
                    <select id="cancelacion-estado" class="form-control" wire:model.live="estado">
                        @foreach($estados as $clave => $etiqueta)
                            <option value="{{ $clave }}">{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-lg-2 col-md-6">
                    <label for="cancelacion-motivo">Motivo</label>
                    <select id="cancelacion-motivo" class="form-control" wire:model.live="motivo">
                        @foreach($motivos as $clave => $etiqueta)
                            <option value="{{ $clave }}">{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-lg-2 col-md-6">
                    <label for="cancelacion-inicio">Desde</label>
                    <input id="cancelacion-inicio" type="date" class="form-control" wire:model.live="fechaInicio">
                </div>
                <div class="form-group col-lg-2 col-md-6">
                    <label for="cancelacion-fin">Hasta</label>
                    <input id="cancelacion-fin" type="date" class="form-control" wire:model.live="fechaFin">
                </div>
                <div class="form-group col-lg-3 col-md-6">
                    <label for="cancelacion-buscar">UUID, RFC o código</label>
                    <input id="cancelacion-buscar" type="search" class="form-control" placeholder="Buscar..." wire:model.live.debounce.400ms="buscar">
                </div>
                <div class="form-group col-lg-2 col-md-6 d-flex align-items-end">
                    <div class="custom-control custom-checkbox mb-2">
                        <input id="cancelacion-desactualizadas" type="checkbox" class="custom-control-input" wire:model.live="soloDesactualizadas">
                        <label for="cancelacion-desactualizadas" class="custom-control-label">Sólo desactualizadas</label>
                    </div>
                </div>
            </div>
            <div class="d-flex justify-content-between align-items-center flex-wrap">
                <span class="text-muted small">Las cancelaciones de emitidas se consultan directamente al SAT, sin PAC.</span>
                @can('cancelaciones-pendientes')
                    <button type="button" class="btn btn-outline-primary btn-sm mt-2" wire:click="consultarPendientes" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="consultarPendientes"><i class="fas fa-sync-alt mr-1"></i>Consultar pendientes</span>
                        <span wire:loading wire:target="consultarPendientes"><i class="fas fa-spinner fa-spin mr-1"></i>Encolando...</span>
                    </button>
                @endcan
            </div>
        </div>
    </div>

    @if($exito)
        <div class="alert alert-success alert-dismissible">
            <button type="button" class="close" wire:click="$set('exito', null)">&times;</button>
            <i class="fas fa-check-circle mr-1"></i>{{ $exito }}
        </div>
    @endif

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Solicitudes <span class="badge badge-primary">{{ $solicitudes->total() }}</span></h3>
        </div>
        <div class="card-body table-responsive p-0">
            <table class="table table-hover text-nowrap mb-0">
                <thead>
                    <tr>
                        <th>Empresa / RFC</th>
                        <th>UUID</th>
                        <th>Motivo</th>
                        <th>Solicitada</th>
                        <th>Estado CFDI SAT</th>
                        <th>Estado solicitud</th>
                        <th>Última consulta</th>
                        <th>Próxima consulta</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($solicitudes as $solicitud)
                        <tr wire:key="cancelacion-{{ $solicitud->getKey() }}">
                            <td>
                                {{ $nombresEmpresas[$solicitud->empresa_id] ?? 'Empresa asignada' }}
                                <br><small class="text-muted">{{ $solicitud->rfc }}</small>
                            </td>
                            <td><code>{{ $solicitud->uuid }}</code>@if($solicitud->codigo_respuesta)<br><small class="text-muted">Código: {{ $solicitud->codigo_respuesta }}</small>@endif</td>
                            <td>{{ $solicitud->motivo }}</td>
                            <td>{{ optional($solicitud->solicitado_at)->format('d/m/Y H:i') ?: '—' }}</td>
                            <td>{{ $solicitud->estado_cfdi_sat ?: 'Sin confirmar' }}@if($solicitud->estatus_cancelacion_sat)<br><small class="text-muted">{{ $solicitud->estatus_cancelacion_sat }}</small>@endif</td>
                            <td><span class="badge {{ \App\Services\Cancelaciones\EstadoSolicitudCancelacion::clase($solicitud->estado_solicitud) }}">{{ \App\Services\Cancelaciones\EstadoSolicitudCancelacion::etiqueta($solicitud->estado_solicitud) }}</span>@if($solicitud->estado_comunicacion === \App\Models\SolicitudCancelacion::COMUNICACION_ERROR)<br><small class="text-danger">Error de comunicación</small>@endif</td>
                            <td>
                                {{ optional($solicitud->ultima_consulta_at)->format('d/m/Y H:i') ?: '—' }}
                                @if($seguimiento->desactualizada($solicitud))
                                    <br><span class="badge badge-danger" title="La última consulta o la solicitud inicial alcanzó el umbral configurado">Desactualizada ({{ $horasAlerta }} h)</span>
                                @endif
                            </td>
                            <td>{{ optional($solicitud->proxima_consulta_at)->format('d/m/Y H:i') ?: '—' }}</td>
                            <td><a class="btn btn-primary btn-sm" href="{{ route('cancelaciones-cfdi.show', $solicitud) }}"><i class="fas fa-folder-open mr-1"></i>Expediente</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-muted py-4">No hay solicitudes que coincidan con los filtros.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($solicitudes->hasPages())
            <div class="card-footer">{{ $solicitudes->links() }}</div>
        @endif
    </div>
</div>

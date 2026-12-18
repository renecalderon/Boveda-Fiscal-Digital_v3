<div>
    <div class="card card-danger card-outline">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-search mr-2"></i>Localizar CFDI emitido</h3>
        </div>
        <div class="card-body">
            <div class="form-row align-items-end">
                <div class="form-group col-lg-5">
                    <label for="solicitud-empresa">Empresa / RFC emisor</label>
                    <select id="solicitud-empresa" class="form-control" wire:model.live="empresaId">
                        <option value="">Selecciona una empresa</option>
                        @foreach($empresas as $empresa)
                            <option value="{{ $empresa['id'] }}">{{ $empresa['nombre'] }} ({{ $empresa['rfc'] }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-lg-5">
                    <label for="solicitud-uuid">UUID del CFDI</label>
                    <input id="solicitud-uuid" type="text" maxlength="36" class="form-control text-uppercase"
                           placeholder="00000000-0000-0000-0000-000000000000" wire:model.live="uuid">
                </div>
                <div class="form-group col-lg-2">
                    <button type="button" class="btn btn-primary btn-block" wire:click="buscar" wire:loading.attr="disabled" wire:target="buscar">
                        <span wire:loading.remove wire:target="buscar"><i class="fas fa-search mr-1"></i>Buscar</span>
                        <span wire:loading wire:target="buscar"><i class="fas fa-spinner fa-spin mr-1"></i>Buscando...</span>
                    </button>
                </div>
            </div>
            <p class="text-muted small mb-0">La búsqueda se limita a <strong>EmitidasSAT</strong> de la empresa seleccionada. Localizar un comprobante no genera una solicitud de cancelación.</p>
        </div>
    </div>

    @if($error)
        <div class="alert alert-danger alert-dismissible">
            <button type="button" class="close" wire:click="$set('error', null)">&times;</button>
            <i class="fas fa-exclamation-triangle mr-1"></i>{{ $error }}
        </div>
    @endif

    @if($exito)
        <div class="alert alert-success alert-dismissible">
            <button type="button" class="close" wire:click="$set('exito', null)">&times;</button>
            <i class="fas fa-check-circle mr-1"></i>{{ $exito }}
            @if($solicitudId && auth()->user()->can('cancelaciones-consultar'))
                <a href="{{ route('cancelaciones-cfdi.show', $solicitudId) }}" class="btn btn-success btn-sm ml-2">Abrir expediente</a>
            @endif
        </div>
    @endif

    @if($cfdi)
        <div class="card card-primary card-outline">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-file-invoice mr-2"></i>Información del comprobante</h3>
                <span class="badge {{ strcasecmp($cfdi['estado_sat'], 'Cancelado') === 0 ? 'badge-danger' : 'badge-success' }} float-right">
                    {{ $cfdi['estado_sat'] ?: 'Estado no disponible' }}
                </span>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-lg-6 mb-3"><strong>UUID</strong><br><code>{{ $cfdi['uuid'] }}</code></div>
                    <div class="col-lg-3 mb-3"><strong>Serie / Folio</strong><br>{{ trim($cfdi['serie'] . ' ' . $cfdi['folio']) ?: '—' }}</div>
                    <div class="col-lg-3 mb-3"><strong>Tipo / Versión</strong><br>{{ $cfdi['tipo'] ?: '—' }} / {{ $cfdi['version'] ?: '—' }}</div>
                    <div class="col-lg-6 mb-3"><strong>Emisor</strong><br>{{ $cfdi['emisor'] ?: '—' }}<br><small class="text-muted">{{ $cfdi['rfc_emisor'] }}</small></div>
                    <div class="col-lg-6 mb-3"><strong>Receptor</strong><br>{{ $cfdi['receptor'] ?: '—' }}<br><small class="text-muted">{{ $cfdi['rfc_receptor'] }}</small></div>
                    <div class="col-lg-3"><strong>Fecha de emisión</strong><br>{{ str_replace('T', ' ', $cfdi['fecha']) ?: '—' }}</div>
                    <div class="col-lg-3"><strong>Total</strong><br>${{ number_format((float) $cfdi['total'], 2) }} {{ $cfdi['moneda'] }}</div>
                    <div class="col-lg-6"><strong>Estado de cancelación</strong><br>{{ $cfdi['estatus_cancelacion_sat'] ?: 'Sin proceso reportado' }}</div>
                </div>
                <p class="text-muted small mt-3 mb-0">
                    @if($cfdi['estado_sat_consultado'])
                        Estado actualizado mediante el servicio público de consulta del SAT.
                    @else
                        No fue posible obtener el estado en vivo; se muestra el estado registrado en Bóveda. El SAT validará nuevamente al enviar la solicitud.
                    @endif
                </p>
            </div>
        </div>

        @if(!empty($cfdi['relacionados']))
            <div class="alert alert-warning">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="mb-0"><i class="fas fa-link mr-1"></i>CFDI relacionados declarados en el XML</h5>
                    <button type="button" class="btn btn-outline-primary btn-sm" wire:click="consultarRelacionados" wire:loading.attr="disabled" wire:target="consultarRelacionados">
                        <span wire:loading.remove wire:target="consultarRelacionados"><i class="fas fa-sync-alt mr-1"></i>Consultar estados</span>
                        <span wire:loading wire:target="consultarRelacionados"><i class="fas fa-spinner fa-spin mr-1"></i>Consultando...</span>
                    </button>
                </div>
                @foreach($cfdi['relacionados'] as $relacionado)
                    <div class="mb-2">
                        <span class="badge badge-secondary">Relación {{ $relacionado['tipo_relacion'] ?: 'no indicada' }}</span>
                        <code>{{ $relacionado['uuid'] }}</code>
                        @if($cfdi['relacionados_consultados'] ?? false)
                            @php
                                $estadoRelacionado = $relacionado['estado_sat'] ?: 'Sin estado registrado';
                                $claseEstadoRelacionado = strcasecmp($estadoRelacionado, 'Cancelado') === 0 ? 'danger' : (strcasecmp($estadoRelacionado, 'Vigente') === 0 ? 'success' : 'secondary');
                            @endphp
                            <span class="badge badge-{{ $claseEstadoRelacionado }}">{{ $estadoRelacionado }}</span>
                            @if($relacionado['coleccion'])
                                <small class="text-muted">{{ $relacionado['coleccion'] }}</small>
                            @endif
                            <div class="small">
                                @if(!$relacionado['localizado'])
                                    No se encontró el comprobante en la empresa seleccionada de Bóveda; no fue posible consultar su estado público.
                                @elseif($relacionado['estado_sat_consultado'])
                                    Estado actualizado mediante el servicio público del SAT.
                                    @if($relacionado['estatus_cancelacion_sat'])
                                        Proceso de cancelación: {{ $relacionado['estatus_cancelacion_sat'] }}.
                                    @endif
                                @else
                                    Se conserva el estado almacenado porque la consulta pública no devolvió un estado.
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach
                <small class="d-block">Revisa estos documentos antes de continuar. Su existencia no determina por sí sola si el CFDI puede cancelarse; para el motivo 01 se utiliza el sustituto indicado expresamente. La consulta de estados no descubre nuevas relaciones ni sustituye el servicio de relacionados del SAT, restringido a PAC.</small>
            </div>
        @endif

        <div class="card">
            <div class="card-header"><h3 class="card-title">Datos de la solicitud</h3></div>
            <div class="card-body">
                <div class="form-row">
                    <div class="form-group col-lg-6">
                        <label for="solicitud-motivo">Motivo de cancelación</label>
                        <select id="solicitud-motivo" class="form-control" wire:model.live="motivo">
                            @foreach(\App\Http\Livewire\Cancelaciones\SolicitarCancelacion::MOTIVOS as $clave => $descripcion)
                                <option value="{{ $clave }}">{{ $clave }} - {{ $descripcion }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if($motivo === '01')
                        <div class="form-group col-lg-4">
                            <label for="solicitud-sustituto">UUID del CFDI sustituto</label>
                            <input id="solicitud-sustituto" type="text" maxlength="36" class="form-control text-uppercase" wire:model.live="uuidSustituto">
                        </div>
                        <div class="form-group col-lg-2">
                            <label>&nbsp;</label>
                            <button type="button" class="btn btn-outline-primary btn-block" wire:click="buscarSustituto" wire:loading.attr="disabled" wire:target="buscarSustituto">
                                <span wire:loading.remove wire:target="buscarSustituto">Validar sustituto</span>
                                <span wire:loading wire:target="buscarSustituto"><i class="fas fa-spinner fa-spin"></i></span>
                            </button>
                        </div>
                    @endif
                </div>

                @if($sustituto)
                    <div class="alert alert-info">
                        <strong>Sustituto localizado:</strong> <code>{{ $sustituto['uuid'] }}</code><br>
                        {{ $sustituto['receptor'] }} · ${{ number_format((float) $sustituto['total'], 2) }} {{ $sustituto['moneda'] }} · {{ $sustituto['estado_sat'] ?: 'Estado no disponible' }}
                    </div>
                @endif

                <div class="alert alert-secondary small">
                    El SAT determinará si la cancelación es directa o requiere aceptación del receptor. Una solicitud aceptada o en proceso <strong>no significa que el CFDI ya esté cancelado</strong>.
                </div>
                <button type="button" class="btn btn-danger" wire:click="prepararConfirmacion" wire:loading.attr="disabled" wire:target="prepararConfirmacion">
                    <span wire:loading.remove wire:target="prepararConfirmacion"><i class="fas fa-clipboard-check mr-1"></i>Revisar solicitud</span>
                    <span wire:loading wire:target="prepararConfirmacion"><i class="fas fa-spinner fa-spin mr-1"></i>Validando...</span>
                </button>
            </div>
        </div>
    @endif

    @if($confirmacion && $cfdi)
        <div class="modal fade show" style="display:block; background:rgba(0,0,0,.5)" tabindex="-1" role="dialog" aria-modal="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-danger">
                        <h5 class="modal-title text-white"><i class="fas fa-exclamation-triangle mr-2"></i>Confirmar envío directo al SAT</h5>
                        <button type="button" class="close text-white" wire:click="cancelarConfirmacion">&times;</button>
                    </div>
                    <div class="modal-body">
                        <p>Estás a punto de solicitar la cancelación del siguiente CFDI:</p>
                        <table class="table table-sm table-bordered">
                            <tbody>
                                <tr><th>UUID</th><td><code>{{ $cfdi['uuid'] }}</code></td></tr>
                                <tr><th>Emisor</th><td>{{ $cfdi['emisor'] }} ({{ $cfdi['rfc_emisor'] }})</td></tr>
                                <tr><th>Receptor</th><td>{{ $cfdi['receptor'] }} ({{ $cfdi['rfc_receptor'] }})</td></tr>
                                <tr><th>Total</th><td>${{ number_format((float) $cfdi['total'], 2) }} {{ $cfdi['moneda'] }}</td></tr>
                                <tr><th>Motivo</th><td>{{ $motivo }} - {{ \App\Http\Livewire\Cancelaciones\SolicitarCancelacion::MOTIVOS[$motivo] ?? $motivo }}</td></tr>
                                @if($sustituto)
                                    <tr><th>UUID sustituto</th><td><code>{{ $sustituto['uuid'] }}</code></td></tr>
                                @endif
                            </tbody>
                        </table>
                        @if($evaluacion)
                            @php
                                $claseEvaluacion = match ($evaluacion['aceptacion']) {
                                    'sin_aceptacion' => 'info',
                                    'con_aceptacion' => 'warning',
                                    default => 'secondary',
                                };
                                $tituloEvaluacion = match ($evaluacion['aceptacion']) {
                                    'sin_aceptacion' => 'Cancelación sin aceptación del receptor',
                                    'con_aceptacion' => 'Requiere aceptación del receptor',
                                    default => 'Aceptación del receptor por determinar',
                                };
                            @endphp
                            <div class="alert alert-{{ $claseEvaluacion }}">
                                <strong>{{ $tituloEvaluacion }}</strong><br>
                                {{ $evaluacion['mensaje_aceptacion'] }}
                                @foreach($evaluacion['advertencias'] as $advertencia)
                                    <div class="mt-2"><i class="fas fa-exclamation-triangle mr-1"></i>{{ $advertencia }}</div>
                                @endforeach
                            </div>
                        @endif
                        <div class="alert alert-warning mb-0">
                            La operación se firmará con el certificado de la empresa y se enviará directamente al SAT. El resultado quedará en el historial; si requiere aceptación, deberá darse seguimiento hasta obtener la confirmación definitiva.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" wire:click="cancelarConfirmacion" wire:loading.attr="disabled" wire:target="confirmar">Volver</button>
                        <button type="button" class="btn btn-danger" wire:click="confirmar" wire:loading.attr="disabled" wire:target="confirmar">
                            <span wire:loading.remove wire:target="confirmar"><i class="fas fa-paper-plane mr-1"></i>Confirmar y enviar al SAT</span>
                            <span wire:loading wire:target="confirmar"><i class="fas fa-spinner fa-spin mr-1"></i>Enviando...</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>

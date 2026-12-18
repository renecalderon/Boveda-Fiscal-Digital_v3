<div>
    <div class="card card-danger card-outline">
        <div class="card-header"><h3 class="card-title"><i class="fas fa-filter mr-2"></i>Buscar CFDI emitidos</h3></div>
        <div class="card-body">
            <div class="form-row">
                <div class="form-group col-lg-4 col-md-6">
                    <label for="masiva-empresa">Empresa / RFC emisor</label>
                    <select id="masiva-empresa" class="form-control" wire:model.live="empresaId">
                        <option value="">Selecciona una empresa</option>
                        @foreach($empresas as $empresa)
                            <option value="{{ $empresa['id'] }}">{{ $empresa['nombre'] }} ({{ $empresa['rfc'] }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-lg-4 col-md-6">
                    <label for="masiva-uuid">UUID</label>
                    <input id="masiva-uuid" class="form-control text-uppercase" maxlength="36" wire:model.live="uuid">
                </div>
                <div class="form-group col-lg-2 col-md-6">
                    <label for="masiva-inicio">Fecha inicial</label>
                    <input id="masiva-inicio" type="date" class="form-control" wire:model.live="fechaInicio">
                </div>
                <div class="form-group col-lg-2 col-md-6">
                    <label for="masiva-fin">Fecha final</label>
                    <input id="masiva-fin" type="date" class="form-control" wire:model.live="fechaFin">
                </div>
                <div class="form-group col-lg-3 col-md-6">
                    <label for="masiva-rfc-receptor">RFC receptor</label>
                    <input id="masiva-rfc-receptor" class="form-control text-uppercase" maxlength="13" wire:model.live="rfcReceptor">
                </div>
                <div class="form-group col-lg-3 col-md-6">
                    <label for="masiva-receptor">Razón social del receptor</label>
                    <input id="masiva-receptor" class="form-control" maxlength="200" wire:model.live="receptor">
                </div>
                <div class="form-group col-lg-2 col-md-3">
                    <label for="masiva-serie">Serie</label>
                    <input id="masiva-serie" class="form-control" maxlength="25" wire:model.live="serie">
                </div>
                <div class="form-group col-lg-2 col-md-3">
                    <label for="masiva-folio">Folio</label>
                    <input id="masiva-folio" class="form-control" maxlength="40" wire:model.live="folio">
                </div>
                <div class="form-group col-lg-1 col-md-3">
                    <label for="masiva-tipo">Tipo</label>
                    <select id="masiva-tipo" class="form-control" wire:model.live="tipo">
                        <option value="">Todos</option>
                        <option value="I">I</option><option value="E">E</option><option value="P">P</option><option value="T">T</option>
                    </select>
                </div>
                <div class="form-group col-lg-1 col-md-3">
                    <label for="masiva-estado">Estado</label>
                    <select id="masiva-estado" class="form-control" wire:model.live="estado">
                        <option value="Vigente">Vigente</option>
                        <option value="Cancelado">Cancelado</option>
                        <option value="">Todos</option>
                    </select>
                </div>
            </div>
            <button type="button" class="btn btn-primary" wire:click="buscar" wire:loading.attr="disabled" wire:target="buscar">
                <span wire:loading.remove wire:target="buscar"><i class="fas fa-search mr-1"></i>Buscar CFDI</span>
                <span wire:loading wire:target="buscar"><i class="fas fa-spinner fa-spin mr-1"></i>Buscando...</span>
            </button>
            <span class="text-muted small ml-2">Indica UUID o un rango de fechas. Se muestran hasta {{ config('cancelaciones.masivas.resultados', 100) }} resultados; el estado corresponde a Bóveda.</span>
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
            @can('cancelaciones-consultar')
                <a href="{{ route('cancelaciones-cfdi.index') }}" class="btn btn-success btn-sm ml-2">Ir al seguimiento</a>
            @endcan
        </div>
    @endif

    @if($resultados)
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Resultados <span class="badge badge-primary">{{ count($resultados) }}</span></h3>
                <button type="button" class="btn btn-outline-primary btn-sm float-right" wire:click="alternarTodos">
                    <i class="fas fa-check-double mr-1"></i>Seleccionar / limpiar disponibles
                </button>
            </div>
            <div class="card-body table-responsive p-0">
                <table class="table table-hover text-nowrap mb-0">
                    <thead><tr><th></th><th>UUID</th><th>Fecha</th><th>Receptor</th><th>Serie / Folio</th><th>Tipo</th><th class="text-right">Total</th><th>Estado Bóveda</th><th>Relacionados</th></tr></thead>
                    <tbody>
                        @foreach($resultados as $cfdi)
                            @php $cancelado = strcasecmp($cfdi['estado_sat'], 'Cancelado') === 0; @endphp
                            <tr wire:key="masiva-{{ $cfdi['uuid'] }}">
                                <td><input type="checkbox" value="{{ $cfdi['uuid'] }}" wire:model.live="seleccionados" @if($cancelado) disabled @endif aria-label="Seleccionar {{ $cfdi['uuid'] }}"></td>
                                <td><code>{{ $cfdi['uuid'] }}</code></td>
                                <td>{{ str_replace('T', ' ', $cfdi['fecha']) }}</td>
                                <td>{{ $cfdi['receptor'] }}<br><small class="text-muted">{{ $cfdi['rfc_receptor'] }}</small></td>
                                <td>{{ trim($cfdi['serie'] . ' ' . $cfdi['folio']) ?: '—' }}</td>
                                <td>{{ $cfdi['tipo'] }}</td>
                                <td class="text-right">${{ number_format((float) $cfdi['total'], 2) }} {{ $cfdi['moneda'] }}</td>
                                <td><span class="badge {{ $cancelado ? 'badge-danger' : 'badge-success' }}">{{ $cfdi['estado_sat'] ?: 'Sin estado' }}</span></td>
                                <td>{{ count($cfdi['relacionados']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card card-warning card-outline">
            <div class="card-header"><h3 class="card-title">Configurar lote</h3><span class="badge badge-warning float-right">{{ count($seleccionados) }} seleccionados</span></div>
            <div class="card-body">
                <div class="form-group col-lg-7 px-0">
                    <label for="masiva-motivo">Motivo para todos los CFDI seleccionados</label>
                    <select id="masiva-motivo" class="form-control" wire:model.live="motivo">
                        @foreach(\App\Http\Livewire\Cancelaciones\SolicitarCancelacion::MOTIVOS as $clave => $descripcion)
                            <option value="{{ $clave }}">{{ $clave }} - {{ $descripcion }}</option>
                        @endforeach
                    </select>
                </div>

                @if($motivo === '01' && $seleccionados)
                    <div class="alert alert-info">Captura un sustituto para cada comprobante. Se validará que exista y tenga el mismo emisor, receptor y tipo.</div>
                    @foreach($seleccionados as $seleccionado)
                        <div class="form-row align-items-center mb-2" wire:key="sustituto-{{ $seleccionado }}">
                            <div class="col-lg-5"><code>{{ $seleccionado }}</code></div>
                            <div class="col-lg-7">
                                <input class="form-control text-uppercase" maxlength="36" placeholder="UUID sustituto" wire:model.live="uuidSustitutos.{{ $seleccionado }}" aria-label="Sustituto de {{ $seleccionado }}">
                            </div>
                        </div>
                    @endforeach
                @endif

                <div class="alert alert-secondary small">Máximo {{ config('cancelaciones.masivas.limite', 50) }} CFDI por lote. Cada solicitud se procesará en un Job independiente, con idempotencia y seguimiento; la respuesta del SAT determinará el estado final.</div>
                <button type="button" class="btn btn-danger" wire:click="prepararConfirmacion" wire:loading.attr="disabled" wire:target="prepararConfirmacion">
                    <span wire:loading.remove wire:target="prepararConfirmacion"><i class="fas fa-clipboard-check mr-1"></i>Revisar lote</span>
                    <span wire:loading wire:target="prepararConfirmacion"><i class="fas fa-spinner fa-spin mr-1"></i>Validando...</span>
                </button>
            </div>
        </div>
    @endif

    @if($confirmacion && $resumen)
        <div class="modal fade show" style="display:block; background:rgba(0,0,0,.5)" tabindex="-1" role="dialog" aria-modal="true">
            <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header bg-danger">
                        <h5 class="modal-title text-white"><i class="fas fa-exclamation-triangle mr-2"></i>Confirmar lote de {{ count($resumen) }} solicitudes</h5>
                        <button type="button" class="close text-white" wire:click="cancelarConfirmacion">&times;</button>
                    </div>
                    <div class="modal-body">
                        <p>Motivo: <strong>{{ $motivo }} - {{ \App\Http\Livewire\Cancelaciones\SolicitarCancelacion::MOTIVOS[$motivo] ?? $motivo }}</strong></p>
                        <table class="table table-sm table-bordered">
                            <thead><tr><th>UUID</th><th>Receptor</th><th class="text-right">Total</th><th>Aceptación</th>@if($motivo === '01')<th>UUID sustituto</th>@endif</tr></thead>
                            <tbody>
                                @foreach($resumen as $elemento)
                                    @php $evaluacion = $elemento['evaluacion']; @endphp
                                    <tr>
                                        <td><code>{{ $elemento['cfdi']['uuid'] }}</code></td>
                                        <td>{{ $elemento['cfdi']['receptor'] }}<br><small>{{ $elemento['cfdi']['rfc_receptor'] }}</small></td>
                                        <td class="text-right">${{ number_format((float) $elemento['cfdi']['total'], 2) }} {{ $elemento['cfdi']['moneda'] }}</td>
                                        <td>
                                            <span class="badge badge-{{ $evaluacion['aceptacion'] === 'sin_aceptacion' ? 'info' : ($evaluacion['aceptacion'] === 'con_aceptacion' ? 'warning' : 'secondary') }}">
                                                {{ $evaluacion['aceptacion'] === 'sin_aceptacion' ? 'Sin aceptación' : ($evaluacion['aceptacion'] === 'con_aceptacion' ? 'Requiere aceptación' : 'Por determinar') }}
                                            </span>
                                            <small class="d-block mt-1" style="white-space:normal">{{ $evaluacion['mensaje_aceptacion'] }}</small>
                                            @foreach($evaluacion['advertencias'] as $advertencia)
                                                <small class="d-block text-warning mt-1" style="white-space:normal"><i class="fas fa-exclamation-triangle mr-1"></i>{{ $advertencia }}</small>
                                            @endforeach
                                        </td>
                                        @if($motivo === '01')<td><code>{{ $elemento['sustituto']['uuid'] }}</code></td>@endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <div class="alert alert-warning mb-0">Al confirmar se encolarán solicitudes firmadas para envío directo al SAT. No se marcará ningún CFDI como cancelado hasta obtener la confirmación correspondiente.</div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" wire:click="cancelarConfirmacion" wire:loading.attr="disabled" wire:target="confirmar">Volver</button>
                        <button type="button" class="btn btn-danger" wire:click="confirmar" wire:loading.attr="disabled" wire:target="confirmar">
                            <span wire:loading.remove wire:target="confirmar"><i class="fas fa-paper-plane mr-1"></i>Confirmar y encolar lote</span>
                            <span wire:loading wire:target="confirmar"><i class="fas fa-spinner fa-spin mr-1"></i>Encolando...</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>

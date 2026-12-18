<div>
    <div class="card card-primary card-outline">
        <div class="card-header"><h3 class="card-title"><i class="fas fa-filter mr-2"></i>Filtros del panel</h3></div>
        <div class="card-body">
            <div class="form-row align-items-end">
                <div class="form-group col-lg-5 col-md-6">
                    <label for="dashboard-empresa">Empresa</label>
                    <select id="dashboard-empresa" class="form-control" wire:model.live="empresaId">
                        <option value="">Todas las empresas asignadas</option>
                        @foreach($empresas as $empresa)
                            <option value="{{ $empresa['id'] }}">{{ $empresa['nombre'] }} ({{ $empresa['rfc'] }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-lg-3 col-md-4">
                    <label for="dashboard-periodo">Periodo</label>
                    <input id="dashboard-periodo" type="month" class="form-control" wire:model.live="periodo">
                </div>
                <div class="form-group col-lg-2 col-md-2">
                    <button type="button" class="btn btn-outline-secondary btn-block" wire:click="limpiarFiltros"><i class="fas fa-undo mr-1"></i>Limpiar</button>
                </div>
                <div class="form-group col-lg-2 col-md-12">
                    <a href="{{ route('cancelaciones-cfdi.index') }}" class="btn btn-primary btn-block"><i class="fas fa-clipboard-list mr-1"></i>Seguimiento</a>
                </div>
            </div>
        </div>
    </div>

    @if($error)
        <div class="alert alert-danger"><i class="fas fa-exclamation-triangle mr-1"></i>{{ $error }}</div>
    @endif

    <div class="row">
        <div class="col-lg-3 col-md-6">
            <div class="small-box bg-info">
                <div class="inner"><h3>{{ number_format($metricas['cfdi_vigentes']) }}</h3><p>CFDI vigentes registrados</p></div>
                <div class="icon"><i class="fas fa-file-invoice"></i></div>
                <div class="small-box-footer">Estado en Bóveda; sujeto a reglas del SAT</div>
            </div>
        </div>
        <div class="col-lg-3 col-md-6">
            <a href="{{ route('cancelaciones-cfdi.index') }}" class="text-dark">
                <div class="small-box bg-primary">
                    <div class="inner"><h3>{{ number_format($metricas['solicitudes_enviadas']) }}</h3><p>Solicitudes enviadas</p></div>
                    <div class="icon"><i class="fas fa-paper-plane"></i></div>
                    <div class="small-box-footer">Con fecha de envío registrada <i class="fas fa-arrow-circle-right ml-1"></i></div>
                </div>
            </a>
        </div>
        <div class="col-lg-3 col-md-6">
            <a href="{{ route('cancelaciones-cfdi.index') }}" class="text-dark">
                <div class="small-box bg-warning">
                    <div class="inner"><h3>{{ number_format($metricas['pendientes']) }}</h3><p>Pendientes de respuesta</p></div>
                    <div class="icon"><i class="fas fa-clock"></i></div>
                    <div class="small-box-footer">Enviadas o en proceso <i class="fas fa-arrow-circle-right ml-1"></i></div>
                </div>
            </a>
        </div>
        <div class="col-lg-3 col-md-6">
            <a href="{{ route('cancelaciones-cfdi.index') }}" class="text-dark">
                <div class="small-box bg-danger">
                    <div class="inner"><h3>{{ number_format($metricas['rechazadas']) }}</h3><p>Solicitudes rechazadas</p></div>
                    <div class="icon"><i class="fas fa-times-circle"></i></div>
                    <div class="small-box-footer">Rechazo registrado en la operación <i class="fas fa-arrow-circle-right ml-1"></i></div>
                </div>
            </a>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-4 col-md-6">
            <a href="{{ route('cancelaciones-cfdi.index') }}" class="text-dark">
                <div class="small-box bg-success">
                    <div class="inner"><h3>{{ number_format($metricas['canceladas']) }}</h3><p>CFDI con cancelación confirmada</p></div>
                    <div class="icon"><i class="fas fa-check-circle"></i></div>
                    <div class="small-box-footer">Incluye cancelación por plazo vencido <i class="fas fa-arrow-circle-right ml-1"></i></div>
                </div>
            </a>
        </div>
        <div class="col-lg-4 col-md-6">
            @can('cancelaciones-recibidas')
                <a href="{{ route('cancelaciones-recibidas.index') }}" class="text-dark">
            @endcan
                <div class="small-box bg-secondary">
                    <div class="inner"><h3>{{ number_format($metricas['recibidas_pendientes']) }}</h3><p>Recibidas pendientes de atención</p></div>
                    <div class="icon"><i class="fas fa-inbox"></i></div>
                    <div class="small-box-footer">Bitácora local del PAC</div>
                </div>
            @can('cancelaciones-recibidas')
                </a>
            @endcan
        </div>
        <div class="col-lg-4 col-md-6">
            <a href="{{ route('cancelaciones-cfdi.index') }}" class="text-dark">
                <div class="small-box bg-dark">
                    <div class="inner"><h3>{{ number_format($metricas['errores_comunicacion']) }}</h3><p>Errores de comunicación</p></div>
                    <div class="icon"><i class="fas fa-exclamation-triangle"></i></div>
                    <div class="small-box-footer">No se interpretan como cancelación <i class="fas fa-arrow-circle-right ml-1"></i></div>
                </div>
            </a>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3 class="card-title"><i class="fas fa-bolt mr-2"></i>Acciones</h3></div>
        <div class="card-body">
            @can('cancelaciones-solicitar')
                <a href="{{ route('cancelaciones-cfdi.create') }}" class="btn btn-outline-danger mr-2"><i class="fas fa-plus mr-1"></i>Solicitud individual</a>
            @endcan
            @can('cancelaciones-masivas')
                <a href="{{ route('cancelaciones-cfdi.create-massive') }}" class="btn btn-outline-danger mr-2"><i class="fas fa-layer-group mr-1"></i>Cancelación masiva</a>
            @endcan
            <a href="{{ route('cancelaciones-cfdi.index') }}" class="btn btn-outline-primary"><i class="fas fa-folder-open mr-1"></i>Consultar expedientes</a>
            <p class="text-muted small mt-3 mb-0">Los indicadores usan el periodo {{ $periodo }}: emisión para CFDI y fecha de solicitud para operaciones de cancelación. Una solicitud enviada no confirma por sí misma la cancelación.</p>
        </div>
    </div>
</div>

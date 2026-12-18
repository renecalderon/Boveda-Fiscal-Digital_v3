@php
    if ($coleccion === 'emitidas') {
        $titulo          = 'Complementos de Pagos Emitidos';
        $breadcrumbLabel = 'Comp. Pagos Emitidos';
        $routeTabla      = route('complementos-pagos-emitidas.tabla');
        $routeGenerate   = route('complementos-pagos-emitidas.generate');
        $cardColor       = 'card-primary';
        $btnColor        = 'btn-info';
    } else {
        $titulo          = 'Complementos de Pagos Recibidos';
        $breadcrumbLabel = 'Comp. Pagos Recibidos';
        $routeTabla      = route('complementos-pagos-recibidas.tabla');
        $routeGenerate   = route('complementos-pagos-recibidas.generate');
        $cardColor       = 'card-success';
        $btnColor        = 'btn-info';
    }
@endphp

<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">{{ $titulo }}</h4>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item active">{{ $breadcrumbLabel }}</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-md-12">
                    <div class="card {{ $cardColor }} card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-money-check-alt mr-2"></i>Generar Reporte
                            </h3>
                        </div>
                        <div class="card-body">
                            @if($errors->any())
                                <div class="alert alert-danger alert-dismissible">
                                    <button type="button" class="close" data-dismiss="alert">&times;</button>
                                    <ul class="mb-0">
                                        @foreach($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <form method="POST">
                                @csrf

                                {{-- Filtros obligatorios --}}
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="rfc">Empresa / RFC</label>
                                            <select name="rfc" id="rfc" class="form-control select2" style="width:100%" required>
                                                <option value="">Seleccione una empresa...</option>
                                                @foreach($empresasDisponibles as $empresa)
                                                    <option value="{{ $empresa->rfc }}" {{ old('rfc') == $empresa->rfc ? 'selected' : '' }}>
                                                        {{ $empresa->razonsocial }} ({{ $empresa->rfc }})
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label for="fecha_inicial">Fecha Inicial <small class="text-muted">(emisión)</small></label>
                                            <input type="date" name="fecha_inicial" id="fecha_inicial" class="form-control" value="{{ old('fecha_inicial') }}">
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label for="fecha_final">Fecha Final <small class="text-muted">(emisión)</small></label>
                                            <input type="date" name="fecha_final" id="fecha_final" class="form-control" value="{{ old('fecha_final') }}">
                                        </div>
                                    </div>
                                </div>

                                {{-- Filtro por Fecha de Pago (@fechapago) --}}
                                <div class="row">
                                    <div class="col-md-12">
                                        <p class="text-muted mb-2 mt-1" style="font-size:.85rem">
                                            <i class="fas fa-info-circle mr-1"></i>
                                            Si captura la <strong>Fecha de Pago</strong>, el reporte filtra por la fecha de pago
                                            (<code>@fechapago</code>) de los documentos relacionados y <strong>se ignoran las fechas de emisión</strong>.
                                        </p>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label for="fecha_pago_inicial">Fecha de Pago Inicial</label>
                                            <input type="date" name="fecha_pago_inicial" id="fecha_pago_inicial" class="form-control" value="{{ old('fecha_pago_inicial') }}">
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label for="fecha_pago_final">Fecha de Pago Final</label>
                                            <input type="date" name="fecha_pago_final" id="fecha_pago_final" class="form-control" value="{{ old('fecha_pago_final') }}">
                                        </div>
                                    </div>
                                </div>

                                {{-- Filtros avanzados (colapsable) --}}
                                <div class="card card-secondary card-outline collapsed-card mt-2 mb-0">
                                    <div class="card-header p-2">
                                        <h3 class="card-title"><i class="fas fa-filter mr-1"></i>Filtros Avanzados <small class="text-muted">(opcionales)</small></h3>
                                        <div class="card-tools">
                                            <button type="button" class="btn btn-tool" data-card-widget="collapse">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="card-body">

                                        {{-- ── Contraparte ── --}}
                                        @if($coleccion === 'emitidas')
                                            <h6 class="text-secondary border-bottom pb-1 mb-2"><i class="fas fa-user mr-1"></i>Receptor (Cliente)</h6>
                                            <div class="row">
                                                <div class="col-md-6">
                                                    <div class="form-group">
                                                        <label>Nombre del Receptor <small class="text-muted">(parte del nombre)</small></label>
                                                        <input type="text" name="nombre_receptor" class="form-control" value="{{ old('nombre_receptor') }}" placeholder="Ej. Distribuidora Nacional...">
                                                    </div>
                                                </div>
                                                <div class="col-md-3">
                                                    <div class="form-group">
                                                        <label>RFC del Receptor</label>
                                                        <input type="text" name="rfc_receptor" class="form-control" value="{{ old('rfc_receptor') }}" placeholder="Ej. ABC010101ABC" style="text-transform:uppercase">
                                                    </div>
                                                </div>
                                            </div>
                                        @else
                                            <h6 class="text-secondary border-bottom pb-1 mb-2"><i class="fas fa-building mr-1"></i>Emisor (Proveedor)</h6>
                                            <div class="row">
                                                <div class="col-md-6">
                                                    <div class="form-group">
                                                        <label>Nombre del Emisor <small class="text-muted">(parte del nombre)</small></label>
                                                        <input type="text" name="nombre_emisor" class="form-control" value="{{ old('nombre_emisor') }}" placeholder="Ej. Proveedor Nacional...">
                                                    </div>
                                                </div>
                                                <div class="col-md-3">
                                                    <div class="form-group">
                                                        <label>RFC del Emisor</label>
                                                        <input type="text" name="rfc_emisor" class="form-control" value="{{ old('rfc_emisor') }}" placeholder="Ej. ABC010101ABC" style="text-transform:uppercase">
                                                    </div>
                                                </div>
                                            </div>
                                        @endif

                                        {{-- ── Complemento de Pago ── --}}
                                        <h6 class="text-secondary border-bottom pb-1 mb-2 mt-2"><i class="fas fa-money-check-alt mr-1"></i>Complemento de Pago</h6>
                                        <div class="row">
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label>Forma de Pago del Complemento</label>
                                                    <input type="text" name="formadepagop" class="form-control" value="{{ old('formadepagop') }}" placeholder="03 (Transferencia)">
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label>Estado SAT</label>
                                                    <select name="estadosat" class="form-control">
                                                        <option value="">Todos</option>
                                                        <option value="Vigente"   {{ old('estadosat') == 'Vigente'   ? 'selected' : '' }}>Vigente</option>
                                                        <option value="Cancelado" {{ old('estadosat') == 'Cancelado' ? 'selected' : '' }}>Cancelado</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label>UUID Relacionado <small class="text-muted">(parcial)</small></label>
                                                    <input type="text" name="uuid_relacionado" class="form-control" value="{{ old('uuid_relacionado') }}" placeholder="Ej. A1B2C3...">
                                                </div>
                                            </div>
                                        </div>

                                    </div>
                                </div>

                                <div class="card-footer text-right mt-3">
                                    <button type="submit" formaction="{{ $routeTabla }}" class="{{ $btnColor }} btn">
                                        <i class="fas fa-table mr-1"></i>Ver Tabla
                                    </button>
                                    <button type="submit" formaction="{{ $routeGenerate }}" class="btn btn-success ml-2">
                                        <i class="fas fa-file-excel mr-1"></i>Exportar Excel
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@section('scripts')
<script>
$(document).ready(function () {
    $('.select2').select2({
        theme: 'bootstrap4',
        placeholder: 'Seleccione una empresa...',
        allowClear: true
    });

    // Las fechas de pago tienen prioridad: si se capturan, se ignoran (deshabilitan) las de emisión.
    var $emision = $('#fecha_inicial, #fecha_final');
    var $pago    = $('#fecha_pago_inicial, #fecha_pago_final');

    function sincronizarFiltrosFecha() {
        var hayPago    = $pago.filter(function () { return this.value; }).length > 0;
        var hayEmision = $emision.filter(function () { return this.value; }).length > 0;

        $emision.prop('disabled', hayPago).toggleClass('bg-light', hayPago);
        $pago.prop('disabled', !hayPago && hayEmision).toggleClass('bg-light', !hayPago && hayEmision);
    }

    $emision.add($pago).on('change input', sincronizarFiltrosFecha);
    sincronizarFiltrosFecha();
});
</script>
@endsection

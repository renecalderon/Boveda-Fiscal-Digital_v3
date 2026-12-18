@php
    // Variables derivadas de $coleccion (pasada por el wrapper)
    if ($coleccion === 'emitidas') {
        $titulo           = 'Reporte de Facturas Emitidas';
        $breadcrumbLabel  = 'Reporte Emitidas';
        $breadcrumbRoute  = route('emitidas.report');
        $routeTabla       = route('emitidas.tabla');
        $routeGenerate    = route('emitidas.generate');
        $routeZip         = route('emitidas.zip');
        $cardColor        = 'card-primary';
    } else {
        $titulo           = 'Reporte de Facturas Recibidas';
        $breadcrumbLabel  = 'Reporte Recibidas';
        $breadcrumbRoute  = route('recibidas.report');
        $routeTabla       = route('recibidas.tabla');
        $routeGenerate    = route('recibidas.generate');
        $routeZip         = route('recibidas.zip');
        $cardColor        = 'card-warning';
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
                                <i class="fas fa-file-invoice mr-2"></i>Generar Reporte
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

                            @if(session('warning'))
                                <div class="alert alert-warning alert-dismissible">
                                    <button type="button" class="close" data-dismiss="alert">&times;</button>
                                    <i class="fas fa-exclamation-triangle mr-1"></i>{{ session('warning') }}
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
                                            <label for="fecha_inicial">Fecha Inicial</label>
                                            <input type="date" name="fecha_inicial" id="fecha_inicial" class="form-control" value="{{ old('fecha_inicial') }}" required>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label for="fecha_final">Fecha Final</label>
                                            <input type="date" name="fecha_final" id="fecha_final" class="form-control" value="{{ old('fecha_final') }}" required>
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

                                        {{-- ── Contraparte ── Emitidas → Receptor | Recibidas → Emisor (Proveedor) --}}
                                        @if($coleccion === 'emitidas')
                                            <h6 class="text-secondary border-bottom pb-1 mb-2"><i class="fas fa-user mr-1"></i>Receptor</h6>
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
                                                <div class="col-md-2">
                                                    <div class="form-group">
                                                        <label>Régimen Fiscal Receptor</label>
                                                        <input type="text" name="regimenfiscalreceptor" class="form-control" value="{{ old('regimenfiscalreceptor') }}" placeholder="601">
                                                    </div>
                                                </div>
                                                <div class="col-md-1">
                                                    <div class="form-group">
                                                        <label>Uso CFDI</label>
                                                        <input type="text" name="usocfdi" class="form-control" value="{{ old('usocfdi') }}" placeholder="G01">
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
                                                <div class="col-md-2">
                                                    <div class="form-group">
                                                        <label>Régimen Fiscal Emisor</label>
                                                        <input type="text" name="regimenfiscalemisorm" class="form-control" value="{{ old('regimenfiscalemisorm') }}" placeholder="601">
                                                    </div>
                                                </div>
                                                <div class="col-md-1">
                                                    <div class="form-group">
                                                        <label>Uso CFDI</label>
                                                        <input type="text" name="usocfdi" class="form-control" value="{{ old('usocfdi') }}" placeholder="G01">
                                                    </div>
                                                </div>
                                            </div>
                                        @endif

                                        {{-- ── Comprobante (común) ── --}}
                                        <h6 class="text-secondary border-bottom pb-1 mb-2 mt-2"><i class="fas fa-file-alt mr-1"></i>Comprobante</h6>
                                        <div class="row">
                                            <div class="col-md-1">
                                                <div class="form-group">
                                                    <label>Serie</label>
                                                    <input type="text" name="serie" class="form-control" value="{{ old('serie') }}" placeholder="A">
                                                </div>
                                            </div>
                                            <div class="col-md-2">
                                                <div class="form-group">
                                                    <label>Folio</label>
                                                    <input type="text" name="folio" class="form-control" value="{{ old('folio') }}" placeholder="1234">
                                                </div>
                                            </div>
                                            <div class="col-md-2">
                                                <div class="form-group">
                                                    <label>Tipo de Comprobante</label>
                                                    @php $tiposSel = (array) old('tipodecomprobante', ['I', 'E']); @endphp
                                                    <select name="tipodecomprobante[]" class="form-control select2" multiple
                                                            data-placeholder="Todos" style="width:100%">
                                                        @foreach(['I' => 'I – Ingreso', 'E' => 'E – Egreso', 'P' => 'P – Pago', 'T' => 'T – Traslado'] as $valor => $etiqueta)
                                                            <option value="{{ $valor }}" @selected(in_array($valor, $tiposSel, true))>{{ $etiqueta }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-2">
                                                <div class="form-group">
                                                    <label>Método de Pago</label>
                                                    <select name="metodopago" class="form-control">
                                                        <option value="">Todos</option>
                                                        <option value="PUE" {{ old('metodopago') == 'PUE' ? 'selected' : '' }}>PUE – Pago en una sola exhibición</option>
                                                        <option value="PPD" {{ old('metodopago') == 'PPD' ? 'selected' : '' }}>PPD – Pago en parcialidades o diferido</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-2">
                                                <div class="form-group">
                                                    <label>Forma de Pago</label>
                                                    <input type="text" name="formapago" class="form-control" value="{{ old('formapago') }}" placeholder="01">
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label>Forma de Pago Complemento</label>
                                                    <input type="text" name="formadepagop" class="form-control" value="{{ old('formadepagop') }}" placeholder="03">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="row">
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
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label>VIN / NIV <small class="text-muted">(venta de vehículos)</small></label>
                                                    <input type="text" name="vin" class="form-control" value="{{ old('vin') }}" placeholder="Buscar por VIN en el complemento ventavehiculos" style="text-transform:uppercase">
                                                </div>
                                            </div>
                                        </div>

                                        {{-- ── Conceptos (común) ── --}}
                                        <h6 class="text-secondary border-bottom pb-1 mb-2 mt-2"><i class="fas fa-list mr-1"></i>Conceptos <small class="text-muted">(aplica si algún concepto coincide)</small></h6>
                                        <div class="row">
                                            <div class="col-md-2">
                                                <div class="form-group">
                                                    <label>Clave Prod/Serv</label>
                                                    <input type="text" name="claveprodserv" class="form-control" value="{{ old('claveprodserv') }}" placeholder="84111506">
                                                </div>
                                            </div>
                                            <div class="col-md-2">
                                                <div class="form-group">
                                                    <label>Clave de Unidad</label>
                                                    <input type="text" name="claveunidad" class="form-control" value="{{ old('claveunidad') }}" placeholder="E48">
                                                </div>
                                            </div>
                                            <div class="col-md-2">
                                                <div class="form-group">
                                                    <label>Unidad</label>
                                                    <input type="text" name="unidad" class="form-control" value="{{ old('unidad') }}" placeholder="Servicio">
                                                </div>
                                            </div>
                                            <div class="col-md-2">
                                                <div class="form-group">
                                                    <label>No. Identificación</label>
                                                    <input type="text" name="noidentificacion" class="form-control" value="{{ old('noidentificacion') }}" placeholder="SKU-001">
                                                </div>
                                            </div>
                                            <div class="col-md-2">
                                                <div class="form-group">
                                                    <label>Objeto de Impuesto</label>
                                                    <input type="text" name="objetoimp" class="form-control" value="{{ old('objetoimp') }}" placeholder="02">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-12">
                                                <div class="form-group">
                                                    <label>Descripción <small class="text-muted">(parte del texto)</small></label>
                                                    <input type="text" name="descripcion" class="form-control" value="{{ old('descripcion') }}" placeholder="Buscar en la descripción del concepto...">
                                                </div>
                                            </div>
                                        </div>

                                        {{-- ── Impuestos (común) ── --}}
                                        <h6 class="text-secondary border-bottom pb-1 mb-2 mt-2"><i class="fas fa-percent mr-1"></i>Impuestos del Comprobante</h6>
                                        <div class="row">
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label>Impuesto Trasladado</label>
                                                    <input type="text" name="impuesto_trasladado" class="form-control" value="{{ old('impuesto_trasladado') }}" placeholder="002 (IVA)">
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label>Impuesto Retenido</label>
                                                    <input type="text" name="impuesto_retenido" class="form-control" value="{{ old('impuesto_retenido') }}" placeholder="001 (ISR)">
                                                </div>
                                            </div>
                                        </div>

                                    </div>
                                </div>

                                <div class="card-footer text-right mt-3">
                                    <button type="submit" formaction="{{ $routeTabla }}" class="btn btn-info">
                                        <i class="fas fa-table mr-1"></i>Ver Tabla
                                    </button>
                                    <button type="submit" formaction="{{ $routeGenerate }}" class="btn btn-success ml-2">
                                        <i class="fas fa-file-excel mr-1"></i>Exportar Excel
                                    </button>
                                    <button type="submit" formaction="{{ $routeZip }}" name="tipo" value="xml"
                                            class="btn btn-secondary ml-2" data-zip-btn
                                            title="Descargar todos los XML del periodo en ZIP">
                                        <i class="fas fa-file-code mr-1"></i>ZIP XML
                                    </button>
                                    <button type="submit" formaction="{{ $routeZip }}" name="tipo" value="pdf"
                                            class="btn btn-danger ml-2" data-zip-btn
                                            title="Descargar todos los PDF del periodo en ZIP">
                                        <i class="fas fa-file-pdf mr-1"></i>ZIP PDF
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

{{-- Modal: procesando descarga ZIP --}}
<div class="modal fade" id="modalZipProcesando" tabindex="-1" role="dialog"
     data-backdrop="static" data-keyboard="false" aria-labelledby="modalZipLabel">
    <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-body text-center py-4">
                <div class="spinner-border text-primary mb-3" role="status" style="width:3rem;height:3rem">
                    <span class="sr-only">Procesando…</span>
                </div>
                <h6 class="mb-1" id="modalZipLabel">Generando archivo ZIP</h6>
                <p class="text-muted small mb-0" id="modalZipSubtexto">
                    Recolectando archivos del periodo, por favor espere…
                </p>
            </div>
        </div>
    </div>
</div>

@section('scripts')
<script>
// ─────────────────────────────────────────────
// Descarga ZIP con modal de progreso (cookie polling)
// ─────────────────────────────────────────────
(function () {
    'use strict';

    function getCookie(name) {
        const match = document.cookie.match(new RegExp('(?:^|;)\\s*' + name + '=([^;]*)'));
        return match ? decodeURIComponent(match[1]) : null;
    }

    // Espera la cookie `cfdi_zip_listo`; al aparecer la borra y cierra el modal.
    function esperarDescarga() {
        const timer = setInterval(function () {
            if (getCookie('cfdi_zip_listo')) {
                document.cookie = 'cfdi_zip_listo=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT';
                clearInterval(timer);
                $('#modalZipProcesando').modal('hide');
            }
        }, 500);

        // Salvaguarda: cerrar el modal tras 5 min si algo falla
        setTimeout(function () {
            clearInterval(timer);
            if ($('#modalZipProcesando').hasClass('show')) {
                $('#modalZipProcesando').modal('hide');
            }
        }, 300000);
    }

    document.querySelectorAll('button[data-zip-btn]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const tipo = (btn.value || '').toUpperCase();
            document.getElementById('modalZipSubtexto').textContent =
                'Recolectando archivos ' + tipo + ' del periodo, por favor espere…';
            $('#modalZipProcesando').modal('show');
            esperarDescarga();
        });
    });
}());
</script>
@endsection

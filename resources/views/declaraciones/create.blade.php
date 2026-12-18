@extends('layouts.app')

@section('styles')
<style>
    .zona-documentos { border: 2px dashed #6c757d; border-radius: .35rem; padding: 2rem; text-align: center; cursor: pointer; }
    .zona-documentos.arrastrando { border-color: #007bff; background: #eef6ff; }
</style>
@endsection

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6"><h4 class="m-0">Cargar declaración y documentos</h4></div>
                <div class="col-sm-6"><ol class="breadcrumb float-sm-right"><li class="breadcrumb-item"><a href="{{ route('declaraciones-sat.index') }}">Declaraciones SAT</a></li><li class="breadcrumb-item active">Carga manual</li></ol></div>
            </div>
        </div>
    </div>
    <div class="content">
        <div class="container-fluid">
            @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            <form action="{{ route('declaraciones-sat.store') }}" method="POST" enctype="multipart/form-data" id="formCarga">
                @csrf
                <div class="card card-primary card-outline">
                    <div class="card-header"><h3 class="card-title">Datos de la declaración</h3></div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-5 form-group">
                                <label for="empresa_id">Empresa *</label>
                                <select name="empresa_id" id="empresa_id" class="form-control select2" required>
                                    <option value="">Seleccione una empresa autorizada</option>
                                    @foreach($empresas as $empresa)<option value="{{ $empresa->id }}" data-rfc="{{ $empresa->rfc }}" @selected(old('empresa_id') == $empresa->id)>{{ $empresa->razonsocial }}</option>@endforeach
                                </select>
                            </div>
                            <div class="col-md-3 form-group"><label for="rfc">RFC</label><input id="rfc" class="form-control" readonly placeholder="Se obtiene de la empresa"></div>
                            <div class="col-md-2 form-group"><label for="ejercicio">Ejercicio *</label><input name="ejercicio" id="ejercicio" type="number" min="1900" max="9999" class="form-control" value="{{ old('ejercicio', now()->year) }}" required></div>
                            <div class="col-md-2 form-group"><label for="periodo">Periodo mensual *</label><select name="periodo" id="periodo" class="form-control" required><option value="">Mes</option>@foreach(['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'] as $indice => $mes)<option value="{{ $indice + 1 }}" @selected(old('periodo') == $indice + 1)>{{ $mes }}</option>@endforeach</select></div>
                            <div class="col-md-6 form-group"><label for="tipo_declaracion">Tipo de declaración *</label><select name="tipo_declaracion" id="tipo_declaracion" class="form-control" required>@foreach(config('declaraciones.tipos_declaracion') as $clave => $etiqueta)<option value="{{ $clave }}" @selected(old('tipo_declaracion', 'por_clasificar') === $clave)>{{ $etiqueta }}</option>@endforeach</select></div>
                            <div class="col-md-6 form-group"><label for="tipo_presentacion">Normal o complementaria *</label><select name="tipo_presentacion" id="tipo_presentacion" class="form-control" required>@foreach(config('declaraciones.tipos_presentacion') as $clave => $etiqueta)<option value="{{ $clave }}" @selected(old('tipo_presentacion', 'por_identificar') === $clave)>{{ $etiqueta }}</option>@endforeach</select></div>
                            <div class="col-12 form-group"><label for="observaciones">Observaciones</label><textarea name="observaciones" id="observaciones" rows="3" maxlength="5000" class="form-control">{{ old('observaciones') }}</textarea></div>
                        </div>
                    </div>
                </div>

                <div class="card card-info card-outline">
                    <div class="card-header"><h3 class="card-title"><i class="fas fa-file-pdf mr-2"></i>Documentos relacionados</h3></div>
                    <div class="card-body">
                        <p class="text-muted">Puede cargar declaración, acuses, línea de captura y comprobantes en una sola operación. Máximo 20 archivos de {{ number_format(config('declaraciones.max_pdf_kb') / 1024, 0) }} MB cada uno. Los duplicados se identifican por SHA-256 y los originales no se sobrescriben.</p>
                        <input type="file" name="documentos[]" id="documentos" accept="application/pdf,.pdf" multiple required class="d-none">
                        <div class="zona-documentos" id="zonaDocumentos" role="button" tabindex="0">
                            <i class="fas fa-cloud-upload-alt fa-2x mb-2"></i>
                            <p class="mb-0">Arrastre los PDF aquí o haga clic para seleccionarlos</p>
                        </div>
                        <div id="listaDocumentos" class="mt-3"></div>
                    </div>
                </div>

                <div class="mb-4">
                    <a href="{{ route('declaraciones-sat.index') }}" class="btn btn-default">Cancelar</a>
                    <button type="submit" class="btn btn-primary float-right" id="btnGuardar"><i class="fas fa-save mr-1"></i>Guardar documentos</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
$(function () {
    const input = document.getElementById('documentos');
    const zona = document.getElementById('zonaDocumentos');
    const lista = document.getElementById('listaDocumentos');
    const maximo = {{ (int) config('declaraciones.max_pdf_kb') * 1024 }};
    const tipos = @json(config('declaraciones.tipos_documento'));
    const esc = valor => $('<div>').text(valor ?? '').html();

    function actualizarRfc() {
        $('#rfc').val($('#empresa_id option:selected').data('rfc') || '');
    }
    $('#empresa_id').on('change', actualizarRfc);
    actualizarRfc();

    function mostrarArchivos() {
        lista.innerHTML = '';
        Array.from(input.files).forEach(function (archivo, indice) {
            const row = document.createElement('div');
            row.className = 'row align-items-center border-bottom py-2';
            let opciones = '';
            Object.entries(tipos).forEach(function ([clave, etiqueta]) {
                const seleccionado = clave === (indice === 0 ? 'declaracion' : 'otro') ? ' selected' : '';
                opciones += '<option value="' + esc(clave) + '"' + seleccionado + '>' + esc(etiqueta) + '</option>';
            });
            row.innerHTML = '<div class="col-md-7"><i class="fas fa-file-pdf text-danger mr-2"></i><strong>' + esc(archivo.name) + '</strong><br><small>' + Math.ceil(archivo.size / 1024) + ' KB</small></div><div class="col-md-5"><label class="small">Tipo de documento</label><select name="tipos_documento[]" class="form-control" required>' + opciones + '</select></div>';
            lista.appendChild(row);
        });
    }

    function validarArchivos() {
        const errores = [];
        Array.from(input.files).forEach(function (archivo) {
            if (!archivo.name.toLowerCase().endsWith('.pdf') || (archivo.type && archivo.type !== 'application/pdf')) errores.push(archivo.name + ' no es PDF.');
            if (archivo.size > maximo) errores.push(archivo.name + ' excede el tamaño máximo.');
        });
        if (input.files.length > 20) errores.push('Solo se permiten 20 archivos por operación.');
        if (errores.length) {
            toastr.error(errores.join('<br>'));
            input.value = '';
            mostrarArchivos();
            return false;
        }
        return true;
    }

    zona.addEventListener('click', () => input.click());
    zona.addEventListener('keydown', event => { if (event.key === 'Enter' || event.key === ' ') input.click(); });
    input.addEventListener('change', function () { if (validarArchivos()) mostrarArchivos(); });
    ['dragenter', 'dragover'].forEach(evento => zona.addEventListener(evento, event => { event.preventDefault(); zona.classList.add('arrastrando'); }));
    ['dragleave', 'drop'].forEach(evento => zona.addEventListener(evento, event => { event.preventDefault(); zona.classList.remove('arrastrando'); }));
    zona.addEventListener('drop', function (event) { input.files = event.dataTransfer.files; if (validarArchivos()) mostrarArchivos(); });

    $('#formCarga').on('submit', function (event) {
        if (!input.files.length) {
            event.preventDefault();
            toastr.error('Seleccione al menos un PDF.');
            return;
        }
        $('#btnGuardar').prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-1"></i>Almacenando documentos...');
    });
});
</script>
@endsection

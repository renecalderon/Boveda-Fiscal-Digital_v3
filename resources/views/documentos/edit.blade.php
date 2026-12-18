@extends('layouts.app')

@section('features')
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/select2/css/select2.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css') }}">
@endsection

@section('content')
<div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">Editar Documento</h4>
                </div><!-- /.col -->
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item"><a href="{{ route('documentos.index') }}">Documentos</a></li>
                        <li class="breadcrumb-item active">Editar</li>
                    </ol>
                </div><!-- /.col -->
            </div><!-- /.row -->
        </div><!-- /.container-fluid -->
    </div>
    <!-- /.content-header -->

    <div class="container-fluid">
        <div class="row">
            <div class="col-8">
                <div class="card card-primary">
                    <div class="card-header">
                        <h3 class="card-title">Datos del Documento</h3>
                    </div>
                
                <form action="{{ route('documentos.update', $documento) }}" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="card-body">
                        @if ($errors->any())
                            <div class="alert alert-danger">
                                <ul class="mb-0">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <div class="form-group">
                            <label for="nombre">Nombre del Documento <span class="text-danger">*</span></label>
                            <input type="text" class="form-control @error('nombre') is-invalid @enderror" id="nombre" name="nombre" value="{{ old('nombre', $documento->nombre) }}" required>
                            @error('nombre')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>

                        <div class="form-group">
                            <label for="descripcion">Descripción</label>
                            <textarea class="form-control @error('descripcion') is-invalid @enderror" id="descripcion" name="descripcion">{{ old('descripcion', $documento->descripcion) }}</textarea>
                            @error('descripcion')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>

                        <hr>
                        <h4>Asignar a Categorías</h4>
                        
                        <div class="categoria-container mb-3">
                            <div id="categoria-template" class="card mb-3 bg-light" style="display: none;">
                                <div class="card-body">
                                    <div class="form-row align-items-center">
                                        
                                        <div class="col-md-4">
                                            <div class="form-group mb-md-0">
                                                <label>Categoría <span class="text-danger">*</span></label>
                                                <select class="form-control categoria-select" name="categorias[0][categoria_id]" required>
                                                    <option value="">Seleccione una categoría</option>
                                                    @foreach($categorias as $categoria)
                                                        <option value="{{ $categoria->id }}">{{ $categoria->nombre }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>
                                        
                                        <div class="col-md-3">
                                            <div class="form-group mb-md-0">
                                                <label>Obligatorio</label>
                                                <div class="custom-control custom-switch mt-2">
                                                    <input type="checkbox" class="custom-control-input" id="obligatorio_0" name="categorias[0][es_obligatorio]" value="1">
                                                    <label class="custom-control-label" for="obligatorio_0">Sí</label>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="col-md-3">
                                            <div class="form-group mb-md-0">
                                                <label>Aplica a</label>
                                                <select class="form-control" name="categorias[0][aplica_a]">
                                                    <option value="ambos">Ambos</option>
                                                    <option value="fisica">Persona Física</option>
                                                    <option value="moral">Persona Moral</option>
                                                </select>
                                            </div>
                                        </div>
                                        
                                        <div class="col-md-2 d-flex align-items-end">
                                            <button type="button" class="btn btn-danger btn-sm remove-categoria">
                                                <i class="fas fa-trash"></i> Eliminar
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div id="categorias-container">
                                @foreach($categoriasAsignadas as $index => $req)
                                <div class="card mb-3 bg-light categoria-item">
                                    <div class="card-body">
                                        <div class="form-row align-items-center">
                                            <div class="col-md-4">
                                                <div class="form-group mb-md-0">
                                                    <label>Categoría <span class="text-danger">*</span></label>
                                                    <select class="form-control categoria-select select2bs4" name="categorias[{{ $index }}][categoria_id]" required>
                                                        <option value="">Seleccione una categoría</option>
                                                        @foreach($categorias as $categoria)
                                                            <option value="{{ $categoria->id }}" {{ $req->categoria_id == $categoria->id ? 'selected' : '' }}>
                                                                {{ $categoria->nombre }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                            </div>
                                            
                                            <div class="col-md-3">
                                                <div class="form-group mb-md-0">
                                                    <label>Obligatorio</label>
                                                    <div class="custom-control custom-switch mt-2">
                                                        <input type="checkbox" class="custom-control-input" 
                                                               id="obligatorio_{{ $index }}" 
                                                               name="categorias[{{ $index }}][es_obligatorio]" 
                                                               value="1" 
                                                               {{ $req->es_obligatorio ? 'checked' : '' }}>
                                                        <label class="custom-control-label" for="obligatorio_{{ $index }}">Sí</label>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <div class="col-md-3">
                                                <div class="form-group mb-md-0">
                                                    <label>Aplica a</label>
                                                    <select class="form-control select2bs4" name="categorias[{{ $index }}][aplica_a]">
                                                        <option value="ambos" {{ $req->aplica_a == 'ambos' ? 'selected' : '' }}>Ambos</option>
                                                        <option value="fisica" {{ $req->aplica_a == 'fisica' ? 'selected' : '' }}>Persona Física</option>
                                                        <option value="moral" {{ $req->aplica_a == 'moral' ? 'selected' : '' }}>Persona Moral</option>
                                                    </select>
                                                </div>
                                            </div>
                                            
                                            <div class="col-md-2 d-flex align-items-end">
                                                <button type="button" class="btn btn-danger btn-sm remove-categoria">
                                                    <i class="fas fa-trash"></i> Eliminar
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                @endforeach
                            </div>
                            
                            <div class="text-center mt-3">
                                <button type="button" class="btn btn-info" id="agregar-categoria">
                                    <i class="fas fa-plus"></i> Agregar Categoría
                                </button>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card-footer">
                        <div class="row">
                            <div class="col-md-6">
                                <a href="{{ route('documentos.index') }}" class="btn btn-secondary">
                                    <i class="fas fa-arrow-left"></i> Volver
                                </a>
                            </div>
                            <div class="col-md-6 text-right">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save"></i> Actualizar Documento
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script src="{{ asset('adminlte/plugins/select2/js/select2.full.min.js') }}"></script>
<script>
    $(function() {
        // Inicializar Select2 en elementos existentes
        $('.select2bs4').select2({
            theme: 'bootstrap4',
            placeholder: "Seleccione una opción",
            allowClear: true
        });
        
        let categoriaCounter = {{ $categoriasAsignadas->count() - 1 }};
        const templateHtml = $('#categoria-template').prop('outerHTML');
        $('#categoria-template').remove();
        
        // Función para agregar una nueva categoría
        $('#agregar-categoria').on('click', function() {
            categoriaCounter++;
            let newItem = $(templateHtml);
            newItem.css('display', 'block');
            
            // Actualizar IDs y names
            newItem.find('.categoria-select').attr('name', `categorias[${categoriaCounter}][categoria_id]`);
            newItem.find('.custom-control-input').attr('name', `categorias[${categoriaCounter}][es_obligatorio]`)
                                               .attr('id', `obligatorio_${categoriaCounter}`);
            newItem.find('.custom-control-label').attr('for', `obligatorio_${categoriaCounter}`);
            newItem.find('select').last().attr('name', `categorias[${categoriaCounter}][aplica_a]`);
            
            // Agregar al contenedor
            $('#categorias-container').append(newItem);
            
            // Inicializar Select2 en el nuevo elemento
            newItem.find('.select2bs4').select2({
                theme: 'bootstrap4',
                placeholder: "Seleccione una opción",
                allowClear: true
            });
            
            // Activar evento para eliminar
            newItem.find('.remove-categoria').on('click', function() {
                $(this).closest('.card').remove();
            });
        });
        
        // Activar eventos para eliminar en elementos existentes
        $('.remove-categoria').on('click', function() {
            $(this).closest('.card').remove();
        });
        
        // Si no hay categorías asignadas, agregar una por defecto
        if ($('.categoria-item').length === 0) {
            $('#agregar-categoria').trigger('click');
        }
    });
</script>
@endsection

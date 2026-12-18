@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">Detalles del Documento</h4>
                </div><!-- /.col -->
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item"><a href="{{ route('documentos.index') }}">Documentos</a></li>
                        <li class="breadcrumb-item active">Detalles</li>
                    </ol>
                </div><!-- /.col -->
            </div><!-- /.row -->
        </div><!-- /.container-fluid -->
    </div>
    <!-- /.content-header -->

    <div class="container-fluid">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <div class="d-flex justify-content-between align-items-center">
                            <h3 class="card-title">Documento: {{ $documento->nombre }}</h3>
                        </div>
                    </div>
                
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="card card-primary card-outline">
                                <div class="card-header">
                                    <h3 class="card-title">Información General</h3>
                                </div>
                                <div class="card-body">
                                    <dl class="row">
                                        <dt class="col-sm-4">ID:</dt>
                                        <dd class="col-sm-8">{{ $documento->id }}</dd>
                                        
                                        <dt class="col-sm-4">Nombre:</dt>
                                        <dd class="col-sm-8">{{ $documento->nombre }}</dd>
                                        
                                        <dt class="col-sm-4">Descripción:</dt>
                                        <dd class="col-sm-8">{{ $documento->descripcion ?? 'No disponible' }}</dd>
                                        
                                        <dt class="col-sm-4">Fecha de creación:</dt>
                                        <dd class="col-sm-8">{{ $documento->created_at ? $documento->created_at->format('d/m/Y H:i') : 'N/A' }}</dd>
                                        
                                        <dt class="col-sm-4">Última actualización:</dt>
                                        <dd class="col-sm-8">{{ $documento->updated_at ? $documento->updated_at->format('d/m/Y H:i') : 'N/A' }}</dd>
                                    </dl>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card card-primary card-outline">
                        <div class="card-header">
                            <h3 class="card-title">Categorías Asignadas</h3>
                        </div>
                        <div class="card-body">
                            @if($categoriasAsignadas->count() > 0)
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered table-striped">
                                        <thead>
                                            <tr>
                                                <th>Categoría</th>
                                                <th>Obligatorio</th>
                                                <th>Aplica a</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($categoriasAsignadas as $asignada)
                                                <tr>
                                                    <td>{{ $asignada->categoria->nombre }}</td>
                                                    <td class="text-center">
                                                        @if($asignada->es_obligatorio)
                                                            <span class="badge badge-success">Sí</span>
                                                        @else
                                                            <span class="badge badge-secondary">No</span>
                                                        @endif
                                                    </td>
                                                    <td class="text-center">
                                                        @switch($asignada->aplica_a)
                                                            @case('fisica')
                                                                <span class="badge badge-info">Persona Física</span>
                                                                @break
                                                            @case('moral')
                                                                <span class="badge badge-warning">Persona Moral</span>
                                                                @break
                                                            @default
                                                                <span class="badge badge-primary">Ambos</span>
                                                        @endswitch
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @else
                                <div class="alert alert-warning">
                                    <i class="fas fa-exclamation-triangle"></i> Este documento no está asignado a ninguna categoría.
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <a href="{{ route('documentos.index') }}" class="btn btn-secondary float-right">
                        <i class="fas fa-arrow-left"></i> Volver
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

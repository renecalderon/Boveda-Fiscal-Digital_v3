@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h4 class="m-0 text-dark">Vista previa</h4>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                            <li class="breadcrumb-item"><a href="{{ route('novedades.admin.index') }}">Novedades</a></li>
                            <li class="breadcrumb-item active">{{ Str::limit($novedad->titulo, 40) }}</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <div class="container-fluid">
            <div class="row">
                <div class="col-lg-8">
                    {{-- Se pinta igual que en el popup, para que el
                         administrador vea lo que verá el usuario. --}}
                    <div class="card">
                        <div class="card-header">
                            <span class="badge {{ $novedad->importancia->badge() }}">
                                <i class="{{ $novedad->importancia->icono() }}"></i>
                                {{ $novedad->importancia->etiqueta() }}
                            </span>
                            <h5 class="mt-2 mb-0">{{ $novedad->titulo }}</h5>
                            <small class="text-muted">
                                {{ optional($novedad->fecha_inicio)->format('d/m/Y') }}
                                @if ($novedad->modulo) &middot; {{ $novedad->modulo }} @endif
                                @if ($novedad->version) &middot; Versión {{ $novedad->version }} @endif
                            </small>
                        </div>
                        <div class="card-body novedades-contenido">
                            @if ($novedad->resumen)
                                <p class="lead">{{ $novedad->resumen }}</p>
                            @endif
                            {!! $novedad->contenido !!}
                        </div>
                        <div class="card-footer">
                            @can('novedad-edit')
                                <a href="{{ route('novedades.admin.edit', $novedad) }}" class="btn btn-primary">
                                    <i class="fas fa-edit"></i> Editar
                                </a>
                            @endcan
                            <a href="{{ route('novedades.admin.index') }}" class="btn btn-secondary">Volver</a>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card">
                        <div class="card-header"><h3 class="card-title">Publicación</h3></div>
                        <div class="card-body p-0">
                            <table class="table table-sm mb-0">
                                <tr>
                                    <th>Estado</th>
                                    <td><span class="badge {{ $novedad->estado_badge }}">{{ $novedad->estado_etiqueta }}</span></td>
                                </tr>
                                <tr>
                                    <th>Desde</th>
                                    <td>{{ optional($novedad->fecha_inicio)->format('d/m/Y H:i') }}</td>
                                </tr>
                                <tr>
                                    <th>Hasta</th>
                                    <td>{{ $novedad->fecha_fin ? $novedad->fecha_fin->format('d/m/Y H:i') : 'Sin caducidad' }}</td>
                                </tr>
                                <tr>
                                    <th>Dirigida a</th>
                                    <td>
                                        @if ($novedad->roles)
                                            Perfiles: {{ implode(', ', $novedad->roles) }}<br>
                                        @endif
                                        @if ($novedad->usuarios)
                                            {{ count($novedad->usuarios) }} usuario(s) específico(s)
                                        @endif
                                        @if (!$novedad->roles && !$novedad->usuarios)
                                            Todos los usuarios
                                        @endif
                                    </td>
                                </tr>
                                <tr>
                                    <th>Creada por</th>
                                    <td>
                                        {{ optional($novedad->createdBy)->name ?? '—' }}<br>
                                        <small class="text-muted">{{ optional($novedad->created_at)->format('d/m/Y H:i') }}</small>
                                    </td>
                                </tr>
                                @if ($novedad->updatedBy)
                                    <tr>
                                        <th>Última edición</th>
                                        <td>
                                            {{ $novedad->updatedBy->name }}<br>
                                            <small class="text-muted">{{ optional($novedad->updated_at)->format('d/m/Y H:i') }}</small>
                                        </td>
                                    </tr>
                                @endif
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

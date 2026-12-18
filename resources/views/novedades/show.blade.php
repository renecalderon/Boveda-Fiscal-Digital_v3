@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h4 class="m-0 text-dark">{{ $novedad->titulo }}</h4>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                            <li class="breadcrumb-item"><a href="{{ route('novedades.index') }}">Novedades</a></li>
                            <li class="breadcrumb-item active">{{ Str::limit($novedad->titulo, 40) }}</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <div class="container-fluid">
            <div class="card">
                <div class="card-header">
                    <span class="badge {{ $novedad->importancia->badge() }}">
                        <i class="{{ $novedad->importancia->icono() }}"></i>
                        {{ $novedad->importancia->etiqueta() }}
                    </span>
                    <small class="text-muted ml-2">
                        Publicado: {{ optional($novedad->fecha_inicio)->format('d/m/Y') }}
                        @if ($novedad->modulo) &middot; {{ $novedad->modulo }} @endif
                        @if ($novedad->version) &middot; Versión {{ $novedad->version }} @endif
                    </small>
                </div>
                <div class="card-body novedades-contenido">
                    @if ($novedad->resumen)
                        <p class="lead">{{ $novedad->resumen }}</p>
                    @endif

                    {{-- Contenido saneado al guardarse con el perfil 'novedades'. --}}
                    {!! $novedad->contenido !!}
                </div>
                <div class="card-footer">
                    <a href="{{ route('novedades.index') }}" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i> Volver a novedades
                    </a>
                </div>
            </div>
        </div>
    </div>

    <style>
        .novedades-contenido img {
            max-width: 100%;
            height: auto;
            border-radius: .25rem;
            margin: .5rem 0;
        }

        .novedades-contenido table {
            width: 100%;
            margin-bottom: 1rem;
        }

        .novedades-contenido table th,
        .novedades-contenido table td {
            border: 1px solid #dee2e6;
            padding: .4rem;
        }
    </style>
@endsection

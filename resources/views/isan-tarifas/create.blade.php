@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1 class="m-0 text-dark">Cargar circular / capturar tarifa ISAN</h1>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                            <li class="breadcrumb-item"><a href="{{ route('isan-tarifas.index') }}">Tarifa ISAN</a></li>
                            <li class="breadcrumb-item active">Nueva</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <div class="container-fluid">
            {{-- Paso 1: subir el PDF de la circular AMDA para autodetectar valores. --}}
            <div class="card card-outline card-primary">
                <div class="card-header"><i class="fas fa-file-pdf mr-1"></i> Cargar circular AMDA (PDF)</div>
                <div class="card-body">
                    <p class="text-muted">
                        Se extraen automáticamente el año y las cantidades del Art. 8º fr. II. La tabla de
                        tramos suele venir como imagen en la circular, así que se precarga con el último año
                        capturado para que la verifiques y corrijas antes de guardar.
                    </p>
                    <form action="{{ route('isan-tarifas.parse') }}" method="POST" accept-charset="UTF-8" enctype="multipart/form-data">
                        @csrf
                    <div class="form-group">
                        <div class="custom-file">
                            <input type="file" name="pdf" id="pdf" accept="application/pdf" class="custom-file-input">
                            <label class="custom-file-label" for="pdf">Selecciona el PDF…</label>
                        </div>
                    </div>
                    <a href="{{ route('isan-tarifas.index') }}" class="btn btn-danger">Cancelar</a>
                    <button type="submit" class="btn btn-primary float-right"><i class="fas fa-magic"></i> Leer PDF y precargar</button>
                    </form>
                </div>
            </div>

            {{-- Paso alterno: captura manual sin PDF. --}}
            <div class="card card-outline card-secondary">
                <div class="card-header">
                    <a data-toggle="collapse" href="#capturaManual" role="button">
                        <i class="fas fa-keyboard mr-1"></i> …o capturar manualmente (sin PDF)
                    </a>
                </div>
                <div class="collapse {{ $errors->any() ? 'show' : '' }}" id="capturaManual">
                    <div class="card-body">
                        <form action="{{ route('isan-tarifas.store') }}" method="POST" accept-charset="UTF-8">
                            @csrf
                        @include('isan-tarifas.partials.form-fields')
                        <a href="{{ route('isan-tarifas.index') }}" class="btn btn-danger">Cancelar</a>
                        <button type="submit" class="btn btn-primary float-right"><i class="fas fa-save"></i> Guardar</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

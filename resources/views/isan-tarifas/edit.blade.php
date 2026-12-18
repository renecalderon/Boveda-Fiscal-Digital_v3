@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1 class="m-0 text-dark">Editar tarifa ISAN {{ $tarifa->anio }}</h1>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                            <li class="breadcrumb-item"><a href="{{ route('isan-tarifas.index') }}">Tarifa ISAN</a></li>
                            <li class="breadcrumb-item active">Editar</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <div class="container-fluid">
            <div class="card card-outline card-primary">
                <div class="card-header">
                    <i class="fas fa-edit mr-1"></i> Datos de la tarifa ISAN
                    @if ($tarifa->archivo_pdf)
                        <a href="{{ asset('storage/' . $tarifa->archivo_pdf) }}" target="_blank" class="float-right"><i class="fas fa-file-pdf text-danger"></i> Ver PDF</a>
                    @endif
                </div>
                <div class="card-body">
                    <form action="{{ route('isan-tarifas.update', $tarifa->id) }}" method="POST" accept-charset="UTF-8">
                        @csrf
                        @method('PATCH')
                    @include('isan-tarifas.partials.form-fields')
                    <a href="{{ route('isan-tarifas.index') }}" class="btn btn-danger">Cancelar</a>
                    <button type="submit" class="btn btn-primary float-right"><i class="fas fa-save"></i> Guardar</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

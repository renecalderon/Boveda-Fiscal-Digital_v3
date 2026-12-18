@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1 class="m-0 text-dark">Revisar tarifa ISAN detectada</h1>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                            <li class="breadcrumb-item"><a href="{{ route('isan-tarifas.index') }}">Tarifa ISAN</a></li>
                            <li class="breadcrumb-item active">Revisar</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <div class="container-fluid">
            <div class="alert alert-info">
                <i class="fas fa-info-circle"></i>
                Verifica los valores contra el PDF antes de guardar.
                @if ($plantilla)
                    Los <strong>tramos se precargaron con la tarifa {{ $plantilla }}</strong> (la tabla del PDF es imagen): <strong>corrígelos</strong>.
                @endif
                @if (!empty($noDetectados))
                    <br>No se detectaron automáticamente: <strong>{{ implode(', ', $noDetectados) }}</strong>.
                @endif
            </div>

            <div class="card card-outline card-primary">
                <div class="card-header"><i class="fas fa-clipboard-check mr-1"></i> Datos de la tarifa ISAN</div>
                <div class="card-body">
                    <form action="{{ route('isan-tarifas.store') }}" method="POST" accept-charset="UTF-8">
                        @csrf
                    @include('isan-tarifas.partials.form-fields', ['resaltarVacios' => true])
                    <a href="{{ route('isan-tarifas.index') }}" class="btn btn-danger">Cancelar</a>
                    <button type="submit" class="btn btn-primary float-right"><i class="fas fa-save"></i> Guardar</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

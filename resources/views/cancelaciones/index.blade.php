@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h4 class="m-0 text-dark">Cancelaciones CFDI</h4>
                        <a href="{{ route('cancelaciones-cfdi.dashboard') }}" class="btn btn-primary btn-sm mt-2"><i class="fas fa-chart-pie mr-1"></i>Panel de control</a>
                        @can('cancelaciones-solicitar')
                            <a href="{{ route('cancelaciones-cfdi.create') }}" class="btn btn-danger btn-sm mt-2"><i class="fas fa-plus mr-1"></i>Nueva solicitud</a>
                        @endcan
                        @can('cancelaciones-masivas')
                            <a href="{{ route('cancelaciones-cfdi.create-massive') }}" class="btn btn-outline-danger btn-sm mt-2"><i class="fas fa-layer-group mr-1"></i>Cancelación masiva</a>
                        @endcan
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                            <li class="breadcrumb-item active">Seguimiento</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <div class="content">
            <div class="container-fluid">
                @livewire(\App\Http\Livewire\Cancelaciones\BandejaCancelaciones::class)
            </div>
        </div>
    </div>
@endsection

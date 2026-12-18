@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h4 class="m-0 text-dark">Solicitar cancelación de CFDI</h4>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            @can('cancelaciones-consultar')
                                <li class="breadcrumb-item"><a href="{{ route('cancelaciones-cfdi.index') }}">Cancelaciones CFDI</a></li>
                            @endcan
                            <li class="breadcrumb-item active">Nueva solicitud</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <div class="content">
            <div class="container-fluid">
                @livewire(\App\Http\Livewire\Cancelaciones\SolicitarCancelacion::class)
            </div>
        </div>
    </div>
@endsection

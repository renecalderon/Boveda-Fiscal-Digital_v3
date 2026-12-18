@extends('layouts.app')

@section('features')
@endsection

@section('content')
    <div class="content-wrapper">
        <!-- Content Header (Page header) -->
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h4 class="m-0 text-dark">Reporte SAT vs ERP</h4>
                    </div><!-- /.col -->
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                            <li class="breadcrumb-item active">Reporte SAT vs ERP</li>
                        </ol>
                    </div><!-- /.col -->
                </div><!-- /.row -->
            </div><!-- /.container-fluid -->
        </div>
        <!-- /.content-header -->

        <div class="container-fluid">
            <div class="justify-content-center col-md-8">
                @if (\Session::has('success'))
                    <div class="alert alert-success">
                        <p>{{ \Session::get('success') }}</p>
                    </div>
                @endif
                @if (\Session::has('error'))
                    <div class="alert alert-danger">
                        <p>{{ \Session::get('error') }}</p>
                    </div>
                @endif
                <div class="card">
                    <div class="card-body">
                        <form action="{{ route('reporte.sat-erp.generar') }}" method="POST">
                            @csrf
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label for="empresa_id">Empresa</label>
                                        <select name="empresa_id" id="empresa_id" class="form-control select2" required>
                                            <option value="">Seleccionar empresa...</option>
                                            @foreach($empresas as $empresa)
                                                <option value="{{ $empresa->id }}" {{ old('empresa_id') == $empresa->id ? 'selected' : '' }}>
                                                    {{ $empresa->razonsocial }} ({{ $empresa->rfc }})
                                                </option>
                                            @endforeach
                                        </select>
                                        @error('empresa_id')
                                            <small class="text-danger">{{ $message }}</small>
                                        @enderror
                                    </div>
                                </div>
                            
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="fecha_inicial">Fecha Inicial</label>
                                        <input type="date" name="fecha_inicial" id="fecha_inicial" 
                                            class="form-control" value="{{ old('fecha_inicial') }}" required>
                                        @error('fecha_inicial')
                                            <small class="text-danger">{{ $message }}</small>
                                        @enderror
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="fecha_final">Fecha Final</label>
                                        <input type="date" name="fecha_final" id="fecha_final" 
                                            class="form-control" value="{{ old('fecha_final') }}" required>
                                        @error('fecha_final')
                                            <small class="text-danger">{{ $message }}</small>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-12">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-chart-bar"></i> Generar Reporte
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

@endsection

@section('scripts')
<script>
$(document).ready(function() {
    $('.select2').select2({
        placeholder: 'Seleccionar empresa...',
        allowClear: true
    });
});
</script>
@endsection
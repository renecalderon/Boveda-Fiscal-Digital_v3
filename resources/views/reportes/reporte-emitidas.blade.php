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
                        <h4 class="m-0 text-dark">Reporte Facturas Emitidas</h4>
                    </div><!-- /.col -->
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                            <li class="breadcrumb-item active">Reporte Emitidas</li>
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
                        <form action="{{ route('reporte.emitidas.tabla') }}" method="POST" id="reporteForm">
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
                                    <button type="submit" class="btn btn-primary" name="action" value="tabla">
                                        <i class="fas fa-table"></i> Visualizar Tabla
                                    </button>
                                    <button type="submit" class="btn btn-success" name="action" value="excel" id="btnGenerarExcel">
                                        <i class="fas fa-file-excel"></i> Descargar Excel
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
        width: '100%'
    });

    // Manejar el envío del formulario
    $('#reporteForm').on('submit', function(e) {
        var action = $('button[type=submit]:focus').attr('value');
        
        // Cambiar la acción según el botón presionado
        if (action === 'excel') {
            $(this).attr('action', '{{ route("reporte.emitidas.generar") }}');
        } else {
            $(this).attr('action', '{{ route("reporte.emitidas.tabla") }}');
        }
    });

    // Asignar acción al hacer click en botones
    $('button[type=submit]').on('click', function() {
        $(this).focus();
    });
});
</script>
@endsection

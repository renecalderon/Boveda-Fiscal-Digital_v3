@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <!-- Content Header (Page header) -->
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1 class="m-0 text-dark">Editando usuario</h1>
                    </div><!-- /.col -->
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="#">Home</a></li>
                            <li class="breadcrumb-item active">Usuarios</li>
                        </ol>
                    </div><!-- /.col -->
                </div><!-- /.row -->
            </div><!-- /.container-fluid -->
        </div>
        <!-- /.content-header -->
        <div class="container-fluid">
            <div class="justify-content-center">
                @if (count($errors) > 0)
                    <div class="alert alert-danger">
                        <strong>Opps!</strong> Something went wrong, please check below errors.<br><br>
                        <ul>
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <div class="col-md-12">
                    <div class="card card-outline card-primary">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-user mr-1 text-info"></i> Información de Usuario
                            </h3>
                        </div>
                        <div class="card-body">
                            <form action="{{ route('users.update', $user->id) }}" method="POST" accept-charset="UTF-8">
                                @csrf
                                @method('PATCH')
                            <div class="row">
                                <!-- Columna izquierda: Sucursales -->
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <label for="sucursales[]" class="control-label mb-0">Seleccione Sucursales:</label>
                                            <div class="form-check mb-0">
                                                <input type="checkbox" id="select-all-sucursales" class="form-check-input">
                                                <label class="form-check-label" for="select-all-sucursales">
                                                    Seleccionar todas
                                                </label>
                                            </div>
                                        </div>
                                        <div class="sucursales-container" style="max-height: 250px; overflow-y: auto; border: 1px solid #ddd; padding: 10px; border-radius: 4px;">
                                            @foreach($sucursales as $sucursal)
                                                <div class="form-check">
                                                    <input type="checkbox" name="sucursales[]" value="{{ $sucursal->id }}" class="form-check-input sucursal-checkbox" @checked(in_array($sucursal->id, $user->sucursales->pluck('id')->toArray()))>
                                                    <label class="form-check-label">
                                                        {{ $sucursal->nombre }}
                                                    </label>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>

                                <!-- Columna derecha: Otros campos -->
                                <div class="col-md-8">
                                    <div class="form-group row">
                                        <div class="col-sm-1">
                                            <div class="form-group">
                                                <input type="hidden" name="active" value="0">
                                                <label for="active" class="control-label">Activar</label>
                                                <input type="checkbox" name="active" id="active" value="1" class="form-control" @checked(old('active', $user->active))>
                                            </div>
                                        </div>
                                        <div class="col-sm-3">
                                            <div class="form-group">
                                                <label for="name" class="control-label">Nombre:</label>
                                                <input type="text" name="name" id="name" value="{{ old('name', $user->name) }}" placeholder="Nombre" class="form-control text-uppercase">
                                            </div>
                                        </div>
                                        <div class="col-sm-4">
                                            <div class="form-group">
                                                <label for="apellido_paterno" class="control-label">Apellido Paterno:</label>
                                                <input type="text" name="apellido_paterno" id="apellido_paterno" value="{{ old('apellido_paterno', $user->apellido_paterno) }}" placeholder="Apellido paterno" class="form-control text-uppercase">
                                            </div>
                                        </div>
                                        <div class="col-sm-4">
                                            <div class="form-group">
                                                <label for="apellido_materno" class="control-label">Apellido Materno:</label>
                                                <input type="text" name="apellido_materno" id="apellido_materno" value="{{ old('apellido_materno', $user->apellido_materno) }}" placeholder="Apellido materno" class="form-control text-uppercase">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-group row">
                                        <div class="col-sm-6">
                                            <div class="form-group">
                                                <label for="email" class="control-label">Correo Electronico:</label>
                                                <input type="text" name="email" id="email" value="{{ old('email', $user->email) }}" placeholder="correo@dominio.com.mx" class="form-control">
                                            </div>
                                        </div>
                                        <div class="col-sm-3">
                                            <div class="form-group">
                                                <label for="celular" class="control-label">Celular:</label>
                                                <input type="text" name="celular" id="celular" value="{{ old('celular', $user->celular) }}" placeholder="744-131-8373" class="form-control">
                                            </div>
                                        </div>
                                        <div class="col-sm-3">
                                            <div class="form-group">
                                                <label for="telegram_id" class="control-label">Telegram ID:</label>
                                                <input type="text" name="telegram_id" id="telegram_id" value="{{ old('telegram_id', $user->telegram_id) }}" placeholder="123456789" class="form-control">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-group row">
                                        <div class="col-sm-4">
                                            <div class="form-group">
                                                <label for="password" class="control-label">Password:</label>
                                                <input type="password" name="password" id="password" value="" placeholder="Password" class="form-control">
                                            </div>
                                        </div>
                                        <div class="col-sm-4">
                                            <div class="form-group">
                                                <label for="password_confirmation" class="control-label">Confirmar Password:</label>
                                                <input type="password" name="password_confirmation" id="password_confirmation" value="" placeholder="Confirm Password" class="form-control">
                                            </div>
                                        </div>
                                        <div class="col-sm-4">
                                            <div class="form-group">
                                                <label for="roles[]" class="control-label">Seleccione Perfil:</label>
                                                @foreach($roles as $role)
                                                    <div class="form-check">
                                                        <input type="checkbox" name="roles[]" value="{{ $role }}" class="form-check-input" @checked(in_array($role, $userRole))>
                                                        <label class="form-check-label">
                                                            {{ $role }}
                                                        </label>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Botones -->
                            <div class="form-group mt-3">
                                <a href="{{ route('users.index') }}" class="btn btn-danger">Cancelar</a>
                                <button type="submit" class="btn btn-primary float-right"><i class="fas fa-save"></i> Guardar</button>
                            </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
<script>
    $(document).ready(function() {
        // Función para manejar el checkbox "Seleccionar todas"
        $('#select-all-sucursales').on('change', function() {
            var isChecked = $(this).prop('checked');
            $('.sucursal-checkbox').prop('checked', isChecked);
        });
        
        // Actualizar el estado del checkbox "Seleccionar todas" basado en los demás checkboxes
        $('.sucursal-checkbox').on('change', function() {
            var allChecked = $('.sucursal-checkbox:checked').length === $('.sucursal-checkbox').length;
            $('#select-all-sucursales').prop('checked', allChecked);
        });
        
        // Inicializar el estado del checkbox "Seleccionar todas"
        var allChecked = $('.sucursal-checkbox:checked').length === $('.sucursal-checkbox').length;
        $('#select-all-sucursales').prop('checked', allChecked);
    });
</script>
@endsection
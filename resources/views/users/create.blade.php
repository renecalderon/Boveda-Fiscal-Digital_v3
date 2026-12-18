@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <!-- Content Header (Page header) -->
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1 class="m-0 text-dark">Crear usuario</h1>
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
                        <strong>Opps!</strong> Algo salio mal, verifique los errores, corrija e intente nuevamente.<br><br>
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
                            <form action="{{ route('users.store') }}" method="POST" accept-charset="UTF-8">
                                @csrf
                            <div class="row">
                                <!-- Columna izquierda: Sucursales -->
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label for="sucursales[]" class="control-label">Seleccione Sucursales:</label>
                                        @foreach($sucursales as $sucursal)
                                            <div class="form-check">
                                                <input type="checkbox" name="sucursales[]" value="{{ $sucursal->id }}" class="form-check-input">
                                                <label class="form-check-label">
                                                    {{ $sucursal->nombre }}
                                                </label>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>

                                <!-- Columna derecha: Otros campos -->
                                <div class="col-md-8">
                                    <div class="form-group row">
                                        <div class="col-sm-6">
                                            <label for="name" class="control-label">Nombre:</label>
                                            <input type="text" name="name" id="name" value="{{ old('name') }}" placeholder="Nombre" class="form-control text-uppercase">
                                        </div>
                                        <div class="col-sm-6">
                                            <label for="apellido_paterno" class="control-label">Apellido Paterno:</label>
                                            <input type="text" name="apellido_paterno" id="apellido_paterno" value="{{ old('apellido_paterno') }}" placeholder="Apellido paterno" class="form-control text-uppercase">
                                        </div>
                                    </div>
                                    <div class="form-group row">
                                        <div class="col-sm-6">
                                            <label for="apellido_materno" class="control-label">Apellido Materno:</label>
                                            <input type="text" name="apellido_materno" id="apellido_materno" value="{{ old('apellido_materno') }}" placeholder="Apellido materno" class="form-control text-uppercase">
                                        </div>
                                        <div class="col-sm-6">
                                            <label for="email" class="control-label">Correo Electrónico:</label>
                                            <input type="text" name="email" id="email" value="{{ old('email') }}" placeholder="correo@dominio.com.mx" class="form-control">
                                        </div>
                                    </div>
                                    <div class="form-group row">
                                        <div class="col-sm-6">
                                            <label for="celular" class="control-label">Celular:</label>
                                            <input type="text" name="celular" id="celular" value="{{ old('celular') }}" placeholder="744-131-8373" class="form-control">
                                        </div>
                                        <div class="col-sm-6">
                                            <label for="telegram_id" class="control-label">Telegram ID:</label>
                                            <input type="text" name="telegram_id" id="telegram_id" value="{{ old('telegram_id') }}" placeholder="123456789" class="form-control">
                                        </div>
                                    </div>
                                    <div class="form-group row">
                                        <div class="col-sm-6">
                                            <label for="password" class="control-label">Password:</label>
                                            <input type="password" name="password" id="password" value="" placeholder="Password" class="form-control">
                                        </div>
                                        <div class="col-sm-6">
                                            <label for="password_confirmation" class="control-label">Confirmar Password:</label>
                                            <input type="password" name="password_confirmation" id="password_confirmation" value="" placeholder="Confirm Password" class="form-control">
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label for="roles[]" class="control-label">Seleccione Permisos:</label>
                                        @foreach($roles as $role)
                                            <div class="form-check">
                                                <input type="checkbox" name="roles[]" value="{{ $role }}" class="form-check-input">
                                                <label class="form-check-label">
                                                    {{ $role }}
                                                </label>
                                            </div>
                                        @endforeach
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

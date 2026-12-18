@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <!-- Content Header (Page header) -->
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1 class="m-0 text-dark">Roles</h1>
                    </div><!-- /.col -->
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="#">Home</a></li>
                            <li class="breadcrumb-item active">Roles</li>
                        </ol>
                    </div><!-- /.col -->
                </div><!-- /.row -->
            </div><!-- /.container-fluid -->

            <div class="container-fluid">
                <div class="justify-content-center">
                    @if (\Session::has('success'))
                        <div class="alert alert-success">
                            <p>{{ \Session::get('success') }}</p>
                        </div>
                    @endif
                    <div class="col-md-12">
                        <div class="card">
                            <div class="card-header">Role
                                @can('role-create')
                                    <span class="float-right">
                                        <a class="btn btn-block btn-outline-info" href="{{ route('roles.index') }}"><i class="fas fa-backward"></i> Regresar</a>
                                    </span>
                                @endcan
                            </div>
                            <div class="card-body">
                                <div class="lead">
                                    <strong>Role:</strong>
                                    {{ $role->name }}
                                </div>
                                <div class="lead">
                                    <strong>Permisos:</strong>
                                    @if (!empty($rolePermissions))
                                        @foreach ($rolePermissions as $permission)
                                            <label class="badge badge-success">{{ $permission->name }}</label>
                                        @endforeach
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="card">
                            <div class="card-header">Usuarios con este rol
                                <span class="badge badge-info">{{ $roleUsers->count() }}</span>
                                @if ($roleUsers->isNotEmpty())
                                    <span class="float-right">
                                        <a class="btn btn-sm btn-outline-success" href="{{ route('roles.usuarios-excel', $role->id) }}"><i class="fas fa-file-excel"></i> Exportar a Excel</a>
                                    </span>
                                @endif
                            </div>
                            <div class="card-body">
                                @if ($roleUsers->isEmpty())
                                    <p class="text-muted mb-0">Ningún usuario tiene asignado este rol.</p>
                                @else
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead class="thead">
                                                <tr>
                                                    <th>#</th>
                                                    <th>Nombre</th>
                                                    <th>Correo</th>
                                                    <th>Celular</th>
                                                    <th>Estatus</th>
                                                    <th></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($roleUsers as $user)
                                                    <tr>
                                                        <td class="text-middle">{{ $loop->iteration }}</td>
                                                        <td class="text-middle">{{ $user->name }} {{ $user->apellido_paterno }} {{ $user->apellido_materno }}</td>
                                                        <td class="text-middle">{{ $user->email }}</td>
                                                        <td class="text-middle">{{ $user->celular }}</td>
                                                        <td class="text-middle">
                                                            @if ($user->active)
                                                                <span class="badge badge-success">Activo</span>
                                                            @else
                                                                <span class="badge badge-secondary">Inactivo</span>
                                                            @endif
                                                        </td>
                                                        <td class="text-right">
                                                            @can('user-edit')
                                                                <a class="btn btn-sm btn-primary" href="{{ route('users.edit', $user->id) }}">Editar</a>
                                                            @endcan
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endsection

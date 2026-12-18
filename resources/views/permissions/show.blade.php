@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <!-- Content Header (Page header) -->
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1 class="m-0 text-dark">Permiso</h1>
                    </div><!-- /.col -->
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="#">Home</a></li>
                            <li class="breadcrumb-item active">Permisos</li>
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
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                @can('role-create')
                                    <span class="float-right">
                                        <a class="btn btn-block btn-outline-info" href="{{ route('permissions.index') }}"><i class="fas fa-backward"></i> Regresar</a>
                                    </span>
                                @endcan
                            </div>
                            <div class="card-body">
                                <div class="lead">
                                    <strong>Permiso:</strong>
                                    {{ $permission->name }}
                                </div>
                            </div>
                        </div>
                        <div class="card">
                            <div class="card-header">Roles con este permiso
                                <span class="badge badge-info">{{ $permissionRoles->count() }}</span>
                            </div>
                            <div class="card-body">
                                @if ($permissionRoles->isEmpty())
                                    <p class="text-muted mb-0">Ningún rol tiene asignado este permiso.</p>
                                @else
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead class="thead">
                                                <tr>
                                                    <th>#</th>
                                                    <th>Rol</th>
                                                    <th>Usuarios</th>
                                                    <th></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($permissionRoles as $role)
                                                    <tr>
                                                        <td class="text-middle">{{ $loop->iteration }}</td>
                                                        <td class="text-middle">{{ $role->name }}</td>
                                                        <td class="text-middle">
                                                            <span class="badge badge-secondary">{{ $role->users_count }}</span>
                                                        </td>
                                                        <td class="text-right">
                                                            <a class="btn btn-sm btn-info" href="{{ route('roles.show', $role->id) }}">Ver</a>
                                                            @can('role-edit')
                                                                <a class="btn btn-sm btn-primary" href="{{ route('roles.edit', $role->id) }}">Editar</a>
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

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
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <span class="float-right">
                                    <a class="btn btn-block btn-outline-info" href="{{ route('roles.index') }}"><i class="fas fa-backward"></i> Regresar</a>
                                </span>
                            </div>
                            <div class="card-body">
                                <form action="{{ route('roles.update', $role->id) }}" method="POST" accept-charset="UTF-8">
                                    @csrf
                                    @method('PATCH')
                                <div class="form-group">
                                    <strong>Role:</strong>
                                    <input type="text" name="name" id="name" value="{{ old('name', $role->name) }}" placeholder="Name" class="form-control">
                                </div>
                                <div class="form-group">
                                    <strong>Permisos:</strong>
                                    <br />
                                    @foreach ($permission as $value)
                                        <label><input type="checkbox" name="permission[]" value="{{ $value->id }}" class="name" @checked(in_array($value->id, $rolePermissions))>
                                            {{ $value->name }}</label>
                                        <br />
                                    @endforeach
                                </div>
                                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Guardar</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endsection

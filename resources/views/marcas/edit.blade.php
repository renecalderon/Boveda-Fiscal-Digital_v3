@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <!-- Content Header (Page header) -->
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1 class="m-0 text-dark">Editar Marca</h1>
                    </div><!-- /.col -->
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                            <li class="breadcrumb-item active">Marcas</li>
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
                <div class="col-md-4">
                    <div class="card card-outline card-primary">
                        <div class="card-header">
                            <i class="fas fa-sitemap mr-1"></i> Datos de Marca
                        </div>
                        <div class="card-body">
                            <form action="{{ route('marcas.update', $marca->id) }}" method="POST" accept-charset="UTF-8">
                                @csrf
                                @method('PATCH')
                            <div class="form-group">
                                <label for="prefijo" class="control-label">Prefijo:</label>
                                <input type="text" name="prefijo" id="prefijo" value="{{ old('prefijo', $marca->prefijo) }}" placeholder="TO" class="form-control text-uppercase">
                            </div>
                            <div class="form-group">
                                <label for="marca" class="control-label">Marca:</label>
                                <input type="text" name="marca" id="marca" value="{{ old('marca', $marca->marca) }}" placeholder="TOYOTA" class="form-control text-uppercase">
                            </div>

                            <a href="{{ route('marcas.index') }}" class="btn btn-danger">Cancelar</a>
                            <button type="submit" class="btn btn-primary float-right"><i class="fas fa-save"></i> Guardar</button>

                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@extends('layouts.app')

@section('features')
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-responsive/css/responsive.bootstrap4.min.css') }}">
@endsection

@section('content')
    <div class="content-wrapper">
        <!-- Content Header (Page header) -->
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h4 class="m-0 text-dark">Lista de Marcas</h4>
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
                                    <a class="btn btn-block btn-outline-primary" href="{{ route('marcas.create') }}"><i class="fas fa-plus"></i> Crear Marca</a>
                                </span>
                            @endcan
                        </div>
                        <div class="card-body">
                            <table id="lista" class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Prefijo</th>
                                        <th>Marca</th>
                                        <th width="200px"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($data as $key => $marca)
                                        <tr>
                                            <td>{{ $marca->id }}</td>
                                            <td>{{ $marca->prefijo }}</td>
                                            <td>{{ $marca->marca }}</td>
                                            <td class="text-right">
                                                @can('marca-edit')
                                                    <a class="btn btn-sm btn-primary"
                                                        href="{{ route('marcas.edit', $marca->id) }}">Editar</a>
                                                @endcan
                                                @can('marca-delete')
                                                    <form action="{{ route('marcas.destroy', $marca->id) }}" method="POST" accept-charset="UTF-8" style="display:inline">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-sm btn-danger">Eliminar</button>
                                                    </form>
                                                @endcan
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            <div class="d-flex justify-content-left">
                                {{ $data->links() }}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
   
@endsection

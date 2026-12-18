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
                        <h4 class="m-0 text-dark">Lista de Sucursales</h4>
                    </div><!-- /.col -->
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                            <li class="breadcrumb-item active">Sucursales</li>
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
                @if (\Session::has('error'))
                    <div class="alert alert-danger">
                        <p>{{ \Session::get('error') }}</p>
                    </div>
                @endif
                <div class="card">
                    <div class="card-header">
                        @can('sucursal-create')
                            <!-- Botón para crear -->
                            <span class="float-right">
                                <button type="button" class="btn btn-outline-primary mb-2" id="btnCrearSucursal" data-toggle="modal" data-target="#sucursalModal">
                                    <i class="fas fa-plus"></i> Crear Sucursal
                                </button>
                            </span>
                        @endcan
                    </div>
                    <div class="card-body">
                        <div class="mb-3 d-flex justify-content-end">
                            <form method="GET" action="{{ route('sucursales.index') }}" class="mb-0">
                                <input type="text" name="q" id="busquedaSucursales" class="form-control form-control-sm" style="width: 260px; display: inline-block;" placeholder="Buscar por sucursal, empresa o RFC..." value="{{ request('q') }}">
                            </form>
                        </div>
                        <table id="lista" class="table table-hover">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Sucursal</th>
                                    <th>RFC</th>
                                    <th>Empresa</th>
                                    <th>Marca</th>
                                    <th>Dirección</th>
                                    <th width="200px"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($data as $key => $sucursal)
                                    <tr>
                                        <td class="align-middle">{{ $sucursal->id }}</td>
                                        <td class="align-middle">{{ $sucursal->nombre }}</td>
                                        <td class="align-middle">{{ $sucursal->empresa->rfc }}</td>
                                        <td class="align-middle">{{ $sucursal->empresa->razonsocial }}</td>
                                        <td class="align-middle">{{ $sucursal->marca->marca }}</td>
                                        <td class="align-middle">{{ $sucursal->direccion }}</td>
                                        <td class="text-right">
                                            @can('sucursal-edit')
                                                <!-- Botón para editar en cada fila -->
                                                <button type="button" class="btn btn-sm btn-primary btn-editar-sucursal"
                                                    data-id="{{ $sucursal->id }}"
                                                    data-nombre="{{ $sucursal->nombre }}"
                                                    data-direccion="{{ $sucursal->direccion }}"
                                                    data-pagina="{{ $sucursal->pagina }}"
                                                    data-telefono="{{ $sucursal->telefono }}"
                                                    data-empresa_id="{{ $sucursal->empresa_id }}"
                                                    data-marca_id="{{ $sucursal->marca_id }}">
                                                    Editar
                                                </button>
                                            @endcan
                                            @can('sucursal-delete')
                                            <button class="btn btn-sm btn-danger" data-toggle="modal" data-target="#deleteModal" data-id="{{ $sucursal->id }}">Eliminar</button>
                                            @endcan
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <div class="d-flex justify-content-left">
                            {{ $data->links() }}
                        </div>

                        <!-- Modal para Crear/Editar Sucursal -->
                        <div class="modal fade" id="sucursalModal" tabindex="-1" role="dialog" aria-labelledby="sucursalModalLabel" aria-hidden="true">
                            <div class="modal-dialog" role="document">
                                <form id="sucursalForm">
                                    @csrf
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title" id="sucursalModalLabel">Crear Sucursal</h5>
                                            <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                                                <span aria-hidden="true">&times;</span>
                                            </button>
                                        </div>
                                        <div class="modal-body">
                                            <input type="hidden" id="sucursal_id" name="sucursal_id">
                                            <div class="form-group">
                                                <label for="nombre">Nombre</label>
                                                <input type="text" class="form-control" id="nombre" name="nombre" required>
                                            </div>
                                            <div class="form-group">
                                                <label for="direccion">Dirección</label>
                                                <input type="text" class="form-control" id="direccion" name="direccion" required>
                                            </div>
                                            <div class="form-group">
                                                <label for="pagina">Página</label>
                                                <input type="text" class="form-control" id="pagina" name="pagina" required>
                                            </div>
                                            <div class="form-group">
                                                <label for="telefono">Teléfono</label>
                                                <input type="text" class="form-control" id="telefono" name="telefono" required>
                                            </div>
                                            <div class="form-group">
                                                <label for="empresa_id">Empresa</label>
                                                <select class="form-control" id="empresa_id" name="empresa_id" required>
                                                    @foreach(\App\Models\Empresa::all() as $empresa)
                                                        <option value="{{ $empresa->id }}">{{ $empresa->razonsocial }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="form-group">
                                                <label for="marca_id">Marca</label>
                                                <select class="form-control" id="marca_id" name="marca_id" required>
                                                    @foreach(\App\Models\Marca::all() as $marca)
                                                        <option value="{{ $marca->id }}">{{ $marca->marca }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                                            <button type="submit" class="btn btn-primary" id="btnGuardarSucursal">Guardar</button>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- Modal -->
                <div class="modal fade" id="deleteModal" tabindex="-1" role="dialog" aria-labelledby="deleteModalLabel" aria-hidden="true">
                    <div class="modal-dialog" role="document">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title" id="deleteModalLabel">Confirmar Eliminación</h5>
                                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                    <span aria-hidden="true">&times;</span>
                                </button>
                            </div>
                            <div class="modal-body">
                                ¿Está seguro de que desea eliminar esta sucursal?
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                                <button type="button" class="btn btn-danger" id="confirmDelete">Eliminar</button>
                            </div>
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
            // Abrir modal para crear
            $('#btnCrearSucursal').on('click', function() {
                $('#sucursalModalLabel').text('Crear Sucursal');
                $('#sucursalForm')[0].reset();
                $('#sucursal_id').val('');
                $('#sucursalModal').modal('show');
            });

            // Abrir modal para editar
            $('.btn-editar-sucursal').on('click', function() {
                $('#sucursalModalLabel').text('Editar Sucursal');
                $('#sucursal_id').val($(this).data('id'));
                $('#nombre').val($(this).data('nombre'));
                $('#direccion').val($(this).data('direccion'));
                $('#pagina').val($(this).data('pagina'));
                $('#telefono').val($(this).data('telefono'));
                $('#empresa_id').val($(this).data('empresa_id'));
                $('#marca_id').val($(this).data('marca_id'));

                $('#sucursalModal').modal('show');
            });

            // Guardar sucursal (crear o editar)
            $('#sucursalForm').on('submit', function(e) {
                e.preventDefault();
                let id = $('#sucursal_id').val();
                let url = id ? '/sucursales/' + id : '/sucursales';
                
                let formData = new FormData(this);

                // Si es edición, añadir _method=PUT porque Laravel no maneja PUT directamente
                if (id) {
                    formData.append('_method', 'PUT');
                }

                $.ajax({
                    url: url,
                    method: 'POST', // Siempre POST, el _method se encarga del resto
                    data: formData,
                    processData: false, // Importante para FormData
                    contentType: false, // Importante para FormData
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    success: function(response) {
                        console.log("Éxito:", response);
                        location.reload();
                    },
                    error: function(xhr) {
                        console.error("Error completo:", xhr);
                        let errorMsg = 'Ocurrió un error al guardar la sucursal.';
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            errorMsg += ' Detalle: ' + xhr.responseJSON.message;
                        }
                        alert(errorMsg);
                    }
                });
            });
        });
    </script>
    <script>
        $(document).ready(function() {
            var sucursalId;

            $('#deleteModal').on('show.bs.modal', function (event) {
                var button = $(event.relatedTarget);
                sucursalId = button.data('id');
            });

            $('#confirmDelete').click(function() {
                var form = $('<form>', {
                    'method': 'POST',
                    'action': '/sucursales/' + sucursalId
                });

                var token = $('<input>', {
                    'type': 'hidden',
                    'name': '_token',
                    'value': '{{ csrf_token() }}'
                });

                var hiddenInput = $('<input>', {
                    'type': 'hidden',
                    'name': '_method',
                    'value': 'DELETE'
                });

                form.append(token, hiddenInput).appendTo('body').submit();
            });
        });
    </script>

@endsection

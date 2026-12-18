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
                        <h4 class="m-0 text-dark">Lista de Empresas</h4>
                    </div><!-- /.col -->
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                            <li class="breadcrumb-item active">Empresas</li>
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
                <div class="col-md-12">
                    <div class="card">
                        <div class="card-header">
                            @can('role-create')
                                <span class="float-right">
                                    <button type="button" class="btn btn-block btn-outline-primary" data-toggle="modal" data-target="#empresaModal" id="btnCrearEmpresa">
                                        <i class="fas fa-plus"></i> Crear Empresa
                                    </button>
                                </span>
                            @endcan
                        </div>
                        <div class="card-body">
                            <div class="mb-3 d-flex justify-content-end">
                                <form method="GET" action="{{ route('empresas.index') }}" class="mb-0">
                                    <input type="text" name="q" id="busquedaEmpresas" class="form-control form-control-sm" style="width: 220px; display: inline-block;" placeholder="Buscar empresa..." value="{{ request('q') }}">
                                </form>
                            </div>
                            <table id="lista" class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>RFC</th>
                                        <th>Razon Social</th>
                                        <th>Código Empresa</th>
                                        <th>Email Administrativo</th>
                                        <th class="text-center">Buzón PLD</th>
                                        <th width="200px"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($data as $key => $empresa)
                                        <tr>
                                            <td>{{ $data->firstItem() + $loop->index }}</td>
                                            <td>{{ $empresa->rfc }}</td>
                                            <td>{{ $empresa->razonsocial }}</td>
                                            <td>{{ $empresa->codigo_empresa }}</td>
                                            <td>{{ $empresa->email_administrativo }}</td>
                                            <td class="text-center">
                                                @if ($empresa->pld_habilitado)
                                                    <span class="badge badge-success" title="Habilitado {{ $empresa->pld_habilitado_at?->format('d/m/Y H:i') }}">Sí</span>
                                                @else
                                                    <span class="badge badge-secondary">No</span>
                                                @endif
                                            </td>
                                            <td class="text-right">
                                                @can('empresa-edit')
                                                    <button type="button" class="btn btn-sm btn-primary btn-editar-empresa"
                                                        data-id="{{ $empresa->id }}"
                                                        data-rfc="{{ $empresa->rfc }}"
                                                        data-codigo_empresa="{{ $empresa->codigo_empresa }}"
                                                        data-razonsocial="{{ $empresa->razonsocial }}"
                                                        data-email_administrativo="{{ $empresa->email_administrativo }}"
                                                        data-dia_registro_facturas="{{ $empresa->dia_registro_facturas }}"
                                                        data-pld_habilitado="{{ $empresa->pld_habilitado ? 1 : 0 }}">
                                                        Editar
                                                    </button>
                                                @endcan
                                                @can('empresa-delete')
                                                    <form action="{{ route('empresas.destroy', $empresa->id) }}" method="POST" accept-charset="UTF-8" style="display:inline">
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

                            <!-- Modal para Crear/Editar Empresa -->
                            <div class="modal fade" id="empresaModal" tabindex="-1" role="dialog" aria-labelledby="empresaModalLabel" aria-hidden="true">
                                <div class="modal-dialog" role="document">
                                    <form id="empresaForm">
                                        @csrf
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title" id="empresaModalLabel">Crear Empresa</h5>
                                                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                                                    <span aria-hidden="true">&times;</span>
                                                </button>
                                            </div>
                                            <div class="modal-body">
                                                <input type="hidden" id="empresa_id" name="empresa_id">
                                                <div class="form-group">
                                                    <label for="rfc">RFC</label>
                                                    <input type="text" class="form-control" id="rfc" name="rfc" required>
                                                </div>
                                                <div class="form-group">
                                                    <label for="razonsocial">Razón Social</label>
                                                    <input type="text" class="form-control" id="razonsocial" name="razonsocial" required>
                                                </div>
                                                <div class="form-group">
                                                    <label for="codigo_empresa">Código Empresa</label>
                                                    <input type="text" class="form-control" id="codigo_empresa" name="codigo_empresa" maxlength="10" required placeholder="Máximo 10 caracteres">
                                                </div>
                                                <div class="form-group">
                                                    <label for="email_administrativo">Email Administrativo</label>
                                                    <input type="email" class="form-control" id="email_administrativo" name="email_administrativo" required>
                                                </div>
                                                @can('pld-notificaciones-sincronizar')
                                                    <div class="form-group mb-0">
                                                        <input type="hidden" name="pld_habilitado" value="0">
                                                        <div class="custom-control custom-checkbox">
                                                            <input type="checkbox" class="custom-control-input" id="pld_habilitado" name="pld_habilitado" value="1">
                                                            <label class="custom-control-label" for="pld_habilitado">Consultar buzón PLD (SPPLD) del SAT</label>
                                                        </div>
                                                        <small class="form-text text-muted">
                                                            Requiere e.firma activa. Cada consulta al buzón da por efectuadas
                                                            ante el SAT las notificaciones de la empresa ese día.
                                                        </small>
                                                    </div>
                                                @endcan
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                                                <button type="submit" class="btn btn-primary" id="btnGuardarEmpresa">Guardar</button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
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
            $('#btnCrearEmpresa').on('click', function() {
                $('#empresaModalLabel').text('Crear Empresa');
                $('#empresaForm')[0].reset();
                $('#empresa_id').val('');
                $('#codigo_empresa').val('');
                $('#pld_habilitado').prop('checked', false);

                // Desmarcar todos los checkboxes y marcar viernes por defecto
                $('input[name="dia_registro_facturas[]"]').prop('checked', false);
                $('#dia_viernes').prop('checked', true);

                $('#empresaModal').modal('show');
            });

            // Abrir modal para editar
            $('.btn-editar-empresa').on('click', function() {
                $('#empresaModalLabel').text('Editar Empresa');
                $('#empresa_id').val($(this).data('id'));
                $('#rfc').val($(this).data('rfc'));
                $('#codigo_empresa').val($(this).data('codigo_empresa'));
                $('#razonsocial').val($(this).data('razonsocial'));
                $('#email_administrativo').val($(this).data('email_administrativo'));
                $('#pld_habilitado').prop('checked', $(this).data('pld_habilitado') == 1);

                // Desmarcar todos los checkboxes primero
                $('input[name="dia_registro_facturas[]"]').prop('checked', false);

                // Obtener los días seleccionados
                const diasSeleccionados = $(this).data('dia_registro_facturas');

                if (diasSeleccionados) {
                    // El formato SET devuelve los valores separados por coma
                    const diasArray = diasSeleccionados.toString().split(',');

                    // Marcar los checkboxes correspondientes
                    diasArray.forEach(dia => {
                        const diaLimpio = dia.trim();
                        $(`input[name="dia_registro_facturas[]"][value="${diaLimpio}"]`).prop('checked', true);
                    });
                } else {
                    // Si no hay días guardados, marcar viernes por defecto
                    $('#dia_viernes').prop('checked', true);
                }

                $('#empresaModal').modal('show');
            });

            // Guardar empresa (crear o editar)
            $('#empresaForm').on('submit', function(e) {
                e.preventDefault();
                let id = $('#empresa_id').val();
                let url = id ? '/empresas/' + id : '/empresas';

                // Usar FormData para manejar correctamente los checkboxes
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
                        location.reload(); // Recarga la página para ver los cambios
                    },
                    error: function(xhr) {
                        console.error("Error completo:", xhr);
                        let errorMsg = 'Ocurrió un error al guardar la empresa.';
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
        document.getElementById('busquedaEmpresas').addEventListener('keyup', function(e) {
            if (this.value.length === 0 || this.value.length > 5) {
                this.form.submit();
            }
        });
    </script>
@endsection

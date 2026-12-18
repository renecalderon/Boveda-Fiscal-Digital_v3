@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6"><h4 class="m-0 text-dark">Tipos de serie</h4></div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                            <li class="breadcrumb-item active">Tipos de serie</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <div class="container-fluid">
            @if (\Session::has('success'))
                <div class="alert alert-success"><p>{{ \Session::get('success') }}</p></div>
            @endif
            @if (\Session::has('error'))
                <div class="alert alert-danger"><p>{{ \Session::get('error') }}</p></div>
            @endif
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <span class="text-muted">Tipos de serie y su efecto en el ISAN</span>
                        @can('serie-tipo-create')
                            <span class="float-right">
                                <button type="button" class="btn btn-outline-primary" id="btn-crear-tipo"><i class="fas fa-plus"></i> Crear tipo</button>
                            </span>
                        @endcan
                    </div>
                    <div class="card-body">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Nombre</th>
                                    <th class="text-center">¿Aplica ISAN?</th>
                                    <th class="text-center">¿Seminuevo?</th>
                                    <th>Descripción</th>
                                    <th width="160px"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($data as $t)
                                    <tr>
                                        <td>{{ $t->nombre }}</td>
                                        <td class="text-center">
                                            @if ($t->aplica_isan) <span class="badge badge-success">Sí</span> @else <span class="badge badge-secondary">No</span> @endif
                                        </td>
                                        <td class="text-center">
                                            @if ($t->es_seminuevo) <span class="badge badge-warning">Sí</span> @else <span class="badge badge-secondary">No</span> @endif
                                        </td>
                                        <td>{{ $t->descripcion }}</td>
                                        <td class="text-right">
                                            @can('serie-tipo-edit')
                                                <button type="button" class="btn btn-sm btn-primary btn-editar-tipo"
                                                    data-id="{{ $t->id }}"
                                                    data-nombre="{{ $t->nombre }}"
                                                    data-aplica="{{ $t->aplica_isan ? 1 : 0 }}"
                                                    data-seminuevo="{{ $t->es_seminuevo ? 1 : 0 }}"
                                                    data-descripcion="{{ $t->descripcion }}">Editar</button>
                                            @endcan
                                            @can('serie-tipo-delete')
                                                <button type="button" class="btn btn-sm btn-danger btn-eliminar-tipo"
                                                    data-url="{{ route('serie-tipos.destroy', $t->id) }}" data-nombre="{{ $t->nombre }}">Eliminar</button>
                                            @endcan
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <div class="d-flex justify-content-left">{{ $data->links() }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @canany(['serie-tipo-create', 'serie-tipo-edit'])
        <!-- Modal Crear / Editar Tipo -->
        <div class="modal fade" id="modal-tipo" tabindex="-1" role="dialog" aria-hidden="true" data-backdrop="static">
            <div class="modal-dialog" role="document">
                <form id="form-tipo" method="POST" action="">
                    @csrf
                    <input type="hidden" name="_method" id="tipo-method" value="POST">
                    <input type="hidden" name="tipo_id" id="tipo-id" value="{{ old('tipo_id') }}">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h4 class="modal-title" id="modal-tipo-titulo"><i class="fas fa-tag mr-1"></i> Crear tipo</h4>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                        </div>
                        <div class="modal-body">
                            @if ($errors->any())
                                <div class="alert alert-danger">
                                    <ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                                </div>
                            @endif
                            <div class="form-group">
                                <label class="control-label">Nombre:</label>
                                <input type="text" name="nombre" id="tipo-nombre-input" class="form-control" placeholder="Nuevos" value="{{ old('nombre') }}">
                            </div>
                            <div class="row">
                                <div class="col-md-6 form-group">
                                    <label class="control-label">¿Aplica ISAN? (vehículos Nuevos)</label>
                                    <select name="aplica_isan" id="tipo-isan" class="form-control" style="width:100%">
                                        <option value="0" {{ old('aplica_isan', '0') === '0' ? 'selected' : '' }}>No</option>
                                        <option value="1" {{ old('aplica_isan') === '1' ? 'selected' : '' }}>Sí</option>
                                    </select>
                                </div>
                                <div class="col-md-6 form-group">
                                    <label class="control-label">¿Es Seminuevo? (reclasifica, sin ISAN)</label>
                                    <select name="es_seminuevo" id="tipo-semi" class="form-control" style="width:100%">
                                        <option value="0" {{ old('es_seminuevo', '0') === '0' ? 'selected' : '' }}>No</option>
                                        <option value="1" {{ old('es_seminuevo') === '1' ? 'selected' : '' }}>Sí</option>
                                    </select>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="control-label">Descripción:</label>
                                <input type="text" name="descripcion" id="tipo-desc" class="form-control" value="{{ old('descripcion') }}">
                            </div>
                        </div>
                        <div class="modal-footer justify-content-between">
                            <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Guardar</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endcanany

    @can('serie-tipo-delete')
        <div class="modal fade" id="modal-eliminar-tipo" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h4 class="modal-title">Confirmar eliminación</h4>
                        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                    </div>
                    <div class="modal-body">
                        <p>¿Eliminar el tipo de serie <strong id="tipo-nombre-del"></strong>? Esta acción no se puede deshacer.</p>
                    </div>
                    <div class="modal-footer justify-content-between">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                        <form id="form-eliminar-tipo" method="POST" action="">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-danger">Eliminar</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    @endcan
@endsection

@section('scripts')
    <script>
        $(function () {
            // Select2 (tema AdminLTE) para los flags Sí/No; dropdownParent = el modal.
            $('#tipo-isan, #tipo-semi').select2({
                theme: 'bootstrap4',
                width: '100%',
                minimumResultsForSearch: Infinity, // sin buscador (solo 2 opciones)
                dropdownParent: $('#modal-tipo'),
            });

            var storeUrl   = "{{ route('serie-tipos.store') }}";
            var updateBase = "{{ url('serie-tipos') }}"; // + /{id}

            function setSel(id, v) { $(id).val(String(v)).trigger('change'); }

            $('#btn-crear-tipo').on('click', function () {
                $('#form-tipo')[0].reset();
                $('#tipo-id').val('');
                setSel('#tipo-isan', 0);
                setSel('#tipo-semi', 0);
                $('#modal-tipo-titulo').html('<i class="fas fa-tag mr-1"></i> Crear tipo');
                $('#tipo-method').val('POST');
                $('#form-tipo').attr('action', storeUrl);
                $('#modal-tipo').modal('show');
            });

            $('.btn-editar-tipo').on('click', function () {
                var d = $(this).data();
                $('#form-tipo')[0].reset();
                $('#tipo-id').val(d.id);
                $('#tipo-nombre-input').val(d.nombre);
                $('#tipo-desc').val(d.descripcion);
                setSel('#tipo-isan', d.aplica);
                setSel('#tipo-semi', d.seminuevo);
                $('#modal-tipo-titulo').html('<i class="fas fa-tag mr-1"></i> Editar tipo');
                $('#tipo-method').val('PATCH');
                $('#form-tipo').attr('action', updateBase + '/' + d.id);
                $('#modal-tipo').modal('show');
            });

            $('.btn-eliminar-tipo').on('click', function () {
                $('#form-eliminar-tipo').attr('action', $(this).data('url'));
                $('#tipo-nombre-del').text($(this).data('nombre'));
                $('#modal-eliminar-tipo').modal('show');
            });

            // Reabrir el modal si la validación falló en el servidor.
            @if ($errors->any())
                @if (old('tipo_id'))
                    $('#modal-tipo-titulo').html('<i class="fas fa-tag mr-1"></i> Editar tipo');
                    $('#tipo-method').val('PATCH');
                    $('#form-tipo').attr('action', updateBase + '/' + "{{ old('tipo_id') }}");
                @else
                    $('#modal-tipo-titulo').html('<i class="fas fa-tag mr-1"></i> Crear tipo');
                    $('#tipo-method').val('POST');
                    $('#form-tipo').attr('action', storeUrl);
                @endif
                $('#tipo-isan, #tipo-semi').trigger('change');
                $('#modal-tipo').modal('show');
            @endif
        });
    </script>
@endsection

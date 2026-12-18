@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <!-- Content Header (Page header) -->
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h4 class="m-0 text-dark">Lista de UMAs</h4>
                    </div><!-- /.col -->
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                            <li class="breadcrumb-item active">UMAs</li>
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
                <div class="col-md-10">
                    <div class="card">
                        <div class="card-header">
                            <span class="text-muted">Unidad de Medida y Actualización (UMA) y umbrales Ley Antilavado (en UMAs)</span>
                            @can('uma-create')
                                <span class="float-right">
                                    <button type="button" class="btn btn-outline-primary" id="btn-crear-uma">
                                        <i class="fas fa-plus"></i> Crear UMA
                                    </button>
                                </span>
                            @endcan
                        </div>
                        <div class="card-body">
                            <table id="lista" class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Año</th>
                                        <th class="text-right">Valor UMA</th>
                                        <th>Vigencia</th>
                                        <th class="text-right">Identificable</th>
                                        <th class="text-right">Reportable</th>
                                        <th width="180px"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($data as $uma)
                                        <tr>
                                            <td>{{ $uma->anio }}</td>
                                            <td class="text-right">${{ number_format($uma->uma, 2) }}</td>
                                            <td>{{ $uma->fecha_inicio->format('d/m/Y') }} &ndash; {{ $uma->fecha_fin->format('d/m/Y') }}</td>
                                            <td class="text-right">{{ number_format($uma->identificable, 0) }}</td>
                                            <td class="text-right">{{ number_format($uma->reportable, 0) }}</td>
                                            <td class="text-right">
                                                @can('uma-edit')
                                                    <button type="button" class="btn btn-sm btn-primary btn-editar-uma"
                                                        data-id="{{ $uma->id }}"
                                                        data-anio="{{ $uma->anio }}"
                                                        data-uma="{{ number_format($uma->uma, 2, '.', '') }}"
                                                        data-fecha_inicio="{{ $uma->fecha_inicio->format('Y-m-d') }}"
                                                        data-fecha_fin="{{ $uma->fecha_fin->format('Y-m-d') }}"
                                                        data-identificable="{{ number_format($uma->identificable, 2, '.', '') }}"
                                                        data-reportable="{{ number_format($uma->reportable, 2, '.', '') }}">Editar</button>
                                                @endcan
                                                @can('uma-delete')
                                                    <button type="button" class="btn btn-sm btn-danger btn-eliminar-uma"
                                                        data-url="{{ route('umas.destroy', $uma->id) }}"
                                                        data-anio="{{ $uma->anio }}">Eliminar</button>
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

    @canany(['uma-create', 'uma-edit'])
        <!-- Modal Crear / Editar UMA -->
        <div class="modal fade" id="modal-uma" tabindex="-1" role="dialog" aria-hidden="true" data-backdrop="static">
            <div class="modal-dialog modal-lg" role="document">
                <form id="form-uma" method="POST" action="">
                    @csrf
                    <input type="hidden" name="_method" id="uma-method" value="POST">
                    <input type="hidden" name="uma_id" id="uma-id" value="{{ old('uma_id') }}">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h4 class="modal-title" id="modal-uma-titulo"><i class="fas fa-coins mr-1"></i> Crear UMA</h4>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body">
                            @if ($errors->any())
                                <div class="alert alert-danger">
                                    <ul class="mb-0">
                                        @foreach ($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                            <div class="row">
                                <div class="col-md-4 form-group">
                                    <label for="uma-anio" class="control-label">Año:</label>
                                    <input type="number" name="anio" id="uma-anio" min="2000" max="2100" placeholder="2026"
                                        class="form-control" value="{{ old('anio') }}">
                                </div>
                                <div class="col-md-8 form-group">
                                    <label for="uma-valor" class="control-label">Valor UMA (diario, MXN):</label>
                                    <input type="number" name="uma" id="uma-valor" step="0.01" min="0" placeholder="117.31"
                                        class="form-control" value="{{ old('uma') }}">
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 form-group">
                                    <label for="uma-fecha_inicio" class="control-label">Fecha de inicio de vigencia:</label>
                                    <input type="date" name="fecha_inicio" id="uma-fecha_inicio"
                                        class="form-control" value="{{ old('fecha_inicio') }}">
                                </div>
                                <div class="col-md-6 form-group">
                                    <label for="uma-fecha_fin" class="control-label">Fecha de fin de vigencia:</label>
                                    <input type="date" name="fecha_fin" id="uma-fecha_fin"
                                        class="form-control" value="{{ old('fecha_fin') }}">
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 form-group">
                                    <label for="uma-identificable" class="control-label">Umbral Identificable (UMAs):</label>
                                    <input type="number" name="identificable" id="uma-identificable" step="0.01" min="0" placeholder="3210"
                                        class="form-control" value="{{ old('identificable') }}">
                                </div>
                                <div class="col-md-6 form-group">
                                    <label for="uma-reportable" class="control-label">Umbral Reportable (UMAs):</label>
                                    <input type="number" name="reportable" id="uma-reportable" step="0.01" min="0" placeholder="6420"
                                        class="form-control" value="{{ old('reportable') }}">
                                </div>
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

    @can('uma-delete')
        <!-- Modal Confirmar eliminación -->
        <div class="modal fade" id="modal-eliminar-uma" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h4 class="modal-title">Confirmar eliminación</h4>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <p>¿Está seguro que desea eliminar la UMA del año <strong id="eliminar-uma-anio"></strong>? Esta acción no se puede deshacer.</p>
                    </div>
                    <div class="modal-footer justify-content-between">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                        <form id="form-eliminar-uma" method="POST" action="">
                            @csrf
                            @method('DELETE')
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
            var storeUrl   = "{{ route('umas.store') }}";
            var updateBase = "{{ url('umas') }}"; // + /{id}

            function limpiarForm() {
                $('#form-uma')[0].reset();
                $('#uma-id').val('');
            }

            // Abrir modal en modo Crear
            $('#btn-crear-uma').on('click', function () {
                limpiarForm();
                $('#modal-uma-titulo').html('<i class="fas fa-coins mr-1"></i> Crear UMA');
                $('#uma-method').val('POST');
                $('#form-uma').attr('action', storeUrl);
                $('#modal-uma').modal('show');
            });

            // Abrir modal en modo Editar
            $('.btn-editar-uma').on('click', function () {
                var d = $(this).data();
                limpiarForm();
                $('#modal-uma-titulo').html('<i class="fas fa-coins mr-1"></i> Editar UMA');
                $('#uma-method').val('PATCH');
                $('#uma-id').val(d.id);
                $('#form-uma').attr('action', updateBase + '/' + d.id);
                $('#uma-anio').val(d.anio);
                $('#uma-valor').val(d.uma);
                $('#uma-fecha_inicio').val(d.fecha_inicio);
                $('#uma-fecha_fin').val(d.fecha_fin);
                $('#uma-identificable').val(d.identificable);
                $('#uma-reportable').val(d.reportable);
                $('#modal-uma').modal('show');
            });

            // Confirmar eliminación
            $('.btn-eliminar-uma').on('click', function () {
                $('#form-eliminar-uma').attr('action', $(this).data('url'));
                $('#eliminar-uma-anio').text($(this).data('anio'));
                $('#modal-eliminar-uma').modal('show');
            });

            // Reabrir el modal si la validación falló en el servidor
            @if ($errors->any())
                @if (old('uma_id'))
                    $('#modal-uma-titulo').html('<i class="fas fa-coins mr-1"></i> Editar UMA');
                    $('#uma-method').val('PATCH');
                    $('#form-uma').attr('action', updateBase + '/' + "{{ old('uma_id') }}");
                @else
                    $('#modal-uma-titulo').html('<i class="fas fa-coins mr-1"></i> Crear UMA');
                    $('#uma-method').val('POST');
                    $('#form-uma').attr('action', storeUrl);
                @endif
                $('#modal-uma').modal('show');
            @endif
        });
    </script>
@endsection

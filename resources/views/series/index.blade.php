@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6"><h4 class="m-0 text-dark">Series</h4></div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                            <li class="breadcrumb-item active">Series</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <div class="container-fluid">
            @if (\Session::has('success'))
                <div class="alert alert-success"><p>{{ \Session::get('success') }}</p></div>
            @endif
            <div class="card">
                <div class="card-header">
                    <form method="GET" action="{{ route('series.index') }}" class="form-inline">
                        <input type="text" name="q" class="form-control form-control-sm mr-2" placeholder="Buscar serie / sucursal" value="{{ request('q') }}">
                        <button class="btn btn-sm btn-outline-secondary" type="submit"><i class="fas fa-search"></i></button>
                    </form>
                    @can('serie-create')
                        <span class="float-right">
                            <button type="button" class="btn btn-outline-primary" id="btn-crear-serie"><i class="fas fa-plus"></i> Crear serie</button>
                        </span>
                    @endcan
                </div>
                <div class="card-body">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Serie</th>
                                <th>Tipo</th>
                                <th class="text-center">ISAN</th>
                                <th>Sucursal</th>
                                <th>Empresa (RFC)</th>
                                <th>Descripción</th>
                                <th width="160px"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($data as $s)
                                <tr>
                                    <td><strong>{{ $s->serie }}</strong></td>
                                    <td>{{ optional($s->tipo)->nombre }}</td>
                                    <td class="text-center">
                                        @if (optional($s->tipo)->aplica_isan) <span class="badge badge-success">Sí</span>
                                        @elseif (optional($s->tipo)->es_seminuevo) <span class="badge badge-warning">Seminuevo</span>
                                        @else <span class="badge badge-secondary">No</span> @endif
                                    </td>
                                    <td>{{ optional($s->sucursal)->nombre }}</td>
                                    <td>{{ optional(optional($s->sucursal)->empresa)->rfc }}</td>
                                    <td>{{ $s->descripcion }}</td>
                                    <td class="text-right">
                                        @can('serie-edit')
                                            <button type="button" class="btn btn-sm btn-primary btn-editar-serie"
                                                data-id="{{ $s->id }}"
                                                data-serie="{{ $s->serie }}"
                                                data-sucursal="{{ $s->sucursal_id }}"
                                                data-tipo="{{ $s->serie_tipo_id }}"
                                                data-descripcion="{{ $s->descripcion }}">Editar</button>
                                        @endcan
                                        @can('serie-delete')
                                            <button type="button" class="btn btn-sm btn-danger btn-eliminar-serie"
                                                data-url="{{ route('series.destroy', $s->id) }}" data-serie="{{ $s->serie }}">Eliminar</button>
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

    @canany(['serie-create', 'serie-edit'])
        <!-- Modal Crear / Editar Serie -->
        <div class="modal fade" id="modal-serie" tabindex="-1" role="dialog" aria-hidden="true" data-backdrop="static">
            <div class="modal-dialog modal-lg" role="document">
                <form id="form-serie" method="POST" action="">
                    @csrf
                    <input type="hidden" name="_method" id="serie-method" value="POST">
                    <input type="hidden" name="serie_id" id="serie-id" value="{{ old('serie_id') }}">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h4 class="modal-title" id="modal-serie-titulo"><i class="fas fa-hashtag mr-1"></i> Crear serie</h4>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                        </div>
                        <div class="modal-body">
                            @if ($errors->any())
                                <div class="alert alert-danger">
                                    <ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                                </div>
                            @endif
                            <div class="row">
                                <div class="col-md-4 form-group">
                                    <label class="control-label">Serie:</label>
                                    <input type="text" name="serie" id="serie-serie" class="form-control text-uppercase"
                                        placeholder="A" value="{{ old('serie') }}">
                                </div>
                                <div class="col-md-8 form-group">
                                    <label class="control-label">Sucursal (Agencia):</label>
                                    <select name="sucursal_id" id="serie-sucursal" class="form-control" style="width:100%">
                                        <option value="">— Selecciona —</option>
                                        @foreach ($sucursales as $suc)
                                            <option value="{{ $suc->id }}" {{ (string) old('sucursal_id') === (string) $suc->id ? 'selected' : '' }}>
                                                {{ optional($suc->empresa)->rfc }} — {{ $suc->nombre }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-4 form-group">
                                    <label class="control-label">Tipo:</label>
                                    <select name="serie_tipo_id" id="serie-tipo" class="form-control" style="width:100%">
                                        <option value="">— Selecciona —</option>
                                        @foreach ($tipos as $tipo)
                                            <option value="{{ $tipo->id }}" {{ (string) old('serie_tipo_id') === (string) $tipo->id ? 'selected' : '' }}>
                                                {{ $tipo->nombre }}{{ $tipo->aplica_isan ? ' (ISAN)' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-8 form-group">
                                    <label class="control-label">Descripción:</label>
                                    <input type="text" name="descripcion" id="serie-desc" class="form-control" value="{{ old('descripcion') }}">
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

    @can('serie-delete')
        <div class="modal fade" id="modal-eliminar-serie" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h4 class="modal-title">Confirmar eliminación</h4>
                        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                    </div>
                    <div class="modal-body">
                        <p>¿Eliminar la serie <strong id="serie-nombre"></strong>? Esta acción no se puede deshacer.</p>
                    </div>
                    <div class="modal-footer justify-content-between">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                        <form id="form-eliminar-serie" method="POST" action="">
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
            // Select2 (tema AdminLTE) para Sucursal y Tipo; dropdownParent = el modal
            // para que el buscador reciba foco dentro del modal de Bootstrap.
            $('#serie-sucursal, #serie-tipo').select2({
                theme: 'bootstrap4',
                width: '100%',
                placeholder: '— Selecciona —',
                dropdownParent: $('#modal-serie'),
            });

            var storeUrl   = "{{ route('series.store') }}";
            var updateBase = "{{ url('series') }}"; // + /{id}

            function setSucursal(v) { $('#serie-sucursal').val(v || '').trigger('change'); }
            function setTipo(v)     { $('#serie-tipo').val(v || '').trigger('change'); }

            $('#btn-crear-serie').on('click', function () {
                $('#form-serie')[0].reset();
                $('#serie-id').val('');
                setSucursal('');
                setTipo('');
                $('#modal-serie-titulo').html('<i class="fas fa-hashtag mr-1"></i> Crear serie');
                $('#serie-method').val('POST');
                $('#form-serie').attr('action', storeUrl);
                $('#modal-serie').modal('show');
            });

            $('.btn-editar-serie').on('click', function () {
                var d = $(this).data();
                $('#form-serie')[0].reset();
                $('#serie-id').val(d.id);
                $('#serie-serie').val(d.serie);
                $('#serie-desc').val(d.descripcion);
                setSucursal(d.sucursal);
                setTipo(d.tipo);
                $('#modal-serie-titulo').html('<i class="fas fa-hashtag mr-1"></i> Editar serie');
                $('#serie-method').val('PATCH');
                $('#form-serie').attr('action', updateBase + '/' + d.id);
                $('#modal-serie').modal('show');
            });

            $('.btn-eliminar-serie').on('click', function () {
                $('#form-eliminar-serie').attr('action', $(this).data('url'));
                $('#serie-nombre').text($(this).data('serie'));
                $('#modal-eliminar-serie').modal('show');
            });

            // Reabrir el modal si la validación falló en el servidor.
            @if ($errors->any())
                @if (old('serie_id'))
                    $('#modal-serie-titulo').html('<i class="fas fa-hashtag mr-1"></i> Editar serie');
                    $('#serie-method').val('PATCH');
                    $('#form-serie').attr('action', updateBase + '/' + "{{ old('serie_id') }}");
                @else
                    $('#modal-serie-titulo').html('<i class="fas fa-hashtag mr-1"></i> Crear serie');
                    $('#serie-method').val('POST');
                    $('#form-serie').attr('action', storeUrl);
                @endif
                $('#serie-sucursal, #serie-tipo').trigger('change'); // refleja el old() en select2
                $('#modal-serie').modal('show');
            @endif
        });
    </script>
@endsection

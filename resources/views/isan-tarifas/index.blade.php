@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h4 class="m-0 text-dark">Tarifa ISAN</h4>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                            <li class="breadcrumb-item active">Tarifa ISAN</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <div class="container-fluid">
            @if (\Session::has('success'))
                <div class="alert alert-success">
                    <p>{{ \Session::get('success') }}</p>
                </div>
            @endif
            <div class="card">
                <div class="card-header">
                    <span class="text-muted">Tarifa del ISAN por año (circular AMDA / DOF). Fuente del cálculo del ISAN.</span>
                    @can('isan-tarifa-create')
                        <span class="float-right">
                            <a class="btn btn-outline-primary" href="{{ route('isan-tarifas.create') }}">
                                <i class="fas fa-file-upload"></i> Cargar circular / capturar
                            </a>
                        </span>
                    @endcan
                </div>
                <div class="card-body">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Año</th>
                                <th class="text-right">Exención total</th>
                                <th class="text-right">Reducción 50%</th>
                                <th class="text-right">Límite 7%</th>
                                <th class="text-center">Tramos</th>
                                <th class="text-center">PDF</th>
                                <th width="180px"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($data as $t)
                                <tr>
                                    <td>{{ $t->anio }}</td>
                                    <td class="text-right">${{ number_format($t->exencion_total, 2) }}</td>
                                    <td class="text-right">${{ number_format($t->reduccion50_desde, 2) }} &ndash; ${{ number_format($t->reduccion50_hasta, 2) }}</td>
                                    <td class="text-right">${{ number_format($t->limite_reduccion7, 2) }}</td>
                                    <td class="text-center">{{ is_array($t->tramos) ? count($t->tramos) : 0 }}</td>
                                    <td class="text-center">
                                        @if ($t->archivo_pdf)
                                            <a href="{{ asset('storage/' . $t->archivo_pdf) }}" target="_blank" title="Ver PDF"><i class="fas fa-file-pdf text-danger"></i></a>
                                        @else
                                            <span class="text-muted">&mdash;</span>
                                        @endif
                                    </td>
                                    <td class="text-right">
                                        @can('isan-tarifa-edit')
                                            <a class="btn btn-sm btn-primary" href="{{ route('isan-tarifas.edit', $t->id) }}">Editar</a>
                                        @endcan
                                        @can('isan-tarifa-delete')
                                            <button type="button" class="btn btn-sm btn-danger btn-eliminar-isan"
                                                data-url="{{ route('isan-tarifas.destroy', $t->id) }}"
                                                data-anio="{{ $t->anio }}">Eliminar</button>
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

    @can('isan-tarifa-delete')
        <div class="modal fade" id="modal-eliminar-isan" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h4 class="modal-title">Confirmar eliminación</h4>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <p>¿Está seguro que desea eliminar la tarifa ISAN del año <strong id="eliminar-isan-anio"></strong>? Esta acción no se puede deshacer.</p>
                    </div>
                    <div class="modal-footer justify-content-between">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                        <form id="form-eliminar-isan" method="POST" action="">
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
            $('.btn-eliminar-isan').on('click', function () {
                $('#form-eliminar-isan').attr('action', $(this).data('url'));
                $('#eliminar-isan-anio').text($(this).data('anio'));
                $('#modal-eliminar-isan').modal('show');
            });
        });
    </script>
@endsection

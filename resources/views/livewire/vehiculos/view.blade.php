<div>
    <div class="container-fluid">
        <div class="row justify-content-left">
            <div class="col-md-7">
                @if (\Session::has('success'))
                    <div wire:poll.5s class="alert alert-success alert-dismissible">
                        <button type="button" class="close" data-dismiss="alert" aria-hidden="true">&times;</button>
                        {{ \Session::get('success') }}
                    </div>
                @endif
                <div class="card">
                    <div class="card-header">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div class="col-sm-6">
                                <div class="float-left">
                                    <input wire:model.live='keyWord' type="text" class="form-control" name="search" id="search" placeholder="Buscar vin">
                                </div>
                            </div>
                            <div class="col-sm-6">
                                @can('vehiculo-create')
                                    <button type="button" class="btn btn-outline-primary float-right" data-toggle="modal" data-target="#modal-default">
                                        <i class="fas fa-paperclip"></i> Importar archivo con Vines
                                    </button>
                                @endcan
                            </div>
                        </div>
                    </div>

                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead class="thead">
                                    <tr>
                                        @can('vehiculo-create')
                                            <th>#</th>
                                        @endcan
                                        <th>VIN</th>
                                        @can('vehiculo-create')
                                            <th>Fecha arribo</th>
                                        @endcan
                                        @can('vehiculo-edit')
                                            <th></th>
                                        @endcan
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($vehiculos as $vehiculo)
                                        <tr>
                                            @can('vehiculo-create')
                                                <td class="align-middle">{{ $loop->iteration }}</td>
                                            @endcan
                                            <td class="align-middle">{{ $vehiculo->vin }}</td>
                                            @can('vehiculo-create')
                                                <td class="align-middle">{{ $vehiculo->arribo }}</td>
                                            @endcan
                                            @can('vehiculo-edit')
                                                <td>
                                                    @if (empty($vehiculo->arribo))
                                                        <a class="btn btn-sm btn-danger float-right" href="{{ route('vehiculos.edit', $vehiculo->id) }}">
                                                            <i class="fas fa-clock"></i> Arribo
                                                        </a>
                                                    @else
                                                        <a class="btn btn-sm btn-success float-right disabled" href="#">
                                                            <i class="fas fa-check"></i> Arribo
                                                        </a>
                                                    @endif
                                                </td>
                                            @endcan
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            {{ $vehiculos->links() }}
                        </div>
                    </div>
                </div>
            </div>

            @can('vehiculo-create')
                <div class="modal fade" id="modal-default">
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h4 class="modal-title">Importar archivo de Excel/CSV</h4>
                                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                    <span aria-hidden="true">&times;</span>
                                </button>
                            </div>
                            <div class="modal-body">
                                <div class="col-sm-12">
                                    <form action="{{ route('vehiculos.store') }}" method="POST" accept-charset="UTF-8" enctype="multipart/form-data">
                                        @csrf
                                        <input type="file" name="file" id="file" class="col-sm-12" accept=".csv, .xls, .xlsx ">
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-danger" data-dismiss="modal">Cerrar</button>
                                <button type="submit" class="btn btn-primary float-right"><i class="fa fa-upload"></i> Cargar archivo</button>
                                    </form>
                            </div>
                        </div>
                    </div>
                </div>
            @endcan

        </div>
    </div>
</div>

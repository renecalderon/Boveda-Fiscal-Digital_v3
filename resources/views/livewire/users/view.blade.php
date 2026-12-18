<div>
    <div class="container-fluid">
        <div class="row justify-content-left">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header">
                        <div style="display: flex; justify-content: space-between; align-items: center;">

                            @if (session()->has('message'))
                                <div wire:poll.4s class="btn btn-sm btn-success" style="margin-top:0px; margin-bottom:0px;"> {{ session('message') }} </div>
                            @endif
                            <div>
                                <input wire:model.live='keyWord' type="text" class="form-control" name="search" id="search" placeholder="Buscar usuarios">
                            </div>
                            <span class="float-right">
                                <a class="btn btn-block btn-outline-primary" href="{{ route('users.create') }}"><i class="fas fa-plus"></i> Crear usuario</a>
                            </span>
                        </div>
                    </div>

                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead class="thead">
                                    <tr>
                                        <th>#</th>
                                        <th>Nombre</th>
                                        <th>Correo</th>
                                        <th>Celular</th>
                                        <th>Telgram ID</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($users as $user)
                                        <tr>
                                            <td class="text-middle">{{ $loop->iteration }}</td>
                                            <td class="text-middle">{{ $user->name }} {{ $user->apellido_paterno }} {{ $user->apellido_materno }}</td>
                                            <td class="text-middle">{{ $user->email }}</td>
                                            <td class="text-middle">{{ $user->celular }}</td>
                                            <td class="text-middle">{{ $user->telegram_id }}</td>
                                            <td class="text-right">
                                                @can('user-edit')
                                                    <a class="btn btn-sm btn-primary"
                                                        href="{{ route('users.edit', $user->id) }}">Editar</a>
                                                @endcan
                                                @can('user-delete')
                                                    <button class="btn btn-sm btn-danger" data-toggle="modal" data-target="#deleteUserModal" data-id="{{ $user->id }}">Eliminar</button>
                                                @endcan
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            {{ $users->links() }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

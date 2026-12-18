@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h4 class="m-0 text-dark">Novedades</h4>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                            <li class="breadcrumb-item active">Novedades</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <div class="container-fluid">
            @if (\Session::has('success'))
                <div class="alert alert-success"><p class="mb-0">{{ \Session::get('success') }}</p></div>
            @endif
            @if (\Session::has('error'))
                <div class="alert alert-danger"><p class="mb-0">{{ \Session::get('error') }}</p></div>
            @endif

            <div class="card">
                <div class="card-header">
                    @can('novedad-create')
                        <span class="float-right">
                            <a class="btn btn-outline-primary" href="{{ route('novedades.admin.create') }}">
                                <i class="fas fa-plus"></i> Nueva novedad
                            </a>
                        </span>
                    @endcan
                </div>
                <div class="card-body">
                    <form method="GET" action="{{ route('novedades.admin.index') }}" class="mb-3">
                        <div class="row">
                            <div class="col-md-3">
                                <div class="input-group input-group-sm">
                                    <div class="input-group-prepend">
                                        <span class="input-group-text"><i class="fas fa-search"></i></span>
                                    </div>
                                    <input type="text" name="buscar" class="form-control"
                                           placeholder="Buscar por título o resumen..." value="{{ request('buscar') }}">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <select name="estado" class="form-control form-control-sm">
                                    <option value="">Estado: Todos</option>
                                    @foreach (['vigentes' => 'Vigentes', 'programadas' => 'Programadas', 'vencidas' => 'Vencidas', 'inactivas' => 'Inactivas'] as $valor => $etiqueta)
                                        <option value="{{ $valor }}" @selected(request('estado') === $valor)>{{ $etiqueta }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <select name="importancia" class="form-control form-control-sm">
                                    <option value="">Importancia: Todas</option>
                                    @foreach ($importancias as $valor => $etiqueta)
                                        <option value="{{ $valor }}" @selected(request('importancia') === $valor)>{{ $etiqueta }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <select name="modulo" class="form-control form-control-sm">
                                    <option value="">Módulo: Todos</option>
                                    @foreach ($modulos as $modulo)
                                        <option value="{{ $modulo }}" @selected(request('modulo') === $modulo)>{{ $modulo }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button class="btn btn-sm btn-primary" type="submit">
                                    <i class="fas fa-filter"></i> Filtrar
                                </button>
                                @if (request()->hasAny(['buscar', 'estado', 'importancia', 'modulo']))
                                    <a href="{{ route('novedades.admin.index') }}" class="btn btn-sm btn-secondary"
                                       title="Limpiar filtros">
                                        <i class="fas fa-times"></i>
                                    </a>
                                @endif
                            </div>
                        </div>
                    </form>

                    <table class="table table-sm table-hover text-sm">
                        <thead>
                            <tr>
                                <th>Título</th>
                                <th>Importancia</th>
                                <th>Módulo</th>
                                <th>Versión</th>
                                <th>Desde</th>
                                <th>Hasta</th>
                                <th>Estado</th>
                                <th>Vistas</th>
                                <th>Creada por</th>
                                <th width="200px">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($novedades as $novedad)
                                <tr>
                                    <td class="align-middle">
                                        <a href="{{ route('novedades.admin.show', $novedad) }}">{{ $novedad->titulo }}</a>
                                        @if ($novedad->roles || $novedad->usuarios)
                                            <span class="badge badge-light border" title="Novedad segmentada">
                                                <i class="fas fa-users"></i>
                                            </span>
                                        @endif
                                    </td>
                                    <td class="align-middle">
                                        <span class="badge {{ $novedad->importancia->badge() }}">
                                            {{ $novedad->importancia->etiqueta() }}
                                        </span>
                                    </td>
                                    <td class="align-middle">{{ $novedad->modulo ?? '—' }}</td>
                                    <td class="align-middle">{{ $novedad->version ?? '—' }}</td>
                                    <td class="align-middle">{{ optional($novedad->fecha_inicio)->format('d/m/Y H:i') }}</td>
                                    <td class="align-middle">
                                        {{ $novedad->fecha_fin ? $novedad->fecha_fin->format('d/m/Y H:i') : '—' }}
                                    </td>
                                    <td class="align-middle">
                                        <span class="badge {{ $novedad->estado_badge }}">{{ $novedad->estado_etiqueta }}</span>
                                    </td>
                                    <td class="align-middle">{{ $novedad->vistas_count }}</td>
                                    <td class="align-middle">
                                        {{ optional($novedad->createdBy)->name ?? '—' }}<br>
                                        <small class="text-muted">{{ optional($novedad->created_at)->format('d/m/Y') }}</small>
                                    </td>
                                    <td class="align-middle text-right">
                                        @can('novedad-edit')
                                            <a class="btn btn-xs btn-primary" href="{{ route('novedades.admin.edit', $novedad) }}">
                                                Editar
                                            </a>
                                            <form method="POST" action="{{ route('novedades.admin.activo', $novedad) }}"
                                                  class="d-inline">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit"
                                                        class="btn btn-xs {{ $novedad->activo ? 'btn-warning' : 'btn-success' }}">
                                                    {{ $novedad->activo ? 'Desactivar' : 'Activar' }}
                                                </button>
                                            </form>
                                        @endcan
                                        @can('novedad-create')
                                            <form method="POST" action="{{ route('novedades.admin.duplicar', $novedad) }}"
                                                  class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-xs btn-secondary" title="Duplicar">
                                                    <i class="fas fa-copy"></i>
                                                </button>
                                            </form>
                                        @endcan
                                        @can('novedad-delete')
                                            <form method="POST" action="{{ route('novedades.admin.destroy', $novedad) }}"
                                                  class="d-inline"
                                                  onsubmit="return confirm('¿Eliminar esta novedad? Se perderá también el registro de quién la vio.');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-xs btn-danger">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="text-center text-muted">Todavía no hay novedades publicadas.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>

                    {{ $novedades->links() }}
                </div>
            </div>
        </div>
    </div>
@endsection

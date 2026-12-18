@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h4 class="m-0 text-dark">Qué hay de nuevo</h4>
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
            <div class="card">
                <div class="card-body">
                    <form method="GET" action="{{ route('novedades.index') }}" class="mb-3">
                        <div class="row">
                            <div class="col-md-3">
                                <div class="input-group input-group-sm">
                                    <div class="input-group-prepend">
                                        <span class="input-group-text"><i class="fas fa-search"></i></span>
                                    </div>
                                    <input type="text" name="texto" class="form-control" placeholder="Buscar..."
                                           value="{{ $filtros['texto'] ?? '' }}">
                                </div>
                            </div>
                            <div class="col-md-2">
                                <select name="modulo" class="form-control form-control-sm">
                                    <option value="">Módulo: Todos</option>
                                    @foreach ($modulos as $modulo)
                                        <option value="{{ $modulo }}" @selected(($filtros['modulo'] ?? '') === $modulo)>
                                            {{ $modulo }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <select name="importancia" class="form-control form-control-sm">
                                    <option value="">Importancia: Todas</option>
                                    @foreach ($importancias as $valor => $etiqueta)
                                        <option value="{{ $valor }}" @selected(($filtros['importancia'] ?? '') === $valor)>
                                            {{ $etiqueta }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <input type="date" name="desde" class="form-control form-control-sm"
                                       value="{{ $filtros['desde'] ?? '' }}" title="Publicadas desde">
                            </div>
                            <div class="col-md-2">
                                <input type="date" name="hasta" class="form-control form-control-sm"
                                       value="{{ $filtros['hasta'] ?? '' }}" title="Publicadas hasta">
                            </div>
                            <div class="col-md-1">
                                <button class="btn btn-sm btn-primary" type="submit">
                                    <i class="fas fa-filter"></i>
                                </button>
                            </div>
                        </div>
                    </form>

                    @forelse ($novedades as $novedad)
                        @php $interaccion = $novedad->interaccionPropia; @endphp
                        <div class="media border-bottom py-3">
                            <div class="mr-3 text-center" style="width: 42px;">
                                <i class="{{ $novedad->importancia->icono() }} fa-lg text-muted"></i>
                            </div>
                            <div class="media-body">
                                <h6 class="mb-1">
                                    <a href="{{ route('novedades.show', $novedad) }}"
                                       class="novedad-abrir" data-novedad="{{ $novedad->id }}">
                                        {{ $novedad->titulo }}
                                    </a>
                                    <span class="badge {{ $novedad->importancia->badge() }}">
                                        {{ $novedad->importancia->etiqueta() }}
                                    </span>
                                    @if (!$interaccion || !$interaccion->visto_en)
                                        <span class="badge badge-primary">Nueva</span>
                                    @endif
                                </h6>
                                @if ($novedad->resumen)
                                    <p class="mb-1 text-muted">{{ $novedad->resumen }}</p>
                                @endif
                                <small class="text-muted">
                                    {{ optional($novedad->fecha_inicio)->format('d/m/Y') }}
                                    @if ($novedad->modulo) &middot; {{ $novedad->modulo }} @endif
                                    @if ($novedad->version) &middot; Versión {{ $novedad->version }} @endif
                                    @if ($interaccion && $interaccion->no_mostrar_nuevamente)
                                        &middot; <em>No se mostrará automáticamente</em>
                                    @endif
                                </small>
                            </div>
                        </div>
                    @empty
                        <p class="text-center text-muted my-4">No hay novedades para mostrar.</p>
                    @endforelse

                    <div class="mt-3">
                        {{ $novedades->links() }}
                    </div>
                </div>
            </div>
        </div>

        @livewire('novedades-detalle')
    </div>
@endsection

@section('scripts')
    <script>
        // El listado es Blade, no un componente Livewire, así que el clic se
        // traduce a un evento que el modal escucha. Se respeta el Ctrl+clic y
        // el clic con la rueda: ahí el navegador debe abrir la pestaña.
        document.addEventListener('click', function (evento) {
            const enlace = evento.target.closest('.novedad-abrir');

            if (!enlace || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.button !== 0) {
                return;
            }

            evento.preventDefault();
            Livewire.dispatch('novedad-abrir', { id: Number(enlace.dataset.novedad) });
        });
    </script>
@endsection

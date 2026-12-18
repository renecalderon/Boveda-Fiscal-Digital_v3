{{-- Encabezado común del módulo: título, migas y pestañas. Variables: $titulo, $subtitulo --}}
<div class="content-header">
    <div class="container-fluid">
        <div class="row mb-2">
            <div class="col-sm-6">
                <h4 class="m-0 text-dark">{{ $titulo }}</h4>
                <small class="text-muted">{{ $subtitulo }}</small>
            </div>
            <div class="col-sm-6">
                <ol class="breadcrumb float-sm-right">
                    <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('notificaciones-pld.index') }}">Notificaciones PLD</a></li>
                    <li class="breadcrumb-item active">{{ $titulo }}</li>
                </ol>
            </div>
        </div>
        <ul class="nav nav-tabs">
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('notificaciones-pld.index', 'notificaciones-pld.show') ? 'active' : '' }}" href="{{ route('notificaciones-pld.index') }}">
                    <i class="fas fa-inbox mr-1"></i>Bandeja
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link {{ request()->routeIs('notificaciones-pld.sincronizaciones') ? 'active' : '' }}" href="{{ route('notificaciones-pld.sincronizaciones') }}">
                    <i class="fas fa-history mr-1"></i>Consultas al SAT
                </a>
            </li>
        </ul>
    </div>
</div>

@foreach (['success' => 'check-circle', 'error' => 'exclamation-triangle'] as $tipo => $icono)
    @if (session($tipo))
        <div class="container-fluid">
            <div class="alert alert-{{ $tipo === 'error' ? 'danger' : 'success' }} alert-dismissible">
                <button type="button" class="close" data-dismiss="alert">&times;</button>
                <i class="fas fa-{{ $icono }} mr-1"></i>{{ session($tipo) }}
            </div>
        </div>
    @endif
@endforeach

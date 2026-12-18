{{-- Campana del navbar: novedades vigentes que el usuario no ha descartado
     con "No volver a mostrar".

     El icono es de Font Awesome y el badge usa las clases de Bootstrap 4, que
     es lo que carga AdminLTE: bootstrap-icons no está instalado y
     text-bg-warning es de Bootstrap 5. --}}
<li class="nav-item">
    <a class="nav-link" href="{{ route('novedades.index') }}" title="{{ $this->titulo() }}">
        <i class="fas fa-bell @if ($pendientes > 0) novedades-campana-activa @endif"></i>

        @if ($pendientes > 0)
            <span class="navbar-badge badge {{ $criticas > 0 ? 'badge-danger' : 'badge-warning' }}">
                {{ $pendientes > 99 ? '99+' : $pendientes }}
            </span>
            <span class="sr-only">{{ $this->titulo() }}</span>
        @endif
    </a>

    @if ($pendientes > 0)
        <style>
            .novedades-campana-activa {
                animation: novedades-campanazo 2.5s ease-in-out infinite;
                transform-origin: top center;
                color: {{ $criticas > 0 ? '#dc3545' : '#ffc107' }};
            }

            /* Sólo repica al principio de cada ciclo: un movimiento continuo
               en la barra cansa la vista. */
            @keyframes novedades-campanazo {
                0%, 60%, 100% { transform: rotate(0); }
                65%           { transform: rotate(12deg); }
                70%           { transform: rotate(-10deg); }
                75%           { transform: rotate(8deg); }
                80%           { transform: rotate(-6deg); }
                85%           { transform: rotate(3deg); }
            }

            /* Respeta a quien pidió menos animación en su sistema. */
            @media (prefers-reduced-motion: reduce) {
                .novedades-campana-activa {
                    animation: none;
                }
            }
        </style>
    @endif
</li>

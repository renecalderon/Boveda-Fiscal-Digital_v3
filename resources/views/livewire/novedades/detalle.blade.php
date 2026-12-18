{{-- Lectura de una novedad sin salir del historial. Mismo aspecto que el
     aviso de entrada, para que se reconozca como lo mismo. --}}
<div>
    @if ($abierto && $novedad)
        <div class="modal fade show novedades-modal" tabindex="-1" role="dialog"
             style="display: block; background: rgba(0,0,0,.5);"
             wire:key="detalle-{{ $novedad->id }}">
            <div class="modal-dialog modal-dialog-centered novedades-dialog" role="document">
                <div class="modal-content">
                    <div class="modal-header novedades-encabezado"
                         style="background: linear-gradient(135deg, {{ $novedad->importancia->colorFondo() }} 0%, {{ $novedad->importancia->colorFondo() }}dd 100%);
                                color: {{ $novedad->importancia->colorTexto() }};">
                        <div class="flex-grow-1">
                            <span class="novedades-etiqueta">
                                <i class="{{ $novedad->importancia->icono() }}"></i>
                                {{ $novedad->importancia->etiqueta() }}
                            </span>
                            <h5 class="novedades-titulo">{{ $novedad->titulo }}</h5>
                            <div class="novedades-meta">
                                {{ optional($novedad->fecha_inicio)->format('d/m/Y') }}
                                @if ($novedad->modulo)
                                    &middot; {{ $novedad->modulo }}
                                @endif
                                @if ($novedad->version)
                                    &middot; Versión {{ $novedad->version }}
                                @endif
                            </div>
                        </div>

                        <i class="{{ $novedad->importancia->icono() }} novedades-icono d-none d-md-block"></i>

                        <button type="button" class="close ml-3" wire:click="cerrar" aria-label="Cerrar">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>

                    <div class="modal-body novedades-body">
                        @if ($novedad->resumen)
                            <p class="lead">{{ $novedad->resumen }}</p>
                        @endif

                        {{-- Saneado al guardarse con el perfil 'novedades'. --}}
                        <div class="novedades-contenido">
                            {!! $novedad->contenido !!}
                        </div>
                    </div>

                    <div class="modal-footer">
                        <a href="{{ route('novedades.show', $novedad) }}" class="btn btn-link mr-auto"
                           target="_blank" rel="noopener">
                            <i class="fas fa-external-link-alt"></i> Abrir en una pestaña
                        </a>
                        <button type="button" class="btn btn-primary" wire:click="cerrar">Cerrar</button>
                    </div>
                </div>
            </div>
        </div>

        @include('novedades._estilos')
    @endif
</div>

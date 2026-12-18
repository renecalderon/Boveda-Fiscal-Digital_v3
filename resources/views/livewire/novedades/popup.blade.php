{{-- Aviso de novedades al entrar al sistema. Un solo modal recorre todas las
     pendientes; nunca se abren varios a la vez. --}}
<div>
    @if ($abierto && $this->actual())
        @php $actual = $this->actual(); @endphp

        <div class="modal fade show novedades-modal" tabindex="-1" role="dialog"
             style="display: block; background: rgba(0,0,0,.6);"
             wire:key="novedad-{{ $actual['id'] }}">
            <div class="modal-dialog modal-dialog-centered novedades-dialog" role="document">
                <div class="modal-content">
                    {{-- El color del encabezado dice de un vistazo qué tan
                         importante es la novedad. --}}
                    <div class="modal-header novedades-encabezado"
                         style="background: linear-gradient(135deg, {{ $actual['color_fondo'] }} 0%, {{ $actual['color_fondo'] }}dd 100%);
                                color: {{ $actual['color_texto'] }};">
                        <div class="flex-grow-1">
                            <span class="novedades-etiqueta">
                                <i class="{{ $actual['icono'] }}"></i>
                                {{ $actual['etiqueta'] }}
                            </span>
                            <h5 class="novedades-titulo">{{ $actual['titulo'] }}</h5>
                            <div class="novedades-meta">
                                {{ $actual['fecha'] }}
                                @if ($actual['modulo'])
                                    &middot; {{ $actual['modulo'] }}
                                @endif
                                @if ($actual['version'])
                                    &middot; Versión {{ $actual['version'] }}
                                @endif
                            </div>
                        </div>

                        <i class="{{ $actual['icono'] }} novedades-icono d-none d-md-block"></i>

                        <button type="button" class="close ml-3" wire:click="cerrar" aria-label="Cerrar">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>

                    <div class="modal-body novedades-body">
                        @if ($actual['resumen'])
                            <p class="lead">{{ $actual['resumen'] }}</p>
                        @endif

                        {{-- El contenido se sanea al guardarse, con el perfil
                             'novedades' de HTMLPurifier. --}}
                        <div class="novedades-contenido">
                            {!! $actual['contenido'] !!}
                        </div>
                    </div>

                    <div class="modal-footer justify-content-between flex-wrap">
                        <div class="d-flex align-items-center">
                            @if ($this->total() > 1)
                                <button type="button" class="btn btn-sm btn-outline-secondary"
                                        wire:click="anterior" @disabled($indice === 0)>
                                    <i class="fas fa-chevron-left"></i>
                                </button>

                                <span class="novedades-puntos mx-2">
                                    @for ($i = 0; $i < $this->total(); $i++)
                                        <span class="novedades-punto @if ($i === $indice) activo @endif"></span>
                                    @endfor
                                </span>

                                <button type="button" class="btn btn-sm btn-outline-secondary"
                                        wire:click="siguiente" @disabled($indice >= $this->total() - 1)>
                                    <i class="fas fa-chevron-right"></i>
                                </button>

                                <span class="ml-2 text-muted small">
                                    {{ $indice + 1 }} de {{ $this->total() }}
                                </span>
                            @endif
                        </div>

                        <div class="text-right">
                            @if ($confirmandoNoMostrar)
                                <div class="alert alert-warning py-2 px-3 mb-2 text-left small">
                                    No volveremos a mostrar automáticamente esta novedad.
                                    Podrás consultarla después desde
                                    <strong>Novedades</strong>.
                                    <div class="mt-2">
                                        <button type="button" class="btn btn-sm btn-warning" wire:click="noMostrar">
                                            Sí, no volver a mostrarla
                                        </button>
                                        <button type="button" class="btn btn-sm btn-link" wire:click="cancelarNoMostrar">
                                            Cancelar
                                        </button>
                                    </div>
                                </div>
                            @else
                                <button type="button" class="btn btn-outline-secondary"
                                        wire:click="pedirConfirmacionNoMostrar">
                                    No volver a mostrar
                                </button>
                                <button type="button" class="btn btn-primary" wire:click="cerrar">
                                    Cerrar
                                </button>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @include('novedades._estilos')
    @endif
</div>

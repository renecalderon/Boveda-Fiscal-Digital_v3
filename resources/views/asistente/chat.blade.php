@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">
                        <i class="fas fa-robot mr-2 text-primary"></i>Asistente CFDI
                    </h4>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item active">Asistente CFDI</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="row">

                {{-- Panel lateral: RFCs y sugerencias --}}
                <div class="col-md-3">
                    <div class="card card-outline card-primary" style="height:calc(100vh - 110px);display:flex;flex-direction:column;">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-building mr-1"></i>Empresas disponibles</h3>
                        </div>
                        <div class="card-body p-2" style="flex:1;overflow-y:auto;">
                            @forelse($empresasPermitidas as $empresa)
                                <div class="d-flex align-items-center mb-2">
                                    <span class="badge badge-secondary mr-2 flex-shrink-0" style="font-size:.75rem;font-family:monospace">{{ $empresa->rfc }}</span>
                                    <span class="small text-dark" style="line-height:1.2">{{ $empresa->razonsocial ?: '—' }}</span>
                                </div>
                            @empty
                                <p class="text-muted small mb-0">Sin empresas asignadas.</p>
                            @endforelse
                        </div>
                    </div>

                    <div class="card card-outline card-warning">
                        <div class="card-body p-2 text-muted small">
                            <i class="fas fa-info-circle text-warning mr-1"></i>
                            El asistente consulta tus CFDIs <strong>en vivo</strong> para responderte con cifras reales. Los archivos que generes se guardan en el módulo <strong>Mis Reportes</strong>; los exports de datos se procesan en <strong>segundo plano</strong> y su enlace de descarga aparece ahí al terminar.
                        </div>
                    </div>
                </div>

                {{-- Panel principal: Chat --}}
                <div class="col-md-9">
                    <div class="card card-outline card-primary" style="height:calc(100vh - 110px);display:flex;flex-direction:column;">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-comments mr-1"></i>Chat</h3>
                            <div class="card-tools">
                                <button type="button" id="btn-limpiar" class="btn btn-tool" title="Limpiar conversación">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                            </div>
                        </div>

                        {{-- Área de mensajes --}}
                        <div id="chat-mensajes" class="card-body" style="flex:1;overflow-y:auto;background:#f8f9fa;">
                            @if(empty($historialVista))
                                <div id="chat-bienvenida" class="text-center text-muted mt-3">
                                    <i class="fas fa-robot fa-3x mb-3 text-primary"></i>
                                    <p class="lead">¡Hola! Soy tu asistente fiscal.</p>
                                    <p>Puedo analizar tus CFDIs en el momento, resolver dudas fiscales, explicarte cómo calcula cada módulo sus valores y generar archivos a la medida en Mis Reportes.<br>Cuéntame en qué te puedo ayudar.</p>
                                    <div class="mx-auto text-left mt-4" style="max-width:560px;">
                                        <p class="small text-muted mb-2"><i class="fas fa-lightbulb text-info mr-1"></i>Ejemplos para empezar:</p>
                                        <div class="list-group">
                                            <button type="button" class="list-group-item list-group-item-action py-2 px-3 small js-sugerencia">
                                                ¿Cuánto facturé mes a mes en 2025 y cómo se comportó el IVA trasladado?
                                            </button>
                                            <button type="button" class="list-group-item list-group-item-action py-2 px-3 small js-sugerencia">
                                                Dame mis 10 principales clientes del año y guarda el análisis en Mis Reportes.
                                            </button>
                                            <button type="button" class="list-group-item list-group-item-action py-2 px-3 small js-sugerencia">
                                                ¿Qué facturas PPD siguen pendientes de cobro y cuánto suman?
                                            </button>
                                            <button type="button" class="list-group-item list-group-item-action py-2 px-3 small js-sugerencia">
                                                ¿Cómo calcula el sistema el ISAN en la Determinación de Impuestos?
                                            </button>
                                            <button type="button" class="list-group-item list-group-item-action py-2 px-3 small js-sugerencia">
                                                ¿Cuál es la diferencia entre un CFDI con método de pago PUE y PPD?
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            @else
                                @foreach($historialVista as $msg)
                                    @if($msg['rol'] === 'user')
                                        <div class="d-flex justify-content-end mb-2">
                                            <div class="chat-bubble-user">
                                                @if(!empty($msg['adjuntos']))
                                                    <div class="chat-adjuntos-bubble mb-1">
                                                        @foreach($msg['adjuntos'] as $adj)
                                                            @php
                                                                $iconoAdj = [
                                                                    'pdf'    => 'fa-file-pdf',
                                                                    'imagen' => 'fa-file-image',
                                                                    'csv'    => 'fa-file-csv',
                                                                    'xlsx'   => 'fa-file-excel',
                                                                ][$adj['tipo'] ?? ''] ?? 'fa-file';
                                                            @endphp
                                                            <span class="badge badge-light text-dark mr-1">
                                                                <i class="fas {{ $iconoAdj }}"></i>
                                                                {{ $adj['nombre'] ?? 'archivo' }}
                                                            </span>
                                                        @endforeach
                                                    </div>
                                                @endif
                                                <span class="chat-texto">{{ $msg['contenido'] }}</span>
                                            </div>
                                        </div>
                                    @else
                                        <div class="d-flex justify-content-start mb-2 flex-column align-items-start">
                                            @if(!empty($msg['herramientas']))
                                                <div class="chat-tools-badges mb-1">
                                                    @foreach($msg['herramientas'] as $h)
                                                        <span class="badge badge-light border mr-1">
                                                            @switch($h['nombre'])
                                                                @case('consultar_cfdis') <i class="fas fa-chart-bar"></i> Analizando CFDIs @break
                                                                @case('exportar_consulta') <i class="fas fa-file-excel"></i> Exportando el análisis @break
                                                                @case('buscar_en_proyecto') <i class="fas fa-search"></i> Revisando el sistema @break
                                                                @case('leer_archivo_proyecto') <i class="fas fa-code"></i> Leyendo el cálculo @break
                                                                @case('generar_reporte_datos') <i class="fas fa-file-csv"></i> Generando reporte @break
                                                                @case('generar_documento') <i class="fas fa-file-alt"></i> Generando documento @break
                                                                @default <i class="fas fa-cog"></i> {{ $h['nombre'] }}
                                                            @endswitch
                                                        </span>
                                                    @endforeach
                                                </div>
                                            @endif
                                            {{-- Sin nl2br: la burbuja usa white-space: pre-wrap y duplicaría los saltos. --}}
                                            <div class="chat-bubble-assistant"><span class="chat-texto">{{ $msg['contenido'] }}</span></div>
                                        </div>
                                    @endif
                                @endforeach
                            @endif
                        </div>

                        {{-- Indicador de escritura --}}
                        <div id="chat-typing" class="px-3 pb-1" style="display:none;">
                            <span class="badge badge-secondary">
                                <span class="typing-dot">●</span>
                                <span class="typing-dot">●</span>
                                <span class="typing-dot">●</span>
                                &nbsp;Procesando…
                            </span>
                        </div>

                        {{-- Input de mensaje --}}
                        <div class="card-footer p-2">
                            {{-- Adjuntos seleccionados (chips) --}}
                            <div id="chat-adjuntos" class="d-flex flex-wrap mb-1" style="gap:.35rem;"></div>

                            <div class="input-group">
                                <div class="input-group-prepend">
                                    <button type="button" id="btn-adjuntar" class="btn btn-outline-secondary"
                                        title="Adjuntar imagen o PDF">
                                        <i class="fas fa-paperclip"></i>
                                    </button>
                                </div>
                                <input type="text" id="chat-input" class="form-control"
                                    placeholder="Escribe tu mensaje… (Enter para enviar, o pega una imagen)"
                                    maxlength="1000" autocomplete="off">
                                <div class="input-group-append">
                                    <button type="button" id="btn-enviar" class="btn btn-primary" disabled>
                                        <i class="fas fa-paper-plane"></i>
                                    </button>
                                </div>
                            </div>

                            <input type="file" id="chat-file" accept="image/*,.pdf,.csv,.txt,.xls,.xlsx" multiple style="display:none;">

                            <div class="text-right mt-1">
                                <small class="text-muted mr-2"><i class="fas fa-paperclip"></i> Imágenes, PDF, CSV o Excel · máx. 5 MB c/u</small>
                                <small id="char-count" class="text-muted">0 / 1000</small>
                            </div>
                        </div>
                    </div>
                </div>

            </div>{{-- /row --}}
        </div>
    </div>
</div>
@endsection

@section('styles')
<style>
/*
 * Las dos burbujas comparten forma y difieren en tres señales a la vez —color del
 * borde, tono de fondo y esquina "mordida" (derecha para el usuario, izquierda para
 * el asistente)— para que se distingan de un vistazo aunque el mensaje sea largo.
 */
.chat-bubble-user,
.chat-bubble-assistant {
    padding: .6rem 1rem;
    word-break: break-word;
    font-size: .9rem;
    line-height: 1.4;
}
/*
 * Los saltos del mensaje se respetan aquí y no en la burbuja: sobre la burbuja,
 * pre-wrap también haría visible la indentación del propio template.
 */
.chat-texto {
    white-space: pre-wrap;
}
.chat-bubble-user {
    max-width: 75%;
    background: #eaf3ff;
    border: 2px solid #007bff;
    color: #123a63;
    border-radius: 1rem 1rem 0 1rem;
}
.chat-bubble-assistant {
    max-width: 85%;
    background: #fff;
    border: 1px solid #ced4da;
    color: #333;
    border-radius: 1rem 1rem 1rem 0;
}
.chat-tools-badges {
    font-size: .75rem;
    margin-left: 2px;
}
#chat-adjuntos .badge {
    font-size: .75rem;
    padding: .35rem .5rem;
    font-weight: 400;
}
.js-quitar-adj {
    font-size: 1rem;
    line-height: 1;
    color: #888;
    cursor: pointer;
}
.js-quitar-adj:hover { color: #dc3545; }
.chat-adjuntos-bubble .badge {
    font-size: .7rem;
    font-weight: 400;
    /* La burbuja del usuario ya no es azul: sin borde, el chip claro se perdería. */
    border: 1px solid #b8d4f5;
    max-width: 220px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    vertical-align: bottom;
}
.typing-dot {
    display: inline-block;
    animation: typing-blink 1s infinite;
    font-size: .6rem;
}
.typing-dot:nth-child(2) { animation-delay: .2s; }
.typing-dot:nth-child(3) { animation-delay: .4s; }
@keyframes typing-blink {
    0%, 80%, 100% { opacity: .2; }
    40% { opacity: 1; }
}
</style>
@endsection

@section('scripts')
<script>
(function () {
    'use strict';

    const $mensajes    = $('#chat-mensajes');
    const $input       = $('#chat-input');
    const $btnEnviar   = $('#btn-enviar');
    const $btnAdjuntar = $('#btn-adjuntar');
    const $file        = $('#chat-file');
    const $adjuntos    = $('#chat-adjuntos');
    const $typing      = $('#chat-typing');
    const $charCount   = $('#char-count');

    const CSRF  = $('meta[name="csrf-token"]').attr('content');
    const URL_CHAT    = '{{ route("asistente.chat.enviar") }}';
    const URL_LIMPIAR = '{{ route("asistente.chat.limpiar") }}';

    const MAX_FILES = 5;
    const MAX_SIZE  = 5 * 1024 * 1024; // 5 MB

    // Archivos pendientes de enviar en el próximo mensaje.
    let archivos = [];

    // Scroll al fondo
    function scrollBottom() {
        $mensajes.scrollTop($mensajes[0].scrollHeight);
    }
    scrollBottom();

    // Contador de caracteres + estado del botón enviar
    $input.on('input', function () {
        $charCount.text($(this).val().length + ' / 1000');
        actualizarBotonEnviar();
    });

    // Enviar con Enter
    $input.on('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            enviarMensaje();
        }
    });

    $btnEnviar.on('click', enviarMensaje);

    // ----- Adjuntos -----------------------------------------------------------
    $btnAdjuntar.on('click', function () { $file.click(); });

    $file.on('change', function () {
        agregarArchivos(this.files);
        this.value = ''; // permite volver a elegir el mismo archivo
    });

    // Pegar imágenes desde el portapapeles (ej. captura de pantalla).
    $input.on('paste', function (e) {
        const items = (e.originalEvent.clipboardData || {}).items || [];
        const nuevos = [];
        for (const it of items) {
            if (it.kind === 'file') {
                const f = it.getAsFile();
                if (f) nuevos.push(f);
            }
        }
        if (nuevos.length) {
            e.preventDefault();
            agregarArchivos(nuevos);
        }
    });

    // Quitar un adjunto
    $adjuntos.on('click', '.js-quitar-adj', function () {
        archivos.splice($(this).data('i'), 1);
        renderAdjuntos();
    });

    function agregarArchivos(fileList) {
        for (const f of Array.from(fileList)) {
            if (archivos.length >= MAX_FILES) { alert('Máximo ' + MAX_FILES + ' archivos por mensaje.'); break; }
            const okTipo = f.type.indexOf('image/') === 0 || /\.(pdf|csv|txt|xls|xlsx)$/i.test(f.name);
            if (!okTipo) { alert('Solo se permiten imágenes, PDF, CSV o Excel: ' + f.name); continue; }
            if (f.size > MAX_SIZE) { alert('El archivo supera 5 MB: ' + f.name); continue; }
            archivos.push(f);
        }
        renderAdjuntos();
    }

    // Icono FontAwesome + color según el archivo (por MIME o extensión).
    function iconoArchivo(f) {
        const n = (f.name || '').toLowerCase();
        if (f.type === 'application/pdf' || n.endsWith('.pdf')) return 'fa-file-pdf text-danger';
        if (f.type.indexOf('image/') === 0)                     return 'fa-file-image text-primary';
        if (n.endsWith('.csv') || n.endsWith('.txt'))           return 'fa-file-csv text-success';
        if (n.endsWith('.xls') || n.endsWith('.xlsx'))          return 'fa-file-excel text-success';
        return 'fa-file text-secondary';
    }

    // Icono para la burbuja del usuario, a partir del "tipo" que mandamos al vuelo.
    function iconoTipo(tipo) {
        switch (tipo) {
            case 'pdf':    return 'fa-file-pdf';
            case 'imagen': return 'fa-file-image';
            case 'csv':    return 'fa-file-csv';
            case 'xlsx':   return 'fa-file-excel';
            default:       return 'fa-file';
        }
    }

    // Clasifica el archivo en el mismo "tipo" que usa el backend para la vista.
    function tipoDeArchivo(f) {
        const n = (f.name || '').toLowerCase();
        if (f.type === 'application/pdf' || n.endsWith('.pdf')) return 'pdf';
        if (f.type.indexOf('image/') === 0)                     return 'imagen';
        if (n.endsWith('.xls') || n.endsWith('.xlsx'))          return 'xlsx';
        return 'csv';
    }

    function renderAdjuntos() {
        if (!archivos.length) {
            $adjuntos.empty();
            actualizarBotonEnviar();
            return;
        }
        let html = '';
        archivos.forEach(function (f, i) {
            html += '<span class="badge badge-light border d-inline-flex align-items-center" style="gap:.35rem;">' +
                    '<i class="fas ' + iconoArchivo(f) + '"></i>' +
                    '<span style="max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + escHtml(f.name) + '</span>' +
                    '<span class="js-quitar-adj" data-i="' + i + '" title="Quitar">&times;</span>' +
                    '</span>';
        });
        $adjuntos.html(html);
        actualizarBotonEnviar();
    }

    function actualizarBotonEnviar() {
        const hay = $input.val().trim().length > 0 || archivos.length > 0;
        $btnEnviar.prop('disabled', !hay);
    }

    // Sugerencias del panel lateral
    $('.js-sugerencia').on('click', function () {
        $input.val($(this).text().trim()).trigger('input').focus();
    });

    // Limpiar chat
    $('#btn-limpiar').on('click', function () {
        if (!confirm('¿Limpiar toda la conversación?')) return;
        $.post({ url: URL_LIMPIAR, headers: { 'X-CSRF-TOKEN': CSRF } })
            .done(function () {
                archivos = [];
                renderAdjuntos();
                $mensajes.html(
                    '<div id="chat-bienvenida" class="text-center text-muted mt-5">' +
                    '<i class="fas fa-robot fa-3x mb-3 text-primary"></i>' +
                    '<p class="lead">Conversación limpiada. ¿En qué te puedo ayudar?</p></div>'
                );
            });
    });

    // -------------------------------------------------------------------------
    function enviarMensaje() {
        const texto = $input.val().trim();
        if (!texto && archivos.length === 0) return;

        // Eliminar bienvenida
        $('#chat-bienvenida').remove();

        // Metadatos de adjuntos para la burbuja del usuario
        const adjuntosMeta = archivos.map(function (f) {
            return { nombre: f.name, tipo: tipoDeArchivo(f) };
        });

        // Mostrar burbuja del usuario
        agregarBurbuja('user', texto, [], adjuntosMeta);

        // Armar el envío (FormData por los archivos)
        const fd = new FormData();
        fd.append('mensaje', texto);
        archivos.forEach(function (f) { fd.append('archivos[]', f); });

        // Limpiar input y adjuntos
        $input.val('').trigger('input');
        archivos = [];
        renderAdjuntos();
        setUI(false);

        $.ajax({
            url: URL_CHAT,
            method: 'POST',
            data: fd,
            processData: false,
            contentType: false,
            // Accept JSON: si el turno truena con un error no controlado, Laravel
            // responde JSON con el motivo en vez de una página HTML de error.
            headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
        })
        .done(function (data) {
            if (data.error) {
                agregarBurbuja('assistant', '❌ ' + data.error, []);
            } else {
                agregarBurbuja('assistant', data.respuesta, data.herramientas || []);
            }
        })
        .fail(function (xhr) {
            agregarBurbuja('assistant', '❌ ' + mensajeDeFallo(xhr), []);
        })
        .always(function () {
            setUI(true);
        });
    }

    /**
     * Traduce un fallo del AJAX a algo accionable. El error del backend viene en
     * `error` (controlado) o en `message` (excepción de Laravel). Cuando no hay
     * cuerpo, el código HTTP dice qué pasó: 504/502 es el servidor web cortando
     * un turno que tardó de más, y status 0 es la conexión caída o abortada.
     */
    function mensajeDeFallo(xhr) {
        const cuerpo = xhr.responseJSON?.error || xhr.responseJSON?.message;
        if (cuerpo) {
            return cuerpo;
        }

        if (xhr.status === 504 || xhr.status === 502) {
            return 'La consulta tardó más de lo que permite el servidor web y se cortó (error '
                 + xhr.status + '). Prueba con un periodo más corto o una sola empresa a la vez.';
        }
        if (xhr.status === 413) {
            return 'Los archivos adjuntos exceden el tamaño permitido por el servidor.';
        }
        if (xhr.status === 419) {
            return 'La sesión expiró. Recarga la página e inténtalo de nuevo.';
        }
        if (xhr.status === 0) {
            return 'Se perdió la conexión con el servidor (o la petición se canceló). '
                 + 'Si la consulta era larga, vuelve a intentarla acotando el periodo.';
        }

        return 'Error de comunicación con el servidor (HTTP ' + xhr.status + ').';
    }

    function agregarBurbuja(rol, contenido, herramientas, adjuntos) {
        let html = '';

        if (rol === 'user') {
            let chips = '';
            if (adjuntos && adjuntos.length) {
                chips = '<div class="chat-adjuntos-bubble mb-1">';
                adjuntos.forEach(function (a) {
                    chips += '<span class="badge badge-light text-dark mr-1"><i class="fas ' + iconoTipo(a.tipo) + '"></i> ' + escHtml(a.nombre) + '</span>';
                });
                chips += '</div>';
            }
            const cuerpo = contenido ? '<span class="chat-texto">' + escHtml(contenido) + '</span>' : '';
            html = '<div class="d-flex justify-content-end mb-2">' +
                   '<div class="chat-bubble-user">' + chips + cuerpo + '</div>' +
                   '</div>';
        } else {
            let badges = '';
            if (herramientas && herramientas.length) {
                badges = '<div class="chat-tools-badges mb-1">';
                herramientas.forEach(function (h) {
                    const iconos = {
                        consultar_cfdis:       '<i class="fas fa-chart-bar"></i> Analizando CFDIs',
                        exportar_consulta:     '<i class="fas fa-file-excel"></i> Exportando el análisis',
                        buscar_en_proyecto:    '<i class="fas fa-search"></i> Revisando el sistema',
                        leer_archivo_proyecto: '<i class="fas fa-code"></i> Leyendo el cálculo',
                        generar_reporte_datos: '<i class="fas fa-file-csv"></i> Generando reporte',
                        generar_documento:     '<i class="fas fa-file-alt"></i> Generando documento',
                    };
                    const label = iconos[h.nombre] || ('<i class="fas fa-cog"></i> ' + escHtml(h.nombre));
                    badges += '<span class="badge badge-light border mr-1">' + label + '</span>';
                });
                badges += '</div>';
            }

            // Los saltos de línea los respeta el CSS de la burbuja (white-space: pre-wrap).
            const textoHtml = escHtml(contenido);
            html = '<div class="d-flex justify-content-start mb-2 flex-column align-items-start">' +
                   badges +
                   '<div class="chat-bubble-assistant"><span class="chat-texto">' + textoHtml + '</span></div>' +
                   '</div>';
        }

        $mensajes.append(html);
        scrollBottom();
    }

    function setUI(enabled) {
        $input.prop('disabled', !enabled);
        $btnAdjuntar.prop('disabled', !enabled);
        if (enabled) {
            $typing.hide();
            actualizarBotonEnviar();
            $input.focus();
        } else {
            $btnEnviar.prop('disabled', true);
            $typing.show();
            scrollBottom();
        }
    }

    function escHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

}());
</script>
@endsection

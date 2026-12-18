@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">Consulta de CFDI</h4>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item"><a href="{{ route('emitidas.report') }}">Emitidas</a></li>
                        <li class="breadcrumb-item active">Consulta CFDI</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            <div class="row">
                <!-- Formulario de búsqueda -->
                <div class="col-md-4">
                    <div class="card card-primary card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-search mr-2"></i>Búsqueda</h3>
                        </div>
                        <div class="card-body">
                            <div class="alert alert-info alert-sm py-2 px-3 mb-3">
                                <i class="fas fa-info-circle mr-1"></i>
                                Ingrese el <strong>Folio Fiscal (UUID)</strong>, o bien la <strong>Serie y Folio</strong>.
                                Se mostrarán los documentos que relaciona y los que lo relacionan.
                            </div>

                            <form id="formBusqueda">
                                @csrf
                                <div class="form-group">
                                    <label>Empresa / RFC</label>
                                    <select name="rfc" id="rfc" class="form-control select2" style="width:100%" required>
                                        <option value="">Seleccione una empresa...</option>
                                        @foreach($empresasDisponibles as $empresa)
                                            <option value="{{ $empresa->rfc }}">
                                                {{ $empresa->razonsocial }} ({{ $empresa->rfc }})
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label>Folio Fiscal (UUID) <small class="text-muted">opcional si usa Serie/Folio</small></label>
                                    <input type="text" name="uuid" id="uuid" class="form-control"
                                           placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"
                                           maxlength="36">
                                </div>

                                <div class="text-center text-muted my-2" style="font-size:.8rem;">— ó —</div>

                                <div class="row">
                                    <div class="col-6">
                                        <div class="form-group">
                                            <label>Serie</label>
                                            <input type="text" name="serie" id="serie" class="form-control"
                                                   placeholder="A" maxlength="25">
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="form-group">
                                            <label>Folio</label>
                                            <input type="text" name="folio" id="folio" class="form-control"
                                                   placeholder="1234" maxlength="40">
                                        </div>
                                    </div>
                                </div>

                                <button type="submit" class="btn btn-primary btn-block" id="btnBuscar">
                                    <i class="fas fa-search mr-1"></i> Consultar
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Resultados -->
                <div class="col-md-8" id="seccionResultados" style="display:none">
                    <div class="card card-outline card-primary" id="cardResultados">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-sitemap mr-2"></i>Red de documentos</h3>
                            <div class="card-tools">
                                <span class="badge badge-secondary" id="totalDocs"></span>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            <div id="contenedorResultados"></div>
                        </div>
                    </div>
                </div>

                <!-- Loader -->
                <div class="col-md-8" id="seccionLoader" style="display:none">
                    <div class="card">
                        <div class="card-body text-center py-5">
                            <div class="spinner-border text-primary mb-3" role="status"></div>
                            <p class="text-muted">Consultando documentos y su estado actual en el SAT...</p>
                        </div>
                    </div>
                </div>

                <!-- Error -->
                <div class="col-md-8" id="seccionError" style="display:none">
                    <div class="card card-danger card-outline">
                        <div class="card-body text-center py-4">
                            <i class="fas fa-exclamation-triangle fa-2x text-danger mb-2"></i>
                            <p class="mb-0" id="mensajeError"></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Modal visor PDF / XML --}}
<div class="modal fade" id="modalVisorCFDI" tabindex="-1" role="dialog" aria-labelledby="modalVisorLabel">
    <div class="modal-dialog modal-xl" role="document" style="max-width:92vw">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title" id="modalVisorLabel">
                    <i class="fas fa-file mr-2" id="modalIcono"></i>
                    <span id="modalTitulo">Documento</span>
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-0" id="modalCuerpo" style="min-height:75vh">
                {{-- Contenido inyectado por JS --}}
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
$(document).ready(function () {

    // Select2
    $('.select2').select2({ theme: 'bootstrap4' });

    // ----------------------------------------------------------------
    // Badge de categoría → color Bootstrap
    // ----------------------------------------------------------------
    const categoriaBadge = {
        'Factura':                 'badge-primary',
        'Anticipo':                'badge-warning',
        'Aplicacion de Anticipo':  'badge-info',
        'Notas de Credito':        'badge-secondary',
        'Complemento de Pagos':    'badge-success',
        'Sueldos':                 'badge-light',
    };

    const estadoBadge = {
        'Vigente':   'badge-success',
        'Cancelado': 'badge-danger',
    };

    const tipoBadge = {
        'I': 'badge-primary',
        'E': 'badge-secondary',
        'P': 'badge-success',
        'N': 'badge-light',
    };

    function badge(texto, mapa, defecto) {
        const cls = mapa[texto] || defecto || 'badge-secondary';
        return `<span class="badge ${cls}">${texto || '—'}</span>`;
    }

    // Estatus del proceso de cancelación que reporta el SAT
    const cancelacionBadge = {
        'En proceso':               'badge-warning',
        'Solicitud rechazada':      'badge-info',
        'Cancelado con aceptación': 'badge-danger',
        'Cancelado sin aceptación': 'badge-danger',
        'Plazo vencido':            'badge-danger',
    };

    // Estado SAT + estatus de cancelación + origen del dato
    function badgesEstado(doc) {
        const estado = doc.estado_sat || 'Vigente';
        let html = badge(estado, estadoBadge);
        if (doc.estatus_cancelacion) {
            html += ' ' + badge(doc.estatus_cancelacion, cancelacionBadge);
        }
        if (doc.estado_en_vivo) {
            if (doc.estado_boveda && doc.estado_boveda !== estado) {
                html += ` <i class="fas fa-exclamation-triangle text-warning" title="En la bóveda estaba como ${doc.estado_boveda}; el SAT reporta ${estado}"></i>`;
            }
        } else {
            html += ' <i class="fas fa-database text-muted" title="El SAT no respondió: se muestra el estado guardado en la bóveda"></i>';
        }
        return html;
    }

    // ----------------------------------------------------------------
    // Construir tarjeta de un documento
    // ----------------------------------------------------------------
    function tarjetaDoc(doc) {
        const esPrincipal = doc.es_principal;
        const borderClass = esPrincipal ? 'border-primary' : 'border-secondary';
        const headerBg    = esPrincipal ? 'bg-primary'     : 'bg-light';
        const headerText  = esPrincipal ? 'text-white'     : 'text-dark';

        const estadoSat = doc.estado_sat || 'Vigente';
        const cancelRow = doc.fecha_cancelacion
            ? `<tr><td class="text-muted">F. Cancelación</td><td>${doc.fecha_cancelacion}</td></tr>`
            : '';

        const btnPdf = doc.url_pdf
            ? `<button type="button" class="btn btn-xs btn-danger ml-2" title="Ver PDF"
                onclick="abrirVisor('${doc.url_pdf}','pdf','${doc.uuid}')"
               ><i class="fas fa-file-pdf"></i> PDF</button>`
            : '';
        const btnXml = doc.url_xml
            ? `<button type="button" class="btn btn-xs btn-success ml-1" title="Ver XML"
                onclick="abrirVisor('${doc.url_xml}','xml','${doc.uuid}')"
               ><i class="fas fa-file-code"></i> XML</button>`
            : '';

        // Acuses de cancelación (se obtienen del SAT con la FIEL la primera
        // vez y luego de la copia local):
        //  - solicitud: cuando hay una solicitud de cancelación concluida o
        //    rechazada, o el CFDI ya está cancelado.
        //  - cancelación: sólo cuando el CFDI ya está cancelado.
        // Mientras la cancelación está "En proceso" el SAT aún no publica
        // acuses: en su lugar se ofrece "Info SAT" (estatus de cancelación y
        // fecha de la solicitud, consultados en el portal).
        const esCancelado  = estadoSat.toLowerCase().startsWith('cancelado');
        const enProceso    = !esCancelado && (doc.estatus_cancelacion || '') === 'En proceso';
        const conSolicitud = esCancelado || !!doc.estatus_cancelacion;
        const btnInfoSat = enProceso && doc.url_info_sat
            ? `<button type="button" class="btn btn-xs btn-info ml-1" title="Datos del CFDI en el portal del SAT"
                onclick="abrirInfoSat('${doc.url_info_sat}','${doc.uuid}')"
               ><i class="fas fa-landmark"></i> Info SAT</button>`
            : '';
        const btnAcuseSolicitud = conSolicitud && !enProceso && doc.url_acuse_solicitud
            ? `<button type="button" class="btn btn-xs btn-warning ml-1" title="Acuse de solicitud de cancelación (SAT)"
                onclick="abrirVisor('${doc.url_acuse_solicitud}','acuse','${doc.uuid}','Acuse de solicitud de cancelación')"
               ><i class="fas fa-file-signature"></i> Acuse solicitud</button>`
            : '';
        const btnAcuseCancelacion = esCancelado && doc.url_acuse_cancelacion
            ? `<button type="button" class="btn btn-xs btn-dark ml-1" title="Acuse de cancelación (SAT)"
                onclick="abrirVisor('${doc.url_acuse_cancelacion}','acuse','${doc.uuid}','Acuse de cancelación')"
               ><i class="fas fa-file-excel"></i> Acuse cancelación</button>`
            : '';
        const btnAcuses = btnInfoSat + btnAcuseSolicitud + btnAcuseCancelacion;

        return `
        <div class="card border ${borderClass} mb-3 shadow-sm">
            <div class="card-header ${headerBg} ${headerText} py-2 d-flex justify-content-between align-items-center">
                <div>
                    ${esPrincipal ? '<i class="fas fa-star mr-1"></i>' : '<i class="fas fa-link mr-1"></i>'}
                    <strong>${doc.relacion}</strong>
                    &nbsp;${badge(doc.categoria, categoriaBadge)}
                    &nbsp;${badge(doc.tipo, tipoBadge)}
                </div>
                <div class="flex-fill text-center">
                    ${badgesEstado(doc)}
                </div>
                <div class="d-flex align-items-center">
                    ${btnPdf}
                    ${btnXml}
                    ${btnAcuses}
                </div>
            </div>
            <div class="card-body py-2 px-3">
                <div class="row">
                    <div class="col-md-6">
                        <table class="table table-sm table-borderless mb-0" style="font-size:.85rem">
                            <tr>
                                <td class="text-muted" style="width:45%">Fecha</td>
                                <td>${doc.fecha || '—'}</td>
                            </tr>
                            <tr>
                                <td class="text-muted">Serie-Folio</td>
                                <td><code>${doc.serie}-${doc.folio}</code></td>
                            </tr>
                            <tr>
                                <td class="text-muted">Folio Fiscal</td>
                                <td><code style="font-size:.75rem;word-break:break-all">${doc.uuid}</code></td>
                            </tr>
                            <tr>
                                <td class="text-muted">Receptor</td>
                                <td>${doc.receptor || '—'}</td>
                            </tr>
                            <tr>
                                <td class="text-muted">RFC</td>
                                <td>${doc.receptor_rfc || '—'}</td>
                            </tr>
                            ${cancelRow}
                        </table>
                    </div>
                    <div class="col-md-6">
                        <table class="table table-sm table-borderless mb-0" style="font-size:.85rem">
                            <tr>
                                <td class="text-muted" style="width:45%">Método Pago</td>
                                <td>${doc.metodo_pago || '—'}</td>
                            </tr>
                            <tr>
                                <td class="text-muted">Forma Pago</td>
                                <td>${doc.forma_pago || '—'}</td>
                            </tr>
                            <tr>
                                <td class="text-muted">Subtotal</td>
                                <td class="text-right">$${numFmt(doc.subtotal)}</td>
                            </tr>
                            <tr>
                                <td class="text-muted">IVA</td>
                                <td class="text-right">$${numFmt(doc.iva)}</td>
                            </tr>
                            <tr>
                                <td class="text-muted">Descuento</td>
                                <td class="text-right">$${numFmt(doc.descuento)}</td>
                            </tr>
                            <tr>
                                <td class="text-muted"><strong>Total</strong></td>
                                <td class="text-right"><strong>$${numFmt(doc.total)}</strong></td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>`;
    }

    function numFmt(n) {
        return parseFloat(n || 0).toLocaleString('es-MX', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }

    // ----------------------------------------------------------------
    // Ordenar: principal primero, luego por fecha
    // ----------------------------------------------------------------
    function ordenarDocs(docs) {
        return docs.sort((a, b) => (a.fecha || '').localeCompare(b.fecha || ''));
    }

    // ----------------------------------------------------------------
    // Submit del formulario
    // ----------------------------------------------------------------
    $('#formBusqueda').on('submit', function (e) {
        e.preventDefault();

        $('#seccionResultados, #seccionError').hide();
        $('#seccionLoader').show();

        $.ajax({
            url:  '{{ route("emitidas.consulta-cfdi.buscar") }}',
            type: 'POST',
            data: $(this).serialize(),
            success: function (data) {
                $('#seccionLoader').hide();

                if (!data.length) {
                    $('#mensajeError').text('No se encontraron documentos relacionados.');
                    $('#seccionError').show();
                    return;
                }

                const docs = ordenarDocs(data);
                const principal = docs.find(d => d.es_principal);

                let html = '';

                // Resumen rápido
                if (principal) {
                    html += `<div class="p-3 border-bottom bg-light">
                        <strong>Documento consultado:</strong>
                        ${principal.serie}-${principal.folio}
                        &nbsp;<code style="font-size:.78rem">${principal.uuid}</code>
                        &nbsp;${badge(principal.categoria, categoriaBadge)}
                        &nbsp;${badgesEstado(principal)}
                        <span class="ml-3 text-muted" style="font-size:.85rem">
                            Total de documentos en la red: <strong>${docs.length}</strong>
                        </span>
                    </div>`;
                }

                html += '<div class="p-3">';
                docs.forEach(d => { html += tarjetaDoc(d); });
                html += '</div>';

                $('#contenedorResultados').html(html);
                $('#totalDocs').text(docs.length + ' documento(s)');
                $('#seccionResultados').show();
            },
            error: function (xhr) {
                $('#seccionLoader').hide();
                let msg = 'Error al consultar.';
                if (xhr.responseJSON && xhr.responseJSON.error) {
                    msg = xhr.responseJSON.error;
                } else if (xhr.responseJSON && xhr.responseJSON.errors) {
                    msg = Object.values(xhr.responseJSON.errors).flat().join(' ');
                }
                $('#mensajeError').text(msg);
                $('#seccionError').show();
            }
        });
    });

    // Limpiar al cambiar empresa
    $('#rfc').on('change', function () {
        $('#seccionResultados, #seccionError, #seccionLoader').hide();
    });

    // ----------------------------------------------------------------
    // Visor modal PDF / XML
    // ----------------------------------------------------------------
    let acuseObjectUrl = null;

    window.abrirVisor = function(url, tipo, uuid, etiqueta) {
        const $modal  = $('#modalVisorCFDI');
        const $cuerpo = $('#modalCuerpo');
        const $titulo = $('#modalTitulo');
        const $icono  = $('#modalIcono');

        $cuerpo.html('<div class="text-center py-5"><div class="spinner-border text-primary"></div><p class="mt-2 text-muted">Cargando...</p></div>');
        $modal.modal('show');

        if (tipo === 'acuse') {
            $icono.attr('class', 'fas fa-file-signature text-warning mr-2');
            $titulo.text(etiqueta + ' — ' + uuid);
            $cuerpo.html('<div class="text-center py-5"><div class="spinner-border text-warning"></div>' +
                '<p class="mt-2 text-muted">Consultando el acuse... La primera vez se obtiene del portal del SAT y puede tardar hasta un minuto.</p></div>');
            // Se descarga con fetch (no con <embed src>) para poder mostrar el
            // mensaje de error del servidor en lugar de una página en blanco.
            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/pdf, application/json' } })
                .then(async r => {
                    const tipoContenido = r.headers.get('Content-Type') || '';
                    if (r.ok && tipoContenido.includes('application/pdf')) {
                        return r.blob();
                    }
                    let mensaje = 'HTTP ' + r.status, detalles = [];
                    try {
                        const j = await r.json();
                        mensaje  = j.error || mensaje;
                        detalles = Array.isArray(j.detalles) ? j.detalles : [];
                    } catch (e) {}
                    const err = new Error(mensaje);
                    err.detalles = detalles;
                    throw err;
                })
                .then(blob => {
                    if (acuseObjectUrl) URL.revokeObjectURL(acuseObjectUrl);
                    acuseObjectUrl = URL.createObjectURL(blob);
                    $cuerpo.html(`<embed src="${acuseObjectUrl}" type="application/pdf" width="100%" height="100%" style="min-height:75vh;display:block">`);
                })
                .catch(err => {
                    const $alerta = $('<div class="alert alert-warning m-3"><i class="fas fa-exclamation-triangle mr-1"></i></div>');
                    $alerta.append(document.createTextNode(err.message));
                    $cuerpo.empty().append($alerta);
                    // Datos del SAT disponibles aunque el acuse aún no exista
                    // (estatus de cancelación, fecha de la solicitud).
                    if (err.detalles && err.detalles.length) {
                        const $tabla = $('<table class="table table-sm table-bordered mx-3 mb-3" style="width:auto"><tbody></tbody></table>');
                        err.detalles.forEach(d => {
                            $('<tr>')
                                .append($('<th class="bg-light pr-3">').text(d.etiqueta))
                                .append($('<td>').text(d.valor))
                                .appendTo($tabla.find('tbody'));
                        });
                        $cuerpo.append($tabla);
                    }
                });
            return;
        }

        if (tipo === 'pdf') {
            $icono.attr('class', 'fas fa-file-pdf text-danger mr-2');
            $titulo.text('PDF — ' + uuid);
            // Usar embed para mejor compatibilidad con navegadores
            $cuerpo.html(`<embed src="${url}" type="application/pdf" width="100%" height="100%" style="min-height:75vh;display:block">`);
        } else {
            $icono.attr('class', 'fas fa-file-code text-success mr-2');
            $titulo.text('XML — ' + uuid);
            // Cargar XML como texto y mostrar con formato
            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => {
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    return r.text();
                })
                .then(xml => {
                    const escaped = xml
                        .replace(/&/g, '&amp;')
                        .replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;');
                    $cuerpo.html(
                        barraDescargaXml(xml, uuid) + `<div style="overflow:auto;max-height:75vh;background:#1e1e1e;padding:16px">
                            <pre style="color:#d4d4d4;font-size:.75rem;margin:0;white-space:pre-wrap;word-break:break-all">${escaped}</pre>
                        </div>`
                    );
                })
                .catch(err => {
                    $cuerpo.html(`<div class="alert alert-danger m-3"><i class="fas fa-exclamation-triangle mr-1"></i>No se pudo cargar el archivo: ${err.message}</div>`);
                });
        }
    };

    // Limpiar el visor al cerrar el modal para liberar memoria
    $('#modalVisorCFDI').on('hidden.bs.modal', function () {
        $('#modalCuerpo').html('');
        if (acuseObjectUrl) {
            URL.revokeObjectURL(acuseObjectUrl);
            acuseObjectUrl = null;
        }
    });
});
</script>
@include('partials.consulta-cfdi-info-sat')
@endsection

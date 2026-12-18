{{--
    Componente reutilizable: Modal "Red de documentos"
    ===================================================
    Uso:
        @include('components.modal-red-documentos')

    Activación desde JS:
        abrirRedDocumentos(rfc, uuid, tipo)
            rfc  → string  (ej. 'ATO0108161E1')
            uuid → string  (folio fiscal, 36 chars)
            tipo → 'emitidas' | 'recibidas'

    El componente muestra los documentos que relaciona y los que
    relacionan al UUID consultado, ordenados por fecha de emisión.
--}}

<div class="modal fade" id="modalRedDocumentos" tabindex="-1" role="dialog" aria-labelledby="modalRedDocumentosLabel">
    <div class="modal-dialog modal-xl" role="document" style="max-width:92vw">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title" id="modalRedDocumentosLabel">
                    <i class="fas fa-sitemap mr-2 text-primary"></i>
                    Red de documentos
                    <span class="badge badge-secondary ml-2" id="rdTotalDocs"></span>
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body p-0" style="min-height:400px">
                <div id="rdLoader" class="text-center py-5">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p class="text-muted mt-2">Consultando documentos...</p>
                </div>
                <div id="rdError" class="alert alert-danger m-3" style="display:none"></div>
                <div id="rdContenido" style="display:none">
                    <div id="rdResumen" class="p-3 border-bottom bg-light" style="font-size:.9rem"></div>
                    <div id="rdTarjetas" class="p-3"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    // Prevenir doble inicialización si el componente se incluye varias veces
    if (window._rdModalInit) return;
    window._rdModalInit = true;

    // -------------------------------------------------------------------------
    // Mapas de badges
    // -------------------------------------------------------------------------
    const categoriaBadge = {
        'Factura':                'badge-primary',
        'Anticipo':               'badge-warning',
        'Aplicacion de Anticipo': 'badge-info',
        'Notas de Credito':       'badge-secondary',
        'Complemento de Pagos':   'badge-success',
        'Sueldos':                'badge-light',
    };
    const estadoBadge = { 'Vigente': 'badge-success', 'Cancelado': 'badge-danger' };
    const tipoBadge   = { 'I': 'badge-primary', 'E': 'badge-secondary', 'P': 'badge-success', 'N': 'badge-light' };

    function badge(texto, mapa, def) {
        const cls = mapa[texto] || def || 'badge-secondary';
        return `<span class="badge ${cls}">${texto || '—'}</span>`;
    }

    function numFmt(n) {
        return parseFloat(n || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // -------------------------------------------------------------------------
    // Construir tarjeta de un documento
    // -------------------------------------------------------------------------
    function tarjetaDoc(doc) {
        const esPrincipal = doc.es_principal;
        const borderClass = esPrincipal ? 'border-primary'  : 'border-secondary';
        const headerBg    = esPrincipal ? 'bg-primary'      : 'bg-light';
        const headerText  = esPrincipal ? 'text-white'      : 'text-dark';
        const estadoSat   = doc.estado_sat || 'Vigente';
        const cancelRow   = doc.fecha_cancelacion
            ? `<tr><td class="text-muted">F. Cancelación</td><td>${doc.fecha_cancelacion}</td></tr>` : '';

        const btnPdf = doc.url_pdf
            ? `<a href="${doc.url_pdf}" target="_blank" class="btn btn-xs btn-danger ml-2" title="Ver PDF">
                   <i class="fas fa-file-pdf"></i> PDF
               </a>` : '';
        const btnXml = doc.url_xml
            ? `<a href="${doc.url_xml}" target="_blank" class="btn btn-xs btn-success ml-1" title="Ver XML">
                   <i class="fas fa-file-code"></i> XML
               </a>` : '';

        return `
        <div class="card border ${borderClass} mb-3 shadow-sm">
            <div class="card-header ${headerBg} ${headerText} py-2 d-flex justify-content-between align-items-center">
                <div>
                    ${esPrincipal ? '<i class="fas fa-star mr-1"></i>' : '<i class="fas fa-link mr-1"></i>'}
                    <strong>${doc.relacion}</strong>
                    &nbsp;${badge(doc.categoria, categoriaBadge)}
                    &nbsp;${badge(doc.tipo, tipoBadge)}
                </div>
                <div class="flex-fill text-center">${badge(estadoSat, estadoBadge)}</div>
                <div class="d-flex align-items-center">${btnPdf}${btnXml}</div>
            </div>
            <div class="card-body py-2 px-3">
                <div class="row">
                    <div class="col-md-6">
                        <table class="table table-sm table-borderless mb-0" style="font-size:.85rem">
                            <tr><td class="text-muted" style="width:45%">Fecha</td><td>${doc.fecha || '—'}</td></tr>
                            <tr><td class="text-muted">Serie-Folio</td><td><code>${doc.serie}-${doc.folio}</code></td></tr>
                            <tr><td class="text-muted">Folio Fiscal</td>
                                <td><code style="font-size:.75rem;word-break:break-all">${doc.uuid}</code></td></tr>
                            <tr><td class="text-muted">Contraparte</td><td>${doc.contraparte || '—'}</td></tr>
                            <tr><td class="text-muted">RFC</td><td>${doc.contraparte_rfc || '—'}</td></tr>
                            ${cancelRow}
                        </table>
                    </div>
                    <div class="col-md-6">
                        <table class="table table-sm table-borderless mb-0" style="font-size:.85rem">
                            <tr><td class="text-muted" style="width:45%">Método Pago</td><td>${doc.metodo_pago || '—'}</td></tr>
                            <tr><td class="text-muted">Forma Pago</td><td>${doc.forma_pago || '—'}</td></tr>
                            <tr><td class="text-muted">Subtotal</td>
                                <td class="text-right">$${numFmt(doc.subtotal)}</td></tr>
                            <tr><td class="text-muted">IVA</td>
                                <td class="text-right">$${numFmt(doc.iva)}</td></tr>
                            <tr><td class="text-muted">Descuento</td>
                                <td class="text-right">$${numFmt(doc.descuento)}</td></tr>
                            <tr><td class="text-muted"><strong>Total</strong></td>
                                <td class="text-right"><strong>$${numFmt(doc.total)}</strong></td></tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>`;
    }

    // -------------------------------------------------------------------------
    // Función pública: abrir el modal y cargar la red de documentos
    // -------------------------------------------------------------------------
    window.abrirRedDocumentos = function (rfc, uuid, tipo) {
        const $modal    = $('#modalRedDocumentos');
        const $loader   = $('#rdLoader');
        const $error    = $('#rdError');
        const $contenido = $('#rdContenido');
        const $resumen  = $('#rdResumen');
        const $tarjetas = $('#rdTarjetas');
        const $total    = $('#rdTotalDocs');

        // Reset estado
        $loader.show();
        $error.hide().text('');
        $contenido.hide();
        $total.text('');
        $tarjetas.html('');
        $resumen.html('');

        $modal.modal('show');

        $.ajax({
            url:  '{{ route("cfdi.red-documentos") }}',
            type: 'POST',
            data: {
                _token: $('meta[name="csrf-token"]').attr('content'),
                rfc,
                uuid,
                tipo,
            },
            success: function (docs) {
                $loader.hide();

                if (!docs.length) {
                    $error.text('No se encontraron documentos relacionados.').show();
                    return;
                }

                // Ordenar por fecha de emisión ascendente
                docs.sort((a, b) => (a.fecha || '').localeCompare(b.fecha || ''));

                const principal = docs.find(d => d.es_principal);
                if (principal) {
                    const catCls = categoriaBadge[principal.categoria] || 'badge-secondary';
                    $resumen.html(`
                        <strong>Documento consultado:</strong>
                        ${principal.serie}-${principal.folio}
                        &nbsp;<code style="font-size:.78rem">${principal.uuid}</code>
                        &nbsp;<span class="badge ${catCls}">${principal.categoria || ''}</span>
                        <span class="ml-3 text-muted" style="font-size:.85rem">
                            Total de documentos en la red: <strong>${docs.length}</strong>
                        </span>
                    `);
                }

                $tarjetas.html(docs.map(tarjetaDoc).join(''));
                $total.text(docs.length + ' doc(s)');
                $contenido.show();
            },
            error: function (xhr) {
                $loader.hide();
                let msg = 'Error al consultar.';
                if (xhr.responseJSON && xhr.responseJSON.error)   msg = xhr.responseJSON.error;
                if (xhr.responseJSON && xhr.responseJSON.errors)  msg = Object.values(xhr.responseJSON.errors).flat().join(' ');
                $error.text(msg).show();
            },
        });
    };

    // Limpiar al cerrar
    $('#modalRedDocumentos').on('hidden.bs.modal', function () {
        $('#rdLoader').show();
        $('#rdError').hide().text('');
        $('#rdContenido').hide();
        $('#rdTarjetas').html('');
        $('#rdResumen').html('');
        $('#rdTotalDocs').text('');
    });
})();
</script>

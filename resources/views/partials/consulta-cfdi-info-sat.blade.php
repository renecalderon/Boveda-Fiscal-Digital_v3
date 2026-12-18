{{--
    "Info SAT": muestra en el visor (#modalVisorCFDI) los datos del CFDI tal
    como los entrega el portal del SAT. Se usa mientras la cancelación está en
    proceso, cuando el SAT aún no publica acuses pero sí el estatus de
    cancelación y la fecha de la solicitud. Compartido por emitidas y recibidas.
--}}
<script>
(function () {
    // "2026-11-10T16:43:25(.123)" → "10/11/2026 16:43:25"
    function fecha(v) {
        const m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}:\d{2}:\d{2})/.exec(v || '');
        return m ? `${m[3]}/${m[2]}/${m[1]} ${m[4]}` : (v || '');
    }

    function esc(v) {
        return $('<div>').text(v == null ? '' : String(v)).html();
    }

    function badgeEstado(v) {
        const t = (v || '').toLowerCase();
        const cls = t.startsWith('cancelado') ? 'badge-danger' : (t === 'vigente' ? 'badge-success' : 'badge-secondary');
        return `<span class="badge ${cls}" style="font-size:.85rem">${esc(v || '—')}</span>`;
    }

    function badgeProceso(v) {
        if (!v) return '<span class="text-muted">—</span>';
        const t = v.toLowerCase();
        const cls = t.includes('proceso') ? 'badge-warning'
            : (t.includes('rechaz') ? 'badge-secondary' : 'badge-danger');
        return `<span class="badge ${cls}" style="font-size:.85rem">${esc(v)}</span>`;
    }

    // Filas etiqueta/valor; las vacías se omiten.
    function filas(lista) {
        return lista
            .filter(([, v]) => v !== '' && v != null)
            .map(([etq, v, html]) => `
                <div class="d-flex py-1 border-bottom" style="font-size:.9rem">
                    <div class="text-muted" style="min-width:210px">${esc(etq)}</div>
                    <div class="flex-fill font-weight-bold">${html ? v : esc(v)}</div>
                </div>`)
            .join('') || '<div class="text-muted small">Sin datos</div>';
    }

    function tarjeta(icono, titulo, contenido, extra) {
        return `
            <div class="card shadow-sm mb-3 ${extra || ''}">
                <div class="card-header py-2"><i class="fas ${icono} mr-2"></i><strong>${titulo}</strong></div>
                <div class="card-body py-2">${contenido}</div>
            </div>`;
    }

    function render(c) {
        const vigente = (c.estadoComprobante || '').toLowerCase() === 'vigente';
        const enProceso = (c.estatusProcesoCancelacion || '').toLowerCase().includes('proceso');

        const resumen = `
            <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 p-3 rounded bg-light border">
                <div>
                    <div class="text-muted small">Folio Fiscal</div>
                    <div class="text-monospace font-weight-bold">${esc((c.uuid || "").toUpperCase())}</div>
                </div>
                <div class="text-center">
                    <div class="text-muted small">Estado del Comprobante</div>
                    ${badgeEstado(c.estadoComprobante)}
                </div>
                <div class="text-center">
                    <div class="text-muted small">Proceso de Cancelación</div>
                    ${badgeProceso(c.estatusProcesoCancelacion)}
                </div>
                <div class="text-right">
                    <div class="text-muted small">Total</div>
                    <div class="h5 mb-0">${esc(c.total)}</div>
                </div>
            </div>`;

        const aviso = vigente && enProceso
            ? `<div class="alert alert-warning py-2"><i class="fas fa-hourglass-half mr-1"></i>
                   La cancelación está en proceso: el SAT entrega los acuses hasta que concluye.
               </div>`
            : '';

        const cancelacion = tarjeta('fa-ban', 'Cancelación', filas([
            ['Estatus de cancelación', c.estatusCancelacion],
            ['Estatus de proceso', c.estatusProcesoCancelacion ? badgeProceso(c.estatusProcesoCancelacion) : '', true],
            ['Fecha de solicitud', fecha(c.fechaSolicitudCancelacion)],
            // Mientras sigue Vigente el portal repite aquí la fecha de solicitud.
            ['Fecha de cancelación', vigente ? '' : fecha(c.fechaDeCancelacion)],
            ['Motivo', c.motivoCancelacion],
            ['Folio de sustitución', c.folioSustitucion],
        ]), 'border-warning');

        const emisor = tarjeta('fa-building', 'Emisor', filas([
            ['RFC', c.rfcEmisor],
            ['Nombre o Razón Social', c.nombreEmisor],
        ]));
        const receptor = tarjeta('fa-user-tie', 'Receptor', filas([
            ['RFC', c.rfcReceptor],
            ['Nombre o Razón Social', c.nombreReceptor],
            ['RFC a cuenta de terceros', c.rfcACuentaTerceros],
        ]));
        const comprobante = tarjeta('fa-file-invoice', 'Comprobante', filas([
            ['Efecto del comprobante', c.efectoComprobante],
            ['Fecha de emisión', fecha(c.fechaEmision)],
            ['Fecha de certificación', fecha(c.fechaCertificacion)],
            ['PAC que certificó', c.pacCertifico],
        ]));

        return `
            <div class="p-3">
                ${resumen}
                ${aviso}
                <div class="row">
                    <div class="col-lg-6">${cancelacion}${comprobante}</div>
                    <div class="col-lg-6">${emisor}${receptor}</div>
                </div>
            </div>`;
    }

    window.abrirInfoSat = function (url, uuid) {
        const $cuerpo = $('#modalCuerpo');
        $('#modalIcono').attr('class', 'fas fa-landmark text-info mr-2');
        $('#modalTitulo').text('Info SAT — ' + uuid);
        $cuerpo.html('<div class="text-center py-5"><div class="spinner-border text-info"></div>' +
            '<p class="mt-2 text-muted">Consultando el CFDI en el portal del SAT... puede tardar hasta un minuto.</p></div>');
        $('#modalVisorCFDI').modal('show');

        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(async r => {
                let j = {};
                try { j = await r.json(); } catch (e) {}
                if (!r.ok || !j.campos) throw new Error(j.error || ('HTTP ' + r.status));
                return j.campos;
            })
            .then(campos => $cuerpo.html(render(campos)))
            .catch(err => {
                const $alerta = $('<div class="alert alert-warning m-3"><i class="fas fa-exclamation-triangle mr-1"></i></div>');
                $alerta.append(document.createTextNode(err.message));
                $cuerpo.empty().append($alerta);
            });
    };
})();
</script>

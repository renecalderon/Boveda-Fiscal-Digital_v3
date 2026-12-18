{{-- Estilos compartidos por el aviso de entrada y el detalle del historial,
     para que los dos se vean como la misma cosa. --}}
<style>
    .novedades-dialog {
        max-width: 900px;
    }

    /* El aviso entra desde arriba y creciendo: se nota que apareció algo, sin
       que llegue a molestar. */
    .novedades-dialog .modal-content {
        border: 0;
        border-radius: .5rem;
        overflow: hidden;
        box-shadow: 0 1rem 3rem rgba(0, 0, 0, .35);
        animation: novedades-entrada .28s cubic-bezier(.2, .8, .3, 1);
    }

    @keyframes novedades-entrada {
        from { opacity: 0; transform: translateY(-18px) scale(.97); }
        to   { opacity: 1; transform: translateY(0) scale(1); }
    }

    @media (prefers-reduced-motion: reduce) {
        .novedades-dialog .modal-content {
            animation: none;
        }
    }

    /* Encabezado a color, con el tono de la importancia. */
    .novedades-encabezado {
        border: 0;
        padding: 1.25rem 1.5rem;
        align-items: flex-start;
    }

    .novedades-encabezado .novedades-etiqueta {
        display: inline-flex;
        align-items: center;
        gap: .4rem;
        font-size: .75rem;
        font-weight: 700;
        letter-spacing: .08em;
        text-transform: uppercase;
        opacity: .9;
    }

    .novedades-encabezado .novedades-titulo {
        font-size: 1.5rem;
        font-weight: 600;
        line-height: 1.25;
        margin: .35rem 0 .25rem;
    }

    .novedades-encabezado .novedades-meta {
        font-size: .8125rem;
        opacity: .85;
    }

    .novedades-encabezado .novedades-icono {
        font-size: 2rem;
        opacity: .35;
        margin-left: 1rem;
    }

    /* La X hereda el color del encabezado en vez del negro de Bootstrap. */
    .novedades-encabezado .close {
        color: inherit;
        opacity: .7;
        text-shadow: none;
        font-size: 1.75rem;
        line-height: 1;
    }

    .novedades-encabezado .close:hover {
        opacity: 1;
        color: inherit;
    }

    .novedades-body {
        max-height: 58vh;
        overflow-y: auto;
        padding: 1.5rem;
        font-size: .95rem;
    }

    .novedades-body .lead {
        font-size: 1.05rem;
        color: #495057;
    }

    .novedades-contenido img {
        max-width: 100%;
        height: auto;
        border-radius: .25rem;
        border: 1px solid #e9ecef;
        margin: .75rem 0;
    }

    .novedades-contenido table {
        width: 100%;
        margin-bottom: 1rem;
    }

    .novedades-contenido table th,
    .novedades-contenido table td {
        border: 1px solid #dee2e6;
        padding: .4rem;
    }

    /* Puntos de avance cuando hay varias novedades. */
    .novedades-puntos {
        display: inline-flex;
        gap: .35rem;
        vertical-align: middle;
    }

    .novedades-punto {
        width: .5rem;
        height: .5rem;
        border-radius: 50%;
        background: #ced4da;
        transition: background .2s, transform .2s;
    }

    .novedades-punto.activo {
        background: #6c757d;
        transform: scale(1.25);
    }

    @media (max-width: 767.98px) {
        .novedades-dialog {
            margin: .5rem;
        }

        .novedades-body {
            max-height: 68vh;
            padding: 1rem;
        }

        .novedades-encabezado {
            padding: 1rem;
        }

        .novedades-encabezado .novedades-titulo {
            font-size: 1.25rem;
        }

        .novedades-encabezado .novedades-icono {
            display: none;
        }
    }
</style>

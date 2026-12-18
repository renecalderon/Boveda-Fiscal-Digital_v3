@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2 align-items-center">
                <div class="col-sm-7">
                    <h4 class="m-0 text-dark">Bienvenido a Bóveda Fiscal Digital</h4>
                    <small class="text-muted">
                        <i class="fas fa-shield-alt mr-1"></i>
                        Su centro de control para el cumplimiento fiscal: concilie sus CFDI contra el SAT,
                        anticipe contingencias y tenga listos sus impuestos antes de declarar.
                    </small>
                </div>
                <div class="col-sm-5">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Inicio</a></li>
                        <li class="breadcrumb-item active">Dashboard</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">
            {{-- Hero --}}
            <div class="home-hero shadow-sm mb-4">
                <div class="home-hero__icon">
                    <i class="fas fa-bullseye"></i>
                </div>
                <div class="home-hero__body">
                    <h5 class="mb-1">¿Qué resuelve este sistema?</h5>
                    <p class="mb-0">
                        Diseñado para contadores y gerentes administrativos, <b>Bóveda Fiscal Digital</b> centraliza
                        todos sus CFDI emitidos y recibidos, los concilia automáticamente contra la Metadata del SAT.
                        Así detecta facturas con complementos de pago pendientes y
                        riesgos fiscales <i>antes</i> de que se conviertan en una observación de la autoridad, y estima
                        sus impuestos (IVA e ISR) con la información ya validada.
                    </p>
                </div>
            </div>

            <div class="row">
                {{-- Emitidas --}}
                <div class="col-md-6 col-lg-4 mb-4">
                    <div class="module-card module-card--success h-100">
                        <div class="module-card__head">
                            <span class="module-card__icon"><i class="fas fa-file-upload"></i></span>
                            <h5 class="module-card__title">Emitidas</h5>
                        </div>
                        <div class="module-card__body">
                            <p class="text-muted">
                                Controle todo lo que su empresa factura. Concilie sus CFDI emitidos contra el SAT y
                                su ERP, detecte folios faltantes y mantenga al día sus complementos de pago.
                            </p>
                            <ul class="module-card__list">
                                <li><b>Reporte Emitidas:</b> consolidado descargable de sus CFDI por periodo y empresa.</li>
                                <li><b>Consulta de CFDI:</b> localice un comprobante por UUID o serie-folio y vea su red de documentos y estatus de cancelación.</li>
                                <li><b>Complementos de Pago:</b> seguimiento de los REP que debe emitir por sus facturas PPD.</li>
                                <li><b>Análisis PPD:</b> identifica facturas a plazos sin complemento y su cartera por cobrar.</li>
                                <li><b>Análisis de Ingresos:</b> IVA trasladado, IVA neto a enterar e ingreso real cobrado.</li>
                                <li><b>Análisis de Nómina:</b> revise sus recibos de nómina y descargue los XML en lote.</li>
                            </ul>
                        </div>
                        <div class="module-card__foot">
                            <a href="{{ route('emitidas.report') }}" class="btn btn-sm btn-success btn-block">
                                Ir al módulo <i class="fas fa-arrow-right ml-1"></i>
                            </a>
                        </div>
                    </div>
                </div>

                {{-- Refacturaciones --}}
                <div class="col-md-6 col-lg-4 mb-4">
                    <div class="module-card module-card--primary h-100">
                        <div class="module-card__head">
                            <span class="module-card__icon"><i class="fas fa-sync-alt"></i></span>
                            <h5 class="module-card__title">Refacturaciones</h5>
                        </div>
                        <div class="module-card__body">
                            <p class="text-muted">
                                Detecte los CFDI que emitió para sustituir a un comprobante previo
                                (tipo de relación 04) y confirme que la refacturación se hizo bien:
                                el comprobante sustituido debe estar cancelado en el SAT, de lo contrario
                                el ingreso queda duplicado.
                            </p>
                            <ul class="module-card__list">
                                <li><b>Detección automática</b> de sustituciones (tipo relación 04) en el periodo, excluyendo nómina.</li>
                                <li><b>Validación contra el SAT:</b> alerta cuando el CFDI sustituido sigue <i>vigente</i> (ingreso duplicado).</li>
                                <li><b>Visor por comprobante:</b> PDF, XML y red de documentos (REP) del sustituto y del sustituido.</li>
                                <li><b>Exportación a Excel</b> del detalle completo de refacturaciones.</li>
                            </ul>
                        </div>
                        <div class="module-card__foot">
                            <a href="{{ route('refacturaciones-emitidas.report') }}" class="btn btn-sm btn-primary btn-block" style="background:#6f42c1; border-color:#6f42c1">
                                Ir al módulo <i class="fas fa-arrow-right ml-1"></i>
                            </a>
                        </div>
                    </div>
                </div>

                {{-- Recibidas --}}
                <div class="col-md-6 col-lg-4 mb-4">
                    <div class="module-card module-card--warning h-100">
                        <div class="module-card__head">
                            <span class="module-card__icon"><i class="fas fa-file-download"></i></span>
                            <h5 class="module-card__title">Recibidas</h5>
                        </div>
                        <div class="module-card__body">
                            <p class="text-muted">
                                Vigile lo que le facturan sus proveedores. Asegure la deducibilidad de sus gastos,
                                controle las retenciones y evite pagar a quien no ha timbrado su complemento de pago.
                            </p>
                            <ul class="module-card__list">
                                <li><b>Reporte Recibidas:</b> consolidado descargable de los CFDI recibidos por periodo y empresa.</li>
                                <li><b>Consulta de CFDI:</b> verifique un comprobante de proveedor, su red de documentos y estatus.</li>
                                <li><b>Análisis de Retenciones:</b> total de operaciones, proveedores y retenciones de IVA/ISR efectuadas.</li>
                                <li><b>Retenciones Consolidadas:</b> base lista para sus declaraciones y constancias.</li>
                                <li><b>Complementos de Pago:</b> confirme que sus proveedores timbraron el REP de lo que ya pagó.</li>
                                <li><b>PPD Pendientes Corp.:</b> alertas de facturas a plazos sin complemento, saldo insoluto y antigüedad crítica.</li>
                            </ul>
                        </div>
                        <div class="module-card__foot">
                            <a href="{{ route('recibidas.report') }}" class="btn btn-sm btn-warning btn-block">
                                Ir al módulo <i class="fas fa-arrow-right ml-1"></i>
                            </a>
                        </div>
                    </div>
                </div>

                {{-- Auditoría Fiscal --}}
                <div class="col-md-6 col-lg-4 mb-4">
                    <div class="module-card module-card--danger h-100">
                        <div class="module-card__head">
                            <span class="module-card__icon"><i class="fas fa-shield-alt"></i></span>
                            <h5 class="module-card__title">Auditoría Fiscal</h5>
                        </div>
                        <div class="module-card__body">
                            <p class="text-muted">
                                Anticípese a la autoridad. Una revisión preventiva que simula su carga fiscal del
                                periodo y le marca los focos rojos antes de presentar la declaración.
                            </p>
                            <ul class="module-card__list">
                                <li><b>Validación contra listas 69 y 69-B</b> del SAT (EFOS/EDOS) para proteger la deducibilidad.</li>
                                <li><b>Simulación de IVA e ISR</b> estimados del periodo con base en sus comprobantes.</li>
                                <li><b>Conciliación de complementos de pago</b> y detección de PPD sin REP.</li>
                                <li><b>Acciones priorizadas:</b> lista de pendientes ordenados por nivel de riesgo.</li>
                            </ul>
                        </div>
                        <div class="module-card__foot">
                            <a href="{{ route('analisis-fiscal.report') }}" class="btn btn-sm btn-danger btn-block">
                                Ir al módulo <i class="fas fa-arrow-right ml-1"></i>
                            </a>
                        </div>
                    </div>
                </div>

                {{-- Contabilidad Electrónica --}}
                <div class="col-md-6 col-lg-4 mb-4">
                    <div class="module-card module-card--info h-100">
                        <div class="module-card__head">
                            <span class="module-card__icon"><i class="fas fa-file-contract"></i></span>
                            <h5 class="module-card__title">Contabilidad Electrónica</h5>
                        </div>
                        <div class="module-card__body">
                            <p class="text-muted">
                                Valide su catálogo de cuentas y su balanza antes de enviarlos al SAT, y evite
                                rechazos por inconsistencias en los archivos XML.
                            </p>
                            <ul class="module-card__list">
                                <li><b>Catálogo vs Balanza:</b> verifica que cada cuenta de la balanza exista en el catálogo y su código agrupador.</li>
                                <li><b>Incidencias clasificadas</b> por severidad (críticas y medias) con su recomendación de corrección.</li>
                                <li><b>Control de saldos:</b> revisión de saldos iniciales/finales y variaciones del periodo.</li>
                            </ul>
                        </div>
                        <div class="module-card__foot">
                            <a href="{{ route('contabilidad-electronica.report') }}" class="btn btn-sm btn-info btn-block">
                                Ir al módulo <i class="fas fa-arrow-right ml-1"></i>
                            </a>
                        </div>
                    </div>
                </div>

                {{-- Asistente CFDI --}}
                <div class="col-md-6 col-lg-4 mb-4">
                    <div class="module-card module-card--secondary h-100">
                        <div class="module-card__head">
                            <span class="module-card__icon"><i class="fas fa-robot"></i></span>
                            <h5 class="module-card__title">Asistente CFDI</h5>
                        </div>
                        <div class="module-card__body">
                            <p class="text-muted">
                                Resuelva sus dudas fiscales en lenguaje natural y deje que el asistente genere
                                reportes y analice sus documentos mientras usted continúa con otras tareas.
                            </p>
                            <ul class="module-card__list">
                                <li><b>Dudas fiscales</b> de México (CFDI, ISR, IVA, retenciones, complementos de pago) con información vigente.</li>
                                <li><b>Generación de reportes y documentos</b> a la medida que quedan en <b>Mis Reportes</b>.</li>
                                <li><b>Análisis de archivos</b> que usted adjunte (imágenes, PDF, CSV o Excel), como una revisión del SAT.</li>
                                <li><b>Guía sobre los módulos</b> de la plataforma con respuestas conversacionales.</li>
                            </ul>
                        </div>
                        <div class="module-card__foot">
                            <a href="{{ route('asistente.chat') }}" class="btn btn-sm btn-secondary btn-block">
                                Abrir asistente <i class="fas fa-arrow-right ml-1"></i>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('features')
<style>
    /* Hero */
    .home-hero {
        display: flex;
        align-items: center;
        gap: 1.25rem;
        padding: 1.5rem;
        border-radius: .75rem;
        color: #fff;
        background: linear-gradient(135deg, #4e73df 0%, #224abe 100%);
    }
    .home-hero__icon {
        flex: 0 0 auto;
        width: 56px;
        height: 56px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.6rem;
        border-radius: 50%;
        background: rgba(255, 255, 255, .18);
    }
    .home-hero__body p { color: rgba(255, 255, 255, .9); }

    /* Tarjetas de módulo */
    .module-card {
        position: relative;
        display: flex;
        flex-direction: column;
        background: #fff;
        border: 1px solid #e9ecef;
        border-radius: .75rem;
        overflow: hidden;
        transition: transform .2s ease, box-shadow .2s ease;
    }
    .module-card::before {
        content: "";
        position: absolute;
        top: 0; left: 0; right: 0;
        height: 4px;
        background: var(--accent, #6c757d);
    }
    .module-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 .75rem 1.5rem rgba(0, 0, 0, .12);
    }

    .module-card__head {
        display: flex;
        align-items: center;
        gap: .75rem;
        padding: 1.1rem 1.25rem .5rem;
    }
    .module-card__icon {
        flex: 0 0 auto;
        width: 46px;
        height: 46px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
        border-radius: 12px;
        color: var(--accent, #6c757d);
        background: var(--accent-soft, rgba(108, 117, 125, .12));
    }
    .module-card__title {
        margin: 0;
        font-weight: 600;
        color: #2d3748;
    }

    .module-card__body { padding: .25rem 1.25rem 1rem; }

    .module-card__list {
        list-style: none;
        margin: 0;
        padding: 0;
    }
    .module-card__list li {
        position: relative;
        padding: .3rem 0 .3rem 1.6rem;
        font-size: .9rem;
        line-height: 1.4;
        color: #4a5568;
    }
    .module-card__list li::before {
        content: "\f058"; /* check-circle */
        font-family: "Font Awesome 5 Free";
        font-weight: 900;
        position: absolute;
        left: 0;
        top: .35rem;
        color: var(--accent, #6c757d);
    }

    .module-card__foot {
        margin-top: auto;
        padding: 0 1.25rem 1.25rem;
    }

    /* Acentos por módulo */
    .module-card--success   { --accent: #28a745; --accent-soft: rgba(40, 167, 69, .12); }
    .module-card--primary   { --accent: #6f42c1; --accent-soft: rgba(111, 66, 193, .12); }
    .module-card--warning   { --accent: #ffc107; --accent-soft: rgba(255, 193, 7, .15); }
    .module-card--danger    { --accent: #dc3545; --accent-soft: rgba(220, 53, 69, .12); }
    .module-card--info      { --accent: #17a2b8; --accent-soft: rgba(23, 162, 184, .12); }
    .module-card--secondary { --accent: #6c757d; --accent-soft: rgba(108, 117, 125, .12); }
</style>
@endsection

@section('scripts')
<script>
$(function () {
    $('[data-toggle="tooltip"]').tooltip();
});
</script>
@endsection

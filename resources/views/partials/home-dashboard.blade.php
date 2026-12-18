@section('features')
<style>
    /* ── Estado de empresa ─────────────────────────────────────────────── */
    .empresa-card           { border-radius: 8px; transition: box-shadow .2s; }
    .empresa-card:hover     { box-shadow: 0 4px 16px rgba(0,0,0,.12); }
    .estado-ok              { border-left: 5px solid #28a745; }
    .estado-warn            { border-left: 5px solid #ffc107; }
    .estado-alert           { border-left: 5px solid #dc3545; }

    /* ── Mini barra de conciliación ────────────────────────────────────── */
    .conc-bar-wrap  { height: 10px; background:#e9ecef; border-radius: 999px; overflow:hidden; }
    .conc-bar       { height: 10px; border-radius: 999px; transition: width .6s; }

    /* ── Badge de tipo ─────────────────────────────────────────────────── */
    .tipo-badge     { font-size: 0.85rem; padding: 3px 10px; border-radius: 999px; font-weight: 700; }
    .tipo-emit      { background: #d4edda; color: #155724; }
    .tipo-rec       { background: #d4edda; color: #155724; }

    /* ── Icono estado ──────────────────────────────────────────────────── */
    .icono-estado-ok    { color: #28a745; }
    .icono-estado-warn  { color: #ffc107; }
    .icono-estado-alert { color: #dc3545; }

    /* ── Banner global ─────────────────────────────────────────────────── */
    .banner-alerta  { border-radius: 8px; }
</style>
@endsection

<div class="row mb-3">
    <div class="col-12">
        @if($totalAlertas > 0)
            <div class="alert alert-danger banner-alerta d-flex align-items-center mb-2 shadow-sm">
                <i class="fas fa-exclamation-circle fa-2x mr-3"></i>
                <div>
                    <strong>¡Atención!</strong>
                    {{ $totalAlertas }} empresa{{ $totalAlertas > 1 ? 's' : '' }}
                    presenta{{ $totalAlertas > 1 ? 'n' : '' }} discrepancias importantes
                    entre XMLs y Metadata SAT en el período actual.
                    Revisa las tarjetas marcadas en rojo antes de generar reportes.
                </div>
            </div>
        @endif
        @if($totalWarns > 0)
            <div class="alert alert-warning banner-alerta d-flex align-items-center mb-0 shadow-sm">
                <i class="fas fa-exclamation-triangle fa-2x mr-3"></i>
                <div>
                    <strong>Aviso:</strong>
                    {{ $totalWarns }} empresa{{ $totalWarns > 1 ? 's' : '' }}
                    tiene{{ $totalWarns > 1 ? 'n' : '' }} diferencias menores (≤ 5%)
                    entre XMLs y Metadata SAT.
                </div>
            </div>
        @endif
        @if($totalAlertas === 0 && $totalWarns === 0)
            <div class="alert alert-success banner-alerta d-flex align-items-center mb-0 shadow-sm">
                <i class="fas fa-check-circle fa-2x mr-3"></i>
                <div>
                    <strong>Todo en orden.</strong>
                    Todas tus empresas tienen XMLs y Metadata SAT alineados para el período actual.
                </div>
            </div>
        @endif
    </div>
</div>

<div class="card card-outline card-primary collapsed-card mb-4 shadow-sm">
    <div class="card-header">
        <h3 class="card-title">
            <i class="fas fa-building mr-2"></i>
            Conciliación SAT por Empresa
            @if($totalAlertas > 0)
                <span class="badge badge-danger ml-2">{{ $totalAlertas }} alerta{{ $totalAlertas > 1 ? 's' : '' }}</span>
            @elseif($totalWarns > 0)
                <span class="badge badge-warning ml-2">{{ $totalWarns }} aviso{{ $totalWarns > 1 ? 's' : '' }}</span>
            @else
                <span class="badge badge-success ml-2">OK</span>
            @endif
            <small class="text-muted ml-2" style="font-size:0.78rem; font-weight:400">
                {{ count($resumenEmpresas) }} empresa{{ count($resumenEmpresas) !== 1 ? 's' : '' }} · período {{ $fi }} al {{ $ff }}
            </small>
        </h3>
        <div class="card-tools">
            <button type="button" class="btn btn-tool" data-card-widget="collapse">
                <i class="fas fa-plus"></i>
            </button>
        </div>
    </div>
    <div class="card-body" style="display: none;">

        <div class="row mb-3">
            <div class="col-12">
                <small class="text-muted">
                    <span class="mr-3"><i class="fas fa-circle icono-estado-ok mr-1"></i>Sin diferencias</span>
                    <span class="mr-3"><i class="fas fa-circle icono-estado-warn mr-1"></i>Diferencia ≤ 5%</span>
                    <span class="mr-3"><i class="fas fa-circle icono-estado-alert mr-1"></i>Diferencia > 5%</span>
                    <span class="text-muted">
                        <i class="fas fa-info-circle mr-1"></i>
                        Comparación basada en conteo de documentos.
                        <a href="#" data-toggle="tooltip" title="Si XML ≠ Metadata en cantidad, puede haber documentos sin metadata o viceversa. Usa 'Ver detalle' para el análisis exacto por UUID.">¿Cómo se calcula?</a>
                    </span>
                </small>
            </div>
        </div>

        @php
            $colorBar = fn($estado) => match($estado) { 'ok' => '#28a745', 'warn' => '#ffc107', default => '#dc3545' };
            $icono    = fn($estado) => match($estado) { 'ok' => 'fa-check-circle icono-estado-ok', 'warn' => 'fa-exclamation-triangle icono-estado-warn', default => 'fa-times-circle icono-estado-alert' };
            $pctBar   = fn($xml, $meta) => $xml == 0 && $meta == 0 ? 100 : (max($xml,$meta) > 0 ? round(min($xml,$meta)/max($xml,$meta)*100) : 100);
        @endphp

        <div class="row">
            @forelse($resumenEmpresas as $emp)
                @php
                    $cardClass = 'estado-' . $emp['estadoGeneral'];
                    $pctEmit   = $pctBar($emp['xmlEmit'],  $emp['metaEmit']);
                    $pctRec    = $pctBar($emp['xmlRec'],   $emp['metaRec']);
                @endphp
                <div class="col-xl-4 col-lg-6 col-md-6 mb-3">
                    <div class="card empresa-card {{ $cardClass }} shadow-sm h-100 mb-0">
                        <div class="card-body pb-2">
                            <div class="d-flex justify-content-between align-items-start">
                                <div style="max-width:80%">
                                    <div class="font-weight-bold" style="font-size:0.9rem; line-height:1.2">
                                        {{ $emp['razonsocial'] }}
                                    </div>
                                </div>
                                <i class="fas {{ $icono($emp['estadoGeneral']) }} fa-lg mt-1"></i>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-2" style="font-size:0.75rem">
                                <span class="text-muted">{{ $emp['rfc'] }}</span>
                                <span class="text-muted" data-toggle="tooltip"
                                      title="Fecha del CFDI más reciente del período (XML o Metadata)">
                                    <i class="far fa-clock mr-1"></i>Último CFDI -
                                    Emitido <strong>{{ $emp['ultimoEmit']?->format('d/m/Y') ?? '—' }}</strong>
                                    Recibido <strong>{{ $emp['ultimoRec']?->format('d/m/Y') ?? '—' }}</strong>
                                </span>
                            </div>

                            <div class="mb-2">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="tipo-badge tipo-emit">
                                        <i class="fas fa-file-invoice mr-1"></i>EMITIDAS
                                    </span>
                                    <span style="font-size:0.75rem">
                                        @if($emp['diffEmit'] > 0)
                                            <span class="text-{{ $emp['estadoEmit'] === 'alert' ? 'danger' : 'warning' }} font-weight-bold">
                                                <i class="fas fa-exclamation-triangle mr-1"></i>
                                                Dif: {{ number_format($emp['diffEmit']) }}
                                            </span>
                                        @else
                                            <span class="text-success"><i class="fas fa-check mr-1"></i>OK</span>
                                        @endif
                                    </span>
                                </div>
                                <div class="d-flex justify-content-between mb-1" style="color:#555">
                                    <span><i class="fas fa-file-code mr-1 text-primary"></i>XML: <strong>{{ number_format($emp['xmlEmit']) }}</strong></span>
                                    <span><i class="fas fa-database mr-1" style="color:#6f42c1"></i>Metadata: <strong>{{ number_format($emp['metaEmit']) }}</strong></span>
                                    <span class="text-muted">{{ $pctEmit }}%</span>
                                </div>
                                <div class="conc-bar-wrap">
                                    <div class="conc-bar" style="width:{{ $pctEmit }}%; background:{{ $colorBar($emp['estadoEmit']) }}"></div>
                                </div>
                            </div>

                            <div class="mb-2">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="tipo-badge tipo-rec">
                                        <i class="fas fa-file-import mr-1"></i>RECIBIDAS
                                    </span>
                                    <span style="font-size:0.75rem">
                                        @if($emp['diffRec'] > 0)
                                            <span class="text-{{ $emp['estadoRec'] === 'alert' ? 'danger' : 'warning' }} font-weight-bold">
                                                <i class="fas fa-exclamation-triangle mr-1"></i>
                                                Dif: {{ number_format($emp['diffRec']) }}
                                            </span>
                                        @else
                                            <span class="text-success"><i class="fas fa-check mr-1"></i>OK</span>
                                        @endif
                                    </span>
                                </div>
                                <div class="d-flex justify-content-between mb-1" style="color:#555">
                                    <span><i class="fas fa-file-code mr-1 text-primary"></i>XML: <strong>{{ number_format($emp['xmlRec']) }}</strong></span>
                                    <span><i class="fas fa-database mr-1" style="color:#6f42c1"></i>Metadata: <strong>{{ number_format($emp['metaRec']) }}</strong></span>
                                    <span class="text-muted">{{ $pctRec }}%</span>
                                </div>
                                <div class="conc-bar-wrap">
                                    <div class="conc-bar" style="width:{{ $pctRec }}%; background:{{ $colorBar($emp['estadoRec']) }}"></div>
                                </div>
                            </div>
                        </div>

                        @can('conciliacion-sat')
                        <div class="card-footer py-1 px-3 bg-transparent border-top-0 text-right">
                            <form action="{{ route('conciliacion-sat.dashboard') }}" method="POST" class="d-inline">
                                @csrf
                                <input type="hidden" name="rfc"           value="{{ $emp['rfc'] }}">
                                <input type="hidden" name="fecha_inicial" value="{{ $fi }}">
                                <input type="hidden" name="fecha_final"   value="{{ $ff }}">
                                <input type="hidden" name="tipo"          value="ambas">
                                <button type="submit" class="btn btn-xs btn-outline-primary" style="font-size:0.75rem; padding:2px 10px">
                                    <i class="fas fa-search-plus mr-1"></i>Ver detalle
                                </button>
                            </form>
                        </div>
                        @endcan
                    </div>
                </div>
            @empty
                <div class="col-12">
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle mr-1"></i>
                        No tienes empresas asignadas. Contacta al administrador.
                    </div>
                </div>
            @endforelse
        </div>
    </div>
</div>

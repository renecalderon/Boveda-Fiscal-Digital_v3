@extends('layouts.app')

@section('features')
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/chart.js/Chart.min.css') }}">
    <style>
        .kpi-card .info-box-number { font-size: 1.2rem; }
        .kpi-label { font-size:.72rem; font-weight:600; text-transform:uppercase; letter-spacing:.05em; }
    </style>
@endsection

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-7">
                    <h4 class="m-0 text-dark">
                        <i class="fas fa-chart-bar text-info mr-2"></i>Dashboard Nómina — {{ $nombreEmpresa }}
                    </h4>
                    <small class="text-muted">
                        RFC: <strong>{{ strtoupper($filtros['rfc']) }}</strong> &nbsp;|&nbsp;
                        Periodo ({{ $periodo['tipo'] }}): <strong>{{ $periodo['inicial'] }}</strong> al <strong>{{ $periodo['final'] }}</strong>
                        @if(!empty($filtros['tipo_nomina'])) &nbsp;|&nbsp; Tipo: <strong>{{ $filtros['tipo_nomina'] == 'O' ? 'Ordinaria' : 'Extraordinaria' }}</strong> @endif
                        @if(!empty($filtros['estado_sat'])) &nbsp;|&nbsp; Estado: <strong>{{ $filtros['estado_sat'] }}</strong> @endif
                        @foreach(['tipo_percepcion' => 'Tipo percepción', 'concepto_percepcion' => 'Concepto percepción', 'tipo_deduccion' => 'Tipo deducción', 'concepto_deduccion' => 'Concepto deducción'] as $clave => $etiqueta)
                            @if(!empty($filtros[$clave])) &nbsp;|&nbsp; {{ $etiqueta }}: <strong>{{ $filtros[$clave] }}</strong> @endif
                        @endforeach
                    </small>
                </div>
                <div class="col-sm-5 text-right">
                    <a href="{{ route('analisis-nomina.report') }}" class="btn btn-sm btn-default">
                        <i class="fas fa-arrow-left mr-1"></i>Nueva Consulta
                    </a>
                    <form action="{{ route('analisis-nomina.tabla') }}" method="POST" style="display:inline">
                        @csrf
                        @foreach($filtros as $k => $v)
                            @if(!empty($v)) <input type="hidden" name="{{ $k }}" value="{{ $v }}"> @endif
                        @endforeach
                        <button class="btn btn-sm btn-primary ml-1">
                            <i class="fas fa-table mr-1"></i>Ver Tabla
                        </button>
                    </form>
                    <form action="{{ route('analisis-nomina.excel') }}" method="POST" style="display:inline">
                        @csrf
                        @foreach($filtros as $k => $v)
                            @if(!empty($v)) <input type="hidden" name="{{ $k }}" value="{{ $v }}"> @endif
                        @endforeach
                        <button class="btn btn-sm btn-success ml-1">
                            <i class="fas fa-file-excel mr-1"></i>Excel
                        </button>
                    </form>
                    <form action="{{ route('analisis-nomina.zip') }}" method="POST" style="display:inline" data-zip-form>
                        @csrf
                        <input type="hidden" name="tipo" value="xml">
                        @foreach($filtros as $k => $v)
                            @if(!empty($v)) <input type="hidden" name="{{ $k }}" value="{{ $v }}"> @endif
                        @endforeach
                        <button class="btn btn-sm btn-secondary ml-1" title="Descargar todos los XML del periodo en ZIP">
                            <i class="fas fa-file-code mr-1"></i>ZIP XML
                        </button>
                    </form>
                    <form action="{{ route('analisis-nomina.zip') }}" method="POST" style="display:inline" data-zip-form>
                        @csrf
                        <input type="hidden" name="tipo" value="pdf">
                        @foreach($filtros as $k => $v)
                            @if(!empty($v)) <input type="hidden" name="{{ $k }}" value="{{ $v }}"> @endif
                        @endforeach
                        <button class="btn btn-sm btn-danger ml-1" title="Descargar todos los PDF del periodo en ZIP">
                            <i class="fas fa-file-pdf mr-1"></i>ZIP PDF
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">

            {{-- KPIs --}}
            <div class="row">
                <div class="col-md-2 col-sm-4">
                    <div class="info-box shadow-sm kpi-card">
                        <span class="info-box-icon bg-primary"><i class="fas fa-file-invoice"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text kpi-label">Total Recibos</span>
                            <span class="info-box-number">{{ number_format($kpis['total']) }}</span>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-4">
                    <div class="info-box shadow-sm kpi-card">
                        <span class="info-box-icon bg-success"><i class="fas fa-check-circle"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text kpi-label">Vigentes</span>
                            <span class="info-box-number">{{ number_format($kpis['vigentes']) }}</span>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-4">
                    <div class="info-box shadow-sm kpi-card">
                        <span class="info-box-icon bg-danger"><i class="fas fa-times-circle"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text kpi-label">Cancelados</span>
                            <span class="info-box-number">{{ number_format($kpis['cancelados']) }}</span>
                            @if($kpis['total'] > 0)
                                <span class="progress-description">{{ number_format($kpis['cancelados']/$kpis['total']*100, 1) }}%</span>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-4">
                    <div class="info-box shadow-sm kpi-card">
                        <span class="info-box-icon bg-warning"><i class="fas fa-users"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text kpi-label">Empleados</span>
                            <span class="info-box-number">{{ number_format($kpis['empleados_unicos']) }}</span>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-4">
                    <div class="info-box shadow-sm kpi-card">
                        <span class="info-box-icon bg-info"><i class="fas fa-money-bill-wave"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text kpi-label">Total Neto</span>
                            <span class="info-box-number" style="font-size:.95rem">
                                ${{ number_format($kpis['total_neto'], 0) }}
                            </span>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-4">
                    <div class="info-box shadow-sm kpi-card">
                        <span class="info-box-icon bg-secondary"><i class="fas fa-percentage"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text kpi-label">ISR Retenido</span>
                            <span class="info-box-number" style="font-size:.95rem">
                                ${{ number_format($kpis['total_isr'], 0) }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- KPIs secundarios --}}
            <div class="row">
                <div class="col-md-4">
                    <div class="card card-body bg-light py-2 px-3">
                        <div class="d-flex justify-content-between">
                            <span class="small text-muted">Total Percepciones</span>
                            <span class="font-weight-bold text-success">
                                ${{ number_format($kpis['total_percepciones'], 2) }}
                            </span>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card card-body bg-light py-2 px-3">
                        <div class="d-flex justify-content-between">
                            <span class="small text-muted">Total Deducciones</span>
                            <span class="font-weight-bold text-danger">
                                ${{ number_format($kpis['total_deducciones'], 2) }}
                            </span>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card card-body bg-light py-2 px-3">
                        <div class="d-flex justify-content-between">
                            <span class="small text-muted">Subsidio Empleo Entregado</span>
                            <span class="font-weight-bold text-info">
                                ${{ number_format($kpis['total_subsidio'], 2) }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Gráfica 1: Nómina por Mes --}}
            <div class="row mt-3">
                <div class="col-md-8">
                    <div class="card shadow-sm">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-chart-bar text-primary mr-2"></i>Nómina por Mes</h3>
                        </div>
                        <div class="card-body">
                            <canvas id="chart-por-mes" height="120"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card shadow-sm">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-chart-pie text-warning mr-2"></i>Por Departamento</h3>
                        </div>
                        <div class="card-body d-flex justify-content-center">
                            <canvas id="chart-por-depto" height="200"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Gráfica 2: Top empleados --}}
            @if(count($topEmpleados) > 0)
            <div class="row">
                <div class="col-md-12">
                    <div class="card shadow-sm">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-trophy text-warning mr-2"></i>Top 10 Empleados por Neto</h3>
                        </div>
                        <div class="card-body">
                            <canvas id="chart-top-empleados" height="60"></canvas>
                        </div>
                    </div>
                </div>
            </div>
            @endif

            {{-- Alertas / inconsistencias --}}
            @if($kpis['con_alertas'] > 0)
            <div class="row">
                <div class="col-md-12">
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle mr-2"></i>
                        Se detectaron <strong>{{ $kpis['con_alertas'] }}</strong> recibos con posibles inconsistencias (CURP inválida, deducciones > percepciones, etc.).
                        Use <strong>Ver Tabla</strong> para revisar el detalle de cada registro.
                    </div>
                </div>
            </div>
            @endif

        </div>
    </div>
</div>

{{-- Modal: procesando descarga ZIP --}}
<div class="modal fade" id="modalZipProcesando" tabindex="-1" role="dialog"
     data-backdrop="static" data-keyboard="false" aria-labelledby="modalZipLabel">
    <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-body text-center py-4">
                <div class="spinner-border text-primary mb-3" role="status" style="width:3rem;height:3rem">
                    <span class="sr-only">Procesando…</span>
                </div>
                <h6 class="mb-1" id="modalZipLabel">Generando archivo ZIP</h6>
                <p class="text-muted small mb-0" id="modalZipSubtexto">
                    Recolectando archivos del periodo, por favor espere…
                </p>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script src="{{ asset('adminlte/plugins/chart.js/Chart.bundle.min.js') }}"></script>
<script>
(function () {
    'use strict';

    const CHART_COLORS = {
        perc  : 'rgba(40,167,69,.8)',
        ded   : 'rgba(220,53,69,.8)',
        neto  : 'rgba(0,123,255,.8)',
        isr   : 'rgba(255,193,7,.8)',
    };

    // === Chart 1: Por mes ===
    const porMes = @json($porMes);
    const mesesLabels = porMes.map(m => m.mes);

    new Chart(document.getElementById('chart-por-mes'), {
        type: 'bar',
        data: {
            labels: mesesLabels,
            datasets: [
                {
                    label: 'Percepciones',
                    data: porMes.map(m => m.percepciones),
                    backgroundColor: CHART_COLORS.perc,
                },
                {
                    label: 'Deducciones',
                    data: porMes.map(m => m.deducciones),
                    backgroundColor: CHART_COLORS.ded,
                },
                {
                    label: 'Neto',
                    data: porMes.map(m => m.neto),
                    backgroundColor: CHART_COLORS.neto,
                },
            ],
        },
        options: {
            responsive: true,
            scales: {
                yAxes: [{
                    ticks: {
                        callback: v => '$' + new Intl.NumberFormat('es-MX').format(v),
                    },
                }],
            },
            tooltips: {
                callbacks: {
                    label: function (ti, data) {
                        const val = data.datasets[ti.datasetIndex].data[ti.index];
                        return data.datasets[ti.datasetIndex].label + ': $' + new Intl.NumberFormat('es-MX', {minimumFractionDigits:2}).format(val);
                    },
                },
            },
        },
    });

    // === Chart 2: Por departamento (doughnut) ===
    const porDepto = @json($porDepto);
    const deptoPalette = [
        'rgba(0,123,255,.8)','rgba(40,167,69,.8)','rgba(255,193,7,.8)',
        'rgba(220,53,69,.8)','rgba(23,162,184,.8)','rgba(108,117,125,.8)',
        'rgba(255,133,27,.8)','rgba(111,66,193,.8)',
    ];

    new Chart(document.getElementById('chart-por-depto'), {
        type: 'doughnut',
        data: {
            labels: porDepto.map(d => d.departamento || 'Sin depto.'),
            datasets: [{
                data: porDepto.map(d => d.neto),
                backgroundColor: deptoPalette.slice(0, porDepto.length),
            }],
        },
        options: {
            responsive: true,
            legend: { position: 'bottom', labels: { fontSize: 10 } },
            tooltips: {
                callbacks: {
                    label: function (ti, data) {
                        const val = data.datasets[0].data[ti.index];
                        return (data.labels[ti.index] || '') + ': $' + new Intl.NumberFormat('es-MX', {minimumFractionDigits:2}).format(val);
                    },
                },
            },
        },
    });

    // === Chart 3: Top empleados (horizontal bar) ===
    @if(count($topEmpleados) > 0)
    const topEmps = @json($topEmpleados);

    new Chart(document.getElementById('chart-top-empleados'), {
        type: 'horizontalBar',
        data: {
            labels: topEmps.map(e => e.nombre),
            datasets: [{
                label: 'Neto acumulado',
                data: topEmps.map(e => e.neto),
                backgroundColor: CHART_COLORS.neto,
            }],
        },
        options: {
            responsive: true,
            scales: {
                xAxes: [{
                    ticks: {
                        callback: v => '$' + new Intl.NumberFormat('es-MX').format(v),
                    },
                }],
            },
            tooltips: {
                callbacks: {
                    label: function (ti, data) {
                        const val = data.datasets[0].data[ti.index];
                        return 'Neto: $' + new Intl.NumberFormat('es-MX', {minimumFractionDigits:2}).format(val);
                    },
                },
            },
        },
    });
    @endif

}());

// ─────────────────────────────────────────────
// Descarga ZIP con modal de progreso (cookie polling)
// ─────────────────────────────────────────────
(function () {
    'use strict';

    /**
     * Obtiene el valor de una cookie por nombre.
     */
    function getCookie(name) {
        const match = document.cookie.match(new RegExp('(?:^|;)\\s*' + name + '=([^;]*)'));
        return match ? decodeURIComponent(match[1]) : null;
    }

    /**
     * Inicia polling cada 500ms esperando la cookie `nomina_zip_listo`.
     * Cuando aparece la elimina y cierra el modal.
     */
    function esperarDescarga() {
        const timer = setInterval(function () {
            if (getCookie('nomina_zip_listo')) {
                // Eliminar la cookie
                document.cookie = 'nomina_zip_listo=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT';
                clearInterval(timer);
                $('#modalZipProcesando').modal('hide');
            }
        }, 500);

        // Salvaguarda: cerrar modal tras 5 min si algo falla
        setTimeout(function () {
            clearInterval(timer);
            if ($('#modalZipProcesando').hasClass('show')) {
                $('#modalZipProcesando').modal('hide');
            }
        }, 300000);
    }

    // Interceptar los formularios ZIP
    document.querySelectorAll('form[data-zip-form]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            const tipo = form.querySelector('input[name="tipo"]').value.toUpperCase();
            document.getElementById('modalZipSubtexto').textContent =
                'Recolectando archivos ' + tipo + ' del periodo, por favor espere…';
            $('#modalZipProcesando').modal('show');
            esperarDescarga();
        });
    });
}());
</script>
@endsection

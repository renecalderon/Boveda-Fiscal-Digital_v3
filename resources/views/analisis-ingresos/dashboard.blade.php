@extends('layouts.app')

@section('features')
<link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
<style>
    .kpi-footer { font-size: 0.75rem; }
    .table-analisis th, .table-analisis td { font-size: 0.82rem; white-space: nowrap; }
    .section-title { font-size: 0.7rem; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; color: #6c757d; padding: 0.5rem 0.75rem; background: #f8f9fa; border-top: 1px solid #dee2e6; }
    .pct-bar { height: 6px; background: #007bff; border-radius: 3px; }
    #tabla-detalle-cat th, #tabla-detalle-cat td { font-size: 0.8rem; white-space: nowrap; }
    .btn-ver-cat.activo { background-color: #007bff !important; color: #fff !important; border-color: #007bff !important; }
</style>
@endsection

@section('content')
@php
    $MESES = ['01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril','05'=>'Mayo','06'=>'Junio',
              '07'=>'Julio','08'=>'Agosto','09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre'];
    $factTotal = $resumen['fact_total'];
    $ivaTotal  = $resumen['iva_16'] + $resumen['iva_0'];
    $neto      = $resumen['fact_total'] - $resumen['nc_total'];
@endphp

<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-7">
                    <h4 class="m-0 text-dark">Análisis de Ingresos &mdash; {{ $rfc }}</h4>
                    <small class="text-muted">{{ $fecha_inicial }} al {{ $fecha_final }} &bull; {{ $resumen['total_docs'] }} documentos procesados</small>
                </div>
                <div class="col-sm-5 text-right">
                    <a href="{{ route('analisis-ingresos.report') }}" class="btn btn-sm btn-default mr-1">
                        <i class="fas fa-arrow-left mr-1"></i>Nuevo Análisis
                    </a>
                    @php
                        // Mismo criterio que generateExcel(): total_docs es el conteo del periodo.
                        $enBackground = \App\Services\AnalisisIngresosReporteService::requiereBackground($resumen['total_docs']);
                    @endphp
                    <form action="{{ route('analisis-ingresos.excel') }}" method="POST" class="d-inline"
                          @if($enBackground) target="_blank" @endif>
                        @csrf
                        <input type="hidden" name="rfc"           value="{{ $rfc }}">
                        <input type="hidden" name="fecha_inicial" value="{{ $fecha_inicial }}">
                        <input type="hidden" name="fecha_final"   value="{{ $fecha_final }}">
                        <button type="submit" class="btn btn-sm btn-success"
                                title="{{ $enBackground
                                    ? 'El análisis abarca ' . number_format($resumen['total_docs']) . ' comprobantes: se genera en segundo plano y Mis Reportes se abre en una pestaña nueva'
                                    : 'Descarga inmediata' }}">
                            <i class="fas {{ $enBackground ? 'fa-clock' : 'fa-file-excel' }} mr-1"></i>
                            Exportar Excel{{ $enBackground ? ' (en segundo plano)' : '' }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">

            {{-- ================================================================ --}}
            {{-- SECCIÓN 1: KPI CARDS                                             --}}
            {{-- ================================================================ --}}
            <div class="row">
                {{-- Facturas Vigentes --}}
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-info">
                        <div class="inner">
                            <h3>{{ number_format($factTotal, 0, '.', ',') }}</h3>
                            <p>Facturación Vigente <span class="badge badge-light">{{ $resumen['fact_count'] }} docs</span></p>
                        </div>
                        <div class="icon"><i class="fas fa-file-invoice-dollar"></i></div>
                        <div class="small-box-footer kpi-footer">
                            Subtotal: ${{ number_format($resumen['fact_subtotal'], 0, '.', ',') }}
                        </div>
                    </div>
                </div>
                {{-- IVA Total --}}
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-purple" style="background-color:#6f42c1!important">
                        <div class="inner">
                            <h3>{{ number_format($ivaTotal, 0, '.', ',') }}</h3>
                            <p>IVA Trasladado <span class="badge badge-light">16%+0%</span></p>
                        </div>
                        <div class="icon"><i class="fas fa-percentage"></i></div>
                        <div class="small-box-footer kpi-footer">
                            16%: ${{ number_format($resumen['iva_16'], 0, '.', ',') }} &bull;
                            0%: ${{ number_format($resumen['iva_0'], 0, '.', ',') }}
                        </div>
                    </div>
                </div>
                {{-- Notas de Crédito --}}
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-warning">
                        <div class="inner">
                            <h3>{{ number_format($resumen['nc_total'], 0, '.', ',') }}</h3>
                            <p>Notas de Crédito <span class="badge badge-light">{{ $resumen['nc_count'] }} docs</span></p>
                        </div>
                        <div class="icon"><i class="fas fa-file-minus"></i></div>
                        <div class="small-box-footer kpi-footer">
                            Neto (Fact − NC): ${{ number_format($neto, 0, '.', ',') }}
                        </div>
                    </div>
                </div>
                {{-- Cobrado via Complemento --}}
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-success">
                        <div class="inner">
                            <h3>{{ number_format($resumen['cobrado_p'], 0, '.', ',') }}</h3>
                            <p>Cobrado (Comp. de Pago)</p>
                        </div>
                        <div class="icon"><i class="fas fa-hand-holding-usd"></i></div>
                        <div class="small-box-footer kpi-footer">
                            Cancelados: {{ $resumen['can_count'] }} docs (${{ number_format($resumen['can_total'], 0, '.', ',') }})
                        </div>
                    </div>
                </div>
            </div>

            {{-- ================================================================ --}}
            {{-- SECCIÓN 2: DESGLOSE POR TIPO + CUADRO DE IMPUESTOS              --}}
            {{-- ================================================================ --}}
            <div class="row">
                {{-- Desglose por tipo de CFDI --}}
                <div class="col-lg-8">
                    <div class="card card-primary card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-th-list mr-1"></i>Desglose por Tipo de CFDI</h3>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered table-analisis mb-0">
                                    <thead class="thead-dark">
                                        <tr>
                                            <th rowspan="2">Categoría</th>
                                            <th colspan="4" class="text-center text-success">Vigentes</th>
                                            <th colspan="2" class="text-center text-danger">Cancelados</th>
                                            <th colspan="2" class="text-center text-warning">Retenciones</th>
                                            <th rowspan="2" class="text-center">Acc.</th>
                                        </tr>
                                        <tr>
                                            <th class="text-right">#</th>
                                            <th class="text-right">Subtotal</th>
                                            <th class="text-right">IVA</th>
                                            <th class="text-right">Total</th>
                                            <th class="text-right">#</th>
                                            <th class="text-right">Total</th>
                                            <th class="text-right">ISR Ret</th>
                                            <th class="text-right">IVA Ret</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($porCategoria as $cat => $d)
                                        <tr>
                                            <td><strong>{{ $cat }}</strong></td>
                                            <td class="text-right">{{ $d['vig_count'] ?: '' }}</td>
                                            <td class="text-right">{{ $d['vig_subtotal'] ? number_format($d['vig_subtotal'], 2) : '' }}</td>
                                            <td class="text-right">{{ $d['vig_iva']      ? number_format($d['vig_iva'],      2) : '' }}</td>
                                            <td class="text-right"><strong>{{ $d['vig_total'] ? number_format($d['vig_total'], 2) : '' }}</strong></td>
                                            <td class="text-right text-danger">{{ $d['can_count'] ?: '' }}</td>
                                            <td class="text-right text-danger">{{ $d['can_total'] ? number_format($d['can_total'], 2) : '' }}</td>
                                            <td class="text-right text-warning">{{ $d['isr_ret'] ? number_format($d['isr_ret'], 2) : '' }}</td>
                                            <td class="text-right text-warning">{{ $d['iva_ret'] ? number_format($d['iva_ret'], 2) : '' }}</td>
                                            <td class="text-center" style="white-space:nowrap">
                                                @if($d['vig_count'] || $d['can_count'])
                                                @php $esNomina = in_array($cat, ['Sueldos', 'Asimilados']); @endphp
                                                @if(!$esNomina || auth()->user()->can('analisis-ingresos-nomina'))
                                                <button type="button"
                                                    class="btn btn-xs btn-outline-primary btn-ver-cat mr-1"
                                                    data-cat="{{ $cat }}"
                                                    title="Ver: {{ $cat }}">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                @endif
                                                @if($esNomina)
                                                    @can('analisis-ingresos-nomina')
                                                    <form class="d-inline" action="{{ route('analisis-ingresos.excel-categoria') }}" method="POST">
                                                        @csrf
                                                        <input type="hidden" name="rfc"           value="{{ $rfc }}">
                                                        <input type="hidden" name="fecha_inicial" value="{{ $fecha_inicial }}">
                                                        <input type="hidden" name="fecha_final"   value="{{ $fecha_final }}">
                                                        <input type="hidden" name="categoria"     value="{{ $cat }}">
                                                        <button type="submit" class="btn btn-xs btn-success" title="Excel: {{ $cat }}">
                                                            <i class="fas fa-file-excel"></i>
                                                        </button>
                                                    </form>
                                                    @endcan
                                                @else
                                                <form class="d-inline" action="{{ route('analisis-ingresos.excel-categoria') }}" method="POST">
                                                    @csrf
                                                    <input type="hidden" name="rfc"           value="{{ $rfc }}">
                                                    <input type="hidden" name="fecha_inicial" value="{{ $fecha_inicial }}">
                                                    <input type="hidden" name="fecha_final"   value="{{ $fecha_final }}">
                                                    <input type="hidden" name="categoria"     value="{{ $cat }}">
                                                    <button type="submit" class="btn btn-xs btn-success" title="Excel: {{ $cat }}">
                                                        <i class="fas fa-file-excel"></i>
                                                    </button>
                                                </form>
                                                @endif
                                                @endif
                                            </td>
                                        </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot class="thead-light">
                                        <tr>
                                            <th>TOTAL</th>
                                            <th class="text-right">{{ array_sum(array_column($porCategoria, 'vig_count')) }}</th>
                                            <th class="text-right">{{ number_format(array_sum(array_column($porCategoria, 'vig_subtotal')), 2) }}</th>
                                            <th class="text-right">{{ number_format(array_sum(array_column($porCategoria, 'vig_iva')), 2) }}</th>
                                            <th class="text-right">{{ number_format(array_sum(array_column($porCategoria, 'vig_total')), 2) }}</th>
                                            <th class="text-right text-danger">{{ array_sum(array_column($porCategoria, 'can_count')) }}</th>
                                            <th class="text-right text-danger">{{ number_format(array_sum(array_column($porCategoria, 'can_total')), 2) }}</th>
                                            <th class="text-right text-warning">{{ number_format(array_sum(array_column($porCategoria, 'isr_ret')), 2) }}</th>
                                            <th class="text-right text-warning">{{ number_format(array_sum(array_column($porCategoria, 'iva_ret')), 2) }}</th>
                                            <th></th>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                        <div class="card-footer text-muted" style="font-size:0.75rem">
                            * El total de Complemento de Pagos refleja la suma de importes pagados (@ImpPagado) de los documentos relacionados.<br>
                            * <strong>Cancelados</strong> incluye únicamente los CFDIs cuya <strong>fecha de cancelación</strong> cae dentro del periodo consultado; los cancelados fuera del periodo no se contabilizan aquí.
                        </div>
                    </div>
                </div>

                {{-- Cuadro de Impuestos --}}
                <div class="col-lg-4">
                    <div class="card card-secondary card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-receipt mr-1"></i>Cuadro de Impuestos</h3>
                        </div>
                        <div class="card-body p-0">
                            <table class="table table-sm table-bordered mb-0">
                                <tbody>
                                    <tr class="section-title"><td colspan="2">IVA TRASLADADO (cobrado a clientes)</td></tr>
                                    <tr>
                                        <td>IVA al 16%</td>
                                        <td class="text-right"><strong>${{ number_format($resumen['iva_16'], 2) }}</strong></td>
                                    </tr>
                                    <tr>
                                        <td>IVA al 0%</td>
                                        <td class="text-right">${{ number_format($resumen['iva_0'], 2) }}</td>
                                    </tr>
                                    <tr class="table-info">
                                        <td><strong>Total IVA Trasladado</strong></td>
                                        <td class="text-right"><strong>${{ number_format($ivaTotal, 2) }}</strong></td>
                                    </tr>

                                    <tr class="section-title"><td colspan="2">RETENCIONES (te retuvieron tus clientes)</td></tr>
                                    <tr>
                                        <td>ISR Retenido</td>
                                        <td class="text-right text-warning">${{ number_format($resumen['isr_ret'], 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td>IVA Retenido</td>
                                        <td class="text-right text-warning">${{ number_format($resumen['iva_ret'], 2) }}</td>
                                    </tr>

                                    <tr class="section-title"><td colspan="2">RESULTADO ESTIMADO</td></tr>
                                    <tr class="table-success">
                                        <td><strong>IVA Neto a Enterar</strong> <small class="text-muted">(16% − IVA Ret)</small></td>
                                        <td class="text-right"><strong>${{ number_format($resumen['iva_16'] - $resumen['iva_ret'], 2) }}</strong></td>
                                    </tr>

                                    <tr class="section-title"><td colspan="2">BASE GRAVABLE (Facturas vigentes)</td></tr>
                                    <tr>
                                        <td>Subtotal (base ISR)</td>
                                        <td class="text-right">${{ number_format($resumen['fact_subtotal'], 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td>Total facturado</td>
                                        <td class="text-right">${{ number_format($resumen['fact_total'], 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td>(-) Notas de crédito</td>
                                        <td class="text-right text-danger">-${{ number_format($resumen['nc_total'], 2) }}</td>
                                    </tr>
                                    <tr class="table-primary">
                                        <td><strong>Ingreso Neto (Fact − NC)</strong></td>
                                        <td class="text-right"><strong>${{ number_format($neto, 2) }}</strong></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="card-footer text-muted" style="font-size:0.72rem">
                            * Estimaciones sobre base devengado (no flujo de caja). Para régimen de base efectivo, considere sólo los ingresos cobrados.
                        </div>
                    </div>
                </div>
            </div>

            {{-- ================================================================ --}}
            {{-- DETALLE DINÁMICO POR CATEGORÍA (DataTable)                       --}}
            {{-- ================================================================ --}}
            <div class="row d-none" id="row-detalle-cat">
                <div class="col-12">
                    <div class="card card-primary card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-table mr-1"></i>
                                Detalle: <span id="detalle-cat-titulo">...</span>
                            </h3>
                            <div class="card-tools">
                                <button type="button" id="btn-cerrar-detalle" class="btn btn-tool" title="Cerrar">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            {{-- Overlay de carga: el detalle son ~80 columnas y llega por AJAX --}}
                            <div id="detalle-cat-cargando" class="d-none text-center py-5">
                                <div class="spinner-border text-primary" style="width:2.5rem;height:2.5rem" role="status">
                                    <span class="sr-only">Cargando...</span>
                                </div>
                                <p class="text-muted mt-3 mb-0">
                                    Cargando el detalle de <strong id="detalle-cat-cargando-cat"></strong>...
                                </p>
                                <p class="text-muted small mb-0">Puede tardar unos segundos en periodos amplios.</p>
                            </div>
                            <div class="table-responsive" id="detalle-cat-tabla-wrap">
                                <table id="tabla-detalle-cat" class="table table-sm table-bordered table-hover mb-0" style="width:100%">
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ================================================================ --}}
            {{-- SECCIÓN 3: PUE/PPD + FORMA DE PAGO                              --}}
            {{-- ================================================================ --}}
            <div class="row">
                {{-- PUE vs PPD --}}
                <div class="col-md-5">
                    <div class="card card-info card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-exchange-alt mr-1"></i>Método de Pago (Facturas vigentes)</h3>
                        </div>
                        <div class="card-body p-0">
                            <table class="table table-sm table-bordered mb-0">
                                <thead class="thead-dark">
                                    <tr>
                                        <th>Método</th>
                                        <th class="text-right">Docs</th>
                                        <th class="text-right">Total</th>
                                        <th class="text-right">%</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($porMetodoPago as $met => $d)
                                    @php
                                        $pct = $factTotal > 0 ? round($d['total'] / $factTotal * 100, 1) : 0;
                                        $label = $met === 'PUE' ? 'PUE – Una sola exhibición' : ($met === 'PPD' ? 'PPD – Parcialidades/diferido' : $met);
                                        $badge = $met === 'PUE' ? 'badge-success' : ($met === 'PPD' ? 'badge-warning' : 'badge-secondary');
                                    @endphp
                                    <tr>
                                        <td><span class="badge {{ $badge }}">{{ $met }}</span> {{ $label }}</td>
                                        <td class="text-right">{{ $d['count'] }}</td>
                                        <td class="text-right">${{ number_format($d['total'], 2) }}</td>
                                        <td class="text-right">{{ $pct }}%</td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="card-footer text-muted" style="font-size:0.75rem">
                            PUE = cobrado al emitir. PPD = cobro pendiente registrado via Complemento de Pago.
                            Total cobrado via Comp. Pago: <strong>${{ number_format($resumen['cobrado_p'], 2) }}</strong><br>
                            * Los conteos incluyen <strong>Anticipos</strong> (tipo I). Para ver solo Facturas por separado, consulte la tabla "Desglose por Tipo de CFDI".
                        </div>
                    </div>
                </div>

                {{-- Forma de Pago Consolidada --}}
                <div class="col-md-7">
                    <div class="card card-info card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-money-bill-wave mr-1"></i>Forma de Pago — Anticipos, Facturas PUE y Complementos de Pago vigentes</h3>
                        </div>
                        <div class="card-body p-0">
                            @if(empty($porFormaPagoConsolidado))
                                <p class="p-3 text-muted mb-0">No hay documentos en el periodo.</p>
                            @else
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered mb-0">
                                    <thead class="thead-dark">
                                        <tr>
                                            <th>Clave</th>
                                            <th>Descripción</th>
                                            <th class="text-right">Docs</th>
                                            <th class="text-right">Total</th>
                                            <th class="text-right">%</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @php $totalConsolidado = array_sum(array_column($porFormaPagoConsolidado, 'total')); @endphp
                                        @foreach($porFormaPagoConsolidado as $codigo => $d)
                                        @php $pct = $totalConsolidado > 0 ? round($d['total'] / $totalConsolidado * 100, 1) : 0; @endphp
                                        <tr>
                                            <td><span class="badge badge-secondary">{{ $codigo }}</span></td>
                                            <td>{{ $d['nombre'] }}</td>
                                            <td class="text-right">{{ $d['count'] }}</td>
                                            <td class="text-right">${{ number_format($d['total'], 2) }}</td>
                                            <td class="text-right">
                                                {{ $pct }}%
                                                <div class="pct-bar mt-1" style="width:{{ min($pct, 100) }}%"></div>
                                            </td>
                                        </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot class="thead-light">
                                        <tr>
                                            <th colspan="2">Total</th>
                                            <th class="text-right">{{ array_sum(array_column($porFormaPagoConsolidado, 'count')) }}</th>
                                            <th class="text-right">${{ number_format($totalConsolidado, 2) }}</th>
                                            <th class="text-right">100%</th>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                            @endif
                        </div>
                        <div class="card-footer text-muted" style="font-size:0.75rem">
                            * Incluye: <strong>Anticipos</strong>, <strong>Facturas PUE</strong> (una sola exhibición) y <strong>Complementos de Pago</strong> vigentes.
                        </div>
                    </div>
                </div>
            </div>

            {{-- ================================================================ --}}
            {{-- SECCIÓN 4: CANCELADOS EN EL PERIODO (emitidos en periodos anteriores) --}}
            {{-- ================================================================ --}}
            <div class="row">
                <div class="col-12">
                    <div class="card card-danger card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-ban mr-1"></i>
                                Cancelados en el periodo — emitidos en periodos anteriores
                                @if($canceladosPeriodo['total_count'] > 0)
                                    <span class="badge badge-danger ml-2">{{ $canceladosPeriodo['total_count'] }} docs</span>
                                @endif
                            </h3>
                        </div>

                        @if($canceladosPeriodo['total_count'] === 0)
                            <div class="card-body">
                                <p class="text-muted mb-0"><i class="fas fa-check-circle text-success mr-1"></i>No se encontraron documentos de periodos anteriores cancelados en este periodo.</p>
                            </div>
                        @else
                            {{-- Resumen por categoría --}}
                            <div class="card-body p-0">
                                <div class="row no-gutters">
                                    <div class="col-md-5 border-right">
                                        <div class="table-responsive">
                                        <table class="table table-sm table-bordered table-analisis mb-0">
                                            <thead class="thead-dark">
                                                <tr>
                                                    <th>Categoría</th>
                                                    <th class="text-right">Docs</th>
                                                    <th class="text-right">Subtotal</th>
                                                    <th class="text-right">IVA</th>
                                                    <th class="text-right">Total</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($canceladosPeriodo['por_categoria'] as $cat => $d)
                                                <tr>
                                                    <td><strong>{{ $cat }}</strong></td>
                                                    <td class="text-right text-danger">{{ $d['count'] }}</td>
                                                    <td class="text-right text-danger">${{ number_format($d['subtotal'], 2) }}</td>
                                                    <td class="text-right text-danger">${{ number_format($d['iva'], 2) }}</td>
                                                    <td class="text-right text-danger">${{ number_format($d['total'], 2) }}</td>
                                                </tr>
                                                @endforeach
                                            </tbody>
                                            <tfoot class="thead-light">
                                                <tr>
                                                    <th>TOTAL</th>
                                                    <th class="text-right text-danger">{{ $canceladosPeriodo['total_count'] }}</th>
                                                    <th class="text-right text-danger">${{ number_format($canceladosPeriodo['total_subtotal'], 2) }}</th>
                                                    <th class="text-right text-danger">${{ number_format($canceladosPeriodo['total_iva'], 2) }}</th>
                                                    <th class="text-right text-danger">${{ number_format($canceladosPeriodo['total_importe'], 2) }}</th>
                                                </tr>
                                            </tfoot>
                                        </table>
                                        </div>
                                    </div>

                                    {{-- Detalle de documentos --}}
                                    <div class="col-md-7">
                                        <div class="table-responsive" style="max-height:400px;overflow-y:auto">
                                            <table class="table table-sm table-bordered table-analisis mb-0">
                                                <thead class="thead-dark" style="position:sticky;top:0;z-index:1">
                                                    <tr>
                                                        <th>#</th>
                                                        <th>Categoría</th>
                                                        <th>Fecha Emisión</th>
                                                        <th>Fecha Cancelación</th>
                                                        <th>Serie-Folio</th>
                                                        <th>RFC Receptor</th>
                                                        <th>Nombre</th>
                                                        <th class="text-right">Subtotal</th>
                                                        <th class="text-right">IVA</th>
                                                        <th class="text-right">Total</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($canceladosPeriodo['docs'] as $i => $d)
                                                    <tr>
                                                        <td class="text-center text-muted">{{ $i + 1 }}</td>
                                                        <td><span class="badge badge-secondary">{{ $d['categoria'] }}</span></td>
                                                        <td>{{ substr($d['fecha'], 0, 10) }}</td>
                                                        <td class="text-danger">{{ substr($d['fecha_can'], 0, 10) }}</td>
                                                        <td><code>{{ $d['serie_folio'] }}</code></td>
                                                        <td><code>{{ $d['rfc_receptor'] }}</code></td>
                                                        <td>{{ $d['nombre'] }}</td>
                                                        <td class="text-right text-danger">${{ number_format($d['subtotal'], 2) }}</td>
                                                        <td class="text-right text-danger">${{ number_format($d['iva'], 2) }}</td>
                                                        <td class="text-right text-danger">${{ number_format($d['total'], 2) }}</td>
                                                    </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif

                        <div class="card-footer text-muted" style="font-size:0.75rem">
                            * Documentos cuya <strong>fecha de emisión es anterior</strong> al periodo consultado
                            y cuya <strong>fecha de cancelación cae dentro</strong> del periodo ({{ $fecha_inicial }} al {{ $fecha_final }}).
                            Estos documentos <strong>no están incluidos</strong> en los totales del análisis de arriba.
                        </div>
                    </div>
                </div>
            </div>

            {{-- ================================================================ --}}
            {{-- SECCIÓN 4A: EMITIDOS EN EL PERIODO, CANCELADOS DESPUÉS          --}}
            {{-- ================================================================ --}}
            <div class="row">
                <div class="col-12">
                    <div class="card card-warning card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-history mr-1"></i>
                                Emitidos en el periodo — cancelados en periodos posteriores
                                @if($canceladosPosteriores['total_count'] > 0)
                                    <span class="badge badge-warning ml-2">{{ $canceladosPosteriores['total_count'] }} docs</span>
                                @endif
                            </h3>
                        </div>

                        @if($canceladosPosteriores['total_count'] === 0)
                            <div class="card-body">
                                <p class="text-muted mb-0"><i class="fas fa-check-circle text-success mr-1"></i>No se encontraron documentos de este periodo cancelados en periodos posteriores.</p>
                            </div>
                        @else
                            {{-- Resumen por categoría --}}
                            <div class="card-body p-0">
                                <div class="row no-gutters">
                                    <div class="col-md-5 border-right">
                                        <div class="table-responsive">
                                        <table class="table table-sm table-bordered table-analisis mb-0">
                                            <thead class="thead-dark">
                                                <tr>
                                                    <th>Categoría</th>
                                                    <th class="text-right">Docs</th>
                                                    <th class="text-right">Subtotal</th>
                                                    <th class="text-right">IVA</th>
                                                    <th class="text-right">Total</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($canceladosPosteriores['por_categoria'] as $cat => $d)
                                                <tr>
                                                    <td><strong>{{ $cat }}</strong></td>
                                                    <td class="text-right text-warning">{{ $d['count'] }}</td>
                                                    <td class="text-right text-warning">${{ number_format($d['subtotal'], 2) }}</td>
                                                    <td class="text-right text-warning">${{ number_format($d['iva'], 2) }}</td>
                                                    <td class="text-right text-warning">${{ number_format($d['total'], 2) }}</td>
                                                </tr>
                                                @endforeach
                                            </tbody>
                                            <tfoot class="thead-light">
                                                <tr>
                                                    <th>TOTAL</th>
                                                    <th class="text-right text-warning">{{ $canceladosPosteriores['total_count'] }}</th>
                                                    <th class="text-right text-warning">${{ number_format($canceladosPosteriores['total_subtotal'], 2) }}</th>
                                                    <th class="text-right text-warning">${{ number_format($canceladosPosteriores['total_iva'], 2) }}</th>
                                                    <th class="text-right text-warning">${{ number_format($canceladosPosteriores['total_importe'], 2) }}</th>
                                                </tr>
                                            </tfoot>
                                        </table>
                                        </div>
                                    </div>

                                    {{-- Detalle de documentos --}}
                                    <div class="col-md-7">
                                        <div class="table-responsive" style="max-height:400px;overflow-y:auto">
                                            <table class="table table-sm table-bordered table-analisis mb-0">
                                                <thead class="thead-dark" style="position:sticky;top:0;z-index:1">
                                                    <tr>
                                                        <th>#</th>
                                                        <th>Categoría</th>
                                                        <th>Fecha Emisión</th>
                                                        <th>Fecha Cancelación</th>
                                                        <th>Serie-Folio</th>
                                                        <th>RFC Receptor</th>
                                                        <th>Nombre</th>
                                                        <th class="text-right">Subtotal</th>
                                                        <th class="text-right">IVA</th>
                                                        <th class="text-right">Total</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($canceladosPosteriores['docs'] as $i => $d)
                                                    <tr>
                                                        <td class="text-center text-muted">{{ $i + 1 }}</td>
                                                        <td><span class="badge badge-secondary">{{ $d['categoria'] }}</span></td>
                                                        <td>{{ substr($d['fecha'], 0, 10) }}</td>
                                                        <td class="text-warning">{{ substr($d['fecha_can'], 0, 10) }}</td>
                                                        <td><code>{{ $d['serie_folio'] }}</code></td>
                                                        <td><code>{{ $d['rfc_receptor'] }}</code></td>
                                                        <td>{{ $d['nombre'] }}</td>
                                                        <td class="text-right text-warning">${{ number_format($d['subtotal'], 2) }}</td>
                                                        <td class="text-right text-warning">${{ number_format($d['iva'], 2) }}</td>
                                                        <td class="text-right text-warning">${{ number_format($d['total'], 2) }}</td>
                                                    </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif

                        <div class="card-footer text-muted" style="font-size:0.75rem">
                            * Documentos cuya <strong>fecha de emisión cae dentro</strong> del periodo ({{ $fecha_inicial }} al {{ $fecha_final }})
                            y cuya <strong>fecha de cancelación es posterior</strong> a él.
                            Al día de hoy están cancelados, pero como la cancelación ocurrió fuera del rango
                            <strong>no suman en la columna Cancelados</strong> del desglose de arriba.
                        </div>
                    </div>
                </div>
            </div>

            {{-- ================================================================ --}}
            {{-- SECCIÓN 4B: REFACTURACIONES (sustitución, tipoRelación 04)      --}}
            {{-- ================================================================ --}}
            <div class="row">
                <div class="col-12">
                    @php
                        $refConError    = $refacturaciones['con_error']     ?? 0;
                        $refSinVerif    = $refacturaciones['sin_verificar'] ?? 0;
                        $refTotal       = $refacturaciones['total_count']   ?? 0;
                        $refCardClass   = $refConError > 0 ? 'card-danger' : ($refTotal > 0 ? 'card-success' : 'card-secondary');
                    @endphp
                    <div class="card {{ $refCardClass }} card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-sync-alt mr-1"></i>
                                Refacturaciones — sustitución de CFDI previos (tipo relación 04)
                                @if($refTotal > 0)
                                    <span class="badge badge-secondary ml-2">{{ $refTotal }} relaciones</span>
                                @endif
                                @if($refConError > 0)
                                    <span class="badge badge-danger ml-1">{{ $refConError }} con error</span>
                                @endif
                                @if($refSinVerif > 0)
                                    <span class="badge badge-warning ml-1">{{ $refSinVerif }} sin verificar</span>
                                @endif
                            </h3>
                        </div>

                        @if($refTotal === 0)
                            <div class="card-body">
                                <p class="text-muted mb-0"><i class="fas fa-info-circle mr-1"></i>No se encontraron CFDI emitidos en el periodo que sustituyan a un comprobante previo.</p>
                            </div>
                        @else
                            @if($refConError > 0)
                                <div class="card-body pb-0">
                                    <div class="alert alert-danger mb-0">
                                        <i class="fas fa-exclamation-triangle mr-1"></i>
                                        <strong>{{ $refConError }}</strong> comprobante(s) sustituido(s) siguen <strong>VIGENTES</strong> en el SAT.
                                        Una refacturación válida requiere que el CFDI sustituido esté cancelado; de lo contrario el ingreso queda duplicado.
                                    </div>
                                </div>
                            @endif
                            <div class="card-body p-0">
                                <div class="table-responsive" style="max-height:450px;overflow-y:auto">
                                    <table class="table table-sm table-bordered table-analisis mb-0">
                                        <thead class="thead-dark" style="position:sticky;top:0;z-index:1">
                                            <tr>
                                                <th rowspan="2" class="align-middle">#</th>
                                                <th colspan="4" class="text-center bg-success">CFDI Sustituto (nuevo)</th>
                                                <th colspan="4" class="text-center bg-danger">CFDI Sustituido (previo)</th>
                                                <th rowspan="2" class="align-middle text-center">Resultado</th>
                                            </tr>
                                            <tr>
                                                <th>Serie-Folio</th>
                                                <th>Fecha</th>
                                                <th class="text-right">Total</th>
                                                <th>Receptor</th>
                                                <th>Serie-Folio</th>
                                                <th>Fecha</th>
                                                <th class="text-right">Total</th>
                                                <th class="text-center">Estado SAT</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($refacturaciones['docs'] as $i => $d)
                                            <tr class="{{ $d['error'] ? 'table-danger' : (!$d['encontrada'] ? 'table-warning' : '') }}">
                                                <td class="text-center text-muted">{{ $i + 1 }}</td>
                                                {{-- Sustituto --}}
                                                <td>
                                                    <code>{{ $d['s_serie_folio'] }}</code>
                                                    <div class="text-muted" style="font-size:0.68rem">{{ strtoupper($d['s_uuid']) }}</div>
                                                </td>
                                                <td>{{ substr($d['s_fecha'], 0, 10) }}</td>
                                                <td class="text-right">${{ number_format($d['s_total'], 2) }}</td>
                                                <td>
                                                    <code>{{ $d['rfc_receptor'] }}</code>
                                                    <div class="text-muted" style="font-size:0.7rem">{{ \Illuminate\Support\Str::limit($d['nombre'], 28) }}</div>
                                                </td>
                                                {{-- Sustituido --}}
                                                <td>
                                                    <code>{{ $d['o_serie_folio'] }}</code>
                                                    <div class="text-muted" style="font-size:0.68rem">{{ strtoupper($d['o_uuid']) }}</div>
                                                </td>
                                                <td>{{ substr($d['o_fecha'], 0, 10) }}</td>
                                                <td class="text-right">{{ $d['encontrada'] ? '$' . number_format($d['o_total'], 2) : '—' }}</td>
                                                <td class="text-center">
                                                    @if(!$d['encontrada'])
                                                        <span class="badge badge-warning">No encontrada</span>
                                                    @elseif($d['error'])
                                                        <span class="badge badge-success">Vigente</span>
                                                    @else
                                                        <span class="badge badge-danger">Cancelado</span>
                                                        @if($d['o_fecha_can'])
                                                            <div class="text-muted" style="font-size:0.68rem">{{ substr($d['o_fecha_can'], 0, 10) }}</div>
                                                        @endif
                                                    @endif
                                                </td>
                                                <td class="text-center" style="white-space:nowrap">
                                                    @if(!$d['encontrada'])
                                                        <span class="text-warning"><i class="fas fa-question-circle mr-1"></i>Sin verificar</span>
                                                    @elseif($d['error'])
                                                        <span class="text-danger font-weight-bold"><i class="fas fa-exclamation-triangle mr-1"></i>ERROR</span>
                                                    @else
                                                        <span class="text-success"><i class="fas fa-check-circle mr-1"></i>Correcto</span>
                                                    @endif
                                                </td>
                                            </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endif

                        <div class="card-footer text-muted" style="font-size:0.75rem">
                            * Una <strong>refacturación</strong> es cancelar un CFDI y emitir uno nuevo que lo sustituye relacionándolo con
                            <strong>tipo de relación 04 (Sustitución de los CFDI previos)</strong>. Para que sea válida conforme a las reglas de
                            cancelación de CFDI 4.0, el CFDI <strong>sustituido debe estar CANCELADO</strong> en el SAT; si aparece como
                            <strong>Vigente</strong>, se trata de un error que duplica el ingreso. Los marcados como <strong>Sin verificar</strong>
                            no se localizaron en la bóveda y deben revisarse manualmente.
                        </div>
                    </div>
                </div>
            </div>

            {{-- ================================================================ --}}
            {{-- SECCIÓN 5: EVOLUCIÓN MENSUAL                                    --}}
            {{-- ================================================================ --}}
            @if(!empty($porMes))
            <div class="row">
                <div class="col-12">
                    <div class="card card-success card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-calendar-alt mr-1"></i>Evolución Mensual</h3>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered mb-0">
                                    <thead class="thead-dark">
                                        <tr>
                                            <th>Mes</th>
                                            <th class="text-right"># Fact.</th>
                                            <th class="text-right">Ingresos (I)</th>
                                            <th class="text-right"># NC</th>
                                            <th class="text-right">NC/Egresos (E)</th>
                                            <th class="text-right">Cobrado (P)</th>
                                            <th class="text-right">Neto (I − E)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($porMes as $mesKey => $d)
                                        @php
                                            $partes    = explode('-', $mesKey);
                                            $nombreMes = ($MESES[$partes[1]] ?? $partes[1]) . ' ' . $partes[0];
                                            $neto      = $d['ingreso'] - $d['egreso'];
                                        @endphp
                                        <tr>
                                            <td><strong>{{ $nombreMes }}</strong></td>
                                            <td class="text-right">{{ $d['count_i'] ?: '' }}</td>
                                            <td class="text-right">{{ $d['ingreso'] ? '$' . number_format($d['ingreso'],  2) : '' }}</td>
                                            <td class="text-right">{{ $d['count_e'] ?: '' }}</td>
                                            <td class="text-right text-danger">{{ $d['egreso'] ? '-$' . number_format($d['egreso'],  2) : '' }}</td>
                                            <td class="text-right text-success">{{ $d['cobrado'] ? '$' . number_format($d['cobrado'], 2) : '' }}</td>
                                            <td class="text-right {{ $neto < 0 ? 'text-danger' : 'text-dark' }}">
                                                <strong>${{ number_format($neto, 2) }}</strong>
                                            </td>
                                        </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot class="thead-light">
                                        @php
                                            $totI = array_sum(array_column($porMes, 'ingreso'));
                                            $totE = array_sum(array_column($porMes, 'egreso'));
                                            $totC = array_sum(array_column($porMes, 'cobrado'));
                                        @endphp
                                        <tr>
                                            <th>TOTAL</th>
                                            <th class="text-right">{{ array_sum(array_column($porMes, 'count_i')) }}</th>
                                            <th class="text-right">${{ number_format($totI, 2) }}</th>
                                            <th class="text-right">{{ array_sum(array_column($porMes, 'count_e')) }}</th>
                                            <th class="text-right text-danger">-${{ number_format($totE, 2) }}</th>
                                            <th class="text-right text-success">${{ number_format($totC, 2) }}</th>
                                            <th class="text-right"><strong>${{ number_format($totI - $totE, 2) }}</strong></th>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            @endif

            {{-- ================================================================ --}}
            {{-- SECCIÓN 5: TOP 15 RECEPTORES                                    --}}
            {{-- ================================================================ --}}
            @if(!empty($topReceptores))
            <div class="row">
                <div class="col-12">
                    <div class="card card-warning card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-users mr-1"></i>Top 15 Clientes</h3>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered mb-0">
                                    <thead class="thead-dark">
                                        <tr>
                                            <th>#</th>
                                            <th>RFC</th>
                                            <th>Nombre</th>
                                            <th class="text-right">Docs</th>
                                            <th class="text-right">Subtotal</th>
                                            <th class="text-right">IVA</th>
                                            <th class="text-right">Total</th>
                                            <th class="text-right" style="min-width:90px">% del Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @php $rank = 1; $acumPct = 0; @endphp
                                        @foreach($topReceptores as $clave => $d)
                                        @php
                                            $pct     = $factTotal > 0 ? round($d['total'] / $factTotal * 100, 1) : 0;
                                            $acumPct += $pct;
                                        @endphp
                                        <tr>
                                            <td class="text-center">{{ $rank++ }}</td>
                                            <td><code>{{ $d['rfc'] }}</code></td>
                                            <td>{{ $d['nombre'] }}</td>
                                            <td class="text-right">{{ $d['count'] }}</td>
                                            <td class="text-right">${{ number_format($d['subtotal'], 2) }}</td>
                                            <td class="text-right">${{ number_format($d['iva'],      2) }}</td>
                                            <td class="text-right"><strong>${{ number_format($d['total'], 2) }}</strong></td>
                                            <td class="text-right">
                                                {{ $pct }}%
                                                <div class="pct-bar mt-1" style="width:{{ min($pct * 3, 100) }}%"></div>
                                            </td>
                                        </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot class="thead-light">
                                        <tr>
                                            <th colspan="3">TOTAL TOP {{ count($topReceptores) }}</th>
                                            <th class="text-right">{{ array_sum(array_column($topReceptores, 'count')) }}</th>
                                            <th class="text-right">${{ number_format(array_sum(array_column($topReceptores, 'subtotal')), 2) }}</th>
                                            <th class="text-right">${{ number_format(array_sum(array_column($topReceptores, 'iva')), 2) }}</th>
                                            <th class="text-right">${{ number_format(array_sum(array_column($topReceptores, 'total')), 2) }}</th>
                                            <th class="text-right">{{ $acumPct }}%</th>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                        <div class="card-footer text-muted" style="font-size:0.75rem">
                            * Incluye: <strong>Anticipos</strong>, <strong>Facturas PUE</strong> (una sola exhibición) y <strong>Complementos de Pago</strong> vigentes.
                            Los RFC genéricos (XAXX010101000 / XEXX010101000) se agrupan por nombre de cliente.
                        </div>
                    </div>
                </div>
            </div>
            @endif


        </div>
    </div>
</div>

@include('components.modal-red-documentos')

{{-- Modal visor PDF / XML --}}
<div class="modal fade" id="modalVisorCFDI" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-xl" role="document" style="max-width:92vw">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title">
                    <i class="fas fa-file mr-2" id="modalIcono"></i>
                    <span id="modalTitulo">Documento</span>
                </h5>
                <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <div class="modal-body p-0" id="modalCuerpo" style="min-height:75vh"></div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script src="{{ asset('adminlte/plugins/datatables/jquery.dataTables.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-bs4/js/dataTables.bootstrap4.min.js') }}"></script>
<script>
const dtLang = {
    sProcessing:    'Procesando...',
    sLengthMenu:    'Mostrar _MENU_ registros',
    sZeroRecords:   'No se encontraron resultados',
    sEmptyTable:    'Ningún dato disponible',
    sInfo:          'Registros del _START_ al _END_ de _TOTAL_',
    sInfoEmpty:     'Registros del 0 al 0 de 0',
    sInfoFiltered:  '(filtrado de _MAX_ registros)',
    sSearch:        'Buscar:',
    oPaginate: { sFirst: 'Primero', sLast: 'Último', sNext: 'Siguiente', sPrevious: 'Anterior' }
};

const proxyBase = '{{ url("cfdi-proxy") }}/{{ $rfc }}/EmitidasSAT';

const urlDetalleCat = '{{ route("analisis-ingresos.detalle-categoria") }}';
const csrfToken     = '{{ csrf_token() }}';

// Columnas fijas P / X / R (visor PDF, visor XML y red de documentos).
// uuidIdx/fechaIdx son las posiciones de esas columnas dentro de la fila que
// devuelve el endpoint; varían entre la estructura de Emitidas y la de Pagos.
function columnasVisor(uuidIdx, fechaIdx) {
    if (typeof uuidIdx !== 'number' || uuidIdx < 0) return [];

    const urlDoc = (row, ext) => {
        const uuid = String(row[uuidIdx] || '').trim();
        if (!uuid) return null;
        const f = String(typeof fechaIdx === 'number' && fechaIdx >= 0 ? (row[fechaIdx] || '') : '');
        const p = f.split(/[-T ]/);
        if (!p[0] || !p[1]) return null;
        return proxyBase + '/' + p[0] + '/' + p[1] + '/' + uuid.toUpperCase() + '.' + ext;
    };

    return [
        { title: 'P', data: null, orderable: false, className: 'text-center',
          render: function(d, type, row) {
              const url = urlDoc(row, 'pdf');
              if (!url) return '';
              return '<button onclick="abrirVisor(\'' + url + '\',\'pdf\',\'' + String(row[uuidIdx]).toUpperCase() + '\')" class="btn btn-xs btn-danger px-1 py-0"><i class="fas fa-file-pdf"></i></button>';
          }
        },
        { title: 'X', data: null, orderable: false, className: 'text-center',
          render: function(d, type, row) {
              const url = urlDoc(row, 'xml');
              if (!url) return '';
              return '<button onclick="abrirVisor(\'' + url + '\',\'xml\',\'' + String(row[uuidIdx]).toUpperCase() + '\')" class="btn btn-xs btn-success px-1 py-0"><i class="fas fa-file-code"></i></button>';
          }
        },
        { title: 'R', data: null, orderable: false, className: 'text-center',
          render: function(d, type, row) {
              const uuid = String(row[uuidIdx] || '').trim();
              if (!uuid) return '';
              return '<button onclick="abrirRedDocumentos(\'{{ $rfc }}\',\'' + uuid.toUpperCase() + '\',\'emitidas\')" class="btn btn-xs btn-warning px-1 py-0" title="Red de documentos"><i class="fab fa-hubspot"></i></button>';
          }
        },
    ];
}

let tablaDetalle = null; // se destruye y reconstruye: cada categoría trae sus columnas

// ── Estado de carga del detalle ──────────────────────────────────────────
// Oculta la tabla y muestra el spinner. También marca el botón que se pulsó,
// para que se vea de dónde salió la carga aunque la card quede fuera de vista.
function mostrarCargando(cat, $boton) {
    $('#detalle-cat-titulo').html(
        '<span class="spinner-border spinner-border-sm mr-2" role="status"></span>' +
        $('<div>').text(cat).html() + ' — cargando...'
    );
    $('#detalle-cat-cargando-cat').text(cat);
    $('#detalle-cat-cargando').removeClass('d-none');
    $('#detalle-cat-tabla-wrap').addClass('d-none');

    $('.btn-ver-cat').prop('disabled', true);
    $boton.find('i').attr('class', 'fas fa-spinner fa-spin');
}

function ocultarCargando($boton) {
    $('#detalle-cat-cargando').addClass('d-none');
    $('#detalle-cat-tabla-wrap').removeClass('d-none');

    $('.btn-ver-cat').prop('disabled', false);
    $boton.find('i').attr('class', 'fas fa-eye');
}

$(document).ready(function () {

    // ── Botón Ver por categoría ──────────────────────────────────────────
    $(document).on('click', '.btn-ver-cat', function () {
        const cat   = $(this).data('cat');
        const $boton = $(this);

        // Marcar botón activo
        $('.btn-ver-cat').removeClass('activo btn-primary').addClass('btn-outline-primary');
        $boton.removeClass('btn-outline-primary').addClass('btn-primary activo');

        // Mostrar contenedor ANTES de inicializar/poblar DataTable
        // (DataTables necesita el elemento visible para calcular anchos)
        const $row = $('#row-detalle-cat');
        $row.removeClass('d-none');
        $('html, body').animate({ scrollTop: $row.offset().top - 70 }, 400);

        if (tablaDetalle !== null) {
            tablaDetalle.destroy();
            tablaDetalle = null;
        }
        $('#tabla-detalle-cat').empty();

        mostrarCargando(cat, $boton);

        const body = new URLSearchParams({
            _token:        csrfToken,
            rfc:           '{{ $rfc }}',
            fecha_inicial: '{{ $fecha_inicial }}',
            fecha_final:   '{{ $fecha_final }}',
            categoria:     cat,
        });

        fetch(urlDetalleCat, {
            method:  'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body:    body,
        })
        .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
        .then(data => {
            const columns = columnasVisor(data.uuid_idx, data.fecha_idx).concat(
                data.headings.map((titulo, i) => ({ title: titulo, data: i, defaultContent: '' }))
            );

            ocultarCargando($boton);
            $('#detalle-cat-titulo').text(cat + ' — ' + data.rows.length + ' registros');

            tablaDetalle = $('#tabla-detalle-cat').DataTable({
                data:       data.rows,
                columns:    columns,
                language:   dtLang,
                scrollX:    true,
                pageLength: 25,
                lengthMenu: [10, 25, 50, 100],
                order:      [],   // las filas ya vienen numeradas en orden
                deferRender: true,
            });
            tablaDetalle.columns.adjust();
        })
        .catch(err => {
            ocultarCargando($boton);
            $('#detalle-cat-titulo').text(cat);
            $('#tabla-detalle-cat').html(
                '<tbody><tr><td class="text-danger p-3">' +
                '<i class="fas fa-exclamation-triangle mr-1"></i>No se pudo cargar el detalle: ' + err.message +
                '</td></tr></tbody>'
            );
        });
    });

    // ── Botón cerrar detalle ─────────────────────────────────────────────
    $('#btn-cerrar-detalle').on('click', function () {
        $('#row-detalle-cat').addClass('d-none');
        $('.btn-ver-cat').removeClass('activo btn-primary').addClass('btn-outline-primary');
    });

    window.abrirVisor = function(url, tipo, uuid) {
        const $modal  = $('#modalVisorCFDI');
        const $cuerpo = $('#modalCuerpo');
        const $titulo = $('#modalTitulo');
        const $icono  = $('#modalIcono');
        $cuerpo.html('<div class="text-center py-5"><div class="spinner-border text-primary"></div><p class="mt-2 text-muted">Cargando...</p></div>');
        $modal.modal('show');
        if (tipo === 'pdf') {
            $icono.attr('class', 'fas fa-file-pdf text-danger mr-2');
            $titulo.text('PDF — ' + uuid);
            $cuerpo.html(`<embed src="${url}" type="application/pdf" width="100%" height="100%" style="min-height:75vh;display:block">`);
        } else {
            $icono.attr('class', 'fas fa-file-code text-success mr-2');
            $titulo.text('XML — ' + uuid);
            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.text(); })
                .then(xml => {
                    const escaped = xml.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
                    $cuerpo.html(barraDescargaXml(xml, uuid) + `<div style="overflow:auto;max-height:75vh;background:#1e1e1e;padding:16px"><pre style="color:#d4d4d4;font-size:.75rem;margin:0;white-space:pre-wrap;word-break:break-all">${escaped}</pre></div>`);
                })
                .catch(err => { $cuerpo.html(`<div class="alert alert-danger m-3"><i class="fas fa-exclamation-triangle mr-1"></i>${err.message}</div>`); });
        }
    };
    $('#modalVisorCFDI').on('hidden.bs.modal', function () { $('#modalCuerpo').html(''); });

});
</script>
@endsection

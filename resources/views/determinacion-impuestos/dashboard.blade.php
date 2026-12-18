@extends('layouts.app')

@php
    $money = fn($v) => '$' . number_format((float) $v, 2);
    $isrMes  = $ingresos_isr['mes'];
    $isrAcum = $ingresos_isr['acumulado'];
@endphp

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-7">
                    <h4 class="m-0 text-dark">Determinación de Impuestos</h4>
                    <small class="text-muted">
                        RFC <strong>{{ $rfc }}</strong> — {{ $nombreMes }} {{ $ejercicio }}
                        @isset($calculo)
                            @if($calculo->calculado_at)
                                · calculado el {{ $calculo->calculado_at->format('d/m/Y H:i') }}@if($calculo->user) por {{ $calculo->user->name }}@endif
                            @endif
                        @endisset
                        @isset($historial)
                            @if($historial->count() > 1)
                                · <a href="#" data-toggle="collapse" data-target="#calc-historial">ver histórico</a>
                            @endif
                        @endisset
                    </small>
                </div>
                <div class="col-sm-5 text-right">
                    <form method="POST" action="{{ route('determinacion-impuestos.recalcular') }}" class="d-inline">
                        @csrf
                        <input type="hidden" name="rfc" value="{{ $rfc }}">
                        <input type="hidden" name="ejercicio" value="{{ $ejercicio }}">
                        <input type="hidden" name="mes" value="{{ $mes }}">
                        <button type="submit" class="btn btn-sm btn-outline-secondary">
                            <i class="fas fa-sync-alt mr-1"></i>Recalcular mes
                        </button>
                    </form>
                    <form method="POST" action="{{ route('determinacion-impuestos.pdf') }}" class="d-inline">
                        @csrf
                        <input type="hidden" name="rfc" value="{{ $rfc }}">
                        <input type="hidden" name="ejercicio" value="{{ $ejercicio }}">
                        <input type="hidden" name="mes" value="{{ $mes }}">
                        <input type="hidden" name="calculo" value="{{ $calculo->id ?? '' }}">
                        <button type="submit" class="btn btn-sm btn-danger"
                                title="PDF horizontal con todos los tabs, sellado con usuario, empresa, periodo y fechas — evidencia para auditoría">
                            <i class="fas fa-file-pdf mr-1"></i>Resumen PDF
                        </button>
                    </form>
                    <form method="POST" action="{{ route('determinacion-impuestos.excel') }}" class="d-inline">
                        @csrf
                        <input type="hidden" name="rfc" value="{{ $rfc }}">
                        <input type="hidden" name="ejercicio" value="{{ $ejercicio }}">
                        <input type="hidden" name="mes" value="{{ $mes }}">
                        <input type="hidden" name="calculo" value="{{ $calculo->id ?? '' }}">
                        <button type="submit" class="btn btn-sm btn-success"
                                title="Excel de una hoja con las tablas y leyendas del dashboard (mismo layout que el PDF)">
                            <i class="fas fa-file-excel mr-1"></i>Resumen
                        </button>
                    </form>
                    <form method="POST" action="{{ route('determinacion-impuestos.detalle') }}" class="d-inline" target="_blank">
                        @csrf
                        <input type="hidden" name="rfc" value="{{ $rfc }}">
                        <input type="hidden" name="ejercicio" value="{{ $ejercicio }}">
                        <input type="hidden" name="mes" value="{{ $mes }}">
                        <button type="submit" class="btn btn-sm btn-outline-success"
                                title="Genera en Mis Reportes un Excel con la hoja Resumen más una hoja por tab con los documentos, para auditar cobertura">
                            <i class="fas fa-list-check mr-1"></i>Resumen y Detalle
                        </button>
                    </form>
                    <a href="{{ route('determinacion-impuestos.report') }}" class="btn btn-sm btn-outline-primary">
                        <i class="fas fa-arrow-left mr-1"></i>Nueva consulta
                    </a>
                </div>
            </div>

            @isset($historial)
            <div class="collapse" id="calc-historial">
                <div class="card card-body p-2 mb-0">
                    <small class="text-muted d-block mb-1"><i class="fas fa-history mr-1"></i>Histórico de cálculos ({{ $rfc }} · {{ $nombreMes }} {{ $ejercicio }})</small>
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0" style="font-size:.8rem">
                            <thead><tr><th>Fecha</th><th>Usuario</th><th class="text-center">Estado</th><th class="text-right">Acción</th></tr></thead>
                            <tbody>
                                @foreach($historial as $h)
                                    @php $esActual = $h->id === ($calculo->id ?? null); @endphp
                                    <tr class="{{ $esActual ? 'table-active' : '' }}">
                                        <td>{{ optional($h->calculado_at ?? $h->created_at)->format('d/m/Y H:i') }}</td>
                                        <td>{{ optional($h->user)->name ?? 'Sistema' }}</td>
                                        <td class="text-center">
                                            @switch($h->status)
                                                @case('completed') <span class="badge badge-success">Completado</span> @break
                                                @case('failed')    <span class="badge badge-danger">Error</span> @break
                                                @default           <span class="badge badge-secondary">{{ $h->status }}</span>
                                            @endswitch
                                            @if($esActual)<span class="badge badge-info">viendo</span>@endif
                                        </td>
                                        <td class="text-right">
                                            @if($h->status === 'completed' && !$esActual)
                                                <a href="{{ route('determinacion-impuestos.calculo', $h->id) }}" class="btn btn-xs btn-outline-primary py-0">
                                                    <i class="fas fa-eye mr-1"></i>Ver
                                                </a>
                                            @elseif($esActual)
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            @endisset
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">

            @isset($esUltimo)
                @unless($esUltimo)
                <div class="alert alert-warning d-flex justify-content-between align-items-center flex-wrap">
                    <span>
                        <i class="fas fa-history mr-1"></i>
                        Estás viendo un cálculo del histórico del {{ optional($calculo->calculado_at ?? $calculo->created_at)->format('d/m/Y H:i') }} — no es el más reciente.
                    </span>
                    @if(!empty($ultimoId))
                        <a href="{{ route('determinacion-impuestos.calculo', $ultimoId) }}" class="btn btn-sm btn-primary">
                            <i class="fas fa-arrow-right mr-1"></i>Ver el más reciente
                        </a>
                    @endif
                </div>
                @endunless
            @endisset

            {{-- ── Tarjetas de indicadores fiscales del periodo (base flujo) ─────── --}}
            @php
                $ivaTras   = $flujo_iva['trasladado']['total_iva'];
                $ivaAcred  = $flujo_iva['acreditable']['total_periodo_iva'];
                $ivaDif    = $ivaTras - $ivaAcred;
                $ivaCargo  = max($ivaDif, 0);
                $ivaFavor  = max(-$ivaDif, 0);
                $esCargo   = $ivaCargo > 0.005;
                $ingMesIsr = $isrMes['acumulable']['subtotal'];
                $ingAcumEj = $isrAcum['acumulable']['subtotal'];
                $isrRetEnt = array_sum(array_map(fn($v) => ($v['isr_pue'] ?? 0) + ($v['isr_comp'] ?? 0), $retenciones['isr']));
                $ivaRetEnt = array_sum(array_map(fn($v) => ($v['iva_pue'] ?? 0) + ($v['iva_comp'] ?? 0), $retenciones['iva']));
            @endphp

            <div class="row">
                <div class="col-lg-4 col-md-6">
                    <div class="small-box bg-info" title="IVA que causaste por lo cobrado en el mes (Factura PUE + Anticipos + Complementos de pago − NC y aplicaciones contra PUE).">
                        <div class="inner"><h3 style="font-size:1.7rem;word-break:break-word">{{ $money($ivaTras) }}</h3><p>IVA Trasladado del periodo</p></div>
                        <div class="icon"><i class="fas fa-file-invoice-dollar"></i></div>
                        <a href="#tab-iva" data-toggle="pill" class="small-box-footer">Ver Flujo IVA <i class="fas fa-arrow-circle-right"></i></a>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="small-box bg-secondary" title="IVA acreditable por lo pagado en el mes, ya neto del IVA que retuviste a terceros.">
                        <div class="inner"><h3 style="font-size:1.7rem;word-break:break-word">{{ $money($ivaAcred) }}</h3><p>IVA Acreditable del periodo</p></div>
                        <div class="icon"><i class="fas fa-file-invoice"></i></div>
                        <a href="#tab-iva" data-toggle="pill" class="small-box-footer">Ver Flujo IVA <i class="fas fa-arrow-circle-right"></i></a>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="small-box {{ $esCargo ? 'bg-danger' : 'bg-success' }}" title="Resultado de IVA del periodo = Trasladado − Acreditable. A cargo = por pagar; a favor = saldo acreditable.">
                        <div class="inner"><h3 style="font-size:1.7rem;word-break:break-word">{{ $money($esCargo ? $ivaCargo : $ivaFavor) }}</h3><p>{{ $esCargo ? 'IVA a cargo del periodo' : 'IVA a favor del periodo' }}</p></div>
                        <div class="icon"><i class="fas fa-balance-scale-right"></i></div>
                        <a href="#tab-iva" data-toggle="pill" class="small-box-footer">Ver Flujo IVA <i class="fas fa-arrow-circle-right"></i></a>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="small-box bg-primary" title="Ingresos acumulables para ISR de enero al mes consultado (base del pago provisional). El coeficiente de utilidad y los pagos provisionales previos se aplican fuera de este módulo.">
                        <div class="inner"><h3 style="font-size:1.7rem;word-break:break-word">{{ $money($ingAcumEj) }}</h3><p>Ingresos acumulables ISR (ejercicio) · mes: {{ $money($ingMesIsr) }}</p></div>
                        <div class="icon"><i class="fas fa-coins"></i></div>
                        <a href="#tab-isr" data-toggle="pill" class="small-box-footer">Ver Ingresos para ISR <i class="fas fa-arrow-circle-right"></i></a>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="small-box bg-warning" title="ISR que retuviste a terceros (personas físicas) en el periodo y que debes enterar al SAT.">
                        <div class="inner"><h3 style="font-size:1.7rem;word-break:break-word">{{ $money($isrRetEnt) }}</h3><p>ISR retenido por enterar</p></div>
                        <div class="icon"><i class="fas fa-hand-holding-usd"></i></div>
                        <a href="#tab-ret" data-toggle="pill" class="small-box-footer">Ver Retenciones <i class="fas fa-arrow-circle-right"></i></a>
                    </div>
                </div>
                <div class="col-lg-4 col-md-6">
                    <div class="small-box bg-warning" title="IVA que retuviste a terceros en el periodo y que debes enterar al SAT.">
                        <div class="inner"><h3 style="font-size:1.7rem;word-break:break-word">{{ $money($ivaRetEnt) }}</h3><p>IVA retenido por enterar</p></div>
                        <div class="icon"><i class="fas fa-hand-holding-usd"></i></div>
                        <a href="#tab-ret" data-toggle="pill" class="small-box-footer">Ver Retenciones <i class="fas fa-arrow-circle-right"></i></a>
                    </div>
                </div>
            </div>

            <div class="card card-primary card-outline">
                <div class="card-header p-0 border-bottom-0 d-flex align-items-center flex-wrap">
                    <ul class="nav nav-tabs mr-auto" id="det-tabs" role="tablist">
                        <li class="nav-item"><a class="nav-link active" data-toggle="pill" href="#tab-isr">Ingresos para ISR</a></li>
                        <li class="nav-item"><a class="nav-link" data-toggle="pill" href="#tab-can">Cancelaciones</a></li>
                        <li class="nav-item"><a class="nav-link" data-toggle="pill" href="#tab-iva">Flujo para IVA</a></li>
                        <li class="nav-item"><a class="nav-link" data-toggle="pill" href="#tab-ded">Deducciones</a></li>
                        <li class="nav-item"><a class="nav-link" data-toggle="pill" href="#tab-ret">Retenciones</a></li>
                    </ul>
                    <span class="text-muted small ml-auto mr-3 text-right" title="Empresa y periodo consultados">
                        <i class="fas fa-building mr-1"></i><strong>{{ $rfc }}</strong>@if(!empty($razonsocial)) — {{ $razonsocial }}@endif
                        <span class="mx-1">·</span>
                        <i class="far fa-calendar-alt mr-1"></i>{{ $nombreMes }} {{ $ejercicio }}
                    </span>
                </div>
                <div class="card-body">
                    <div class="tab-content">

                        {{-- ── 1. Ingresos para ISR ─────────────────────────────── --}}
                        <div class="tab-pane fade show active" id="tab-isr">
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered table-hover text-right">
                                    <thead class="text-center">
                                        <tr>
                                            <th rowspan="2" class="align-middle text-left bg-dark text-white">Categoría</th>
                                            <th colspan="6" class="bg-primary text-white">Vigentes del mes ({{ $nombreMes }})</th>
                                            <th colspan="6" class="bg-info text-white">Acumulado (Enero → {{ $nombreMes }})</th>
                                        </tr>
                                        <tr class="text-white">
                                            <th class="bg-primary">#</th><th class="bg-primary">Subtotal sin ISAN</th><th class="bg-primary">ISAN</th><th class="bg-primary">Subtotal + ISAN</th><th class="bg-primary">IVA</th><th class="bg-primary">Total</th>
                                            <th class="bg-info">#</th><th class="bg-info">Subtotal sin ISAN</th><th class="bg-info">ISAN</th><th class="bg-info">Subtotal + ISAN</th><th class="bg-info">IVA</th><th class="bg-info">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach(\App\Services\DeterminacionImpuestosService::CATEGORIAS_ISR as $cat)
                                            {{-- Aplicación de Anticipo y Notas de Crédito se pintan abajo como filas dedicadas del totalizado. --}}
                                            @continue(in_array($cat, ['Aplicacion de Anticipo', 'Notas de Credito'], true))
                                            @php $m = $isrMes['categorias'][$cat]; $a = $isrAcum['categorias'][$cat]; @endphp
                                            <tr>
                                                <td class="text-left">{{ $cat }}</td>
                                                <td>{{ $m['num'] }}</td><td>{{ $money($m['subtotal']) }}</td><td>{{ $money($m['isan']) }}</td><td>{{ $money($m['subtotal_isan']) }}</td><td>{{ $money($m['iva']) }}</td><td>{{ $money($m['total']) }}</td>
                                                <td>{{ $a['num'] }}</td><td>{{ $money($a['subtotal']) }}</td><td>{{ $money($a['isan']) }}</td><td>{{ $money($a['subtotal_isan']) }}</td><td>{{ $money($a['iva']) }}</td><td>{{ $money($a['total']) }}</td>
                                            </tr>
                                        @endforeach
                                        @php $tm = $isrMes['total_ingresos']; $ta = $isrAcum['total_ingresos']; @endphp
                                        <tr class="font-weight-bold table-active">
                                            <td class="text-left">(=) Total Ingresos del periodo</td>
                                            <td>{{ $tm['num'] }}</td><td>{{ $money($tm['subtotal']) }}</td><td>{{ $money($tm['isan']) }}</td><td>{{ $money($tm['subtotal_isan']) }}</td><td>{{ $money($tm['iva']) }}</td><td>{{ $money($tm['total']) }}</td>
                                            <td>{{ $ta['num'] }}</td><td>{{ $money($ta['subtotal']) }}</td><td>{{ $money($ta['isan']) }}</td><td>{{ $money($ta['subtotal_isan']) }}</td><td>{{ $money($ta['iva']) }}</td><td>{{ $money($ta['total']) }}</td>
                                        </tr>
                                        @php $am = $isrMes['aplic_anticipo']; $aa = $isrAcum['aplic_anticipo']; @endphp
                                        <tr>
                                            <td class="text-left">(-) Aplicación de Anticipo</td>
                                            <td>{{ $am['num'] }}</td><td>{{ $money($am['subtotal']) }}</td><td>{{ $money($am['isan']) }}</td><td>{{ $money($am['subtotal_isan']) }}</td><td>{{ $money($am['iva']) }}</td><td>{{ $money($am['total']) }}</td>
                                            <td>{{ $aa['num'] }}</td><td>{{ $money($aa['subtotal']) }}</td><td>{{ $money($aa['isan']) }}</td><td>{{ $money($aa['subtotal_isan']) }}</td><td>{{ $money($aa['iva']) }}</td><td>{{ $money($aa['total']) }}</td>
                                        </tr>
                                        <tr>
                                            <td class="text-left">(-) ISAN</td>
                                            <td colspan="2"></td><td>{{ $money($isrMes['isan_total']) }}</td><td colspan="3"></td>
                                            <td colspan="2"></td><td>{{ $money($isrAcum['isan_total']) }}</td><td colspan="3"></td>
                                        </tr>
                                        @php $km = $isrMes['acumulable']; $ka = $isrAcum['acumulable']; @endphp
                                        <tr class="font-weight-bold table-success">
                                            <td class="text-left">(=) Total ingresos acumulables</td>
                                            <td></td><td>{{ $money($km['subtotal']) }}</td><td></td><td>{{ $money($km['subtotal_isan']) }}</td><td>{{ $money($km['iva']) }}</td><td>{{ $money($km['total']) }}</td>
                                            <td></td><td>{{ $money($ka['subtotal']) }}</td><td></td><td>{{ $money($ka['subtotal_isan']) }}</td><td>{{ $money($ka['iva']) }}</td><td>{{ $money($ka['total']) }}</td>
                                        </tr>
                                        @php $nm = $isrMes['notas_credito']; $na = $isrAcum['notas_credito']; @endphp
                                        <tr class="text-danger">
                                            <td class="text-left">Notas de Crédito</td>
                                            <td>{{ $nm['num'] }}</td><td>{{ $money($nm['subtotal']) }}</td><td>{{ $money($nm['isan']) }}</td><td>{{ $money($nm['subtotal_isan']) }}</td><td>{{ $money($nm['iva']) }}</td><td>{{ $money($nm['total']) }}</td>
                                            <td>{{ $na['num'] }}</td><td>{{ $money($na['subtotal']) }}</td><td>{{ $money($na['isan']) }}</td><td>{{ $money($na['subtotal_isan']) }}</td><td>{{ $money($na['iva']) }}</td><td>{{ $money($na['total']) }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <p class="text-muted small mb-0"><i class="fas fa-info-circle mr-1"></i>ISAN y seminuevos quedan en cero hasta integrar la vista MSSQL.</p>
                        </div>

                        {{-- ── 2. Cancelaciones ─────────────────────────────────── --}}
                        <div class="tab-pane fade" id="tab-can">
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered table-hover text-right">
                                    <thead class="text-center">
                                        <tr>
                                            <th rowspan="2" class="align-middle text-left bg-dark text-white">Categoría</th>
                                            <th colspan="5" class="bg-danger text-white">Emitidas en ejercicios / periodos anteriores</th>
                                            <th colspan="4" class="bg-secondary text-white">Mismo periodo de emisión</th>
                                        </tr>
                                        <tr class="text-white">
                                            <th class="bg-danger">Ejerc. ant.</th><th class="bg-danger">Periodos ant.</th><th class="bg-danger">Subtotal</th><th class="bg-danger">IVA</th><th class="bg-danger">Total</th>
                                            <th class="bg-secondary">#</th><th class="bg-secondary">Subtotal</th><th class="bg-secondary">IVA</th><th class="bg-secondary">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($cancelaciones as $cat => $d)
                                            <tr>
                                                <td class="text-left">{{ $cat }}</td>
                                                <td>{{ $d['ej_ant_num'] }}</td><td>{{ $d['per_ant_num'] }}</td>
                                                <td>{{ $money($d['ant_subtotal']) }}</td><td>{{ $money($d['ant_iva']) }}</td><td>{{ $money($d['ant_total']) }}</td>
                                                <td>{{ $d['mismo_num'] }}</td><td>{{ $money($d['mismo_subtotal']) }}</td><td>{{ $money($d['mismo_iva']) }}</td><td>{{ $money($d['mismo_total']) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <p class="text-muted small mb-0"><i class="fas fa-info-circle mr-1"></i>CFDI cancelados durante {{ $nombreMes }} {{ $ejercicio }}, según su fecha de emisión.</p>
                        </div>

                        {{-- ── 3. Flujo para IVA ────────────────────────────────── --}}
                        <div class="tab-pane fade" id="tab-iva">
                            @php
                                $filasPos = ['factura_pue' => 'Factura PUE', 'anticipos_pue' => '(+) Anticipos PUE', 'comp_pagos' => '(+) Complemento de Pagos'];
                                $filasNeg = ['notas_credito' => '(-) Notas de crédito (contra Fact. PUE)', 'aplic_pue' => '(-) Aplic. Anticipo (contra Fact. PUE)'];
                                $filasInfo = ['notas_credito_ppd' => 'Notas de crédito (contra Fact. PPD) — informativo, no resta', 'aplic_ppd' => 'Aplic. Anticipo (contra Fact. PPD) — informativo, no resta'];
                            @endphp
                            @foreach(['trasladado' => 'IVA Trasladado', 'acreditable' => 'IVA Acreditable'] as $key => $titulo)
                                @php
                                    $c     = $flujo_iva[$key];
                                    $color = $key === 'acreditable' ? 'info' : 'primary';
                                @endphp
                                <h4 class="font-weight-bold text-{{ $color }} {{ $key === 'acreditable' ? 'mt-4' : '' }}">{{ $titulo }}</h4>
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered text-right mb-2">
                                        <thead class="text-center">
                                            <tr class="bg-{{ $color }} text-white">
                                                <th class="text-left">Concepto</th>
                                                <th title="Se obtiene de MSSQL">Costo de seminuevos</th>
                                                <th>Base de IVA</th>
                                                <th>IVA</th>
                                                <th>Retención de ISR</th>
                                                <th>Total</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($filasPos as $k => $lbl)
                                                <tr>
                                                    <td class="text-left">{{ $lbl }}</td>
                                                    <td class="text-muted">—</td>
                                                    <td>{{ $money($c[$k]['base']) }}</td>
                                                    <td>{{ $money($c[$k]['iva']) }}</td>
                                                    <td>{{ $money($c[$k]['ret_isr']) }}</td>
                                                    <td>{{ $money($c[$k]['total']) }}</td>
                                                </tr>
                                            @endforeach
                                            <tr class="font-weight-bold table-active">
                                                <td class="text-left">(=) Subtotal</td>
                                                <td></td>
                                                <td>{{ $money($c['subtotal_base']) }}</td>
                                                <td>{{ $money($c['subtotal_iva']) }}</td>
                                                <td>{{ $money($c['subtotal_retisr']) }}</td>
                                                <td>{{ $money($c['subtotal_total']) }}</td>
                                            </tr>
                                            @foreach($filasNeg as $k => $lbl)
                                                <tr class="text-danger">
                                                    <td class="text-left">{{ $lbl }}</td>
                                                    <td class="text-muted">—</td>
                                                    <td>{{ $money($c[$k]['base']) }}</td>
                                                    <td>{{ $money($c[$k]['iva']) }}</td>
                                                    <td>{{ $money($c[$k]['ret_isr']) }}</td>
                                                    <td>{{ $money($c[$k]['total']) }}</td>
                                                </tr>
                                            @endforeach
                                            <tr class="font-weight-bold table-active">
                                                <td class="text-left">(=) {{ $key === 'acreditable' ? 'Total IVA Acreditable' : 'Total IVA Trasladado del periodo' }}</td>
                                                <td></td>
                                                <td>{{ $money($c['total_base']) }}</td>
                                                <td>{{ $money($c['total_iva']) }}</td>
                                                <td>{{ $money($c['total_retisr']) }}</td>
                                                <td>{{ $money($c['total_total']) }}</td>
                                            </tr>
                                            @foreach($filasInfo as $k => $lbl)
                                                <tr class="text-muted">
                                                    <td class="text-left"><em>{{ $lbl }}</em></td>
                                                    <td>—</td>
                                                    <td>{{ $money($c[$k]['base']) }}</td>
                                                    <td>{{ $money($c[$k]['iva']) }}</td>
                                                    <td>{{ $money($c[$k]['ret_isr']) }}</td>
                                                    <td>{{ $money($c[$k]['total']) }}</td>
                                                </tr>
                                            @endforeach
                                            @if($key === 'acreditable')
                                                <tr class="text-danger">
                                                    <td class="text-left">(-) IVA Retenido del periodo pagado</td>
                                                    <td class="text-muted">—</td>
                                                    <td></td>
                                                    <td>{{ $money($c['iva_ret_periodo']) }}</td>
                                                    <td>{{ $money($c['isr_ret_periodo']) }}</td>
                                                    <td></td>
                                                </tr>
                                                <tr>
                                                    <td class="text-left">(+) IVA Retenido pagado de periodos anteriores</td>
                                                    <td class="text-muted">—</td>
                                                    <td></td>
                                                    <td>{{ $money($c['iva_ret_ant']) }}</td>
                                                    <td>{{ $money($c['isr_ret_ant']) }}</td>
                                                    <td></td>
                                                </tr>
                                                <tr class="font-weight-bold table-success">
                                                    <td class="text-left">(=) Total IVA Acreditable del periodo</td>
                                                    <td></td>
                                                    <td>{{ $money($c['total_periodo_base']) }}</td>
                                                    <td>{{ $money($c['total_periodo_iva']) }}</td>
                                                    <td>{{ $money($c['total_periodo_retisr']) }}</td>
                                                    <td></td>
                                                </tr>
                                            @endif
                                        </tbody>
                                    </table>
                                </div>
                            @endforeach
                            @php
                                $ivaTrasladadoTot  = $flujo_iva['trasladado']['total_iva'];
                                $ivaAcreditableTot = $flujo_iva['acreditable']['total_periodo_iva'];
                                $dif   = $ivaTrasladadoTot - $ivaAcreditableTot;
                                $cargo = max($dif, 0);
                                $favor = max(-$dif, 0);
                            @endphp
                            <div class="text-center mt-2">
                                <span class="badge {{ $cargo > 0 ? 'badge-danger' : 'badge-light text-muted' }} p-2 mr-2" style="font-size:1rem"
                                      title="Cuando el IVA trasladado es mayor al acreditable">IVA A CARGO: {{ $money($cargo) }}</span>
                                <span class="badge {{ $favor > 0 ? 'badge-success' : 'badge-light text-muted' }} p-2" style="font-size:1rem"
                                      title="Cuando el IVA acreditable es mayor al trasladado">IVA A FAVOR: {{ $money($favor) }}</span>
                            </div>
                            <p class="text-muted small mt-2 mb-0"><i class="fas fa-info-circle mr-1"></i>Complementos de pago por fecha de pago. "Costo de seminuevos" depende del ISAN (pendiente vista MSSQL).</p>
                        </div>

                        {{-- ── 4. Deducciones ───────────────────────────────────── --}}
                        <div class="tab-pane fade" id="tab-ded">
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered table-hover text-right">
                                    <thead class="text-center">
                                        <tr class="bg-primary text-white"><th class="text-left">Uso CFDI</th><th># Fact.</th><th>Tasa 0%</th><th>Exentos</th><th>Base 16%</th><th>IVA 16%</th><th>Ret. ISR</th><th>Ret. IVA</th><th>Total</th></tr>
                                    </thead>
                                    <tbody>
                                        @forelse($deducciones as $uso => $d)
                                            <tr>
                                                <td class="text-left">{{ $uso }} — {{ \App\Services\DeterminacionImpuestosService::nombreUsoCfdi($uso) }}</td>
                                                <td>{{ $d['num'] }}</td><td>{{ $money($d['tasa0']) }}</td><td>{{ $money($d['exento']) }}</td>
                                                <td>{{ $money($d['base16']) }}</td><td>{{ $money($d['iva16']) }}</td><td>{{ $money($d['ret_isr']) }}</td><td>{{ $money($d['ret_iva']) }}</td><td>{{ $money($d['total']) }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="9" class="text-center text-muted">Sin facturas recibidas en el periodo.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                            <p class="text-muted small mb-0"><i class="fas fa-info-circle mr-1"></i>Por flujo: PUE por emisión del mes; PPD por la fracción liquidada en {{ $nombreMes }} (según los documentos que relacionan la factura). Agrupado por uso de CFDI.</p>
                        </div>

                        {{-- ── 5. Retenciones por flujo ─────────────────────────── --}}
                        <div class="tab-pane fade" id="tab-ret">
                            @php
                                $sumaRet = function (array $filas, array $campos) {
                                    $t = array_fill_keys($campos, 0.0);
                                    foreach ($filas as $f) foreach ($campos as $k) $t[$k] += $f[$k] ?? 0;
                                    return $t;
                                };
                            @endphp

                            <h4 class="font-weight-bold text-primary">Retenciones de ISR</h4>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered text-right mb-2">
                                    <thead class="text-center">
                                        <tr class="bg-primary text-white">
                                            <th rowspan="2" class="text-left align-middle">Régimen</th>
                                            <th colspan="3">Base</th>
                                            <th colspan="3">ISR Retenido</th>
                                        </tr>
                                        <tr class="bg-primary text-white">
                                            <th title="Por fecha de emisión">Facturas PUE</th>
                                            <th title="Por fecha de pago">Complemento de Pagos</th>
                                            <th title="Facturas PUE + Complemento de Pagos">Total</th>
                                            <th title="Por fecha de emisión">Facturas PUE</th>
                                            <th title="Por fecha de pago">Complemento de Pagos</th>
                                            <th title="Facturas PUE + Complemento de Pagos">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($retenciones['isr'] as $clave => $d)
                                            <tr>
                                                <td class="text-left">{{ $clave }} — {{ $d['nombre'] }}</td>
                                                <td>{{ $money($d['base_pue']) }}</td>
                                                <td class="text-muted">{{ $money($d['base_comp']) }}</td>
                                                <td class="font-weight-bold">{{ $money($d['base_pue'] + $d['base_comp']) }}</td>
                                                <td>{{ $money($d['isr_pue']) }}</td>
                                                <td class="text-muted">{{ $money($d['isr_comp']) }}</td>
                                                <td class="font-weight-bold">{{ $money($d['isr_pue'] + $d['isr_comp']) }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="7" class="text-center text-muted">Sin retenciones de ISR.</td></tr>
                                        @endforelse
                                        @php $tIsr = $sumaRet($retenciones['isr'], ['base_pue','base_comp','isr_pue','isr_comp']); @endphp
                                        <tr class="font-weight-bold table-active">
                                            <td class="text-left">Total</td>
                                            <td>{{ $money($tIsr['base_pue']) }}</td><td>{{ $money($tIsr['base_comp']) }}</td>
                                            <td>{{ $money($tIsr['base_pue'] + $tIsr['base_comp']) }}</td>
                                            <td>{{ $money($tIsr['isr_pue']) }}</td><td>{{ $money($tIsr['isr_comp']) }}</td>
                                            <td>{{ $money($tIsr['isr_pue'] + $tIsr['isr_comp']) }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <h4 class="font-weight-bold text-info mt-3">Retenciones de IVA</h4>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered text-right mb-2">
                                    <thead class="text-center">
                                        <tr class="bg-info text-white">
                                            <th rowspan="2" class="text-left align-middle">Concepto</th>
                                            <th colspan="3">Base</th>
                                            <th colspan="3">IVA Retenido</th>
                                        </tr>
                                        <tr class="bg-info text-white">
                                            <th title="Por fecha de emisión">Facturas PUE</th>
                                            <th title="Por fecha de pago">Complemento de Pagos</th>
                                            <th title="Facturas PUE + Complemento de Pagos">Total</th>
                                            <th title="Por fecha de emisión">Facturas PUE</th>
                                            <th title="Por fecha de pago">Complemento de Pagos</th>
                                            <th title="Facturas PUE + Complemento de Pagos">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($retenciones['iva'] as $concepto => $d)
                                            <tr>
                                                <td class="text-left">{{ $concepto }}</td>
                                                <td>{{ $money($d['base_pue']) }}</td>
                                                <td class="text-muted">{{ $money($d['base_comp']) }}</td>
                                                <td class="font-weight-bold">{{ $money($d['base_pue'] + $d['base_comp']) }}</td>
                                                <td>{{ $money($d['iva_pue']) }}</td>
                                                <td class="text-muted">{{ $money($d['iva_comp']) }}</td>
                                                <td class="font-weight-bold">{{ $money($d['iva_pue'] + $d['iva_comp']) }}</td>
                                            </tr>
                                        @endforeach
                                        @php $tIva = $sumaRet($retenciones['iva'], ['base_pue','base_comp','iva_pue','iva_comp']); @endphp
                                        <tr class="font-weight-bold table-active">
                                            <td class="text-left">Total</td>
                                            <td>{{ $money($tIva['base_pue']) }}</td><td>{{ $money($tIva['base_comp']) }}</td>
                                            <td>{{ $money($tIva['base_pue'] + $tIva['base_comp']) }}</td>
                                            <td>{{ $money($tIva['iva_pue']) }}</td><td>{{ $money($tIva['iva_comp']) }}</td>
                                            <td>{{ $money($tIva['iva_pue'] + $tIva['iva_comp']) }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <p class="text-muted small mb-0"><i class="fas fa-info-circle mr-1"></i>Facturas PUE por fecha de emisión. Complemento de Pagos por fecha de pago (retenciones de las facturas PPD documentadas en el REP); la Base es la base gravada del pago.</p>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

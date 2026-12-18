@extends('layouts.app')

@section('features')
<style>
    .score-circle { width: 110px; height: 110px; border-radius: 50%; display: flex; align-items: center; justify-content: center; flex-direction: column; font-weight: 700; border: 6px solid; }
    .score-verde   { border-color: #28a745; color: #28a745; background: #f0fff4; }
    .score-amarillo{ border-color: #ffc107; color: #856404; background: #fffbea; }
    .score-naranja { border-color: #fd7e14; color: #7d3900; background: #fff3eb; }
    .score-rojo    { border-color: #dc3545; color: #721c24; background: #fff0f1; }
    .alerta-alto   { border-left: 4px solid #dc3545; }
    .alerta-medio  { border-left: 4px solid #ffc107; }
    .alerta-bajo   { border-left: 4px solid #17a2b8; }
    .table-sim th, .table-sim td { font-size: 0.82rem; }
    .check-ok   { color: #28a745; }
    .check-pend { color: #dc3545; }
    .evidencia-chip { font-size: 0.72rem; background: #f8f9fa; border: 1px solid #dee2e6; border-radius: 4px; padding: 2px 6px; margin: 1px 2px; display: inline-block; }
</style>
@endsection

@section('content')
@php
    $score = $riesgo['score'];
    $scoreClass = $score >= 85 ? 'score-verde' : ($score >= 60 ? 'score-amarillo' : ($score >= 40 ? 'score-naranja' : 'score-rojo'));
    $scoreLabel = $score >= 85 ? 'Riesgo Bajo' : ($score >= 60 ? 'Riesgo Moderado' : ($score >= 40 ? 'Riesgo Alto' : 'Crítico'));
    $badgeNivel = ['alto' => 'danger', 'medio' => 'warning', 'bajo' => 'info'];
@endphp

<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-7">
                    <h4 class="m-0 text-dark">Auditoría Preventiva Fiscal — <code>{{ $rfc }}</code></h4>
                    <small class="text-muted">Periodo: {{ $fi }} al {{ $ff }} &bull; {{ $resumen['emit_total'] }} docs emitidos &bull; {{ $resumen['rec_total'] }} docs recibidos</small>
                </div>
                <div class="col-sm-5 text-right">
                    <a href="{{ route('analisis-fiscal.report') }}" class="btn btn-sm btn-default">
                        <i class="fas fa-arrow-left mr-1"></i>Nuevo Análisis
                    </a>
                    {{-- Estado listas SAT --}}
                    @php
                        $lista69b = $satEstado['69b'] ?? null;
                        $lista69  = $satEstado['69']  ?? null;
                        $sinDatos = ($lista69b['registros'] ?? 0) === 0 || ($lista69['registros'] ?? 0) === 0;
                        $desactualizada = ($lista69b['requiere_update'] ?? true) || ($lista69['requiere_update'] ?? true);
                    @endphp
                    @if($sinDatos)
                        <span class="badge badge-danger ml-2" title="Las listas 69/69-B no tienen datos. Ejecutar: php artisan sat:actualizar-listas">
                            <i class="fas fa-exclamation-circle mr-1"></i>Listas SAT: sin datos
                        </span>
                    @elseif($desactualizada)
                        <span class="badge badge-warning ml-2" title="Listas SAT desactualizadas (más de 35 días). Ejecutar: php artisan sat:actualizar-listas">
                            <i class="fas fa-clock mr-1"></i>Listas SAT: desactualizadas
                        </span>
                    @else
                        <span class="badge badge-success ml-2" title="69-B: {{ number_format($lista69b['registros']) }} reg. | 69: {{ number_format($lista69['registros']) }} reg.">
                            <i class="fas fa-shield-alt mr-1"></i>Listas SAT: activas
                        </span>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">

            {{-- ================================================================ --}}
            {{-- FILA 1: SCORE + KPIs                                             --}}
            {{-- ================================================================ --}}
            <div class="row">
                {{-- Score fiscal --}}
                <div class="col-md-3 col-6">
                    <div class="card card-outline {{ $riesgo['conteo']['alto'] > 0 ? 'card-danger' : ($riesgo['conteo']['medio'] > 0 ? 'card-warning' : 'card-success') }}">
                        <div class="card-body text-center py-3">
                            <div class="score-circle {{ $scoreClass }} mx-auto">
                                <span style="font-size:1.8rem">{{ $score }}</span>
                                <span style="font-size:0.65rem">/100</span>
                            </div>
                            <div class="mt-2 font-weight-bold">{{ $scoreLabel }}</div>
                            <small class="text-muted">Score Fiscal</small>
                            <div class="mt-2">
                                @if($riesgo['conteo']['alto'] > 0)
                                    <span class="badge badge-danger mr-1">{{ $riesgo['conteo']['alto'] }} Alto</span>
                                @endif
                                @if($riesgo['conteo']['medio'] > 0)
                                    <span class="badge badge-warning mr-1">{{ $riesgo['conteo']['medio'] }} Medio</span>
                                @endif
                                @if($riesgo['conteo']['bajo'] > 0)
                                    <span class="badge badge-info">{{ $riesgo['conteo']['bajo'] }} Bajo</span>
                                @endif
                                @if($riesgo['conteo']['total'] === 0)
                                    <span class="badge badge-success">Sin alertas</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Facturas emitidas --}}
                <div class="col-md-3 col-6">
                    <div class="small-box bg-info">
                        <div class="inner">
                            <h3>{{ number_format($resumen['emit_I_monto'], 0, '.', ',') }}</h3>
                            <p>Ingresos Emitidos <span class="badge badge-light">{{ $resumen['emit_I_count'] }} fact.</span></p>
                        </div>
                        <div class="icon"><i class="fas fa-file-invoice-dollar"></i></div>
                        <div class="small-box-footer" style="font-size:0.72rem">
                            Canceladas: {{ $resumen['emit_cancel'] }} | NC: {{ $resumen['emit_E_count'] }}
                        </div>
                    </div>
                </div>

                {{-- IVA neto estimado --}}
                <div class="col-md-3 col-6">
                    @php $ivaNeto = $simulacion['iva']['neto']; @endphp
                    <div class="small-box {{ $ivaNeto >= 0 ? 'bg-warning' : 'bg-success' }}">
                        <div class="inner">
                            <h3>{{ number_format(abs($ivaNeto), 0, '.', ',') }}</h3>
                            <p>IVA Estimado {{ $simulacion['iva']['posicion'] === 'a_pagar' ? 'A PAGAR' : 'A FAVOR' }}</p>
                        </div>
                        <div class="icon"><i class="fas fa-percentage"></i></div>
                        <div class="small-box-footer" style="font-size:0.72rem">
                            Trasl: ${{ number_format($simulacion['iva']['trasladado_16'], 0) }} |
                            Acred: ${{ number_format($simulacion['iva']['acreditable_16'], 0) }}
                        </div>
                    </div>
                </div>

                {{-- ISR provisional estimado --}}
                <div class="col-md-3 col-6">
                    <div class="small-box bg-purple" style="background-color:#6f42c1!important">
                        <div class="inner">
                            <h3>{{ number_format($simulacion['isr']['isr_estimado_30'], 0, '.', ',') }}</h3>
                            <p>ISR Estimado Provisional</p>
                        </div>
                        <div class="icon"><i class="fas fa-hand-holding-usd"></i></div>
                        <div class="small-box-footer" style="font-size:0.72rem">
                            Utilidad est: ${{ number_format($simulacion['isr']['utilidad'], 0) }} (tasa 30%)
                        </div>
                    </div>
                </div>
            </div>

            {{-- ================================================================ --}}
            {{-- FILA 2: ALERTAS DE RIESGO                                        --}}
            {{-- ================================================================ --}}
            <div class="row">
                <div class="col-12">
                    <div class="card card-danger card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-exclamation-triangle mr-1 text-danger"></i>
                                Alertas de Riesgo Fiscal ({{ $riesgo['conteo']['total'] }})
                            </h3>
                            @if($riesgo['conteo']['total'] > 0)
                            <div class="card-tools">
                                <form method="POST" action="{{ route('analisis-fiscal.exportar-alertas') }}" class="d-inline">
                                    @csrf
                                    <input type="hidden" name="rfc"           value="{{ $rfc }}">
                                    <input type="hidden" name="fecha_inicial" value="{{ $fi }}">
                                    <input type="hidden" name="fecha_final"   value="{{ $ff }}">
                                    <button type="submit" class="btn btn-sm btn-success">
                                        <i class="fas fa-file-excel mr-1"></i>Exportar alertas a Excel
                                    </button>
                                </form>
                            </div>
                            @endif
                        </div>
                        <div class="card-body p-2">
                            @if(empty($riesgo['alertas']))
                                <div class="alert alert-success mb-0">
                                    <i class="fas fa-check-circle mr-1"></i>
                                    <strong>Sin alertas detectadas.</strong> Los CFDIs del periodo no presentan riesgos identificables con los datos disponibles. Revise manualmente la lista 69-B.
                                </div>
                            @else
                                @foreach($riesgo['alertas'] as $alerta)
                                <div class="card alerta-{{ $alerta['nivel'] }} mb-2">
                                    <div class="card-body py-2 px-3">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div>
                                                <span class="badge badge-{{ $badgeNivel[$alerta['nivel']] }} mr-1">
                                                    {{ strtoupper($alerta['nivel']) }}
                                                </span>
                                                <span class="badge badge-secondary mr-2">{{ $alerta['codigo'] }}</span>
                                                <strong>{{ $alerta['categoria'] }}</strong>
                                                @if($alerta['montoRiesgo'] > 0)
                                                    <span class="text-muted ml-2" style="font-size:0.8rem">
                                                        Monto en riesgo: <strong>${{ number_format($alerta['montoRiesgo'], 2) }}</strong>
                                                    </span>
                                                @endif
                                            </div>
                                        </div>
                                        <p class="mb-1 mt-1">{{ $alerta['descripcion'] }}</p>
                                        <div class="row mt-1" style="font-size:0.8rem">
                                            <div class="col-md-6">
                                                <i class="fas fa-exclamation-circle text-warning mr-1"></i>
                                                <strong>Impacto:</strong> {{ $alerta['impacto'] }}
                                            </div>
                                            <div class="col-md-6">
                                                <i class="fas fa-tools text-success mr-1"></i>
                                                <strong>Acción:</strong> {{ $alerta['recomendacion'] }}
                                            </div>
                                        </div>
                                        @if(!empty($alerta['evidencia']))
                                            <div class="mt-1" style="font-size:0.75rem">
                                                <i class="fas fa-paperclip mr-1 text-muted"></i>
                                                <strong>Evidencia (top):</strong>
                                                @foreach($alerta['evidencia'] as $ev)
                                                    <span class="evidencia-chip">{{ $ev['fecha'] ?? '' }} | {{ $ev['receptor'] ?? '' }} | ${{ $ev['total'] ?? '' }} | {{ $ev['uuid'] ?? '' }}</span>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                </div>
                                @endforeach
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            {{-- ================================================================ --}}
            {{-- FILA 3: SIMULACIÓN + CONCILIACIÓN PUE/PPD                       --}}
            {{-- ================================================================ --}}
            <div class="row">
                {{-- Simulación fiscal --}}
                <div class="col-md-6">
                    <div class="card card-secondary card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-calculator mr-1"></i>Simulación de Declaración Mensual</h3>
                        </div>
                        <div class="card-body p-0">
                            <table class="table table-sm table-bordered mb-0 table-sim">
                                <tbody>
                                    <tr class="thead-dark"><th colspan="2" class="px-3 py-2">IVA (Base Devengado)</th></tr>
                                    <tr>
                                        <td>IVA Trasladado 16% (a clientes)</td>
                                        <td class="text-right">${{ number_format($simulacion['iva']['trasladado_16'], 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td>IVA Trasladado 0%</td>
                                        <td class="text-right">${{ number_format($simulacion['iva']['trasladado_0'], 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td>IVA Acreditable 16% (de proveedores)</td>
                                        <td class="text-right text-danger">-${{ number_format($simulacion['iva']['acreditable_16'], 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td>IVA Retenido por Clientes</td>
                                        <td class="text-right text-danger">-${{ number_format($simulacion['iva']['retenido_clientes'], 2) }}</td>
                                    </tr>
                                    <tr class="{{ $simulacion['iva']['posicion'] === 'a_pagar' ? 'table-warning' : 'table-success' }}">
                                        <td><strong>IVA Neto Estimado</strong></td>
                                        <td class="text-right"><strong>
                                            {{ $simulacion['iva']['posicion'] === 'a_pagar' ? '' : '-' }}${{ number_format(abs($simulacion['iva']['neto']), 2) }}
                                            <span class="badge {{ $simulacion['iva']['posicion'] === 'a_pagar' ? 'badge-warning' : 'badge-success' }} ml-1">
                                                {{ $simulacion['iva']['posicion'] === 'a_pagar' ? 'A PAGAR' : 'A FAVOR' }}
                                            </span>
                                        </strong></td>
                                    </tr>
                                    <tr class="thead-dark"><th colspan="2" class="px-3 py-2">ISR Provisional (Estimación Persona Moral)</th></tr>
                                    <tr>
                                        <td>Ingresos Acumulables (subtotal)</td>
                                        <td class="text-right">${{ number_format($simulacion['isr']['ingresos_acum'], 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td>Deducciones Autorizadas (subtotal gastos)</td>
                                        <td class="text-right text-danger">-${{ number_format($simulacion['isr']['deducciones'], 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td>Utilidad Fiscal Estimada</td>
                                        <td class="text-right">${{ number_format($simulacion['isr']['utilidad'], 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td>ISR Provisional (30%)</td>
                                        <td class="text-right">${{ number_format($simulacion['isr']['isr_estimado_30'], 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td>(-) ISR Retenido por Clientes</td>
                                        <td class="text-right text-danger">-${{ number_format($simulacion['isr']['isr_retenido'], 2) }}</td>
                                    </tr>
                                    <tr class="table-primary">
                                        <td><strong>ISR Neto Estimado a Enterar</strong></td>
                                        <td class="text-right"><strong>${{ number_format($simulacion['isr']['isr_neto'], 2) }}</strong></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="card-footer text-muted" style="font-size:0.72rem">
                            {{ $simulacion['nota'] }}
                        </div>
                    </div>
                </div>

                {{-- Conciliación PUE / PPD --}}
                <div class="col-md-6">
                    <div class="card card-info card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-exchange-alt mr-1"></i>Conciliación PUE vs PPD</h3>
                        </div>
                        <div class="card-body p-0">
                            <table class="table table-sm table-bordered mb-0 table-sim">
                                <tbody>
                                    <tr class="thead-dark"><th colspan="2" class="px-3 py-2">Facturas Emitidas Vigentes (tipo I)</th></tr>
                                    <tr>
                                        <td>PUE – Una sola exhibición <span class="badge badge-success">{{ $conciliacion['pue_count'] }}</span></td>
                                        <td class="text-right">${{ number_format($conciliacion['pue_monto'], 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td>PPD – Parcialidades / diferido <span class="badge badge-warning">{{ $conciliacion['ppd_count'] }}</span></td>
                                        <td class="text-right">${{ number_format($conciliacion['ppd_monto'], 2) }}</td>
                                    </tr>
                                    <tr class="thead-dark"><th colspan="2" class="px-3 py-2">Conciliación Complementos de Pago</th></tr>
                                    <tr>
                                        <td>PPD con complemento de pago registrado <span class="badge badge-success">{{ $conciliacion['ppd_cubiertos'] }}</span></td>
                                        <td class="text-right">${{ number_format($conciliacion['ppd_monto_cub'], 2) }}</td>
                                    </tr>
                                    <tr class="{{ $conciliacion['ppd_sin'] > 0 ? 'table-danger' : '' }}">
                                        <td>
                                            <strong>PPD SIN complemento de pago</strong>
                                            <span class="badge badge-{{ $conciliacion['ppd_sin'] > 0 ? 'danger' : 'success' }}">{{ $conciliacion['ppd_sin'] }}</span>
                                        </td>
                                        <td class="text-right {{ $conciliacion['ppd_sin'] > 0 ? 'text-danger font-weight-bold' : '' }}">
                                            ${{ number_format($conciliacion['ppd_monto_sin'], 2) }}
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>Importe cobrado vía complementos</td>
                                        <td class="text-right text-success">${{ number_format($conciliacion['cobrado_complementos'], 2) }}</td>
                                    </tr>
                                    <tr class="table-warning">
                                        <td><strong>Pendiente por cobrar (cartera)</strong></td>
                                        <td class="text-right"><strong>${{ number_format($conciliacion['pendiente_cobrar'], 2) }}</strong></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        @if(!empty($conciliacion['detalle_sin']))
                        <div class="card-footer p-0">
                            <div style="font-size:0.75rem; padding: 6px 10px; background:#fff3cd">
                                <strong><i class="fas fa-exclamation-triangle text-warning mr-1"></i>PPD sin complemento (top 10):</strong>
                                <table class="table table-xs mb-0 mt-1">
                                    <thead><tr><th style="font-size:0.7rem">UUID</th><th>Receptor</th><th class="text-right">Total</th><th class="text-right">Días</th></tr></thead>
                                    <tbody>
                                        @foreach($conciliacion['detalle_sin'] as $s)
                                        <tr>
                                            <td style="font-size:0.68rem"><code>{{ strtoupper($s['uuid']) }}</code></td>
                                            <td style="font-size:0.7rem">{{ $s['rfcReceptor'] }}</td>
                                            <td class="text-right" style="font-size:0.7rem">${{ number_format($s['total'], 0) }}</td>
                                            <td class="text-right {{ \Carbon\Carbon::now()->diffInDays(\Carbon\Carbon::parse($s['fecha'])) > 60 ? 'text-danger font-weight-bold' : '' }}" style="font-size:0.7rem">
                                                {{ \Carbon\Carbon::now()->diffInDays(\Carbon\Carbon::parse($s['fecha'])) }}d
                                            </td>
                                        </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- ================================================================ --}}
            {{-- FILA 4: CONCENTRACIÓN DE CLIENTES Y PROVEEDORES                 --}}
            {{-- ================================================================ --}}
            @if(!empty($concentracion['clientes']) || !empty($concentracion['proveedores']))
            <div class="row">
                <div class="col-md-6">
                    <div class="card card-primary card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-users mr-1"></i>Top 5 Clientes (Facturas vigentes)</h3>
                        </div>
                        <div class="card-body p-0">
                            <table class="table table-sm table-bordered mb-0 table-sim">
                                <thead class="thead-dark">
                                    <tr><th>#</th><th>RFC</th><th>Nombre</th><th class="text-right">Docs</th><th class="text-right">Total</th><th class="text-right">%</th></tr>
                                </thead>
                                <tbody>
                                    @foreach($concentracion['clientes'] as $i => $c)
                                    <tr class="{{ $c['pct'] > 60 ? 'table-danger' : ($c['pct'] > 40 ? 'table-warning' : '') }}">
                                        <td>{{ $i+1 }}</td>
                                        <td><code>{{ $c['rfc'] }}</code></td>
                                        <td>{{ Str::limit($c['nombre'], 25) }}</td>
                                        <td class="text-right">{{ $c['count'] }}</td>
                                        <td class="text-right">${{ number_format($c['total'], 0) }}</td>
                                        <td class="text-right"><strong>{{ $c['pct'] }}%</strong></td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card card-secondary card-outline">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-store mr-1"></i>Top 5 Proveedores (Gastos vigentes)</h3>
                        </div>
                        <div class="card-body p-0">
                            @if(empty($concentracion['proveedores']))
                                <p class="p-3 text-muted mb-0">Sin facturas recibidas en el periodo.</p>
                            @else
                            <table class="table table-sm table-bordered mb-0 table-sim">
                                <thead class="thead-dark">
                                    <tr><th>#</th><th>RFC</th><th>Nombre</th><th class="text-right">Docs</th><th class="text-right">Total</th><th class="text-right">%</th></tr>
                                </thead>
                                <tbody>
                                    @foreach($concentracion['proveedores'] as $i => $p)
                                    <tr class="{{ $p['pct'] > 70 ? 'table-warning' : '' }}">
                                        <td>{{ $i+1 }}</td>
                                        <td><code>{{ $p['rfc'] }}</code></td>
                                        <td>{{ Str::limit($p['nombre'], 25) }}</td>
                                        <td class="text-right">{{ $p['count'] }}</td>
                                        <td class="text-right">${{ number_format($p['total'], 0) }}</td>
                                        <td class="text-right"><strong>{{ $p['pct'] }}%</strong></td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
            @endif

            {{-- ================================================================ --}}
            {{-- FILA 5: CHECKLIST PRE-DECLARACIÓN                               --}}
            {{-- ================================================================ --}}
            <div class="row">
                <div class="col-12">
                    <div class="card card-success card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-clipboard-check mr-1"></i>
                                Checklist Pre-Declaración — Acciones antes de declarar
                            </h3>
                        </div>
                        <div class="card-body p-0">
                            <table class="table table-sm table-bordered mb-0">
                                <thead class="thead-dark">
                                    <tr>
                                        <th style="width:40px" class="text-center">Est.</th>
                                        <th style="width:80px">Prioridad</th>
                                        <th>Acción requerida</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($checklist as $item)
                                    <tr class="{{ !$item['ok'] ? ($item['nivel'] === 'alto' ? 'table-danger' : 'table-warning') : '' }}">
                                        <td class="text-center">
                                            <i class="fas fa-{{ $item['ok'] ? 'check-circle check-ok' : 'times-circle check-pend' }} fa-lg"></i>
                                        </td>
                                        <td>
                                            <span class="badge badge-{{ $item['nivel'] === 'alto' ? 'danger' : ($item['nivel'] === 'medio' ? 'warning' : 'info') }}">
                                                {{ strtoupper($item['nivel']) }}
                                            </span>
                                        </td>
                                        <td>{{ $item['accion'] }}</td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="card-footer text-muted" style="font-size:0.75rem">
                            <i class="fas fa-info-circle mr-1"></i>
                            Las acciones marcadas con <i class="fas fa-times-circle text-danger"></i> requieren atención antes de presentar la declaración del periodo.
                            Las marcadas con <i class="fas fa-check-circle text-success"></i> están cubiertas o son informativas.
                        </div>
                    </div>
                </div>
            </div>

            {{-- ================================================================ --}}
            {{-- FILA 6: RESUMEN DE DOCUMENTOS                                   --}}
            {{-- ================================================================ --}}
            <div class="row">
                <div class="col-12">
                    <div class="card card-default card-outline collapsed-card">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-chart-bar mr-1"></i>Resumen de Documentos del Periodo</h3>
                            <div class="card-tools">
                                <button type="button" class="btn btn-tool" data-card-widget="collapse">
                                    <i class="fas fa-plus"></i>
                                </button>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            <div class="row no-gutters">
                                <div class="col-md-6">
                                    <table class="table table-sm table-bordered mb-0 table-sim">
                                        <thead class="thead-dark"><tr><th colspan="2">Documentos Emitidos</th></tr></thead>
                                        <tbody>
                                            <tr><td>Ingresos (tipo I) vigentes</td><td class="text-right">{{ $resumen['emit_I_count'] }} — ${{ number_format($resumen['emit_I_monto'], 2) }}</td></tr>
                                            <tr><td>Egresos / NC (tipo E) vigentes</td><td class="text-right">{{ $resumen['emit_E_count'] }} — ${{ number_format($resumen['emit_E_monto'], 2) }}</td></tr>
                                            <tr><td>Complementos de pago (tipo P)</td><td class="text-right">{{ $resumen['emit_P_count'] }} — ${{ number_format($resumen['emit_P_monto'], 2) }}</td></tr>
                                            <tr><td>Nómina (tipo N)</td><td class="text-right">{{ $resumen['emit_N_count'] }}</td></tr>
                                            <tr class="table-danger"><td>Cancelados (todos los tipos)</td><td class="text-right">{{ $resumen['emit_cancel'] }}</td></tr>
                                            <tr class="table-primary"><td><strong>Neto Ingresos - Egresos</strong></td><td class="text-right"><strong>${{ number_format($resumen['neto_ingresos'], 2) }}</strong></td></tr>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="col-md-6">
                                    <table class="table table-sm table-bordered mb-0 table-sim">
                                        <thead class="thead-dark"><tr><th colspan="2">Documentos Recibidos</th></tr></thead>
                                        <tbody>
                                            <tr><td>Gastos/Compras (tipo I) vigentes</td><td class="text-right">{{ $resumen['rec_I_count'] }} — ${{ number_format($resumen['rec_I_monto'], 2) }}</td></tr>
                                            <tr><td>Total documentos recibidos</td><td class="text-right">{{ $resumen['rec_total'] }}</td></tr>
                                            <tr><td>Vigentes</td><td class="text-right">{{ $resumen['rec_vigentes'] }}</td></tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>
@endsection

@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-8">
                    <h4 class="m-0 text-dark">Análisis de Retenciones — {{ $nombreEmpresa }}</h4>
                    <small class="text-muted">
                        RFC: <strong>{{ $rfc }}</strong> &nbsp;|&nbsp;
                        Periodo: <strong>{{ \Carbon\Carbon::parse($fi)->format('d/m/Y') }}</strong> al
                        <strong>{{ \Carbon\Carbon::parse($ff)->format('d/m/Y') }}</strong>
                    </small>
                </div>
                <div class="col-sm-4 text-right">
                    <a href="{{ route('analisis-retenciones.report') }}" class="btn btn-sm btn-default">
                        <i class="fas fa-arrow-left mr-1"></i>Nuevo Análisis
                    </a>
                    <form action="{{ route('analisis-retenciones.excel') }}" method="POST" class="d-inline ml-1">
                        @csrf
                        <input type="hidden" name="rfc" value="{{ $rfc }}">
                        <input type="hidden" name="fecha_inicial" value="{{ $fi }}">
                        <input type="hidden" name="fecha_final" value="{{ $ff }}">
                        <button type="submit" class="btn btn-sm btn-success">
                            <i class="fas fa-file-excel mr-1"></i>Exportar a Excel
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">

            {{-- ================================================================
                 1. RESUMEN GENERAL
                 ================================================================ --}}
            <div class="row">
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box bg-info">
                        <div class="inner">
                            <h4>{{ number_format($resumen['totalCFDI']) }}</h4>
                            <p>CFDIs Analizados</p>
                        </div>
                        <div class="icon"><i class="fas fa-file-invoice"></i></div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box bg-teal">
                        <div class="inner">
                            <h4>{{ number_format($resumen['proveedoresUnicos']) }}</h4>
                            <p>Proveedores</p>
                        </div>
                        <div class="icon"><i class="fas fa-building"></i></div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box bg-primary">
                        <div class="inner">
                            <h4>${{ number_format($resumen['totalOps'], 0) }}</h4>
                            <p>Total Operaciones</p>
                        </div>
                        <div class="icon"><i class="fas fa-dollar-sign"></i></div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box bg-warning">
                        <div class="inner">
                            <h4>${{ number_format($resumen['totalIsrRet'], 2) }}</h4>
                            <p>ISR Retenido</p>
                        </div>
                        <div class="icon"><i class="fas fa-hand-holding-usd"></i></div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box bg-orange">
                        <div class="inner">
                            <h4>${{ number_format($resumen['totalIvaRet'], 2) }}</h4>
                            <p>IVA Retenido</p>
                        </div>
                        <div class="icon"><i class="fas fa-percent"></i></div>
                    </div>
                </div>
                <div class="col-md-2 col-sm-4 col-6">
                    <div class="small-box {{ count($alertas) > 0 ? 'bg-danger' : 'bg-success' }}">
                        <div class="inner">
                            <h4>{{ count($alertas) }}</h4>
                            <p>Alertas Detectadas</p>
                        </div>
                        <div class="icon"><i class="fas fa-exclamation-triangle"></i></div>
                    </div>
                </div>
            </div>

            {{-- ================================================================
                 2. ALERTAS Y VALIDACIONES FISCALES
                 ================================================================ --}}
            @if(count($alertas) > 0)
            <div class="card card-danger card-outline">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-exclamation-triangle mr-2 text-danger"></i>
                        Alertas y Validaciones Fiscales
                        <span class="badge badge-danger ml-2">{{ count($alertas) }}</span>
                    </h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-tool" data-card-widget="collapse">
                            <i class="fas fa-minus"></i>
                        </button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <table id="tablaAlertas" class="table table-sm table-hover mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th style="width:90px">Nivel</th>
                                <th style="width:200px">Tipo</th>
                                <th style="width:100px">Fecha</th>
                                <th style="width:140px">RFC Proveedor</th>
                                <th>Proveedor</th>
                                <th>Detalle</th>
                                <th>Acción sugerida</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($alertas as $alerta)
                            @php
                                $badgeClass = match($alerta['nivel']) {
                                    'alto'  => 'badge-danger',
                                    'medio' => 'badge-warning',
                                    default => 'badge-secondary',
                                };
                                $rowClass = match($alerta['nivel']) {
                                    'alto'  => 'table-danger',
                                    'medio' => 'table-warning',
                                    default => '',
                                };
                            @endphp
                            <tr class="{{ $rowClass }}">
                                <td><span class="badge {{ $badgeClass }}">{{ strtoupper($alerta['nivel']) }}</span></td>
                                <td><small><strong>{{ $alerta['tipo'] }}</strong></small></td>
                                <td><small>{{ $alerta['fecha'] }}</small></td>
                                <td><small class="font-monospace">{{ $alerta['rfc'] }}</small></td>
                                <td><small>{{ $alerta['proveedor'] }}</small></td>
                                <td>
                                    <small>{{ $alerta['detalle'] }}</small>
                                    @if($alerta['uuid'] !== '—')
                                        <br><small class="text-muted">UUID: <span class="font-monospace">{{ $alerta['uuid'] }}</span></small>
                                    @endif
                                </td>
                                <td><small class="text-muted">{{ $alerta['accion'] }}</small></td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @else
            <div class="alert alert-success">
                <i class="fas fa-check-circle mr-1"></i>
                No se detectaron alertas fiscales en el periodo analizado.
            </div>
            @endif

            {{-- ================================================================
                 3. DESGLOSE POR PROVEEDOR
                 ================================================================ --}}
            <div class="card card-primary card-outline">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-building mr-2"></i>Desglose por Proveedor
                    </h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-tool" data-card-widget="collapse">
                            <i class="fas fa-minus"></i>
                        </button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover table-bordered mb-0" id="tablaProveedores">
                            <thead class="thead-light">
                                <tr>
                                    <th>RFC</th>
                                    <th>Proveedor</th>
                                    <th>Tipo</th>
                                    <th class="text-center">CFDIs</th>
                                    <th class="text-right">Subtotal</th>
                                    <th class="text-right">IVA 16%</th>
                                    <th class="text-right">IVA 0%</th>
                                    <th class="text-right">ISR Retenido</th>
                                    <th class="text-right">IVA Retenido</th>
                                    <th class="text-right">Total CFDI</th>
                                    <th class="text-center">Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($proveedores as $prov)
                                @php
                                    $tieneAlerta = collect($alertas)->where('rfc', $prov['rfc'])->isNotEmpty();
                                    $rowCls = $tieneAlerta ? 'table-warning' : '';
                                @endphp
                                <tr class="{{ $rowCls }}">
                                    <td><small class="font-monospace">{{ $prov['rfc'] }}</small></td>
                                    <td>
                                        <small>{{ $prov['nombre'] }}</small>
                                        @if($prov['regimen'])
                                            <br><small class="text-muted">Régimen: {{ $prov['regimen'] }}</small>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <span class="badge {{ $prov['esPF'] ? 'badge-info' : 'badge-secondary' }}">
                                            {{ $prov['esPF'] ? 'PF' : 'PM' }}
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        {{ $prov['cfdiCount'] }}
                                        @if($prov['cfdiSinRet'] > 0)
                                            <br><small class="text-muted">{{ $prov['cfdiSinRet'] }} sin ret.</small>
                                        @endif
                                    </td>
                                    <td class="text-right"><small>${{ number_format($prov['subtotal'], 2) }}</small></td>
                                    <td class="text-right"><small>${{ number_format($prov['iva16'], 2) }}</small></td>
                                    <td class="text-right"><small>${{ number_format($prov['iva0'], 2) }}</small></td>
                                    <td class="text-right">
                                        <small class="{{ $prov['isrRet'] > 0 ? 'text-warning font-weight-bold' : 'text-muted' }}">
                                            ${{ number_format($prov['isrRet'], 2) }}
                                        </small>
                                    </td>
                                    <td class="text-right">
                                        <small class="{{ $prov['ivaRet'] > 0 ? 'text-warning font-weight-bold' : 'text-muted' }}">
                                            ${{ number_format($prov['ivaRet'], 2) }}
                                        </small>
                                    </td>
                                    <td class="text-right"><small>${{ number_format($prov['total'], 2) }}</small></td>
                                    <td class="text-center">
                                        @if($tieneAlerta)
                                            <i class="fas fa-exclamation-triangle text-warning" title="Tiene alertas"></i>
                                        @else
                                            <i class="fas fa-check-circle text-success" title="Sin alertas"></i>
                                        @endif
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="bg-light font-weight-bold">
                                <tr>
                                    <td colspan="4" class="text-right">TOTALES</td>
                                    <td class="text-right">${{ number_format($resumen['totalOps'], 2) }}</td>
                                    <td class="text-right">${{ number_format($resumen['totalIva16'], 2) }}</td>
                                    <td class="text-right">${{ number_format($resumen['totalIva0'], 2) }}</td>
                                    <td class="text-right text-warning">${{ number_format($resumen['totalIsrRet'], 2) }}</td>
                                    <td class="text-right text-warning">${{ number_format($resumen['totalIvaRet'], 2) }}</td>
                                    <td colspan="2"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            <div class="row">
                {{-- ================================================================
                     4. TOTALES PARA DECLARACIONES
                     ================================================================ --}}
                <div class="col-md-5">
                    <div class="card card-success card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-calculator mr-2"></i>Totales para Declaraciones
                            </h3>
                        </div>
                        <div class="card-body p-0">
                            <table class="table table-sm mb-0">
                                <thead class="thead-light">
                                    <tr>
                                        <th>Concepto</th>
                                        <th class="text-right">Importe</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr class="table-light">
                                        <td colspan="2"><strong><i class="fas fa-file-invoice-dollar mr-1"></i>ISR — Retenciones a Terceros</strong></td>
                                    </tr>
                                    <tr>
                                        <td class="pl-4">ISR retenido a enterar (honorarios, arrendamiento, etc.)</td>
                                        <td class="text-right font-weight-bold text-warning">${{ number_format($declaracion['isrRetenidoTotal'], 2) }}</td>
                                    </tr>
                                    <tr class="table-light">
                                        <td colspan="2"><strong><i class="fas fa-file-invoice-dollar mr-1"></i>IVA — Declaración Mensual</strong></td>
                                    </tr>
                                    <tr>
                                        <td class="pl-4">IVA acreditable (traslado 16%)</td>
                                        <td class="text-right text-success">${{ number_format($declaracion['ivaAcreditable16'], 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td class="pl-4">IVA acreditable (traslado 0%)</td>
                                        <td class="text-right text-muted">${{ number_format($declaracion['ivaAcreditable0'], 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td class="pl-4">IVA retenido (a favor del SAT)</td>
                                        <td class="text-right font-weight-bold text-warning">${{ number_format($declaracion['ivaRetenidoTotal'], 2) }}</td>
                                    </tr>
                                    <tr class="table-light">
                                        <td colspan="2"><strong><i class="fas fa-file-alt mr-1"></i>Bases Gravadas</strong></td>
                                    </tr>
                                    <tr>
                                        <td class="pl-4">Base gravada 16%</td>
                                        <td class="text-right">${{ number_format($declaracion['baseGravada16'], 2) }}</td>
                                    </tr>
                                    <tr>
                                        <td class="pl-4">Base gravada 0%</td>
                                        <td class="text-right">${{ number_format($declaracion['baseGravada0'], 2) }}</td>
                                    </tr>
                                    <tr class="table-light">
                                        <td colspan="2"><strong><i class="fas fa-chart-bar mr-1"></i>Resumen retenciones</strong></td>
                                    </tr>
                                    <tr>
                                        <td class="pl-4">CFDIs con retenciones</td>
                                        <td class="text-right">{{ number_format($resumen['cfdiConRet']) }}</td>
                                    </tr>
                                    <tr>
                                        <td class="pl-4">CFDIs sin retenciones</td>
                                        <td class="text-right">{{ number_format($resumen['cfdiSinRet']) }}</td>
                                    </tr>
                                    <tr>
                                        <td class="pl-4">CFDIs cancelados (excluidos)</td>
                                        <td class="text-right text-muted">{{ number_format($resumen['totalCancelados']) }}</td>
                                    </tr>
                                </tbody>
                                <tfoot class="bg-success text-white">
                                    <tr>
                                        <th>Total retenciones a enterar (ISR + IVA)</th>
                                        <th class="text-right">${{ number_format($resumen['totalRet'], 2) }}</th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>

                {{-- ================================================================
                     5. RECOMENDACIONES
                     ================================================================ --}}
                <div class="col-md-7">
                    <div class="card card-secondary card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-lightbulb mr-2"></i>Recomendaciones y Mejores Prácticas
                            </h3>
                        </div>
                        <div class="card-body">
                            @php
                                $alertasAltas  = collect($alertas)->where('nivel', 'alto');
                                $alertasMedias = collect($alertas)->where('nivel', 'medio');
                            @endphp

                            @if($alertasAltas->isNotEmpty())
                            <div class="callout callout-danger">
                                <h6><i class="fas fa-exclamation-circle mr-1"></i>Acciones urgentes ({{ $alertasAltas->count() }} alertas altas)</h6>
                                <ul class="mb-0 pl-3">
                                    @foreach($alertasAltas->unique('tipo') as $a)
                                        <li><small>{{ $a['tipo'] }}: {{ $a['accion'] }}</small></li>
                                    @endforeach
                                </ul>
                            </div>
                            @endif

                            @if($alertasMedias->isNotEmpty())
                            <div class="callout callout-warning">
                                <h6><i class="fas fa-exclamation-triangle mr-1"></i>Revisar antes de declarar ({{ $alertasMedias->count() }} alertas medias)</h6>
                                <ul class="mb-0 pl-3">
                                    @foreach($alertasMedias->unique('tipo') as $a)
                                        <li><small>{{ $a['tipo'] }}: {{ $a['accion'] }}</small></li>
                                    @endforeach
                                </ul>
                            </div>
                            @endif

                            <div class="callout callout-info">
                                <h6><i class="fas fa-info-circle mr-1"></i>Reglas generales de retención</h6>
                                <ul class="mb-0 pl-3">
                                    <li><small><strong>PF honorarios:</strong> ISR 10% del subtotal + IVA 10.666...% del IVA trasladado (⅔ del IVA 16%).</small></li>
                                    <li><small><strong>PF arrendamiento:</strong> ISR 10% del subtotal + IVA 10.666...% del IVA trasladado.</small></li>
                                    <li><small><strong>PM arrendamiento o fletes:</strong> IVA 4% (¼ del IVA) según art. 1-A LIVA.</small></li>
                                    <li><small><strong>ISR enterado:</strong> Se declara en pagos provisionales como "Retenciones efectuadas a terceros".</small></li>
                                    <li><small><strong>IVA retenido:</strong> Reduce el IVA acreditable; se entera junto con la declaración mensual de IVA.</small></li>
                                    <li><small><strong>DIOT:</strong> Reportar en el mes en que se <em>pague</em> el CFDI, no en la fecha de emisión.</small></li>
                                </ul>
                            </div>

                            <div class="callout callout-success">
                                <h6><i class="fas fa-check-circle mr-1"></i>Control interno sugerido</h6>
                                <ul class="mb-0 pl-3">
                                    <li><small>Verificar RFC y tipo de persona del proveedor antes de pagar.</small></li>
                                    <li><small>Solicitar constancia de situación fiscal actualizada a proveedores PF.</small></li>
                                    <li><small>Conciliar retenciones efectuadas vs. declaradas mes a mes.</small></li>
                                    <li><small>Revisar que el CFDI refleje correctamente las retenciones antes de procesar el pago.</small></li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ================================================================
                 6. TABLA DIOT
                 ================================================================ --}}
            <div class="card card-info card-outline collapsed-card">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-table mr-2"></i>Datos para DIOT
                        <small class="text-muted ml-2">(Declaración Informativa de Operaciones con Terceros)</small>
                    </h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-tool" data-card-widget="collapse">
                            <i class="fas fa-plus"></i>
                        </button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="callout callout-warning m-2 py-2">
                        <small>
                            <i class="fas fa-exclamation-triangle mr-1"></i>
                            <strong>Nota:</strong> La DIOT se reporta con base en el <strong>mes de pago</strong>, no de emisión del CFDI.
                            Usar estos datos como base y ajustar según pagos efectivamente realizados en el periodo.
                        </small>
                    </div>
                    <div class="table-responsive">
                        <table id="tablaDIOT" class="table table-sm table-bordered table-hover mb-0">
                            <thead class="thead-dark">
                                <tr>
                                    <th>RFC</th>
                                    <th>Proveedor</th>
                                    <th>Tipo de Tercero</th>
                                    <th class="text-right">Base Grav. 16%</th>
                                    <th class="text-right">IVA Pagado 16%</th>
                                    <th class="text-right">Base Grav. 0%</th>
                                    <th class="text-right">IVA Pagado 0%</th>
                                    <th class="text-right">IVA Retenido</th>
                                    <th class="text-right">ISR Retenido</th>
                                    <th class="text-right">Total Pagado</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($diot as $d)
                                <tr>
                                    <td><small class="font-monospace">{{ $d['rfc'] }}</small></td>
                                    <td><small>{{ $d['nombre'] }}</small></td>
                                    <td><small>{{ $d['tipo'] }}</small></td>
                                    <td class="text-right"><small>${{ number_format($d['baseGrav16'], 2) }}</small></td>
                                    <td class="text-right"><small>${{ number_format($d['iva16'], 2) }}</small></td>
                                    <td class="text-right"><small>${{ number_format($d['baseGrav0'], 2) }}</small></td>
                                    <td class="text-right"><small>${{ number_format($d['iva0'], 2) }}</small></td>
                                    <td class="text-right"><small class="text-warning">${{ number_format($d['ivaRet'], 2) }}</small></td>
                                    <td class="text-right"><small class="text-warning">${{ number_format($d['isrRet'], 2) }}</small></td>
                                    <td class="text-right"><small>${{ number_format($d['totalPagado'], 2) }}</small></td>
                                </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="bg-dark text-white">
                                <tr>
                                    <th colspan="3">TOTALES</th>
                                    <th class="text-right">${{ number_format($declaracion['baseGravada16'], 2) }}</th>
                                    <th class="text-right">${{ number_format($declaracion['ivaAcreditable16'], 2) }}</th>
                                    <th class="text-right">${{ number_format($declaracion['baseGravada0'], 2) }}</th>
                                    <th class="text-right">${{ number_format($declaracion['ivaAcreditable0'], 2) }}</th>
                                    <th class="text-right">${{ number_format($declaracion['ivaRetenidoTotal'], 2) }}</th>
                                    <th class="text-right">${{ number_format($declaracion['isrRetenidoTotal'], 2) }}</th>
                                    <th class="text-right">${{ number_format($declaracion['totalOperaciones'], 2) }}</th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            {{-- ================================================================
                 6.5 CFDIs CON RETENCIÓN (ISR y/o IVA retenido)
                 ================================================================ --}}
            @if(count($conRetencion) > 0)
            <div class="card card-warning card-outline">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-hand-holding-usd mr-2"></i>CFDIs con retención
                        <span class="badge badge-warning ml-2">{{ count($conRetencion) }}</span>
                    </h3>
                    <div class="card-tools">
                        <small class="text-muted">
                            ISR ret.: <strong>${{ number_format(collect($conRetencion)->sum('isrRet'), 2) }}</strong>
                            &nbsp;·&nbsp;
                            IVA ret.: <strong>${{ number_format(collect($conRetencion)->sum('ivaRet'), 2) }}</strong>
                            &nbsp;·&nbsp;
                            Pagado PPD en periodo: <strong class="text-success">${{ number_format(collect($conRetencion)->sum('montoPagadoPeriodo'), 2) }}</strong>
                        </small>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table id="tablaConRetencion" class="table table-sm table-hover table-bordered mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>P</th>
                                    <th>X</th>
                                    <th>R</th>
                                    <th>UUID</th>
                                    <th>Fecha</th>
                                    <th>Serie</th>
                                    <th>Folio</th>
                                    <th>RFC Emisor</th>
                                    <th>Nombre Emisor</th>
                                    <th>Régimen Emisor</th>
                                    <th>RFC Receptor</th>
                                    <th>Nombre Receptor</th>
                                    <th>PF/PM</th>
                                    <th>Uso CFDI</th>
                                    <th>Método Pago</th>
                                    <th>Forma Pago</th>
                                    <th>Descripción</th>
                                    <th class="text-right">Subtotal</th>
                                    <th class="text-right">Descuento</th>
                                    <th class="text-right">Base Gravable</th>
                                    <th class="text-right">IVA 16%</th>
                                    <th class="text-right">IVA 0%</th>
                                    <th class="text-right">ISR Retenido</th>
                                    <th class="text-right">IVA Retenido</th>
                                    <th class="text-right">Total</th>
                                    <th>Fecha Pago (PPD)</th>
                                    <th class="text-right">Monto Pagado</th>
                                    <th>Estado SAT</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($conRetencion as $doc)
                                @php
                                    $cFecha  = explode('-', substr($doc['fecha'], 0, 10));
                                    $cUuid   = $doc['uuid'] ?? '';
                                    $cUrlPdf = $cUuid ? route('cfdi.proxy', [$rfc, 'RecibidasSAT', $cFecha[0] ?? date('Y'), $cFecha[1] ?? date('m'), $cUuid.'.pdf']) : null;
                                    $cUrlXml = $cUuid ? route('cfdi.proxy', [$rfc, 'RecibidasSAT', $cFecha[0] ?? date('Y'), $cFecha[1] ?? date('m'), $cUuid.'.xml']) : null;
                                @endphp
                                <tr @if($doc['pagoPeriodoAnterior'] ?? false) class="table-warning" title="Factura PPD emitida en un periodo anterior, pagada dentro del periodo consultado" @endif>
                                    <td>
                                        @if($cUrlPdf)
                                            <button onclick="abrirVisor('{{ $cUrlPdf }}','pdf','{{ strtoupper($cUuid) }}')" class="btn btn-xs btn-danger px-1 py-0"><i class="fas fa-file-pdf"></i></button>
                                        @endif
                                    </td>
                                    <td>
                                        @if($cUrlXml)
                                            <button onclick="abrirVisor('{{ $cUrlXml }}','xml','{{ strtoupper($cUuid) }}')" class="btn btn-xs btn-success px-1 py-0"><i class="fas fa-file-code"></i></button>
                                        @endif
                                    </td>
                                    <td>
                                        @if($cUuid)
                                            <button onclick="abrirRedDocumentos('{{ $rfc }}','{{ $cUuid }}','recibidas')" class="btn btn-xs btn-warning px-1 py-0" title="Red de documentos"><i class="fab fa-hubspot"></i></button>
                                        @endif
                                    </td>
                                    <td class="text-monospace" style="font-size:0.68rem">{{ strtoupper($cUuid) }}</td>
                                    <td><small>{{ $doc['fecha'] }}</small></td>
                                    <td><small>{{ $doc['serie'] }}</small></td>
                                    <td><small>{{ $doc['folio'] }}</small></td>
                                    <td><small class="font-monospace">{{ $doc['rfcEmisor'] }}</small></td>
                                    <td><small>{{ $doc['nombreEmisor'] }}</small></td>
                                    <td><small>{{ $doc['regimenEmisor'] }}</small></td>
                                    <td><small class="font-monospace">{{ $doc['rfcReceptor'] }}</small></td>
                                    <td><small>{{ $doc['nombreReceptor'] }}</small></td>
                                    <td class="text-center">
                                        <span class="badge {{ $doc['esPF'] ? 'badge-info' : 'badge-secondary' }}">
                                            {{ $doc['esPF'] ? 'PF' : 'PM' }}
                                        </span>
                                    </td>
                                    <td><small>{{ $doc['usoCFDI'] }}</small></td>
                                    <td><small>{{ $doc['metodoPago'] }}</small></td>
                                    <td><small>{{ $doc['formaPago'] }}</small></td>
                                    <td><small title="{{ $doc['descripcion'] }}">{{ \Illuminate\Support\Str::limit($doc['descripcion'], 80) }}</small></td>
                                    <td class="text-right"><small>${{ number_format($doc['subtotal'], 2) }}</small></td>
                                    <td class="text-right"><small>${{ number_format($doc['descuento'], 2) }}</small></td>
                                    <td class="text-right"><small>${{ number_format($doc['base'], 2) }}</small></td>
                                    <td class="text-right"><small>${{ number_format($doc['iva16'], 2) }}</small></td>
                                    <td class="text-right"><small>${{ number_format($doc['iva0'], 2) }}</small></td>
                                    <td class="text-right"><small class="{{ $doc['isrRet'] > 0 ? 'text-warning' : 'text-muted' }}">${{ number_format($doc['isrRet'], 2) }}</small></td>
                                    <td class="text-right"><small class="{{ $doc['ivaRet'] > 0 ? 'text-warning' : 'text-muted' }}">${{ number_format($doc['ivaRet'], 2) }}</small></td>
                                    <td class="text-right"><small>${{ number_format($doc['total'], 2) }}</small></td>
                                    <td>
                                        @forelse($doc['pagosPPD'] ?? [] as $p)
                                            <small class="d-block text-success">{{ $p['fechaPago'] }}</small>
                                        @empty
                                            <small class="text-muted">—</small>
                                        @endforelse
                                        @if($doc['pagoPeriodoAnterior'] ?? false)
                                            <span class="badge badge-warning" title="Emitida en periodo anterior, pagada en el periodo consultado">Periodo ant.</span>
                                        @endif
                                    </td>
                                    <td class="text-right">
                                        @if(($doc['montoPagadoPeriodo'] ?? 0) > 0)
                                            <small class="text-success font-weight-bold">${{ number_format($doc['montoPagadoPeriodo'], 2) }}</small>
                                        @else
                                            <small class="text-muted">—</small>
                                        @endif
                                    </td>
                                    <td><small>{{ $doc['status'] }}</small></td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            @endif

            {{-- ================================================================
                 7. DETALLE POR CFDI (colapsado por defecto)
                 ================================================================ --}}
            @if(count($proveedores) > 0)
            <div class="card card-secondary card-outline collapsed-card">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="fas fa-list-alt mr-2"></i>Detalle por CFDI
                        <span class="badge badge-secondary ml-2">{{ $resumen['totalCFDI'] }}</span>
                    </h3>
                    <div class="card-tools">
                        <button type="button" class="btn btn-tool" data-card-widget="collapse">
                            <i class="fas fa-plus"></i>
                        </button>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover table-bordered mb-0" id="tablaCFDI">
                            <thead class="thead-light">
                                <tr>
                                    <th>P</th>
                                    <th>X</th>
                                    <th>R</th>
                                    <th>UUID</th>
                                    <th>Fecha</th>
                                    <th>Serie</th>
                                    <th>Folio</th>
                                    <th>RFC Emisor</th>
                                    <th>Nombre Emisor</th>
                                    <th>Régimen Emisor</th>
                                    <th>RFC Receptor</th>
                                    <th>Nombre Receptor</th>
                                    <th>PF/PM</th>
                                    <th>Uso CFDI</th>
                                    <th>Método Pago</th>
                                    <th>Forma Pago</th>
                                    <th>Descripción</th>
                                    <th class="text-right">Subtotal</th>
                                    <th class="text-right">Descuento</th>
                                    <th class="text-right">Base Gravable</th>
                                    <th class="text-right">IVA 16%</th>
                                    <th class="text-right">IVA 0%</th>
                                    <th class="text-right">ISR Retenido</th>
                                    <th class="text-right">IVA Retenido</th>
                                    <th class="text-right">Total</th>
                                    <th>Estado SAT</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($proveedores as $prov)
                                    @foreach($prov['docs'] as $doc)
                                    @php
                                        $cuadra     = $doc['diferencia'] <= 1.00;
                                        $dFecha     = explode('-', substr($doc['fecha'], 0, 10));
                                        $dUuid      = $doc['uuid'] ?? '';
                                        $dUrlPdf    = $dUuid ? route('cfdi.proxy', [$rfc, 'RecibidasSAT', $dFecha[0] ?? date('Y'), $dFecha[1] ?? date('m'), $dUuid.'.pdf']) : null;
                                        $dUrlXml    = $dUuid ? route('cfdi.proxy', [$rfc, 'RecibidasSAT', $dFecha[0] ?? date('Y'), $dFecha[1] ?? date('m'), $dUuid.'.xml']) : null;
                                    @endphp
                                    <tr class="{{ !$cuadra ? 'table-danger' : '' }}">
                                        <td>
                                            @if($dUrlPdf)
                                                <button onclick="abrirVisor('{{ $dUrlPdf }}','pdf','{{ strtoupper($dUuid) }}')" class="btn btn-xs btn-danger px-1 py-0"><i class="fas fa-file-pdf"></i></button>
                                            @endif
                                        </td>
                                        <td>
                                            @if($dUrlXml)
                                                <button onclick="abrirVisor('{{ $dUrlXml }}','xml','{{ strtoupper($dUuid) }}')" class="btn btn-xs btn-success px-1 py-0"><i class="fas fa-file-code"></i></button>
                                            @endif
                                        </td>
                                        <td>
                                            @if($dUuid)
                                                <button onclick="abrirRedDocumentos('{{ $rfc }}','{{ $dUuid }}','recibidas')" class="btn btn-xs btn-warning px-1 py-0" title="Red de documentos"><i class="fab fa-hubspot"></i></button>
                                            @endif
                                        </td>
                                        <td class="text-monospace" style="font-size:0.68rem">{{ strtoupper($dUuid) }}</td>
                                        <td><small>{{ $doc['fecha'] }}</small></td>
                                        <td><small>{{ $doc['serie'] }}</small></td>
                                        <td><small>{{ $doc['folio'] }}</small></td>
                                        <td><small class="font-monospace">{{ $doc['rfcEmisor'] }}</small></td>
                                        <td><small>{{ $doc['nombreEmisor'] }}</small></td>
                                        <td><small>{{ $doc['regimenEmisor'] }}</small></td>
                                        <td><small class="font-monospace">{{ $doc['rfcReceptor'] }}</small></td>
                                        <td><small>{{ $doc['nombreReceptor'] }}</small></td>
                                        <td class="text-center">
                                            <span class="badge {{ $doc['esPF'] ? 'badge-info' : 'badge-secondary' }}">
                                                {{ $doc['esPF'] ? 'PF' : 'PM' }}
                                            </span>
                                        </td>
                                        <td><small>{{ $doc['usoCFDI'] }}</small></td>
                                        <td><small>{{ $doc['metodoPago'] }}</small></td>
                                        <td><small>{{ $doc['formaPago'] }}</small></td>
                                        <td><small title="{{ $doc['descripcion'] }}">{{ \Illuminate\Support\Str::limit($doc['descripcion'], 80) }}</small></td>
                                        <td class="text-right"><small>${{ number_format($doc['subtotal'], 2) }}</small></td>
                                        <td class="text-right"><small>${{ number_format($doc['descuento'], 2) }}</small></td>
                                        <td class="text-right"><small>${{ number_format($doc['base'], 2) }}</small></td>
                                        <td class="text-right"><small>${{ number_format($doc['iva16'], 2) }}</small></td>
                                        <td class="text-right"><small>${{ number_format($doc['iva0'], 2) }}</small></td>
                                        <td class="text-right"><small class="{{ $doc['isrRet'] > 0 ? 'text-warning' : 'text-muted' }}">${{ number_format($doc['isrRet'], 2) }}</small></td>
                                        <td class="text-right"><small class="{{ $doc['ivaRet'] > 0 ? 'text-warning' : 'text-muted' }}">${{ number_format($doc['ivaRet'], 2) }}</small></td>
                                        <td class="text-right"><small>${{ number_format($doc['total'], 2) }}</small></td>
                                        <td><small>{{ $doc['status'] }}</small></td>
                                    </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            @endif

        </div>{{-- /container-fluid --}}
    </div>{{-- /content --}}
</div>{{-- /content-wrapper --}}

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

{{-- Modal reutilizable: red de documentos relacionados (activado con abrirRedDocumentos) --}}
@include('components.modal-red-documentos')

@section('features')
<link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
<link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-responsive/css/responsive.bootstrap4.min.css') }}">
<link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-buttons/css/buttons.bootstrap4.min.css') }}">
<style>
    .font-monospace { font-family: SFMono-Regular, Menlo, monospace; font-size: 0.82em; }
    .dt-buttons { margin-bottom: 0.5rem !important; }
    @media print {
        .btn, .card-tools, .breadcrumb { display: none !important; }
        .collapsed-card .card-body { display: block !important; }
    }
</style>
@endsection

@section('scripts')
<script src="{{ asset('adminlte/plugins/datatables/jquery.dataTables.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-bs4/js/dataTables.bootstrap4.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-responsive/js/dataTables.responsive.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-responsive/js/responsive.bootstrap4.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-buttons/js/dataTables.buttons.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-buttons/js/buttons.bootstrap4.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/jszip/jszip.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-buttons/js/buttons.html5.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-buttons/js/buttons.print.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-buttons/js/buttons.colVis.min.js') }}"></script>
<script>
$(function() {
    var rfc     = '{{ $rfc }}';
    var periodo = '{{ \Carbon\Carbon::parse($fi)->format("d/m/Y") }} a {{ \Carbon\Carbon::parse($ff)->format("d/m/Y") }}';

    function makeButtons(titulo, skipCols) {
        var nombre = 'Analisis de retenciones - ' + rfc + ' - ' + periodo + ' - ' + titulo;
        var expOpts = skipCols
            ? { modifier: { search: 'applied', order: 'applied' }, columns: function(idx) { return skipCols.indexOf(idx) === -1; } }
            : {};
        return [
            {
                extend: 'colvis',
                text: '<i class="fas fa-columns mr-1"></i>Columnas',
                className: 'btn btn-secondary btn-sm'
            },
            {
                extend: 'excel',
                text: '<i class="fas fa-file-excel mr-1"></i>Excel',
                className: 'btn btn-success btn-sm',
                filename: nombre,
                title: nombre,
                exportOptions: expOpts
            }
        ];
    }

    var dtBase = {
        paging:    true,
        pageLength: 15,
        searching: true,
        ordering:  true,
        info:      true,
        dom: 'Bfrtip',
        language: {
            search:      'Buscar:',
            lengthMenu:  'Mostrar _MENU_ registros',
            info:        'Mostrando _START_ a _END_ de _TOTAL_ registros',
            infoEmpty:   'Sin registros',
            paginate:    { previous: 'Anterior', next: 'Siguiente' },
            zeroRecords: 'No se encontraron resultados'
        }
    };

    $('#tablaProveedores').DataTable($.extend({}, dtBase, {
        scrollX: true,
        buttons: makeButtons('Desglose por Proveedor')
    }));

    var dtDIOT = $('#tablaDIOT').DataTable($.extend({}, dtBase, {
        scrollX: true,
        buttons: makeButtons('Datos para DIOT')
    }));

    var dtCFDI = $('#tablaCFDI').DataTable($.extend({}, dtBase, {
        scrollX: true,
        columnDefs: [
            { orderable: false, targets: [0, 1, 2] },
            { visible: false, targets: [5, 6, 7, 9, 10, 11, 13, 14, 15, 16] }
        ],
        buttons: makeButtons('Detalle por CFDI', [0, 1, 2])
    }));

    @if(count($conRetencion) > 0)
    $('#tablaConRetencion').DataTable($.extend({}, dtBase, {
        scrollX: true,
        columnDefs: [
            { orderable: false, targets: [0, 1, 2] },
            { visible: false, targets: [5, 6, 7, 9, 10, 11, 13, 14, 15, 16] }
        ],
        buttons: makeButtons('CFDIs con Retencion', [0, 1, 2])
    }));
    @endif

    @if(count($alertas) > 0)
    $('#tablaAlertas').DataTable($.extend({}, dtBase, {
        scrollX: true,
        buttons: makeButtons('Alertas y Validaciones Fiscales')
    }));
    @endif

    // Las tablas colapsadas inicializan ocultas y las columnas quedan desalineadas.
    // Al expandir la card se reajusta el ancho de columnas.
    $(document).on('expanded.lte.cardwidget', function() {
        setTimeout(function() {
            dtDIOT.columns.adjust().draw(false);
            dtCFDI.columns.adjust().draw(false);
        }, 100);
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
@endsection

@php
    $money = fn($v) => '$' . number_format((float) $v, 2);
    $isrMes  = $ingresos_isr['mes'];
    $isrAcum = $ingresos_isr['acumulado'];
    // Logo embebido en base64: DomPDF no resuelve rutas/URLs de forma confiable.
    $logoPath = public_path('adminlte/dist/img/logo-bfd.png');
    $logo = is_file($logoPath)
        ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath))
        : null;

    // Nombre + primer apellido (paterno) para la trazabilidad de auditoría.
    $nombreUsuario = fn($u) => $u
        ? (trim(($u->name ?? '') . ' ' . ($u->apellido_paterno ?? '')) ?: 'N/D')
        : 'N/D';
    $sumaRet = function (array $filas, array $campos) {
        $t = array_fill_keys($campos, 0.0);
        foreach ($filas as $f) foreach ($campos as $k) $t[$k] += $f[$k] ?? 0;
        return $t;
    };
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Determinación de Impuestos — {{ $rfc }} — {{ $nombreMes }} {{ $ejercicio }}</title>
    <style>
        @page { margin: 22px 18px 34px 18px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 7pt; color: #212529; }
        h1 { font-size: 22pt; margin: 0; color: #0d3b8e; }
        .brand { width: 100%; margin: 0 0 10px 0; }
        .brand td { border: 0; padding: 0; vertical-align: middle; }
        .brand td.logo { white-space: nowrap; }
        .brand td.logo img { height: 64px; }
        .brand td.title { text-align: center; }
        h2 { font-size: 9.5pt; margin: 14px 0 4px 0; padding-bottom: 2px; border-bottom: 1.5px solid #0d3b8e; color: #0d3b8e; }
        h3 { font-size: 8.5pt; margin: 8px 0 3px 0; }
        .sub { font-size: 7.5pt; color: #6c757d; margin: 0 0 8px 0; }
        table { width: 100%; border-collapse: collapse; }
        .meta td { border: 1px solid #adb5bd; padding: 3px 5px; font-size: 7.5pt; }
        .meta .lbl { background: #f1f3f5; font-weight: bold; width: 13%; }
        .data th, .data td { border: 1px solid #adb5bd; padding: 2px 3px; text-align: right; }
        .data th { background: #0d3b8e; color: #fff; text-align: center; font-weight: bold; }
        .data th.info { background: #0c5460; }
        .data th.dark { background: #343a40; }
        .data th.danger { background: #842029; }
        .data th.sec { background: #5a6268; }
        .data td.l, .data th.l { text-align: left; }
        .tot { background: #e9ecef; font-weight: bold; }
        .ok { background: #d1e7dd; font-weight: bold; }
        .neg { color: #842029; }
        .mut { color: #6c757d; }
        .nota { font-size: 6.5pt; color: #6c757d; margin: 3px 0 0 0; }
        .avoid { page-break-inside: avoid; }
        .badge { display: inline-block; padding: 3px 8px; border: 1px solid #adb5bd; font-weight: bold; font-size: 8pt; }
        .footer { position: fixed; bottom: -22px; left: 0; right: 0; font-size: 6.5pt; color: #6c757d; }
    </style>
</head>
<body>

<div class="footer">
    {{ $rfc }} · {{ $nombreMes }} {{ $ejercicio }} · Generado {{ $generadoEn->format('d/m/Y H:i') }}
    por {{ $nombreUsuario($usuario) }} — documento de evidencia para auditoría
</div>

<table class="brand">
    <tr>
        @if($logo)
            <td class="logo"><img src="{{ $logo }}" alt="Logo"></td>
        @endif
        <td class="title"><h1>Determinación de Impuestos</h1></td>
    </tr>
</table>

<table class="meta avoid">
    <tr>
        <td class="lbl">Empresa</td>
        <td>{{ $razonsocial ?? 'N/D' }}</td>
        <td class="lbl">RFC</td>
        <td>{{ $rfc }}</td>
        <td class="lbl">Periodo</td>
        <td>{{ $nombreMes }} {{ $ejercicio }}</td>
    </tr>
    <tr>
        <td class="lbl">Generado por</td>
        <td>{{ $nombreUsuario($usuario) }}@if(!empty($usuario->email)) &lt;{{ $usuario->email }}&gt;@endif</td>
        <td class="lbl">Fecha de cálculo</td>
        <td>
            {{ optional($calculo->calculado_at ?? $calculo->created_at)->format('d/m/Y H:i') ?: 'N/D' }}
            @if($calculo->user) (por {{ $nombreUsuario($calculo->user) }})@endif
        </td>
        <td class="lbl">Fecha de generación</td>
        <td>{{ $generadoEn->format('d/m/Y H:i:s') }}</td>
    </tr>
</table>

{{-- ── 1. Ingresos para ISR ───────────────────────────────────────────── --}}
<h2>1. Ingresos para ISR</h2>
<table class="data avoid">
    <thead>
        <tr>
            <th rowspan="2" class="l dark">Categoría</th>
            <th colspan="6">Vigentes del mes ({{ $nombreMes }})</th>
            <th colspan="6" class="info">Acumulado (ene → {{ $nombreMes }})</th>
        </tr>
        <tr>
            <th>#</th><th>Subtotal sin ISAN</th><th>ISAN</th><th>Subtotal + ISAN</th><th>IVA</th><th>Total</th>
            <th class="info">#</th><th class="info">Subtotal sin ISAN</th><th class="info">ISAN</th><th class="info">Subtotal + ISAN</th><th class="info">IVA</th><th class="info">Total</th>
        </tr>
    </thead>
    <tbody>
        @foreach(\App\Services\DeterminacionImpuestosService::CATEGORIAS_ISR as $cat)
            @continue(in_array($cat, ['Aplicacion de Anticipo', 'Notas de Credito'], true))
            @php $m = $isrMes['categorias'][$cat]; $a = $isrAcum['categorias'][$cat]; @endphp
            <tr>
                <td class="l">{{ $cat }}</td>
                <td>{{ $m['num'] }}</td><td>{{ $money($m['subtotal']) }}</td><td>{{ $money($m['isan']) }}</td><td>{{ $money($m['subtotal_isan']) }}</td><td>{{ $money($m['iva']) }}</td><td>{{ $money($m['total']) }}</td>
                <td>{{ $a['num'] }}</td><td>{{ $money($a['subtotal']) }}</td><td>{{ $money($a['isan']) }}</td><td>{{ $money($a['subtotal_isan']) }}</td><td>{{ $money($a['iva']) }}</td><td>{{ $money($a['total']) }}</td>
            </tr>
        @endforeach
        @php $tm = $isrMes['total_ingresos']; $ta = $isrAcum['total_ingresos']; @endphp
        <tr class="tot">
            <td class="l">(=) Total Ingresos del periodo</td>
            <td>{{ $tm['num'] }}</td><td>{{ $money($tm['subtotal']) }}</td><td>{{ $money($tm['isan']) }}</td><td>{{ $money($tm['subtotal_isan']) }}</td><td>{{ $money($tm['iva']) }}</td><td>{{ $money($tm['total']) }}</td>
            <td>{{ $ta['num'] }}</td><td>{{ $money($ta['subtotal']) }}</td><td>{{ $money($ta['isan']) }}</td><td>{{ $money($ta['subtotal_isan']) }}</td><td>{{ $money($ta['iva']) }}</td><td>{{ $money($ta['total']) }}</td>
        </tr>
        @php $am = $isrMes['aplic_anticipo']; $aa = $isrAcum['aplic_anticipo']; @endphp
        <tr>
            <td class="l">(-) Aplicación de Anticipo</td>
            <td>{{ $am['num'] }}</td><td>{{ $money($am['subtotal']) }}</td><td>{{ $money($am['isan']) }}</td><td>{{ $money($am['subtotal_isan']) }}</td><td>{{ $money($am['iva']) }}</td><td>{{ $money($am['total']) }}</td>
            <td>{{ $aa['num'] }}</td><td>{{ $money($aa['subtotal']) }}</td><td>{{ $money($aa['isan']) }}</td><td>{{ $money($aa['subtotal_isan']) }}</td><td>{{ $money($aa['iva']) }}</td><td>{{ $money($aa['total']) }}</td>
        </tr>
        <tr>
            <td class="l">(-) ISAN</td>
            <td colspan="2"></td><td>{{ $money($isrMes['isan_total']) }}</td><td colspan="3"></td>
            <td colspan="2"></td><td>{{ $money($isrAcum['isan_total']) }}</td><td colspan="3"></td>
        </tr>
        @php $km = $isrMes['acumulable']; $ka = $isrAcum['acumulable']; @endphp
        <tr class="ok">
            <td class="l">(=) Total ingresos acumulables</td>
            <td></td><td>{{ $money($km['subtotal']) }}</td><td></td><td>{{ $money($km['subtotal_isan']) }}</td><td>{{ $money($km['iva']) }}</td><td>{{ $money($km['total']) }}</td>
            <td></td><td>{{ $money($ka['subtotal']) }}</td><td></td><td>{{ $money($ka['subtotal_isan']) }}</td><td>{{ $money($ka['iva']) }}</td><td>{{ $money($ka['total']) }}</td>
        </tr>
        @php $nm = $isrMes['notas_credito']; $na = $isrAcum['notas_credito']; @endphp
        <tr class="neg">
            <td class="l">Notas de Crédito</td>
            <td>{{ $nm['num'] }}</td><td>{{ $money($nm['subtotal']) }}</td><td>{{ $money($nm['isan']) }}</td><td>{{ $money($nm['subtotal_isan']) }}</td><td>{{ $money($nm['iva']) }}</td><td>{{ $money($nm['total']) }}</td>
            <td>{{ $na['num'] }}</td><td>{{ $money($na['subtotal']) }}</td><td>{{ $money($na['isan']) }}</td><td>{{ $money($na['subtotal_isan']) }}</td><td>{{ $money($na['iva']) }}</td><td>{{ $money($na['total']) }}</td>
        </tr>
    </tbody>
</table>

{{-- ── 2. Cancelaciones ───────────────────────────────────────────────── --}}
<h2>2. Cancelaciones</h2>
<table class="data avoid">
    <thead>
        <tr>
            <th rowspan="2" class="l dark">Categoría</th>
            <th colspan="5" class="danger">Emitidas en ejercicios / periodos anteriores</th>
            <th colspan="4" class="sec">Mismo periodo de emisión</th>
        </tr>
        <tr>
            <th class="danger">Ejerc. ant.</th><th class="danger">Periodos ant.</th><th class="danger">Subtotal</th><th class="danger">IVA</th><th class="danger">Total</th>
            <th class="sec">#</th><th class="sec">Subtotal</th><th class="sec">IVA</th><th class="sec">Total</th>
        </tr>
    </thead>
    <tbody>
        @foreach($cancelaciones as $cat => $d)
            <tr>
                <td class="l">{{ $cat }}</td>
                <td>{{ $d['ej_ant_num'] }}</td><td>{{ $d['per_ant_num'] }}</td>
                <td>{{ $money($d['ant_subtotal']) }}</td><td>{{ $money($d['ant_iva']) }}</td><td>{{ $money($d['ant_total']) }}</td>
                <td>{{ $d['mismo_num'] }}</td><td>{{ $money($d['mismo_subtotal']) }}</td><td>{{ $money($d['mismo_iva']) }}</td><td>{{ $money($d['mismo_total']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
<p class="nota">CFDI cancelados durante {{ $nombreMes }} {{ $ejercicio }}, según su fecha de emisión.</p>

{{-- ── 3. Flujo para IVA ──────────────────────────────────────────────── --}}
<h2>3. Flujo para IVA</h2>
@php
    $filasPos  = ['factura_pue' => 'Factura PUE', 'anticipos_pue' => '(+) Anticipos PUE', 'comp_pagos' => '(+) Complemento de Pagos'];
    $filasNeg  = ['notas_credito' => '(-) Notas de crédito (contra Fact. PUE)', 'aplic_pue' => '(-) Aplic. Anticipo (contra Fact. PUE)'];
    $filasInfo = ['notas_credito_ppd' => 'Notas de crédito (contra Fact. PPD) — informativo', 'aplic_ppd' => 'Aplic. Anticipo (contra Fact. PPD) — informativo'];
@endphp
@foreach(['trasladado' => 'IVA Trasladado', 'acreditable' => 'IVA Acreditable'] as $key => $titulo)
    @php $c = $flujo_iva[$key]; @endphp
    <h3>{{ $titulo }}</h3>
    <table class="data avoid">
        <thead>
            <tr>
                <th class="l">Concepto</th><th>Costo de seminuevos</th><th>Base de IVA</th><th>IVA</th><th>Retención de ISR</th><th>Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($filasPos as $k => $lbl)
                <tr>
                    <td class="l">{{ $lbl }}</td><td class="mut">—</td>
                    <td>{{ $money($c[$k]['base']) }}</td><td>{{ $money($c[$k]['iva']) }}</td><td>{{ $money($c[$k]['ret_isr']) }}</td><td>{{ $money($c[$k]['total']) }}</td>
                </tr>
            @endforeach
            <tr class="tot">
                <td class="l">(=) Subtotal</td><td></td>
                <td>{{ $money($c['subtotal_base']) }}</td><td>{{ $money($c['subtotal_iva']) }}</td><td>{{ $money($c['subtotal_retisr']) }}</td><td>{{ $money($c['subtotal_total']) }}</td>
            </tr>
            @foreach($filasNeg as $k => $lbl)
                <tr class="neg">
                    <td class="l">{{ $lbl }}</td><td class="mut">—</td>
                    <td>{{ $money($c[$k]['base']) }}</td><td>{{ $money($c[$k]['iva']) }}</td><td>{{ $money($c[$k]['ret_isr']) }}</td><td>{{ $money($c[$k]['total']) }}</td>
                </tr>
            @endforeach
            <tr class="tot">
                <td class="l">(=) {{ $key === 'acreditable' ? 'Total IVA Acreditable' : 'Total IVA Trasladado del periodo' }}</td><td></td>
                <td>{{ $money($c['total_base']) }}</td><td>{{ $money($c['total_iva']) }}</td><td>{{ $money($c['total_retisr']) }}</td><td>{{ $money($c['total_total']) }}</td>
            </tr>
            @foreach($filasInfo as $k => $lbl)
                <tr class="mut">
                    <td class="l"><em>{{ $lbl }}</em></td><td>—</td>
                    <td>{{ $money($c[$k]['base']) }}</td><td>{{ $money($c[$k]['iva']) }}</td><td>{{ $money($c[$k]['ret_isr']) }}</td><td>{{ $money($c[$k]['total']) }}</td>
                </tr>
            @endforeach
            @if($key === 'acreditable')
                <tr class="neg">
                    <td class="l">(-) IVA Retenido del periodo pagado</td><td class="mut">—</td><td></td>
                    <td>{{ $money($c['iva_ret_periodo']) }}</td><td>{{ $money($c['isr_ret_periodo']) }}</td><td></td>
                </tr>
                <tr>
                    <td class="l">(+) IVA Retenido pagado de periodos anteriores</td><td class="mut">—</td><td></td>
                    <td>{{ $money($c['iva_ret_ant']) }}</td><td>{{ $money($c['isr_ret_ant']) }}</td><td></td>
                </tr>
                <tr class="ok">
                    <td class="l">(=) Total IVA Acreditable del periodo</td><td></td>
                    <td>{{ $money($c['total_periodo_base']) }}</td><td>{{ $money($c['total_periodo_iva']) }}</td><td>{{ $money($c['total_periodo_retisr']) }}</td><td></td>
                </tr>
            @endif
        </tbody>
    </table>
@endforeach
@php
    $dif   = $flujo_iva['trasladado']['total_iva'] - $flujo_iva['acreditable']['total_periodo_iva'];
    $cargo = max($dif, 0); $favor = max(-$dif, 0);
@endphp
<p style="text-align:center; margin-top:6px;">
    <span class="badge">IVA A CARGO: {{ $money($cargo) }}</span>
    &nbsp;<span class="badge">IVA A FAVOR: {{ $money($favor) }}</span>
</p>

{{-- ── 4. Deducciones ─────────────────────────────────────────────────── --}}
<h2>4. Deducciones</h2>
<table class="data avoid">
    <thead>
        <tr>
            <th class="l">Uso CFDI</th><th># Fact.</th><th>Tasa 0%</th><th>Exentos</th><th>Base 16%</th><th>IVA 16%</th><th>Ret. ISR</th><th>Ret. IVA</th><th>Total</th>
        </tr>
    </thead>
    <tbody>
        @forelse($deducciones as $uso => $d)
            <tr>
                <td class="l">{{ $uso }} — {{ \App\Services\DeterminacionImpuestosService::nombreUsoCfdi($uso) }}</td>
                <td>{{ $d['num'] }}</td><td>{{ $money($d['tasa0']) }}</td><td>{{ $money($d['exento']) }}</td>
                <td>{{ $money($d['base16']) }}</td><td>{{ $money($d['iva16']) }}</td><td>{{ $money($d['ret_isr']) }}</td><td>{{ $money($d['ret_iva']) }}</td><td>{{ $money($d['total']) }}</td>
            </tr>
        @empty
            <tr><td colspan="9" style="text-align:center" class="mut">Sin facturas recibidas en el periodo.</td></tr>
        @endforelse
    </tbody>
</table>

{{-- ── 5. Retenciones ─────────────────────────────────────────────────── --}}
<h2>5. Retenciones por flujo</h2>
<h3>Retenciones de ISR</h3>
<table class="data avoid">
    <thead>
        <tr>
            <th rowspan="2" class="l dark">Régimen</th>
            <th colspan="3">Base</th>
            <th colspan="3">ISR Retenido</th>
        </tr>
        <tr>
            <th>Facturas PUE</th><th>Complemento de Pagos</th><th>Total</th>
            <th>Facturas PUE</th><th>Complemento de Pagos</th><th>Total</th>
        </tr>
    </thead>
    <tbody>
        @forelse($retenciones['isr'] as $clave => $d)
            <tr>
                <td class="l">{{ $clave }} — {{ $d['nombre'] }}</td>
                <td>{{ $money($d['base_pue']) }}</td><td class="mut">{{ $money($d['base_comp']) }}</td>
                <td><strong>{{ $money($d['base_pue'] + $d['base_comp']) }}</strong></td>
                <td>{{ $money($d['isr_pue']) }}</td><td class="mut">{{ $money($d['isr_comp']) }}</td>
                <td><strong>{{ $money($d['isr_pue'] + $d['isr_comp']) }}</strong></td>
            </tr>
        @empty
            <tr><td colspan="7" style="text-align:center" class="mut">Sin retenciones de ISR.</td></tr>
        @endforelse
        @php $tIsr = $sumaRet($retenciones['isr'], ['base_pue','base_comp','isr_pue','isr_comp']); @endphp
        <tr class="tot">
            <td class="l">Total</td>
            <td>{{ $money($tIsr['base_pue']) }}</td><td>{{ $money($tIsr['base_comp']) }}</td>
            <td>{{ $money($tIsr['base_pue'] + $tIsr['base_comp']) }}</td>
            <td>{{ $money($tIsr['isr_pue']) }}</td><td>{{ $money($tIsr['isr_comp']) }}</td>
            <td>{{ $money($tIsr['isr_pue'] + $tIsr['isr_comp']) }}</td>
        </tr>
    </tbody>
</table>

<h3>Retenciones de IVA</h3>
<table class="data avoid">
    <thead>
        <tr>
            <th rowspan="2" class="l dark">Concepto</th>
            <th colspan="3" class="info">Base</th>
            <th colspan="3" class="info">IVA Retenido</th>
        </tr>
        <tr>
            <th class="info">Facturas PUE</th><th class="info">Complemento de Pagos</th><th class="info">Total</th>
            <th class="info">Facturas PUE</th><th class="info">Complemento de Pagos</th><th class="info">Total</th>
        </tr>
    </thead>
    <tbody>
        @foreach($retenciones['iva'] as $concepto => $d)
            <tr>
                <td class="l">{{ $concepto }}</td>
                <td>{{ $money($d['base_pue']) }}</td><td class="mut">{{ $money($d['base_comp']) }}</td>
                <td><strong>{{ $money($d['base_pue'] + $d['base_comp']) }}</strong></td>
                <td>{{ $money($d['iva_pue']) }}</td><td class="mut">{{ $money($d['iva_comp']) }}</td>
                <td><strong>{{ $money($d['iva_pue'] + $d['iva_comp']) }}</strong></td>
            </tr>
        @endforeach
        @php $tIva = $sumaRet($retenciones['iva'], ['base_pue','base_comp','iva_pue','iva_comp']); @endphp
        <tr class="tot">
            <td class="l">Total</td>
            <td>{{ $money($tIva['base_pue']) }}</td><td>{{ $money($tIva['base_comp']) }}</td>
            <td>{{ $money($tIva['base_pue'] + $tIva['base_comp']) }}</td>
            <td>{{ $money($tIva['iva_pue']) }}</td><td>{{ $money($tIva['iva_comp']) }}</td>
            <td>{{ $money($tIva['iva_pue'] + $tIva['iva_comp']) }}</td>
        </tr>
    </tbody>
</table>
<p class="nota">Facturas PUE por fecha de emisión. Complemento de Pagos por fecha de pago; la Base es la base gravada del pago.</p>

</body>
</html>

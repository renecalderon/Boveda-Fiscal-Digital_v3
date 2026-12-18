@php
    $money = fn($v) => '$' . number_format((float) $v, 2);
    $moneda = $d['moneda'] ?? 'MXN';
    // Inserta saltos de línea en cadenas largas sin espacios (sellos, cadena original)
    // ya que dompdf no respeta word-break: break-all de forma confiable.
    $wrap = fn($s, $n = 195) => nl2br(e(wordwrap((string) $s, $n, "\n", true)));
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { font-size: 9px; color: #222; margin: 0; }
    .wrap { padding: 4px 2px; }
    h1, h2, h3 { margin: 0; }
    .title { font-size: 13px; font-weight: bold; color: #1a3c6e; }
    .muted { color: #777; }
    .aviso {
        background: #fff3cd; border: 1px solid #ffe69c; color: #664d03;
        padding: 4px 8px; font-size: 8px; margin-bottom: 6px; border-radius: 3px;
    }
    table { width: 100%; border-collapse: collapse; }
    .box { border: 1px solid #c9c9c9; border-radius: 3px; }
    .box td { vertical-align: top; padding: 4px 6px; }
    .lbl { color: #555; font-weight: bold; font-size: 7.5px; text-transform: uppercase; }
    .val { font-size: 9px; }
    .section-title {
        background: #1a3c6e; color: #fff; padding: 3px 6px; font-size: 8.5px;
        font-weight: bold; text-transform: uppercase; margin-top: 6px; border-radius: 2px;
    }
    .grid td { width: 50%; vertical-align: top; padding: 0 3px; }
    .data table td { padding: 1px 3px; }
    .items th {
        background: #eef2f7; border: 1px solid #d6dde6; padding: 3px 4px;
        font-size: 7.5px; text-transform: uppercase; text-align: left;
    }
    .items td { border: 1px solid #e2e2e2; padding: 3px 4px; font-size: 8px; }
    .r { text-align: right; }
    .c { text-align: center; }
    .totales td { padding: 2px 6px; }
    .totales .r { font-size: 9px; }
    .sello { font-family: DejaVu Sans Mono, monospace; font-size: 6px; word-break: break-all; color: #444; }
    .qrbox { text-align: center; }
    .qrbox img { width: 110px; height: 110px; }
</style>
</head>
<body>
<div class="wrap">

    <div class="aviso">
        <strong>Representación impresa generada por Bóveda Fiscal Digital.</strong>
        El PDF original no se encontró en el repositorio; este documento se generó a partir del XML (CFDI {{ $d['version'] }}).
    </div>

    {{-- Encabezado --}}
    <table>
        <tr>
            <td style="width:65%; vertical-align:top">
                <div class="title">{{ $d['emisor']['nombre'] ?: 'Emisor' }}</div>
                <div class="val">RFC: <strong>{{ $d['emisor']['rfc'] }}</strong></div>
                <div class="muted">Régimen fiscal: {{ $d['emisor']['regimenfiscal'] }}</div>
                <div class="muted">Lugar de expedición: {{ $d['lugar_expedicion'] }}</div>
            </td>
            <td style="width:35%; vertical-align:top; text-align:right">
                <div class="title">CFDI &mdash; {{ $d['tipo_label'] }}</div>
                <div class="val">Serie-Folio: <strong>{{ trim($d['serie'].' '.$d['folio']) ?: 'N/D' }}</strong></div>
                <div class="muted">Fecha emisión: {{ $d['fecha'] }}</div>
                <div class="muted">Moneda: {{ $moneda }} @if($d['tipo_cambio']) &middot; TC: {{ $d['tipo_cambio'] }} @endif</div>
            </td>
        </tr>
    </table>

    {{-- UUID destacado --}}
    <table class="box" style="margin-top:6px">
        <tr>
            <td style="width:60%"><span class="lbl">Folio fiscal (UUID)</span><br>
                <span class="val"><strong>{{ $d['tfd']['uuid'] ?: 'No timbrado' }}</strong></span></td>
            <td><span class="lbl">No. certificado emisor</span><br><span class="val">{{ $d['no_certificado'] }}</span></td>
            <td><span class="lbl">Fecha timbrado</span><br><span class="val">{{ $d['tfd']['fechatimbrado'] }}</span></td>
        </tr>
    </table>

    {{-- Emisor / Receptor --}}
    <table class="grid" style="margin-top:6px">
        <tr>
            <td>
                <div class="section-title">Emisor</div>
                <table class="box data">
                    <tr><td class="lbl">Nombre</td><td class="val">{{ $d['emisor']['nombre'] }}</td></tr>
                    <tr><td class="lbl">RFC</td><td class="val">{{ $d['emisor']['rfc'] }}</td></tr>
                    <tr><td class="lbl">Régimen</td><td class="val">{{ $d['emisor']['regimenfiscal'] }}</td></tr>
                </table>
            </td>
            <td>
                <div class="section-title">Receptor</div>
                <table class="box data">
                    <tr><td class="lbl">Nombre</td><td class="val">{{ $d['receptor']['nombre'] }}</td></tr>
                    <tr><td class="lbl">RFC</td><td class="val">{{ $d['receptor']['rfc'] }}</td></tr>
                    <tr><td class="lbl">Uso CFDI</td><td class="val">{{ $d['receptor']['usocfdi'] }}</td></tr>
                    <tr><td class="lbl">Régimen</td><td class="val">{{ $d['receptor']['regimenfiscal'] }}</td></tr>
                    <tr><td class="lbl">Domicilio fiscal (CP)</td><td class="val">{{ $d['receptor']['domiciliofiscal'] }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- Datos del comprobante --}}
    <table class="box data" style="margin-top:6px">
        <tr>
            <td class="lbl">Forma de pago</td><td class="val">{{ $d['forma_pago'] }}</td>
            <td class="lbl">Método de pago</td><td class="val">{{ $d['metodo_pago'] }}</td>
            <td class="lbl">Tipo</td><td class="val">{{ $d['tipo'] }} - {{ $d['tipo_label'] }}</td>
        </tr>
        @if($d['condiciones'] || $d['exportacion'])
        <tr>
            <td class="lbl">Condiciones</td><td class="val">{{ $d['condiciones'] ?: '—' }}</td>
            <td class="lbl">Exportación</td><td class="val">{{ $d['exportacion'] ?: '—' }}</td>
            <td></td><td></td>
        </tr>
        @endif
    </table>

    {{-- ============================ CONCEPTOS ============================ --}}
    @if(count($d['conceptos']))
    <div class="section-title">Conceptos</div>
    <table class="items">
        <thead>
            <tr>
                <th>Clave SAT</th>
                <th>No. Ident.</th>
                <th class="c">Cant.</th>
                <th>Unidad</th>
                <th>Descripción</th>
                <th class="c">Obj. Imp.</th>
                <th class="r">V. Unit.</th>
                <th class="r">Descuento</th>
                <th class="r">Importe</th>
            </tr>
        </thead>
        <tbody>
            @foreach($d['conceptos'] as $c)
            <tr>
                <td>{{ $c['claveprodserv'] }}</td>
                <td>{{ $c['noidentificacion'] }}</td>
                <td class="c">{{ $c['cantidad'] }}</td>
                <td>{{ $c['claveunidad'] }} {{ $c['unidad'] }}</td>
                <td>{{ $c['descripcion'] }}</td>
                <td class="c">{{ $c['objetoimp'] }}</td>
                <td class="r">{{ $money($c['valorunitario']) }}</td>
                <td class="r">{{ $money($c['descuento']) }}</td>
                <td class="r">{{ $money($c['importe']) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @endif

    {{-- ============================ COMPLEMENTO DE PAGO ============================ --}}
    @if(count($d['pagos']))
    <div class="section-title">Complemento de recepción de pagos</div>
    @foreach($d['pagos'] as $i => $p)
        <table class="box data" style="margin-top:4px">
            <tr>
                <td class="lbl">Pago #{{ $i + 1 }} &mdash; Fecha</td><td class="val">{{ $p['fechapago'] }}</td>
                <td class="lbl">Forma de pago</td><td class="val">{{ $p['formapago'] }}</td>
                <td class="lbl">Moneda</td><td class="val">{{ $p['moneda'] }} @if($p['tipocambio']) (TC {{ $p['tipocambio'] }}) @endif</td>
                <td class="lbl">Monto</td><td class="val r"><strong>{{ $money($p['monto']) }}</strong></td>
            </tr>
        </table>
        @if(count($p['docs']))
        <table class="items">
            <thead>
                <tr>
                    <th>Documento relacionado (UUID)</th>
                    <th>Serie-Folio</th>
                    <th class="c">Parc.</th>
                    <th class="r">Saldo ant.</th>
                    <th class="r">Pagado</th>
                    <th class="r">Saldo insoluto</th>
                </tr>
            </thead>
            <tbody>
                @foreach($p['docs'] as $dr)
                <tr>
                    <td>{{ $dr['iddocumento'] }}</td>
                    <td>{{ trim($dr['serie'].' '.$dr['folio']) }}</td>
                    <td class="c">{{ $dr['numparcialidad'] }}</td>
                    <td class="r">{{ $money($dr['saldoant']) }}</td>
                    <td class="r">{{ $money($dr['pagado']) }}</td>
                    <td class="r">{{ $money($dr['saldoinsoluto']) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @endif
    @endforeach
    @endif

    {{-- ============================ COMPLEMENTO DE NÓMINA ============================ --}}
    @if(!empty($d['nomina']))
    @php $n = $d['nomina']; @endphp
    <div class="section-title">Complemento de nómina</div>
    <table class="box data">
        <tr>
            <td class="lbl">Tipo nómina</td><td class="val">{{ $n['tiponomina'] }}</td>
            <td class="lbl">Periodo</td><td class="val">{{ $n['fechainicialpago'] }} a {{ $n['fechafinalpago'] }}</td>
            <td class="lbl">Fecha de pago</td><td class="val">{{ $n['fechapago'] }}</td>
            <td class="lbl">Días pagados</td><td class="val">{{ $n['numdiaspagados'] }}</td>
        </tr>
        <tr>
            <td class="lbl">CURP</td><td class="val">{{ $n['curp'] }}</td>
            <td class="lbl">NSS</td><td class="val">{{ $n['nss'] }}</td>
            <td class="lbl">Puesto</td><td class="val">{{ $n['puesto'] }}</td>
            <td class="lbl">Departamento</td><td class="val">{{ $n['departamento'] }}</td>
        </tr>
        <tr>
            <td class="lbl">Reg. patronal</td><td class="val">{{ $n['registropatronal'] }}</td>
            <td class="lbl">Periodicidad</td><td class="val">{{ $n['periodicidad'] }}</td>
            <td class="lbl">Salario diario int.</td><td class="val">{{ $money($n['salariodiario']) }}</td>
            <td></td><td></td>
        </tr>
    </table>

    <table class="grid" style="margin-top:4px">
        <tr>
            <td>
                @if(count($n['percepciones']))
                <table class="items">
                    <thead><tr><th>Cve</th><th>Percepción</th><th class="r">Gravado</th><th class="r">Exento</th></tr></thead>
                    <tbody>
                        @foreach($n['percepciones'] as $p)
                        <tr><td>{{ $p['clave'] }}</td><td>{{ $p['concepto'] }}</td>
                            <td class="r">{{ $money($p['gravado']) }}</td><td class="r">{{ $money($p['exento']) }}</td></tr>
                        @endforeach
                        <tr><td colspan="2" class="r"><strong>Total percepciones</strong></td>
                            <td colspan="2" class="r"><strong>{{ $money($n['total_percepciones']) }}</strong></td></tr>
                    </tbody>
                </table>
                @endif
                @if(count($n['otrospagos']))
                <table class="items" style="margin-top:4px">
                    <thead><tr><th>Cve</th><th>Otros pagos</th><th class="r">Importe</th></tr></thead>
                    <tbody>
                        @foreach($n['otrospagos'] as $o)
                        <tr><td>{{ $o['clave'] }}</td><td>{{ $o['concepto'] }}</td><td class="r">{{ $money($o['importe']) }}</td></tr>
                        @endforeach
                        <tr><td colspan="2" class="r"><strong>Total otros pagos</strong></td>
                            <td class="r"><strong>{{ $money($n['total_otrospagos']) }}</strong></td></tr>
                    </tbody>
                </table>
                @endif
            </td>
            <td>
                @if(count($n['deducciones']))
                <table class="items">
                    <thead><tr><th>Cve</th><th>Deducción</th><th class="r">Importe</th></tr></thead>
                    <tbody>
                        @foreach($n['deducciones'] as $dd)
                        <tr><td>{{ $dd['clave'] }}</td><td>{{ $dd['concepto'] }}</td><td class="r">{{ $money($dd['importe']) }}</td></tr>
                        @endforeach
                        <tr><td colspan="2" class="r"><strong>Total deducciones</strong></td>
                            <td class="r"><strong>{{ $money($n['total_deducciones']) }}</strong></td></tr>
                    </tbody>
                </table>
                @endif
            </td>
        </tr>
    </table>
    @endif

    {{-- ============================ IMPUESTOS + TOTALES ============================ --}}
    <table style="margin-top:6px">
        <tr>
            <td style="width:55%; vertical-align:top">
                @if(count($d['impuestos']['traslados']) || count($d['impuestos']['retenciones']))
                <div class="section-title">Impuestos</div>
                <table class="items">
                    @foreach($d['impuestos']['traslados'] as $t)
                    <tr><td>Traslado {{ $t['impuesto'] }} @if($t['tasaocuota']) ({{ $t['tasaocuota'] }}) @endif</td>
                        <td class="r">{{ $money($t['importe']) }}</td></tr>
                    @endforeach
                    @foreach($d['impuestos']['retenciones'] as $r)
                    <tr><td>Retención {{ $r['impuesto'] }}</td><td class="r">-{{ $money($r['importe']) }}</td></tr>
                    @endforeach
                </table>
                @endif

                @if(!empty($d['relacionados']))
                <div class="section-title">CFDI relacionados (tipo {{ $d['relacionados']['tiporelacion'] }})</div>
                <table class="box data">
                    @foreach($d['relacionados']['uuids'] as $u)
                    <tr><td class="val sello">{{ $u }}</td></tr>
                    @endforeach
                </table>
                @endif
            </td>
            <td style="width:45%; vertical-align:top; padding-left:8px">
                <table class="box totales">
                    <tr><td class="lbl">Subtotal</td><td class="r">{{ $money($d['subtotal']) }}</td></tr>
                    @if($d['descuento'] > 0)
                    <tr><td class="lbl">Descuento</td><td class="r">-{{ $money($d['descuento']) }}</td></tr>
                    @endif
                    @if($d['impuestos']['total_trasladados'] > 0)
                    <tr><td class="lbl">Impuestos trasladados</td><td class="r">{{ $money($d['impuestos']['total_trasladados']) }}</td></tr>
                    @endif
                    @if($d['impuestos']['total_retenidos'] > 0)
                    <tr><td class="lbl">Impuestos retenidos</td><td class="r">-{{ $money($d['impuestos']['total_retenidos']) }}</td></tr>
                    @endif
                    <tr><td class="lbl" style="border-top:1px solid #ccc"><strong>TOTAL</strong></td>
                        <td class="r" style="border-top:1px solid #ccc; font-size:11px"><strong>{{ $money($d['total']) }} {{ $moneda }}</strong></td></tr>
                </table>
                <div style="font-size:8px; margin-top:3px; padding:0 4px">
                    <span class="lbl">Importe con letra:</span> {{ $d['total_letra'] }}
                </div>
            </td>
        </tr>
    </table>

    {{-- ============================ TIMBRE FISCAL DIGITAL ============================ --}}
    @if($d['tfd']['uuid'])
    <div class="section-title">Timbre fiscal digital del SAT</div>
    <table>
        <tr>
            <td style="width:130px; vertical-align:top" class="qrbox">
                @if($d['qr'])
                    <img src="{{ $d['qr'] }}" alt="QR">
                @else
                    <div class="muted" style="font-size:7px">QR no disponible</div>
                @endif
            </td>
            <td style="vertical-align:top">
                <table class="data" style="table-layout:fixed">
                    <tr><td class="lbl" style="width:120px">UUID</td><td class="val">{{ $d['tfd']['uuid'] }}</td></tr>
                    <tr><td class="lbl" style="width:120px">Fecha timbrado</td><td class="val">{{ $d['tfd']['fechatimbrado'] }}</td></tr>
                    <tr><td class="lbl" style="width:120px">No. certificado SAT</td><td class="val">{{ $d['tfd']['nocertificadosat'] }}</td></tr>
                    <tr><td class="lbl" style="width:120px">RFC PAC</td><td class="val">{{ $d['tfd']['rfcprovcertif'] }}</td></tr>
                </table>
            </td>
        </tr>
    </table>
    {{-- Sellos y cadena a ancho completo para aprovechar todo el margen --}}
    <div class="lbl" style="margin-top:4px">Sello digital del CFDI</div>
    <div class="sello">{!! $wrap($d['tfd']['sellocfd']) !!}</div>
    <div class="lbl" style="margin-top:4px">Sello del SAT</div>
    <div class="sello">{!! $wrap($d['tfd']['sellosat']) !!}</div>
    <div class="lbl" style="margin-top:4px">Cadena original del complemento de certificación digital del SAT</div>
    <div class="sello">{!! $wrap($d['cadena_sat']) !!}</div>
    @endif

    <div class="muted" style="text-align:center; margin-top:8px; font-size:7px">
        Este documento es una representación impresa de un CFDI generada por Bóveda Fiscal Digital a partir del XML timbrado.
    </div>

</div>
</body>
</html>

<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <title>Contrarecibo</title>
    <style>
        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            font-size: 11px;
            color: #333;
        }
        .invoice {
            background: #fff;
            padding: 10px;
            margin: 0 auto;
            border: 1px solid #f4f4f4;
        }
        h4 {
            margin-top: 0;
            font-size: 20px;
        }
        .table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 8px;
        }
        .table th, .table td {
            border: 1px solid #dee2e6;
            padding: 3px;
        }
        .table th {
            background: #f8f9fa;
        }
        .invoice-info {
            margin-bottom: 20px;
        }
        .invoice-info address {
            font-style: normal;
            line-height: 1.5;
        }
        .text-right {
            text-align: right;
        }
        .text-center {
            text-align: center;
        }
        .no-border {
            border: none !important;
        }
        .mt-4 {
            margin-top: 1.5rem;
        }
        .mb-0 {
            margin-bottom: 0 !important;
        }
        .contrarecibo-title {
        text-align: center;
        font-size: 16px; /* Más pequeño que 20px */
        margin-bottom: 10px;
        margin-top: 0;
        font-weight: bold;
    }
    </style>
</head>

<body>
<div class="invoice">
    <div style="width:100%; margin-bottom:20px;">
        <img src="{{ public_path('adminlte/dist/img/logo-bfd.png') }}" alt="Logo Portal" style="height:30px; float:left;">
    </div>
    <div class="contrarecibo-title">
        Contrarecibo
        <span style="float:right; font-size:12px; font-weight:normal;">
            Fecha: {{ \Carbon\Carbon::now()->format('d/m/Y') }}
        </span>
    </div>
    <div class="invoice-info" style="margin-bottom: 20px;">
    <table style="width:100%; border:none;">
        <tr>
            <td style="width:33%; vertical-align:top;">
                <strong>Empresa</strong>
                <address>
                    {{ $empresa->razonsocial }}<br>
                    RFC: {{ $empresa->rfc }}
                </address>
            </td>
            <td style="width:33%; vertical-align:top;">
                <strong>Proveedor</strong>
                <address>
                    {{ $proveedor->razon_social }}<br>
                    RFC: {{ $proveedor->rfc }}
                </address>
            </td>
            <td style="width:34%; text-align:right; vertical-align:top;">
                <b>Orden de Compra:</b> {{ $numOrdenCompra }}<br>
            </td>
        </tr>
    </table>
</div>
    <table class="table">
        <thead>
            <tr>
                <th>#</th>
                <th>F.Emision</th>
                <th>Folio Fiscal</th>
                <th>TC</th>
                <th>MP</th>
                <th>FP</th>
                <th>Descripcion</th>
                <th>Base</th>
                <th>IVA</th>
                <th>IR</th>
                <th>Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($facturasSeleccionadas as $folioFiscal)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ isset($facturasData[$folioFiscal]['fecha']) ? explode('T', $facturasData[$folioFiscal]['fecha'])[0] : '-' }}</td>
                    <td>{{ $folioFiscal }}</td>
                    <td>{{ $facturasData[$folioFiscal]['tipodecomprobante'] }}</td>
                    <td>{{ $facturasData[$folioFiscal]['metodopago'] }}</td>
                    <td>{{ $facturasData[$folioFiscal]['formapago'] }}</td>
                    <td>{{ $facturasData[$folioFiscal]['concepto'] }}</td>
                    <td style="text-align: right;">${{ number_format($facturasData[$folioFiscal]['subtotal'] ?? 0, 2) }}</td>
                    <td style="text-align: right;">${{ number_format($facturasData[$folioFiscal]['trasladados'] ?? 0, 2) }}</td>
                    <td style="text-align: right;">${{ number_format($facturasData[$folioFiscal]['retenidos'] ?? 0, 2) }}</td>
                    <td style="text-align: right;">${{ number_format($facturasData[$folioFiscal]['total'] ?? 0, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <table style="width: 250px; float: right; font-size: 11px; margin-top: 20px;">
        <tr>
            <td style="text-align: left; padding: 3px 8px;"><b>Subtotal:</b></td>
            <td style="text-align: right; padding: 3px 8px;">${{ number_format(collect($facturasData)->sum('subtotal'), 2) }}</td>
        </tr>
        <tr>
            <td style="text-align: left; padding: 3px 8px;"><b>IVA:</b></td>
            <td style="text-align: right; padding: 3px 8px;">${{ number_format(collect($facturasData)->sum('trasladados'), 2) }}</td>
        </tr>
        <tr>
            <td style="text-align: left; padding: 3px 8px;"><b>Retenidos:</b></td>
            <td style="text-align: right; padding: 3px 8px;">${{ number_format(collect($facturasData)->sum('retenidos'), 2) }}</td>
        </tr>
        <tr>
            <td style="text-align: left; padding: 3px 8px;"><b>Total:</b></td>
            <td style="text-align: right; padding: 3px 8px;"><b>${{ number_format(collect($facturasData)->sum('total'), 2) }}</b></td>
        </tr>
    </table>
</div>
</body>
</html>

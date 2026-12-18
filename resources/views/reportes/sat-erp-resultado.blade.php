@extends('layouts.app')

@section('content')
<div class="container">
    <h1>Reporte SAT vs ERP - {{ $empresa->razonsocial }}</h1>
    <p><strong>Rango de fechas:</strong> {{ $fechaInicial }} a {{ $fechaFinal }}</p>

    <table class="table table-striped">
        <thead>
            <tr>
                <th>#</th>
                <th>UUID</th>
                <th>Serie</th>
                <th>Folio</th>
                <th>Uso CFDI</th>
                <th>Descuento</th>
                <th>Moneda</th>
                <th>Forma de Pago</th>
                <th>VIN</th>
                <th>Base IVA</th>
                <th>Importe IVA</th>
            </tr>
        </thead>
        <tbody>
        @foreach ($documentosSat['documentos'] as $index => $doc)
            <tr>
                <td>{{ $index + 1 }}</td>
                <td>{{ $doc['_id'] }}</td>
                <td>{{ $doc['comprobante']['@serie'] ?? '' }}</td>
                <td>{{ $doc['comprobante']['@folio'] ?? '' }}</td>
                <td>{{ $doc['comprobante']['@usocfdi'] ?? '' }}</td>
                <td>{{ $doc['comprobante']['@descuento'] ?? 0 }}</td>
                <td>{{ $doc['comprobante']['@moneda'] ?? '' }}</td>
                <td>{{ $doc['comprobante']['@formapago'] ?? '' }}</td>
                <td>{{ $doc['comprobante']['cfdi:complemento']['vehiculousado:vehiculousado']['@niv'] ?? '' }}</td>
                <td>{{ $doc['comprobante']['cfdi:impuestos']['cfdi:traslados']['cfdi:traslado']['@base'] ?? 0 }}</td>
                <td>{{ $doc['comprobante']['cfdi:impuestos']['cfdi:traslados']['cfdi:traslado']['@importe'] ?? 0 }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endsection
@php
    $cols     = \App\Helpers\RecibidaMapper::toRow($factura, $loop->iteration, $relDocs ?? [], $aplicMap ?? [], $origenMap ?? [], $pagoMap ?? [], $ncMap ?? []);
    $compRow  = (array)($factura->comprobante ?? []);
    $uuidRow  = strtoupper((string)($factura->_id ?? ''));
    $fechaRow = $compRow['@fecha'] ?? '';
    $yrRow    = substr($fechaRow, 0, 4);
    $moRow    = substr($fechaRow, 5, 2);
    $urlPdfRow = ($uuidRow && $yrRow && $moRow)
        ? route('cfdi.proxy', ['rfc' => $rfc, 'coleccion' => 'RecibidasSAT', 'year' => $yrRow, 'month' => $moRow, 'filename' => $uuidRow.'.pdf'])
        : null;
    $urlXmlRow = ($uuidRow && $yrRow && $moRow)
        ? route('cfdi.proxy', ['rfc' => $rfc, 'coleccion' => 'RecibidasSAT', 'year' => $yrRow, 'month' => $moRow, 'filename' => $uuidRow.'.xml'])
        : null;
@endphp
<td>{{ $cols[0] }}</td>
<td class="text-center">
    @if($urlPdfRow)
        <button type="button" class="btn btn-xs btn-danger px-1 py-0"
                onclick="abrirVisor('{{ $urlPdfRow }}','pdf','{{ $uuidRow }}')"
                title="Ver PDF"><i class="fas fa-file-pdf"></i></button>
    @endif
</td>
<td class="text-center">
    @if($urlXmlRow)
        <button type="button" class="btn btn-xs btn-success px-1 py-0"
                onclick="abrirVisor('{{ $urlXmlRow }}','xml','{{ $uuidRow }}')"
                title="Ver XML"><i class="fas fa-file-code"></i></button>
    @endif
</td>
<td class="text-center">
    @if($uuidRow)
        <button type="button" class="btn btn-xs btn-warning px-1 py-0"
                onclick="abrirRedDocumentos('{{ $rfc }}','{{ $uuidRow }}','recibidas')"
                title="Red de documentos"><i class="fab fa-hubspot"></i></button>
    @endif
</td>
@foreach(array_slice($cols, 1) as $col)
    <td>{{ $col }}</td>
@endforeach

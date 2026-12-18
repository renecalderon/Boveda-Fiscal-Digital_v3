@extends('layouts.app')

@section('features')
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-responsive/css/responsive.bootstrap4.min.css') }}">
    <style>
        .table-sm th, .table-sm td {
            padding: 0.3rem !important;
            font-size: 0.78rem !important;
            white-space: nowrap !important;
        }
    </style>
@endsection

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-7">
                    <h4 class="m-0 text-dark">Comp. Pagos Recibidos &mdash; {{ $rfc }}</h4>
                </div>
                <div class="col-sm-5">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item"><a href="{{ route('complementos-pagos-recibidas.report') }}">Comp. Pagos Recibidos</a></li>
                        <li class="breadcrumb-item active">Tabla</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">

            {{-- Resumen --}}
            <div class="row mb-3">
                <div class="col-lg-4 col-6">
                    <div class="small-box bg-success">
                        <div class="inner">
                            <h3>{{ $totalPagos }}</h3>
                            <p>Complementos de Pago</p>
                        </div>
                        <div class="icon"><i class="fas fa-money-check-alt"></i></div>
                        <div class="small-box-footer">{{ $tipoPeriodo ?? 'Emisión' }}: del {{ $fecha_inicial }} al {{ $fecha_final }}</div>
                    </div>
                </div>
                <div class="col-lg-4 col-6">
                    <div class="small-box bg-info">
                        <div class="inner">
                            <h3>{{ $totalFilas }}</h3>
                            <p>Filas (documentos relacionados)</p>
                        </div>
                        <div class="icon"><i class="fas fa-list"></i></div>
                        <div class="small-box-footer">&nbsp;</div>
                    </div>
                </div>
                <div class="col-lg-4 col-6">
                    <div class="small-box bg-warning">
                        <div class="inner">
                            <h3>${{ number_format(array_sum(array_column($rows, 'impPagado')), 2) }}</h3>
                            <p>Total pagado (suma ImpPagado por CFDI)</p>
                        </div>
                        <div class="icon"><i class="fas fa-dollar-sign"></i></div>
                        <div class="small-box-footer">&nbsp;</div>
                    </div>
                </div>
            </div>

            {{-- Tabla --}}
            <div class="row">
                <div class="col-12">
                    <div class="card card-success card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-table mr-2"></i>Complementos de Pagos Recibidos
                                <small class="text-muted ml-2">{{ $rfc }} | {{ $tipoPeriodo ?? 'Emisión' }}: {{ $fecha_inicial }} al {{ $fecha_final }}</small>
                            </h3>
                            <div class="card-tools">
                                <a href="{{ route('complementos-pagos-recibidas.report') }}" class="btn btn-sm btn-default">
                                    <i class="fas fa-arrow-left mr-1"></i>Nuevo Reporte
                                </a>
                                <form action="{{ route('complementos-pagos-recibidas.generate') }}" method="POST" class="d-inline">
                                    @csrf
                                    @foreach($filtros as $k => $v)
                                        @if($v !== null && $v !== '')
                                            <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                                        @endif
                                    @endforeach
                                    <button type="submit" class="btn btn-sm btn-success ml-1">
                                        <i class="fas fa-file-excel mr-1"></i>Excel
                                    </button>
                                </form>
                            </div>
                        </div>
                        <div class="card-body p-0 pt-3">
                            @if(empty($rows))
                                <div class="text-center py-4">
                                    <i class="fas fa-info-circle fa-2x text-info mb-2"></i>
                                    <p class="text-muted">No se encontraron complementos de pago en el periodo seleccionado.</p>
                                </div>
                            @else
                            <div class="table-responsive">
                                <table id="tablaComplementosPagosRecibidas" class="table table-bordered table-striped table-sm mb-0 w-100">
                                    <thead class="thead-dark">
                                        <tr>
                                            <th>#</th>
                                            <th>P</th>
                                            <th>X</th>
                                            <th>R</th>
                                            <th>Tipo</th>
                                            <th title="Forma de Pago del Comprobante">Forma</th>
                                            <th>Uso</th>
                                            <th>Fecha Emisión</th>
                                            <th>Serie-Folio</th>
                                            <th>Folio Fiscal (UUID)</th>
                                            <th title="Régimen Fiscal del Emisor">Régimen Emisor</th>
                                            <th>RFC Emisor</th>
                                            <th>Nombre Emisor</th>
                                            <th title="CP del Emisor">CP</th>
                                            <th>Tipo Persona</th>
                                            <th title="Régimen Fiscal del Receptor">Régimen Receptor</th>
                                            <th>RFC Receptor</th>
                                            <th>Nombre Receptor</th>
                                            <th title="CP del Receptor">CP</th>
                                            <th>Descripción</th>
                                            <th title="Forma de Pago del Complemento">FormaDePagoP</th>
                                            <th title="Objeto de Impuesto">ObjImp</th>
                                            <th title="TotalTrasladosBaseIVA16">Base IVA16</th>
                                            <th title="TasaOCuotaP">Tasa</th>
                                            <th title="TotalTrasladosImpuestoIVA16">Imp. Trasladado</th>
                                            <th title="TotalRetencionesIVA">Ret. IVA</th>
                                            <th title="TotalRetencionesISR">Ret. ISR</th>
                                            <th title="MontoTotalPagos">Total Pago</th>
                                            <th>Estado SAT</th>
                                            <th>F. Cancelación</th>
                                            <th>Cancelado</th>
                                            <th>UUID Relacionado</th>
                                            <th>Serie Origen</th>
                                            <th>Folio Origen</th>
                                            <th>Método Origen</th>
                                            <th>Estado Origen</th>
                                            <th>Categoría Origen</th>
                                            <th>Tasa Efectiva</th>
                                            <th>F. Pago</th>
                                            <th title="Importe Saldo Anterior">Saldo Ant.</th>
                                            <th title="Importe Pagado">Imp. Pagado</th>
                                            <th title="Importe Saldo Insoluto">Saldo Insol.</th>
                                            <th>ObjImpDR</th>
                                            <th>TasaOCuotaDR</th>
                                            <th>ImpuestoDR</th>
                                            <th>ImporteDR</th>
                                            <th>BaseDR</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($rows as $r)
                                        @php
                                            $fechaParts = explode('-', $r['fecha']);
                                            $yearRow  = $fechaParts[0] ?? date('Y');
                                            $monthRow = $fechaParts[1] ?? date('m');
                                            $uuidRow  = $r['uuid'];
                                            $urlPdf = $uuidRow ? route('cfdi.proxy', [$rfc, 'RecibidasSAT', $yearRow, $monthRow, $uuidRow.'.pdf']) : null;
                                            $urlXml = $uuidRow ? route('cfdi.proxy', [$rfc, 'RecibidasSAT', $yearRow, $monthRow, $uuidRow.'.xml']) : null;
                                        @endphp
                                        <tr>
                                            <td>{{ $r['num'] }}</td>
                                            <td>
                                                @if($urlPdf)
                                                    <button onclick="abrirVisor('{{ $urlPdf }}','pdf','{{ $uuidRow }}')" class="btn btn-xs btn-danger px-1 py-0"><i class="fas fa-file-pdf"></i></button>
                                                @endif
                                            </td>
                                            <td>
                                                @if($urlXml)
                                                    <button onclick="abrirVisor('{{ $urlXml }}','xml','{{ $uuidRow }}')" class="btn btn-xs btn-success px-1 py-0"><i class="fas fa-file-code"></i></button>
                                                @endif
                                            </td>
                                            <td>
                                                @if($uuidRow)
                                                    <button onclick="abrirRedDocumentos('{{ $rfc }}','{{ strtoupper($uuidRow) }}','recibidas')" class="btn btn-xs btn-warning px-1 py-0" title="Red de documentos"><i class="fab fa-hubspot"></i></button>
                                                @endif
                                            </td>
                                            <td>{{ $r['tipo'] }}</td>
                                            <td>{{ $r['formaPago'] }}</td>
                                            <td>{{ $r['usoCfdi'] }}</td>
                                            <td>{{ $r['fecha'] }}</td>
                                            <td>{{ $r['serie'] }}</td>
                                            <td class="text-monospace" style="font-size:0.7rem">{{ $r['uuid'] }}</td>
                                            <td>{{ $r['regimenEmisor'] }}</td>
                                            <td>{{ $r['rfcEmisor'] }}</td>
                                            <td>{{ $r['nombreEmisor'] }}</td>
                                            <td>{{ $r['cpEmisor'] }}</td>
                                            <td>{{ $r['tipoPersona'] }}</td>
                                            <td>{{ $r['regimenReceptor'] }}</td>
                                            <td>{{ $r['rfcReceptor'] }}</td>
                                            <td>{{ $r['nombreReceptor'] }}</td>
                                            <td>{{ $r['cpReceptor'] }}</td>
                                            <td>{{ $r['descripcion'] }}</td>
                                            <td>{{ $r['formaDePagoP'] }}</td>
                                            <td>{{ $r['objetoImp'] }}</td>
                                            <td class="text-right">{{ $r['baseIVA16'] }}</td>
                                            <td class="text-right">{{ $r['tasaOcuotaP'] }}</td>
                                            <td class="text-right">{{ $r['impIVA16'] }}</td>
                                            <td class="text-right">{{ $r['retIVA'] }}</td>
                                            <td class="text-right">{{ $r['retISR'] }}</td>
                                            <td class="text-right">{{ $r['totalPagos'] }}</td>
                                            <td>
                                                @if($r['estadoSat'] === 'Cancelado')
                                                    <span class="badge badge-danger">Cancelado</span>
                                                @else
                                                    <span class="badge badge-success">{{ $r['estadoSat'] ?: 'Vigente' }}</span>
                                                @endif
                                            </td>
                                            <td>{{ $r['fechaCancelacion'] }}</td>
                                            <td>{{ $r['canceladoTipo'] }}</td>
                                            <td class="text-monospace" style="font-size:0.7rem">{{ $r['uuidRel'] }}</td>
                                            <td>{{ $r['serieRel'] }}</td>
                                            <td>{{ $r['folioRel'] }}</td>
                                            <td>{{ $r['metodoPagoOrig'] }}</td>
                                            <td>
                                                @if($r['estadoOrigen'] === 'Cancelado')
                                                    <span class="badge badge-danger">Cancelado</span>
                                                @elseif($r['estadoOrigen'])
                                                    <span class="badge badge-success">{{ $r['estadoOrigen'] }}</span>
                                                @endif
                                            </td>
                                            <td>{{ $r['catOrigen'] }}</td>
                                            <td class="text-right">{{ $r['tasaEfectiva'] }}</td>
                                            <td>{{ $r['fechaPago'] }}</td>
                                            <td class="text-right">{{ $r['saldoAnt'] }}</td>
                                            <td class="text-right">{{ $r['impPagado'] }}</td>
                                            <td class="text-right">{{ $r['saldoInsol'] }}</td>
                                            <td>{{ $r['objetoImpDR'] }}</td>
                                            <td class="text-right">{{ $r['tasaOcuotaDR'] }}</td>
                                            <td>{{ $r['impuestoDR'] }}</td>
                                            <td class="text-right">{{ $r['importeDR'] }}</td>
                                            <td class="text-right">{{ $r['baseDR'] }}</td>
                                        </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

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

@include('components.modal-red-documentos')
@endsection

@section('scripts')
<script src="{{ asset('adminlte/plugins/datatables/jquery.dataTables.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-bs4/js/dataTables.bootstrap4.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-responsive/js/dataTables.responsive.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-responsive/js/responsive.bootstrap4.min.js') }}"></script>
<script>
$(document).ready(function () {
    $('#tablaComplementosPagosRecibidas').DataTable({
        responsive: false,
        autoWidth: false,
        scrollX: true,
        paging: true,
        pageLength: 15,
        language: {
            search: "Buscar:",
            lengthMenu: "Mostrar _MENU_ registros",
            info: "Mostrando _START_ a _END_ de _TOTAL_ registros",
            infoEmpty: "Sin registros",
            paginate: { previous: "Anterior", next: "Siguiente" },
            zeroRecords: "No se encontraron registros"
        },
        columnDefs: [{ orderable: false, targets: [1, 2, 3] }],
        order: [[7, 'asc']]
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

@extends('layouts.app')

@section('features')
<link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
<style>
    .table-ref th, .table-ref td { font-size: 0.82rem; white-space: nowrap; }
    /* Mantener el ancho cómodo de los controles del DataTable */
    #tabla-refacturaciones_wrapper .dataTables_paginate .paginate_button { padding: 0.15rem 0.5rem; }
    .table-ref tbody td { vertical-align: middle; }
    .kpi-footer { font-size: 0.75rem; }
</style>
@endsection

@section('content')
@php
    $refTotal    = $refacturaciones['total_count']   ?? 0;
    $refError    = $refacturaciones['con_error']     ?? 0;
    $refSinVerif = $refacturaciones['sin_verificar'] ?? 0;
    $refOk       = $refTotal - $refError - $refSinVerif;
@endphp

<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-7">
                    <h4 class="m-0 text-dark">Refacturaciones &mdash; {{ $rfc }}</h4>
                    <small class="text-muted">{{ $fecha_inicial }} al {{ $fecha_final }} &bull; sustitución de CFDI previos (tipo relación 04)</small>
                </div>
                <div class="col-sm-5 text-right">
                    <a href="{{ route('refacturaciones-emitidas.report') }}" class="btn btn-sm btn-default mr-1">
                        <i class="fas fa-arrow-left mr-1"></i>Nuevo
                    </a>
                    <form action="{{ route('refacturaciones-emitidas.excel') }}" method="POST" class="d-inline">
                        @csrf
                        <input type="hidden" name="rfc"           value="{{ $rfc }}">
                        <input type="hidden" name="fecha_inicial" value="{{ $fecha_inicial }}">
                        <input type="hidden" name="fecha_final"   value="{{ $fecha_final }}">
                        <button type="submit" class="btn btn-sm btn-success">
                            <i class="fas fa-file-excel mr-1"></i>Exportar Excel
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">

            {{-- KPI CARDS --}}
            <div class="row">
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-info">
                        <div class="inner">
                            <h3>{{ $refTotal }}</h3>
                            <p>Relaciones de sustitución</p>
                        </div>
                        <div class="icon"><i class="fas fa-sync-alt"></i></div>
                    </div>
                </div>
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-danger">
                        <div class="inner">
                            <h3>{{ $refError }}</h3>
                            <p>Con error (sustituido vigente)</p>
                        </div>
                        <div class="icon"><i class="fas fa-exclamation-triangle"></i></div>
                    </div>
                </div>
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-warning">
                        <div class="inner">
                            <h3>{{ $refSinVerif }}</h3>
                            <p>Sin verificar</p>
                        </div>
                        <div class="icon"><i class="fas fa-question-circle"></i></div>
                    </div>
                </div>
                <div class="col-lg-3 col-6">
                    <div class="small-box bg-success">
                        <div class="inner">
                            <h3>{{ $refOk }}</h3>
                            <p>Correctos (sustituido cancelado)</p>
                        </div>
                        <div class="icon"><i class="fas fa-check-circle"></i></div>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-12">
                    @php $cardClass = $refError > 0 ? 'card-danger' : ($refTotal > 0 ? 'card-success' : 'card-secondary'); @endphp
                    <div class="card {{ $cardClass }} card-outline">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="fas fa-sync-alt mr-1"></i>
                                Detalle de refacturaciones
                            </h3>
                            @if($refTotal > 0)
                            <div class="card-tools">
                                <div class="custom-control custom-switch">
                                    <input type="checkbox" class="custom-control-input" id="solo-errores">
                                    <label class="custom-control-label" for="solo-errores" style="font-size:0.8rem">Solo errores / sin verificar</label>
                                </div>
                            </div>
                            @endif
                        </div>

                        @if($refTotal === 0)
                            <div class="card-body">
                                <p class="text-muted mb-0"><i class="fas fa-info-circle mr-1"></i>No se encontraron CFDI emitidos en el periodo que sustituyan a un comprobante previo.</p>
                            </div>
                        @else
                            @if($refError > 0)
                                <div class="card-body pb-0">
                                    <div class="alert alert-danger mb-0">
                                        <i class="fas fa-exclamation-triangle mr-1"></i>
                                        <strong>{{ $refError }}</strong> comprobante(s) sustituido(s) siguen <strong>VIGENTES</strong> en el SAT.
                                        Una refacturación válida requiere que el CFDI sustituido esté cancelado; de lo contrario el ingreso queda duplicado.
                                    </div>
                                </div>
                            @endif
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table id="tabla-refacturaciones" class="table table-sm table-bordered table-hover table-ref mb-0" style="width:100%">
                                        <thead class="thead-dark">
                                            <tr>
                                                <th rowspan="2" class="align-middle">#</th>
                                                <th rowspan="2" class="align-middle text-center">Docs</th>
                                                <th colspan="4" class="text-center bg-success">CFDI Sustituto (nuevo)</th>
                                                <th colspan="4" class="text-center bg-danger">CFDI Sustituido (previo)</th>
                                                <th rowspan="2" class="align-middle text-center">Resultado</th>
                                            </tr>
                                            <tr>
                                                <th>Serie-Folio</th>
                                                <th class="text-center">Fecha</th>
                                                <th class="text-center">Total</th>
                                                <th>Receptor</th>
                                                <th>Serie-Folio</th>
                                                <th class="text-center">Fecha</th>
                                                <th class="text-center">Total</th>
                                                <th class="text-center">Estado SAT</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($refacturaciones['docs'] as $i => $d)
                                            @php
                                                $sYear   = substr($d['s_fecha'], 0, 4);
                                                $sMonth  = substr($d['s_fecha'], 5, 2);
                                                $sUrlPdf = ($d['s_uuid'] && $sYear && $sMonth)
                                                    ? route('cfdi.proxy', ['rfc' => $rfc, 'coleccion' => 'EmitidasSAT', 'year' => $sYear, 'month' => $sMonth, 'filename' => $d['s_uuid'] . '.pdf'])
                                                    : null;
                                                $sUrlXml = ($d['s_uuid'] && $sYear && $sMonth)
                                                    ? route('cfdi.proxy', ['rfc' => $rfc, 'coleccion' => 'EmitidasSAT', 'year' => $sYear, 'month' => $sMonth, 'filename' => $d['s_uuid'] . '.xml'])
                                                    : null;
                                            @endphp
                                            <tr class="fila-ref {{ $d['error'] ? 'table-danger' : (!$d['encontrada'] ? 'table-warning' : '') }}"
                                                data-incidencia="{{ ($d['error'] || !$d['encontrada']) ? '1' : '0' }}">
                                                <td class="text-center text-muted">{{ $i + 1 }}</td>
                                                {{-- Acciones: PDF / XML / REP (red de documentos) del CFDI sustituto --}}
                                                <td class="text-center" style="white-space:nowrap">
                                                    @if($sUrlPdf)
                                                        <button type="button" class="btn btn-xs btn-danger px-1 py-0"
                                                                onclick="abrirVisor('{{ $sUrlPdf }}','pdf','{{ $d['s_uuid'] }}')"
                                                                title="Ver PDF"><i class="fas fa-file-pdf"></i></button>
                                                        <button type="button" class="btn btn-xs btn-success px-1 py-0"
                                                                onclick="abrirVisor('{{ $sUrlXml }}','xml','{{ $d['s_uuid'] }}')"
                                                                title="Ver XML"><i class="fas fa-file-code"></i></button>
                                                    @endif
                                                    @if($d['s_uuid'])
                                                        <button type="button" class="btn btn-xs btn-warning px-1 py-0"
                                                                onclick="abrirRedDocumentos('{{ $rfc }}','{{ $d['s_uuid'] }}','emitidas')"
                                                                title="REP / Red de documentos"><i class="fab fa-hubspot"></i></button>
                                                    @endif
                                                </td>
                                                {{-- Sustituto --}}
                                                <td>
                                                    <code>{{ $d['s_serie_folio'] }}</code>
                                                    <div class="text-muted" style="font-size:0.68rem">{{ strtoupper($d['s_uuid']) }}</div>
                                                </td>
                                                <td class="text-center">{{ substr($d['s_fecha'], 0, 10) }}</td>
                                                <td class="text-center">${{ number_format($d['s_total'], 2) }}</td>
                                                <td>
                                                    <code>{{ $d['rfc_receptor'] }}</code>
                                                    <div class="text-muted" style="font-size:0.7rem">{{ \Illuminate\Support\Str::limit($d['nombre'], 30) }}</div>
                                                </td>
                                                {{-- Sustituido --}}
                                                <td>
                                                    <code>{{ $d['o_serie_folio'] }}</code>
                                                    <div class="text-muted" style="font-size:0.68rem">{{ strtoupper($d['o_uuid']) }}</div>
                                                </td>
                                                <td class="text-center">{{ substr($d['o_fecha'], 0, 10) }}</td>
                                                <td class="text-center">{{ $d['encontrada'] ? '$' . number_format($d['o_total'], 2) : '—' }}</td>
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
                            <strong>tipo de relación 04 (Sustitución de los CFDI previos)</strong>. Conforme a las reglas de cancelación de
                            CFDI 4.0, el CFDI <strong>sustituido debe estar CANCELADO</strong> en el SAT; si aparece como <strong>Vigente</strong>
                            se trata de un error que duplica el ingreso. Los marcados como <strong>Sin verificar</strong> no se localizaron en la
                            bóveda y deben revisarse manualmente.
                        </div>
                    </div>
                </div>
            </div>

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
$(function () {

    var dtLang = {
        search:       'Buscar:',
        lengthMenu:   'Mostrar _MENU_ registros',
        info:         'Mostrando _START_ a _END_ de _TOTAL_ registros',
        infoEmpty:    'Sin registros',
        infoFiltered: '(filtrado de _MAX_ registros)',
        zeroRecords:  'No se encontraron registros',
        paginate: { first: 'Primero', last: 'Último', previous: 'Anterior', next: 'Siguiente' },
    };

    // Filtro "Solo errores / sin verificar" (data-incidencia="1" en la fila)
    var soloIncidencias = false;
    $.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
        if (settings.nTable.id !== 'tabla-refacturaciones') return true;
        if (!soloIncidencias) return true;
        var fila = settings.aoData[dataIndex].nTr;
        return fila && fila.getAttribute('data-incidencia') === '1';
    });

    if ($('#tabla-refacturaciones').length) {
        var tablaRef = $('#tabla-refacturaciones').DataTable({
            autoWidth:  false,
            scrollX:    true,
            pageLength: 25,
            lengthMenu: [10, 25, 50, 100],
            order:      [],   // conservar el orden del servidor (errores primero)
            language:   dtLang,
            columnDefs: [
                { targets: [0, 1], orderable: false, searchable: false }, // # y Docs
            ],
        });

        $('#solo-errores').on('change', function () {
            soloIncidencias = this.checked;
            tablaRef.draw();
        });
    }

});

// Visor de PDF / XML en modal
window.abrirVisor = function (url, tipo, uuid) {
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
</script>
@endsection

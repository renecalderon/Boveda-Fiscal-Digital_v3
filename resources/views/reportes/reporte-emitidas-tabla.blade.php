@extends('layouts.app')

@section('features')
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-responsive/css/responsive.bootstrap4.min.css') }}">
    <link rel="stylesheet" href="{{ asset('adminlte/plugins/datatables-buttons/css/buttons.bootstrap4.min.css') }}">
    <style>
        /* Estilos base para DataTables wrapper */
        .dataTables_wrapper {
            position: relative;
            clear: both;
            margin: 0 0 1rem 0;
            width: 100%;
        }

        /* Fila superior (Botones, búsqueda, selector) */
        .dataTables_wrapper .top {
            display: block !important;
            width: 100% !important;
            margin: 0 0 1rem 0 !important;
            overflow: auto !important;
        }

        /* Fila inferior (Información, paginación) */
        .dataTables_wrapper .bottom {
            display: block !important;
            width: 100% !important;
            margin: 1rem 0 0 0 !important;
            overflow: auto !important;
        }

        /* Asegurar visibilidad de controles */
        .dataTables_wrapper .dataTables_length,
        .dataTables_wrapper .dataTables_filter,
        .dataTables_wrapper .dataTables_info,
        .dataTables_wrapper .dataTables_paginate,
        .dataTables_wrapper .dt-buttons {
            display: block !important;
            visibility: visible !important;
            margin: 0 !important;
        }

        .dataTables_wrapper .dataTables_length {
            float: left !important;
            margin-bottom: 0.5rem !important;
        }

        .dataTables_wrapper .dataTables_filter {
            float: right !important;
            margin-bottom: 0.5rem !important;
        }

        .dataTables_wrapper .dataTables_info {
            float: left !important;
            padding-top: 8px !important;
            clear: both !important;
            margin-top: 0.5rem !important;
        }

        .dataTables_wrapper .dataTables_paginate {
            float: right !important;
            clear: none !important;
        }

        /* Botones DataTables */
        .dt-buttons {
            display: inline-flex !important;
            gap: 5px !important;
            flex-wrap: wrap !important;
            margin: 0 0 1rem 0 !important;
            align-items: center !important;
        }

        .dt-buttons .btn {
            display: inline-block !important;
            margin: 0 5px 5px 0 !important;
            font-size: 0.875rem !important;
            padding: 0.25rem 0.5rem !important;
        }

        /* Labels y controles */
        .dataTables_wrapper .dataTables_length label,
        .dataTables_wrapper .dataTables_filter label {
            display: inline-block !important;
            margin-bottom: 0 !important;
            margin-right: 0.5rem !important;
        }

        .dataTables_wrapper .dataTables_length select {
            display: inline-block !important;
            width: auto !important;
            margin: 0 5px !important;
            height: auto !important;
        }

        .dataTables_wrapper .dataTables_filter input {
            display: inline-block !important;
            width: auto !important;
            margin-left: 8px !important;
            height: auto !important;
        }

        /* Tabla */
        .dataTables_wrapper .dataTables_scroll {
            clear: both !important;
        }

        .dataTables_wrapper .dataTables_scrollBody {
            overflow-x: auto !important;
        }

        /* Estilos específicos de tabla */
        .table-sm th, 
        .table-sm td {
            padding: 0.3rem !important;
            font-size: 0.875rem !important;
            white-space: nowrap !important;
        }

        /* Asegurar que la tabla dentro de table-responsive funcione */
        .table-responsive {
            overflow-x: auto !important;
            -webkit-overflow-scrolling: touch !important;
        }

        .table-responsive > .dataTables_wrapper {
            width: 100% !important;
        }

        /* Forzar z-index para dropdowns si los hay */
        .dataTables_wrapper .dropdown-menu {
            z-index: 1050 !important;
        }

        /* Alinear según AdminLTE */
        .card-body .dataTables_wrapper {
            margin: 0 !important;
        }
    </style>
@endsection

@section('content')
    <div class="content-wrapper">
        <!-- Content Header (Page header) -->
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h4 class="m-0 text-dark">Reporte Facturas Emitidas</h4>
                    </div><!-- /.col -->
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                            <li class="breadcrumb-item"><a href="{{ route('reporte.sat-erp') }}">Reporte Emitidas</a></li>
                            <li class="breadcrumb-item active">Tabla</li>
                        </ol>
                    </div><!-- /.col -->
                </div><!-- /.row -->
            </div><!-- /.container-fluid -->
        </div>
        <!-- /.content-header -->

        <div class="container-fluid">
            <div class="row">
                @if(isset($stats))
                    <div class="col-12">
                        <div class="row mb-3">
                            <div class="col-lg-3 col-6">
                                <div class="small-box bg-info">
                                    <div class="inner">
                                        <h3>{{ $stats['sat_total'] }}</h3>
                                        <p>SAT (CFDI) totales</p>
                                    </div>
                                    <div class="icon">
                                        <i class="fas fa-file-invoice"></i>
                                    </div>
                                    <div class="small-box-footer">Monto: ${{ number_format($stats['sat_total_monto'] ?? 0, 2) }}</div>
                                </div>
                            </div>
                            <div class="col-lg-3 col-6">
                                <div class="small-box bg-success">
                                    <div class="inner">
                                        <h3>{{ $stats['sat_matched'] }}</h3>
                                        <p>SAT conciliados ({{ $stats['sat_match_rate'] }}%)</p>
                                    </div>
                                    <div class="icon">
                                        <i class="fas fa-check-circle"></i>
                                    </div>
                                    <div class="small-box-footer">Monto: ${{ number_format($stats['sat_matched_monto'] ?? 0, 2) }}</div>
                                </div>
                            </div>
                            <div class="col-lg-3 col-6">
                                <div class="small-box bg-warning">
                                    <div class="inner">
                                        <h3>{{ $stats['sat_unmatched'] }}</h3>
                                        <p>SAT sin ERP</p>
                                    </div>
                                    <div class="icon">
                                        <i class="fas fa-exclamation-triangle"></i>
                                    </div>
                                    <div class="small-box-footer">Monto: ${{ number_format($stats['sat_unmatched_monto'] ?? 0, 2) }}</div>
                                </div>
                            </div>
                            <div class="col-lg-3 col-6">
                                <div class="small-box bg-secondary">
                                    <div class="inner">
                                        <h3>{{ $stats['erp_total'] }}</h3>
                                        <p>ERP totales</p>
                                    </div>
                                    <div class="icon">
                                        <i class="fas fa-database"></i>
                                    </div>
                                    <div class="small-box-footer">Monto: ${{ number_format($stats['erp_total_monto'] ?? 0, 2) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="row mb-4">
                            <div class="col-lg-3 col-6">
                                <div class="small-box bg-primary">
                                    <div class="inner">
                                        <h3>{{ $stats['erp_matched'] }}</h3>
                                        <p>ERP conciliados ({{ $stats['erp_match_rate'] }}%)</p>
                                    </div>
                                    <div class="icon">
                                        <i class="fas fa-link"></i>
                                    </div>
                                    <div class="small-box-footer">vs SAT</div>
                                </div>
                            </div>
                            <div class="col-lg-3 col-6">
                                <div class="small-box bg-danger">
                                    <div class="inner">
                                        <h3>{{ $stats['erp_unmatched'] }}</h3>
                                        <p>ERP sin SAT</p>
                                    </div>
                                    <div class="icon">
                                        <i class="fas fa-unlink"></i>
                                    </div>
                                    <div class="small-box-footer">Revisar faltantes</div>
                                </div>
                            </div>
                            <div class="col-lg-3 col-6">
                                <div class="small-box bg-dark">
                                    <div class="inner">
                                        <h3>${{ number_format($stats['diff_monto'] ?? 0, 2) }}</h3>
                                        <p>Diferencia total SAT - ERP</p>
                                    </div>
                                    <div class="icon">
                                        <i class="fas fa-balance-scale"></i>
                                    </div>
                                    <div class="small-box-footer">Importes totales</div>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif

                <div class="col-12">
                    <div class="card card-warning">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-exclamation-triangle"></i> SAT sin ERP</h3>
                            <div class="card-tools">
                                <span class="text-white mr-2">Mostrando {{ isset($satSinErp) ? count($satSinErp) : 0 }} de {{ $stats['sat_unmatched'] ?? 0 }}</span>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            @if(!empty($satSinErp))
                                <div class="table-responsive">
                                    <table class="table table-striped table-sm mb-0">
                                        <thead>
                                            <tr>
                                                <th>Tipo</th>
                                                <th>Metodo</th>
                                                <th>F.Pago</th>
                                                <th>Fecha Factura</th>
                                                <th>Fecha Timbrado</th>
                                                <th>Folio Fiscal</th>
                                                <th>R.Fiscal Emisor</th>
                                                <th>Emisor</th>
                                                <th>Emisor RFC</th>
                                                <th>Receptor</th>
                                                <th>Receptor RFC</th>
                                                <th>Concepto</th>
                                                <th class="text-right">Subtotal</th>
                                                <th class="text-right">IVA</th>
                                                <th class="text-right">Desc</th>
                                                <th class="text-right">Total</th>
                                                <th>Estado CFDI</th>
                                                <th>F.Cancel</th>
                                                <th>Categoria</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($satSinErp as $item)
                                                <tr>
                                                    <td>{{ $item['tipo'] ?? '' }}</td>
                                                    <td>{{ $item['metodo'] ?? '' }}</td>
                                                    <td>{{ $item['forma_pago'] ?? '' }}</td>
                                                    <td>{{ $item['fecha_factura'] ?? '' }}</td>
                                                    <td>{{ $item['fecha_timbrado'] ?? '' }}</td>
                                                    <td><code>{{ $item['folio_fiscal'] ?? '' }}</code></td>
                                                    <td>{{ $item['regimen_fiscal_emisor'] ?? '' }}</td>
                                                    <td>{{ substr($item['emisor'] ?? '', 0, 40) }}</td>
                                                    <td>{{ $item['emisor_rfc'] ?? '' }}</td>
                                                    <td>{{ substr($item['receptor'] ?? '', 0, 40) }}</td>
                                                    <td>{{ $item['receptor_rfc'] ?? '' }}</td>
                                                    <td>{{ substr($item['concepto'] ?? '', 0, 40) }}</td>
                                                    <td class="text-right">${{ number_format($item['subtotal'] ?? 0, 2) }}</td>
                                                    <td class="text-right">${{ number_format($item['iva'] ?? 0, 2) }}</td>
                                                    <td class="text-right">${{ number_format($item['descuento'] ?? 0, 2) }}</td>
                                                    <td class="text-right">${{ number_format($item['total'] ?? 0, 2) }}</td>
                                                    <td>{{ $item['estado_cfdi'] ?? '' }}</td>
                                                    <td>{{ $item['fecha_cancelacion'] ?? '' }}</td>
                                                    <td>{{ $item['categoria'] ?? '' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                @if(($stats['sat_pages'] ?? 1) > 1)
                                    <div class="p-2 d-flex justify-content-between align-items-center">
                                        <span>Página {{ $stats['sat_page'] ?? 1 }} de {{ $stats['sat_pages'] ?? 1 }}</span>
                                        <div class="btn-group">
                                            <form action="{{ route('reporte.sat-erp.generar') }}" method="POST">
                                                @csrf
                                                <input type="hidden" name="empresa_id" value="{{ $empresa->id }}">
                                                <input type="hidden" name="fecha_inicial" value="{{ $fechaInicial->format('Y-m-d') }}">
                                                <input type="hidden" name="fecha_final" value="{{ $fechaFinal->format('Y-m-d') }}">
                                                <input type="hidden" name="sat_page" value="{{ max(1, ($stats['sat_page'] ?? 1) - 1) }}">
                                                <input type="hidden" name="erp_page" value="{{ $stats['erp_page'] ?? 1 }}">
                                                <input type="hidden" name="main_page" value="{{ $mainPage ?? 1 }}">
                                                <input type="hidden" name="dup_page" value="{{ $dupPage ?? 1 }}">
                                                <button type="submit" class="btn btn-sm btn-outline-light" {{ ($stats['sat_page'] ?? 1) <= 1 ? 'disabled' : '' }}>Anterior</button>
                                            </form>
                                            <form action="{{ route('reporte.sat-erp.generar') }}" method="POST" class="ml-2">
                                                @csrf
                                                <input type="hidden" name="empresa_id" value="{{ $empresa->id }}">
                                                <input type="hidden" name="fecha_inicial" value="{{ $fechaInicial->format('Y-m-d') }}">
                                                <input type="hidden" name="fecha_final" value="{{ $fechaFinal->format('Y-m-d') }}">
                                                <input type="hidden" name="sat_page" value="{{ min($stats['sat_pages'] ?? 1, ($stats['sat_page'] ?? 1) + 1) }}">
                                                <input type="hidden" name="erp_page" value="{{ $stats['erp_page'] ?? 1 }}">
                                                <input type="hidden" name="main_page" value="{{ $mainPage ?? 1 }}">
                                                <input type="hidden" name="dup_page" value="{{ $dupPage ?? 1 }}">
                                                <button type="submit" class="btn btn-sm btn-outline-light" {{ ($stats['sat_page'] ?? 1) >= ($stats['sat_pages'] ?? 1) ? 'disabled' : '' }}>Siguiente</button>
                                            </form>
                                        </div>
                                    </div>
                                @endif
                            @else
                                <div class="p-3">No hay documentos SAT sin ERP en el rango seleccionado.</div>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <div class="card card-danger">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-unlink"></i> ERP sin SAT</h3>
                            <div class="card-tools">
                                <span class="text-white mr-2">Mostrando {{ isset($erpSinSat) ? count($erpSinSat) : 0 }} de {{ $stats['erp_unmatched'] ?? 0 }}</span>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            @if(!empty($erpSinSat))
                                <div class="table-responsive">
                                    <table class="table table-striped table-sm mb-0">
                                        <thead>
                                            <tr>
                                                <th>Empresa</th>
                                                <th>Modulo</th>
                                                <th>Mov</th>
                                                <th>Serie</th>
                                                <th>Folio</th>
                                                <th>UUID</th>
                                                <th>Fecha Emision</th>
                                                <th class="text-right">Importe</th>
                                                <th>RFC</th>
                                                <th>Nombre</th>
                                                <th>Estatus</th>
                                                <th>UUID en SAT</th>
                                                <th>Serie/Folio en SAT</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($erpSinSat as $item)
                                                <tr>
                                                    <td>{{ $item['empresa'] ?? '' }}</td>
                                                    <td>{{ $item['modulo'] ?? '' }}</td>
                                                    <td>{{ $item['mov'] ?? '' }}</td>
                                                    <td>{{ $item['serie'] ?? '' }}</td>
                                                    <td>{{ $item['folio'] ?? '' }}</td>
                                                    <td><code>{{ $item['uuid'] ?? '' }}</code></td>
                                                    <td>{{ $item['fecha_emision'] ?? '' }}</td>
                                                    <td class="text-right">${{ number_format($item['importe'] ?? 0, 2) }}</td>
                                                    <td>{{ $item['rfc'] ?? '' }}</td>
                                                    <td>{{ $item['nombre'] ?? '' }}</td>
                                                    <td>{{ $item['estatus'] ?? '' }}</td>
                                                    <td>{{ !empty($item['sat_uuid_found']) ? 'Sí' : 'No' }}</td>
                                                    <td>{{ !empty($item['sat_serie_folio_found']) ? 'Sí' : 'No' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                @if(($stats['erp_pages'] ?? 1) > 1)
                                    <div class="p-2 d-flex justify-content-between align-items-center">
                                        <span>Página {{ $stats['erp_page'] ?? 1 }} de {{ $stats['erp_pages'] ?? 1 }}</span>
                                        <div class="btn-group">
                                            <form action="{{ route('reporte.sat-erp.generar') }}" method="POST">
                                                @csrf
                                                <input type="hidden" name="empresa_id" value="{{ $empresa->id }}">
                                                <input type="hidden" name="fecha_inicial" value="{{ $fechaInicial->format('Y-m-d') }}">
                                                <input type="hidden" name="fecha_final" value="{{ $fechaFinal->format('Y-m-d') }}">
                                                <input type="hidden" name="sat_page" value="{{ $stats['sat_page'] ?? 1 }}">
                                                <input type="hidden" name="erp_page" value="{{ max(1, ($stats['erp_page'] ?? 1) - 1) }}">
                                                <input type="hidden" name="main_page" value="{{ $mainPage ?? 1 }}">
                                                <input type="hidden" name="dup_page" value="{{ $dupPage ?? 1 }}">
                                                <button type="submit" class="btn btn-sm btn-outline-light" {{ ($stats['erp_page'] ?? 1) <= 1 ? 'disabled' : '' }}>Anterior</button>
                                            </form>
                                            <form action="{{ route('reporte.sat-erp.generar') }}" method="POST" class="ml-2">
                                                @csrf
                                                <input type="hidden" name="empresa_id" value="{{ $empresa->id }}">
                                                <input type="hidden" name="fecha_inicial" value="{{ $fechaInicial->format('Y-m-d') }}">
                                                <input type="hidden" name="fecha_final" value="{{ $fechaFinal->format('Y-m-d') }}">
                                                <input type="hidden" name="sat_page" value="{{ $stats['sat_page'] ?? 1 }}">
                                                <input type="hidden" name="erp_page" value="{{ min($stats['erp_pages'] ?? 1, ($stats['erp_page'] ?? 1) + 1) }}">
                                                <input type="hidden" name="main_page" value="{{ $mainPage ?? 1 }}">
                                                <input type="hidden" name="dup_page" value="{{ $dupPage ?? 1 }}">
                                                <button type="submit" class="btn btn-sm btn-outline-light" {{ ($stats['erp_page'] ?? 1) >= ($stats['erp_pages'] ?? 1) ? 'disabled' : '' }}>Siguiente</button>
                                            </form>
                                        </div>
                                    </div>
                                @endif
                            @else
                                <div class="p-3">No hay registros ERP sin SAT en el rango seleccionado.</div>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <div class="card card-secondary">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-copy"></i> Duplicados SAT (Serie/Folio → Total → RFC Receptor)</h3>
                            <div class="card-tools">
                                <span class="text-white mr-2">Total: {{ $stats['dup_total'] ?? 0 }}</span>
                            </div>
                        </div>
                        <div class="card-body p-0">
                            @if(!empty($duplicados))
                                <div class="table-responsive">
                                    <table class="table table-striped table-sm mb-0">
                                        <thead>
                                            <tr>
                                                <th>Criterio</th>
                                                <th>Grupo</th>
                                                <th># Grupo</th>
                                                <th>Serie</th>
                                                <th>Folio</th>
                                                <th>UUID</th>
                                                <th>Fecha</th>
                                                <th class="text-right">Total</th>
                                                <th>RFC Receptor</th>
                                                <th>Receptor</th>
                                                <th>Estado SAT</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($duplicados as $row)
                                                <tr>
                                                    <td>{{ $row['criterio'] ?? '' }}</td>
                                                    <td>{{ $row['grupo'] ?? '' }}</td>
                                                    <td>{{ $row['grupo_total'] ?? 0 }}</td>
                                                    <td>{{ $row['serie'] ?? '' }}</td>
                                                    <td>{{ $row['folio'] ?? '' }}</td>
                                                    <td><code>{{ $row['uuid'] ?? '' }}</code></td>
                                                    <td>{{ $row['fecha'] ?? '' }}</td>
                                                    <td class="text-right">${{ number_format($row['total'] ?? 0, 2) }}</td>
                                                    <td>{{ $row['rfc_receptor'] ?? '' }}</td>
                                                    <td>{{ $row['receptor'] ?? '' }}</td>
                                                    <td>{{ $row['estado_sat'] ?? '' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                @if(($stats['dup_pages'] ?? 1) > 1)
                                    <div class="p-2 d-flex justify-content-between align-items-center">
                                        <span>Página {{ $stats['dup_page'] ?? 1 }} de {{ $stats['dup_pages'] ?? 1 }}</span>
                                        <div class="btn-group">
                                            <form action="{{ route('reporte.sat-erp.generar') }}" method="POST">
                                                @csrf
                                                <input type="hidden" name="empresa_id" value="{{ $empresa->id }}">
                                                <input type="hidden" name="fecha_inicial" value="{{ $fechaInicial->format('Y-m-d') }}">
                                                <input type="hidden" name="fecha_final" value="{{ $fechaFinal->format('Y-m-d') }}">
                                                <input type="hidden" name="sat_page" value="{{ $stats['sat_page'] ?? 1 }}">
                                                <input type="hidden" name="erp_page" value="{{ $stats['erp_page'] ?? 1 }}">
                                                <input type="hidden" name="main_page" value="{{ $mainPage ?? 1 }}">
                                                <input type="hidden" name="dup_page" value="{{ max(1, ($stats['dup_page'] ?? 1) - 1) }}">
                                                <button type="submit" class="btn btn-sm btn-outline-light" {{ ($stats['dup_page'] ?? 1) <= 1 ? 'disabled' : '' }}>Anterior</button>
                                            </form>
                                            <form action="{{ route('reporte.sat-erp.generar') }}" method="POST" class="ml-2">
                                                @csrf
                                                <input type="hidden" name="empresa_id" value="{{ $empresa->id }}">
                                                <input type="hidden" name="fecha_inicial" value="{{ $fechaInicial->format('Y-m-d') }}">
                                                <input type="hidden" name="fecha_final" value="{{ $fechaFinal->format('Y-m-d') }}">
                                                <input type="hidden" name="sat_page" value="{{ $stats['sat_page'] ?? 1 }}">
                                                <input type="hidden" name="erp_page" value="{{ $stats['erp_page'] ?? 1 }}">
                                                <input type="hidden" name="main_page" value="{{ $mainPage ?? 1 }}">
                                                <input type="hidden" name="dup_page" value="{{ min($stats['dup_pages'] ?? 1, ($stats['dup_page'] ?? 1) + 1) }}">
                                                <button type="submit" class="btn btn-sm btn-outline-light" {{ ($stats['dup_page'] ?? 1) >= ($stats['dup_pages'] ?? 1) ? 'disabled' : '' }}>Siguiente</button>
                                            </form>
                                        </div>
                                    </div>
                                @endif
                            @else
                                <div class="p-3">No hay duplicados en el rango seleccionado.</div>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <div class="card">
                        <div class="card-header bg-primary">
                            <h3 class="card-title">
                                <i class="fas fa-file-invoice-dollar"></i>
                                Facturas Emitidas - {{ $empresa->razonsocial }} ({{ $empresa->rfc }})
                            </h3>
                            <div class="card-tools">
                                <p class="text-white mb-0">
                                    Período: {{ $fechaInicial->format('d/m/Y') }} al {{ $fechaFinal->format('d/m/Y') }} | 
                                    Total de registros: <strong>{{ $totalEmitidas ?? $emitidas->count() }}</strong>
                                </p>
                            </div>
                        </div>
                        <div class="card-body">
                            @if($emitidas->count() > 0)
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <div>
                                        Mostrando {{ $emitidas->count() }} de {{ $totalEmitidas ?? $emitidas->count() }} registros
                                    </div>
                                    @if(($mainPages ?? 1) > 1)
                                        <div class="btn-group">
                                            <form action="{{ route('reporte.sat-erp.generar') }}" method="POST">
                                                @csrf
                                                <input type="hidden" name="empresa_id" value="{{ $empresa->id }}">
                                                <input type="hidden" name="fecha_inicial" value="{{ $fechaInicial->format('Y-m-d') }}">
                                                <input type="hidden" name="fecha_final" value="{{ $fechaFinal->format('Y-m-d') }}">
                                                <input type="hidden" name="main_page" value="{{ max(1, ($mainPage ?? 1) - 1) }}">
                                                <input type="hidden" name="sat_page" value="{{ $satPage ?? 1 }}">
                                                <input type="hidden" name="erp_page" value="{{ $erpPage ?? 1 }}">
                                                <input type="hidden" name="dup_page" value="{{ $dupPage ?? 1 }}">
                                                <button type="submit" class="btn btn-sm btn-outline-primary" {{ ($mainPage ?? 1) <= 1 ? 'disabled' : '' }}>Anterior</button>
                                            </form>
                                            <form action="{{ route('reporte.sat-erp.generar') }}" method="POST" class="ml-2">
                                                @csrf
                                                <input type="hidden" name="empresa_id" value="{{ $empresa->id }}">
                                                <input type="hidden" name="fecha_inicial" value="{{ $fechaInicial->format('Y-m-d') }}">
                                                <input type="hidden" name="fecha_final" value="{{ $fechaFinal->format('Y-m-d') }}">
                                                <input type="hidden" name="main_page" value="{{ min($mainPages ?? 1, ($mainPage ?? 1) + 1) }}">
                                                <input type="hidden" name="sat_page" value="{{ $satPage ?? 1 }}">
                                                <input type="hidden" name="erp_page" value="{{ $erpPage ?? 1 }}">
                                                <input type="hidden" name="dup_page" value="{{ $dupPage ?? 1 }}">
                                                <button type="submit" class="btn btn-sm btn-outline-primary" {{ ($mainPage ?? 1) >= ($mainPages ?? 1) ? 'disabled' : '' }}>Siguiente</button>
                                            </form>
                                            <span class="ml-2">Página {{ $mainPage ?? 1 }} de {{ $mainPages ?? 1 }}</span>
                                        </div>
                                    @endif
                                </div>
                                
                                <div class="table-responsive" style="overflow-x: auto;">
                                    <table id="tablaEmitidas" class="table table-hover table-striped table-sm">
                                        <thead class="bg-light">
                                            <tr>
                                                <th>#</th>
                                                <th>PDF</th>
                                                <th>XML</th>
                                                <th>Tipo</th>
                                                <th>Metodo</th>
                                                <th>F.Pago</th>
                                                <th>Fecha Factura</th>
                                                <th>Fecha Timbrado</th>
                                                <th>SerieFolio</th>
                                                <th>VIN Principal</th>
                                                <th>C.Vehicular</th>
                                                <th>VIN a Cuenta</th>
                                                <th>Año</th>
                                                <th class="text-right">M.Adquisicion</th>
                                                <th class="text-right">M.Enajenacion</th>
                                                <th class="text-right">Valor</th>
                                                <th>AMDA</th>
                                                <th>Folio Fiscal</th>
                                                <th>T.Relacion</th>
                                                <th>CFDI Relacionado</th>
                                                <th>F.CFDI Relacionado</th>
                                                <th class="text-right">Total CFDI Relacionado</th>
                                                <th class="text-right">IVA A. CFDI relacionado</th>
                                                <th>Metodo CFDI Rel</th>
                                                <th>Edo.CFDI Relacionado</th>
                                                <th>Categoria Relacionado</th>
                                                <th>R.Fiscal Emisor</th>
                                                <th>Emisor</th>
                                                <th>Emisor RFC</th>
                                                <th>Receptor</th>
                                                <th>Receptor RFC</th>
                                                <th>R.Fiscal Receptor</th>
                                                <th>Concepto</th>
                                                <th>Moneda</th>
                                                <th class="text-right">TipoCambio</th>
                                                <th class="text-right">Total Original</th>
                                                <th class="text-right">Subtotal</th>
                                                <th class="text-right">% IVA</th>
                                                <th class="text-right">IVA</th>
                                                <th class="text-right">Desc</th>
                                                <th class="text-right">Total</th>
                                                <th class="text-right">T.I.Ret</th>
                                                <th class="text-right">ISR Ret</th>
                                                <th class="text-right">IVA Ret</th>
                                                <th class="text-right">% IVA Ret</th>
                                                <th class="text-right">T.I.Traslado</th>
                                                <th class="text-right">IVA Traslado</th>
                                                <th class="text-right">IVA Tasa</th>
                                                <th>Uso</th>
                                                <th>Estado CFDI</th>
                                                <th>F.Cancel</th>
                                                <th>Mes Cancelacion</th>
                                                <th>Año Cancelacion</th>
                                                <th>Categoria</th>
                                                <th>UUID A.Anticipo</th>
                                                <th>F.A.Anticipo</th>
                                                <th class="text-right">Total A.Anticipo</th>
                                                <th>Metodo A.Anticipo</th>
                                                <th>Edo.A.Anticipo</th>
                                                <th>Cat.A.Anticipo</th>
                                                <th>UUID Origen</th>
                                                <th>F.Origen</th>
                                                <th class="text-right">Total Origen</th>
                                                <th>Metodo Origen</th>
                                                <th>Edo Origen</th>
                                                <th>Cat Origen</th>
                                                <th>UUID Pago</th>
                                                <th>F.Pago Comp</th>
                                                <th class="text-right">Total Pago</th>
                                                <th>Metodo Pago</th>
                                                <th>Edo Pago</th>
                                                <th>Cat Pago</th>
                                                <th>UUID NC</th>
                                                <th>F.NC</th>
                                                <th class="text-right">Total NC</th>
                                                <th>Metodo NC</th>
                                                <th>Edo NC</th>
                                                <th>Cat NC</th>
                                                <th class="text-right">Saldo</th>
                                                <th class="text-right">Diferencia Aplicacion Anticipo</th>
                                                <th>ERP Modulo</th>
                                                <th>ERP Serie-Folio</th>
                                                <th>ERP Mov</th>
                                                <th class="text-right">ERP Importe</th>
                                                <th class="text-right">ERP Impuesto1</th>
                                                <th>ERP Estatus</th>
                                                <th>ERP UUID</th>
                                                <th>ERP FechaEmision</th>
                                                <th>ERP FechaTimbrado</th>
                                                <th>ERP Cancelado</th>
                                                <th>ERP RFC</th>
                                                <th>ERP Nombre</th>
                                                <th>ERP Fecha</th>
                                                <th>ERP AplicaCancela</th>
                                                <th>ERP AplicaCancelaFolio</th>
                                                <th>ERP AplicaCancelaUUID</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($emitidas as $key => $emitida)
                                                @include('reportes.partials.fila-emitida')
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>

                                <div class="mt-3">
                                    <a href="{{ route('reporte.sat-erp') }}" class="btn btn-secondary">
                                        <i class="fas fa-arrow-left"></i> Volver al Reporte
                                    </a>
                                    <form action="{{ route('reporte.sat-erp.generar') }}" method="POST" style="display: inline;">
                                        @csrf
                                        <input type="hidden" name="empresa_id" value="{{ $empresa->id }}">
                                        <input type="hidden" name="fecha_inicial" value="{{ $fechaInicial->format('Y-m-d') }}">
                                        <input type="hidden" name="fecha_final" value="{{ $fechaFinal->format('Y-m-d') }}">
                                        <button type="submit" class="btn btn-success">
                                            <i class="fas fa-file-excel"></i> Descargar como Excel
                                        </button>
                                    </form>
                                </div>
                            @else
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle"></i>
                                    <strong>Sin datos</strong><br>
                                    No se encontraron facturas emitidas para el período seleccionado.
                                </div>
                                <a href="{{ route('reporte.sat-erp') }}" class="btn btn-secondary">
                                    <i class="fas fa-arrow-left"></i> Volver al Reporte
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
<!-- DataTables JS usando AdminLTE -->
<script src="{{ asset('adminlte/plugins/datatables/jquery.dataTables.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-bs4/js/dataTables.bootstrap4.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-responsive/js/dataTables.responsive.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-buttons/js/dataTables.buttons.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-buttons/js/buttons.bootstrap4.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/jszip/jszip.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/pdfmake/pdfmake.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/pdfmake/vfs_fonts.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-buttons/js/buttons.html5.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-buttons/js/buttons.print.min.js') }}"></script>
<script src="{{ asset('adminlte/plugins/datatables-buttons/js/buttons.colVis.min.js') }}"></script>

<script>
$(document).ready(function() {
    if (typeof $.fn.DataTable === 'undefined') {
        return;
    }

    if ($('#tablaEmitidas').length === 0) {
        return;
    }

    try {
        var tabla = $('#tablaEmitidas').DataTable({
            dom: 'frtip',
            paging: false,
            info: false,
            lengthChange: false,
            responsive: false,
            autoWidth: false,
            scrollX: true,
            language: {
                search: "Buscar:",
                zeroRecords: "No se encontraron registros"
            }
        });
        
        setTimeout(function() {
            try {
                tabla.buttons().add(0, [
                    {
                        extend: 'excelHtml5',
                        text: '<i class="fas fa-file-excel"></i> Excel',
                        className: 'btn btn-success btn-sm',
                        filename: 'Reporte_Emitidas_{{ $empresa->rfc }}'
                    },
                    {
                        extend: 'pdf',
                        text: '<i class="fas fa-file-pdf"></i> PDF',
                        className: 'btn btn-danger btn-sm',
                        orientation: 'landscape',
                        pageSize: 'A4',
                        filename: 'Reporte_Emitidas_{{ $empresa->rfc }}'
                    },
                    {
                        extend: 'print',
                        text: '<i class="fas fa-print"></i> Imprimir',
                        className: 'btn btn-info btn-sm'
                    }
                ]);
            } catch(e) {
                // Silencioso
            }
        }, 500);
        
    } catch(error) {
        // Permitir que la tabla se vea sin DataTables
    }
});
</script>
@endsection

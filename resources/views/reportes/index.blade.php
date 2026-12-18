@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h4 class="m-0 text-dark">Mis Reportes</h4>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-right">
                        <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                        <li class="breadcrumb-item active">Mis Reportes</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

    <div class="content">
        <div class="container-fluid">

            @if(session('success'))
                <div class="alert alert-success alert-dismissible">
                    <button type="button" class="close" data-dismiss="alert">&times;</button>
                    <i class="fas fa-check-circle mr-1"></i>{{ session('success') }}
                </div>
            @endif
            @if(session('warning'))
                <div class="alert alert-warning alert-dismissible">
                    <button type="button" class="close" data-dismiss="alert">&times;</button>
                    <i class="fas fa-exclamation-triangle mr-1"></i>{{ session('warning') }}
                </div>
            @endif

            {{-- Modal: aviso de reporte encolado en segundo plano --}}
            @if(session('reporte_encolado'))
                <div class="modal fade" id="modalReporteEncolado" tabindex="-1" role="dialog"
                     data-backdrop="static" aria-labelledby="modalReporteEncoladoLabel">
                    <div class="modal-dialog modal-dialog-centered" role="document">
                        <div class="modal-content">
                            <div class="modal-header bg-primary">
                                <h5 class="modal-title" id="modalReporteEncoladoLabel">
                                    <i class="fas fa-file-csv mr-2"></i>Reporte en preparación
                                </h5>
                                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                                    <span aria-hidden="true">&times;</span>
                                </button>
                            </div>
                            <div class="modal-body text-center py-4">
                                <div class="spinner-border text-primary mb-3" role="status" style="width:3rem;height:3rem">
                                    <span class="sr-only">Generando…</span>
                                </div>
                                <p class="mb-0">{{ session('reporte_encolado') }}</p>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-primary" data-dismiss="modal">
                                    <i class="fas fa-check mr-1"></i>Entendido
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Modal: confirmación de eliminación de reporte --}}
            <div class="modal fade" id="modalEliminarReporte" tabindex="-1" role="dialog"
                 aria-labelledby="modalEliminarReporteLabel">
                <div class="modal-dialog modal-dialog-centered" role="document">
                    <div class="modal-content">
                        <div class="modal-header bg-danger">
                            <h5 class="modal-title" id="modalEliminarReporteLabel">
                                <i class="fas fa-trash mr-2"></i>Eliminar reporte
                            </h5>
                            <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body">
                            <p class="mb-2">¿Seguro que deseas eliminar este reporte? Esta acción no se puede deshacer.</p>
                            <p class="mb-0 text-muted small" id="modalEliminarReporteDetalle"></p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-dismiss="modal">
                                <i class="fas fa-times mr-1"></i>Cancelar
                            </button>
                            <button type="button" class="btn btn-danger" id="btnConfirmarEliminarReporte">
                                <i class="fas fa-trash mr-1"></i>Eliminar
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card card-primary card-outline">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-file-excel mr-2"></i>Reportes en segundo plano</h3>
                    <div class="card-tools">
                        <span class="text-muted small">Los reportes de periodos grandes aparecen aquí al terminar.</span>
                    </div>
                </div>
                <div class="card-body table-responsive p-0">
                    <table class="table table-sm table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Módulo</th>
                                <th>RFC / Empresa</th>
                                <th>Periodo</th>
                                <th>Solicitado</th>
                                <th class="text-center">Comprobantes</th>
                                <th class="text-center">Estado</th>
                                <th class="text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($reportes as $r)
                                <tr>
                                    <td>{{ $r->tipo_label }}</td>
                                    <td>
                                        <span class="font-weight-bold">{{ $r->rfc }}</span>
                                        @if($r->razon_social)
                                            <br><small class="text-muted">{{ $r->razon_social }}</small>
                                        @endif
                                    </td>
                                    <td>{{ optional($r->fecha_inicial)->format('d/m/Y') }} – {{ optional($r->fecha_final)->format('d/m/Y') }}</td>
                                    <td><small>{{ $r->created_at->format('d/m/Y H:i') }}</small></td>
                                    <td class="text-center">{{ $r->rows !== null ? number_format($r->rows) : '—' }}</td>
                                    <td class="text-center">
                                        @if($r->isCompleted())
                                            <span class="badge badge-success">Completado</span>
                                        @elseif($r->isFailed())
                                            <span class="badge badge-danger" title="{{ $r->error }}">Error</span>
                                        @elseif($r->status === 'processing')
                                            <span class="badge badge-info"><i class="fas fa-spinner fa-spin mr-1"></i>Procesando</span>
                                        @else
                                            <span class="badge badge-secondary"><i class="far fa-clock mr-1"></i>En cola</span>
                                        @endif
                                    </td>
                                    <td class="text-right">
                                        @if($r->tipo === 'determinacion' && $r->fecha_inicial)
                                            @can('determinacion-impuestos')
                                                {{-- Regresa al dashboard de Determinación de la empresa/periodo del reporte. --}}
                                                <form action="{{ route('determinacion-impuestos.dashboard') }}" method="POST" class="d-inline">
                                                    @csrf
                                                    <input type="hidden" name="rfc" value="{{ $r->rfc }}">
                                                    <input type="hidden" name="ejercicio" value="{{ $r->filtros['ejercicio'] ?? $r->fecha_inicial->year }}">
                                                    <input type="hidden" name="mes" value="{{ $r->filtros['mes'] ?? $r->fecha_inicial->month }}">
                                                    <button type="submit" class="btn btn-outline-primary btn-xs" title="Ver el dashboard de Determinación de esta empresa y periodo">
                                                        <i class="fas fa-chart-pie mr-1"></i>Ver Determinación
                                                    </button>
                                                </form>
                                            @endcan
                                        @endif
                                        @if($r->isCompleted())
                                            <a href="{{ route('reportes.download', $r->id) }}" class="btn btn-success btn-xs">
                                                <i class="fas fa-download mr-1"></i>Descargar
                                            </a>
                                        @endif
                                        <form action="{{ route('reportes.destroy', $r->id) }}" method="POST" class="d-inline form-eliminar-reporte">
                                            @csrf
                                            @method('DELETE')
                                            <button type="button" class="btn btn-outline-danger btn-xs btn-eliminar-reporte"
                                                    title="Eliminar"
                                                    data-modulo="{{ $r->tipo_label }}"
                                                    data-rfc="{{ $r->rfc }}">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">
                                        Aún no has generado reportes en segundo plano.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
$(function () {
    var hayPendientes = {{ $reportes->whereIn('status', ['pending', 'processing'])->isNotEmpty() ? 'true' : 'false' }};

    // Confirmación de eliminación mediante modal.
    var formEliminarReporte = null;
    $('.btn-eliminar-reporte').on('click', function () {
        var $btn = $(this);
        formEliminarReporte = $btn.closest('form');
        $('#modalEliminarReporteDetalle').text($btn.data('modulo') + ' · ' + $btn.data('rfc'));
        $('#modalEliminarReporte').modal('show');
    });
    $('#btnConfirmarEliminarReporte').on('click', function () {
        if (formEliminarReporte) {
            formEliminarReporte.submit();
        }
    });

    function programarRefresco(ms) {
        if (hayPendientes) {
            setTimeout(function () { window.location.reload(); }, ms);
        }
    }

@if(session('reporte_encolado'))
    // Reporte recién encolado: muestra el modal y arranca el refresco al cerrarlo.
    $('#modalReporteEncolado').modal('show');
    $('#modalReporteEncolado').on('hidden.bs.modal', function () {
        programarRefresco(3000);
    });
@else
    // Hay reportes en proceso: recargar cada 5 s para reflejar el avance.
    programarRefresco(5000);
@endif
});
</script>
@endsection

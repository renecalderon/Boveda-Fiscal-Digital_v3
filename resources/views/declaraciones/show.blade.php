@extends('layouts.app')

@section('styles')
<style>
    #modalPdf .modal-dialog {
        height: 95vh;
        max-height: 95vh;
        min-height: 0;
    }

    #modalPdf .modal-content {
        height: 100%;
    }

    #modalPdf .modal-body {
        min-height: 0;
        overflow: hidden;
    }

    #visorPdf {
        display: block;
        width: 100%;
        height: 100%;
        border: 0;
    }
</style>
@endsection

@section('content')
<div class="content-wrapper">
    <div class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6"><h4 class="m-0">Declaración {{ $declaracion->ejercicio }} / {{ str_pad((string) $declaracion->periodo, 2, '0', STR_PAD_LEFT) }}</h4><small>{{ $declaracion->empresa->razonsocial ?? '' }} — {{ $declaracion->rfc }}</small></div>
                <div class="col-sm-6"><ol class="breadcrumb float-sm-right"><li class="breadcrumb-item"><a href="{{ route('declaraciones-sat.index') }}">Declaraciones SAT</a></li><li class="breadcrumb-item active">Detalle</li></ol></div>
            </div>
        </div>
    </div>
    <div class="content">
        <div class="container-fluid">
            @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
            @if(session('warning'))<div class="alert alert-warning">{{ session('warning') }}</div>@endif

            <div class="row">
                <div class="col-lg-6">
                    <div class="card card-primary card-outline">
                        <div class="card-header"><h3 class="card-title">Información general</h3></div>
                        <div class="card-body">
                            <dl class="row">
                                <dt class="col-sm-5">Tipo de declaración</dt><dd class="col-sm-7">{{ config("declaraciones.tipos_declaracion.{$declaracion->tipo_declaracion}", $declaracion->tipo_declaracion) }}</dd>
                                <dt class="col-sm-5">Presentación</dt><dd class="col-sm-7"><span class="badge badge-{{ $declaracion->tipo_presentacion === 'complementaria' ? 'warning' : 'secondary' }}">{{ config("declaraciones.tipos_presentacion.{$declaracion->tipo_presentacion}", $declaracion->tipo_presentacion) }}</span></dd>
                                <dt class="col-sm-5">Número de operación</dt><dd class="col-sm-7">{{ $declaracion->numero_operacion ?: 'Pendiente de extracción' }}</dd>
                                <dt class="col-sm-5">Fecha de presentación</dt><dd class="col-sm-7">{{ $declaracion->fecha_presentacion?->format('d/m/Y H:i') ?: 'Pendiente de extracción' }}</dd>
                                <dt class="col-sm-5">Fecha de vencimiento</dt><dd class="col-sm-7">{{ $declaracion->fecha_vencimiento?->format('d/m/Y') ?: 'No identificada' }}</dd>
                                <dt class="col-sm-5">Estado</dt><dd class="col-sm-7">{{ str_replace('_', ' ', ucfirst($declaracion->estado)) }}</dd>
                                <dt class="col-sm-5">Extracción</dt><dd class="col-sm-7"><span class="badge badge-{{ $declaracion->estado_extraccion === 'error' ? 'danger' : ($declaracion->estado_extraccion === 'procesada' ? 'success' : 'warning') }}">{{ str_replace('_', ' ', ucfirst($declaracion->estado_extraccion)) }}</span></dd>
                                <dt class="col-sm-5">Observaciones</dt><dd class="col-sm-7">{!! nl2br(e($declaracion->observaciones ?: 'Sin observaciones')) !!}</dd>
                            </dl>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="card card-success card-outline">
                        <div class="card-header"><h3 class="card-title">Información de pago</h3></div>
                        <div class="card-body">
                            <dl class="row">
                                <dt class="col-sm-5">Total a pagar</dt><dd class="col-sm-7">{{ ($monto = \App\Services\Declaraciones\MontoFiscal::formatear($declaracion->totales['total_pagar'] ?? null)) ? '$' . $monto : 'No identificado' }}</dd>
                                <dt class="col-sm-5">Línea de captura</dt><dd class="col-sm-7">{{ $declaracion->pago['linea_captura'] ?? 'No identificada' }}</dd>
                                <dt class="col-sm-5">Fecha límite</dt><dd class="col-sm-7">{{ $declaracion->pago['fecha_limite'] ?? 'No identificada' }}</dd>
                                <dt class="col-sm-5">Estado</dt><dd class="col-sm-7"><span class="badge badge-{{ $declaracion->estado_pago === 'pagado' ? 'success' : 'warning' }}">{{ str_replace('_', ' ', ucfirst($declaracion->estado_pago)) }}</span></dd>
                                <dt class="col-sm-5">Fecha de pago</dt><dd class="col-sm-7">{{ $declaracion->pago['fecha_pago'] ?? 'Sin evidencia registrada' }}</dd>
                                <dt class="col-sm-5">Referencia</dt><dd class="col-sm-7">{{ $declaracion->pago['referencia_comprobante'] ?? 'Sin referencia' }}</dd>
                            </dl>
                            <small class="text-muted">La presentación o existencia de una línea de captura no acredita el pago por sí sola.</small>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card card-info card-outline">
                <div class="card-header"><h3 class="card-title">Información fiscal extraída</h3>@can('validate', $declaracion)<div class="card-tools"><form method="POST" action="{{ route('declaraciones-sat.validar', $declaracion) }}" id="formValidacion">@csrf<button class="btn btn-sm btn-success">Validar información</button></form></div>@endcan</div>
                <div class="card-body">
                    @if(empty($declaracion->conceptos))
                        <div class="alert alert-secondary mb-0"><i class="fas fa-clock mr-1"></i>Los conceptos fiscales se mostrarán cuando termine la extracción. No se han inferido importes.</div>
                    @else
                        <div class="table-responsive"><table class="table table-striped table-sm"><thead><tr><th>Impuesto</th><th>Concepto</th><th>Valor original</th><th>Valor normalizado</th><th>Página</th><th>Validación</th><th>Evidencia</th><th>Acciones</th></tr></thead><tbody>
                        @foreach($declaracion->conceptos as $indice => $concepto)
                            <tr><td>{{ $concepto['impuesto'] ?? 'No identificado' }}</td><td>{{ $concepto['nombre'] ?? $concepto['clave'] ?? '' }}</td><td>{{ $concepto['valor_original'] ?? 'No encontrado' }}</td><td>{{ isset($concepto['valor_normalizado']) ? (is_scalar($concepto['valor_normalizado']) ? $concepto['valor_normalizado'] : json_encode($concepto['valor_normalizado'])) : 'No encontrado' }}</td><td>{{ $concepto['pagina'] ?? '—' }}</td><td>{{ str_replace('_', ' ', $concepto['estado_validacion'] ?? 'pendiente') }}</td><td><small>{{ $concepto['evidencia'] ?? '' }}</small></td><td>@can('update', $declaracion)<button type="button" class="btn btn-xs btn-warning btn-corregir" data-indice="{{ $indice }}" data-valor="{{ $concepto['valor_normalizado'] ?? '' }}" data-nombre="{{ $concepto['nombre'] ?? '' }}">Corregir</button>@endcan</td></tr>
                        @endforeach
                        </tbody></table></div>
                    @endif
                </div>
            </div>

            <div class="card card-danger card-outline">
                <div class="card-header"><h3 class="card-title">Documentos relacionados</h3></div>
                <div class="card-body">
                    <div class="table-responsive"><table class="table table-bordered table-striped table-sm"><thead><tr><th>Documento</th><th>Tipo</th><th>Tamaño</th><th>SHA-256</th><th>Procesamiento</th><th>Motor / confianza</th><th>Acciones</th></tr></thead><tbody>
                    @forelse($documentos as $documento)
                        <tr>
                            <td>{{ $documento->nombre_original }}<br><small class="text-muted">{{ $documento->created_at?->format('d/m/Y H:i') }}</small></td>
                            <td>{{ config("declaraciones.tipos_documento.{$documento->tipo_documento}", $documento->tipo_documento) }}</td>
                            <td>{{ number_format($documento->size / 1024, 1) }} KB</td>
                            <td><code title="{{ $documento->sha256 }}">{{ substr($documento->sha256, 0, 12) }}…</code></td>
                            <td><span class="badge badge-{{ $documento->estado_procesamiento === 'error' ? 'danger' : ($documento->estado_procesamiento === 'procesado' ? 'success' : 'warning') }}">{{ str_replace('_', ' ', $documento->estado_procesamiento) }}</span>@if(!empty($documento->procesamiento['errores']))<br><small class="text-danger">{{ implode('; ', $documento->procesamiento['errores']) }}</small>@endif</td>
                            <td>{{ $documento->procesamiento['motor'] ?? 'Pendiente' }}@if(isset($documento->procesamiento['confianza']))<br>{{ $documento->procesamiento['confianza'] }}%@endif</td>
                            <td class="text-nowrap"><button type="button" class="btn btn-xs btn-info" onclick="abrirPdf('{{ route('declaraciones-sat.documentos.ver', [$declaracion, $documento]) }}', @js($documento->nombre_original))"><i class="fas fa-eye"></i> Ver</button><a class="btn btn-xs btn-success" href="{{ route('declaraciones-sat.documentos.descargar', [$declaracion, $documento]) }}"><i class="fas fa-download"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center">No hay documentos asociados.</td></tr>
                    @endforelse
                    </tbody></table></div>
                </div>
            </div>

            <div class="card card-secondary card-outline collapsed-card">
                <div class="card-header"><h3 class="card-title">Historial y trazabilidad</h3><div class="card-tools"><button type="button" class="btn btn-tool" data-card-widget="collapse"><i class="fas fa-plus"></i></button></div></div>
                <div class="card-body"><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Datos nuevos</th></tr></thead><tbody>
                @forelse($historial as $evento)<tr><td>{{ $evento->fecha?->format('d/m/Y H:i:s') }}</td><td>{{ $evento->usuario->name ?? 'Sistema' }}</td><td>{{ str_replace('_', ' ', $evento->accion) }}</td><td><small><code>{{ json_encode($evento->datos_nuevos, JSON_UNESCAPED_UNICODE) }}</code></small></td></tr>@empty<tr><td colspan="4">Sin movimientos registrados.</td></tr>@endforelse
                </tbody></table></div></div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalPdf" tabindex="-1" role="dialog"><div class="modal-dialog modal-xl modal-custom"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="tituloPdf"></h5><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div><div class="modal-body p-0"><embed id="visorPdf" type="application/pdf" width="100%" height="100%"></div></div></div></div>
@can('update', $declaracion)
<div class="modal fade" id="modalCorreccion" tabindex="-1"><div class="modal-dialog"><form class="modal-content" method="POST" id="formCorreccion" action="">@csrf @method('PUT')<div class="modal-header"><h5 class="modal-title" id="tituloCorreccion">Corregir concepto</h5><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div><div class="modal-body"><div class="form-group"><label>Valor normalizado</label><input name="valor_normalizado" id="valorCorreccion" class="form-control" pattern="-?\d+(\.\d+)?" required><small class="text-muted">Decimal sin separadores de miles. El valor extraído original no se reemplaza.</small></div><div class="form-group"><label>Motivo de la corrección</label><textarea name="observacion" class="form-control" minlength="5" maxlength="1000" required></textarea></div></div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button><button class="btn btn-primary">Guardar corrección</button></div></form></div></div>
@endcan
@endsection

@section('scripts')
<script>
function abrirPdf(url, titulo) {
    $('#tituloPdf').text(titulo);
    $('#visorPdf').attr('src', url);
    $('#modalPdf').modal('show');
}
$('#modalPdf').on('hidden.bs.modal', function () { $('#visorPdf').attr('src', ''); });
$('#formValidacion').on('submit', function (event) {
    event.preventDefault();
    const formulario = this;

    Swal.fire({
        title: 'Validar información',
        text: '¿Confirma que revisó los datos y documentos?',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#28a745',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Sí, validar',
        cancelButtonText: 'Cancelar',
        reverseButtons: true,
        focusCancel: true
    }).then(function (resultado) {
        if (resultado.isConfirmed) {
            formulario.submit();
        }
    });
});
$('.btn-corregir').on('click', function () {
    const boton = $(this);
    $('#tituloCorreccion').text('Corregir: ' + boton.data('nombre'));
    $('#valorCorreccion').val(boton.data('valor'));
    $('#formCorreccion').attr('action', '{{ route('declaraciones-sat.conceptos.corregir', [$declaracion, 999999]) }}'.replace('999999', boton.data('indice')));
    $('#modalCorreccion').modal('show');
});
</script>
@endsection

@extends('layouts.app')

@section('content')
<div class="content-wrapper">
    @include('notificaciones-pld._encabezado', [
        'titulo'    => 'Bandeja',
        'subtitulo' => 'Comunicados y oficios del buzón de Notificaciones del SPPLD (SAT / UIF)',
    ])

    <div class="content">
        <div class="container-fluid">

            {{-- Resumen por estado interno --}}
            <div class="row">
                @foreach (\App\Enums\EstadoRevisionPld::cases() as $estado)
                    <div class="col-6 col-md-3">
                        <a href="{{ route('notificaciones-pld.index', array_merge(request()->except('page'), ['estado' => $estado->value])) }}" class="text-dark">
                            <div class="info-box mb-3 {{ ($filtros['estado'] ?? null) === $estado->value ? 'bg-light border' : '' }}">
                                <span class="info-box-icon {{ str_replace('badge-', 'bg-', $estado->badge()) }} elevation-1"><i class="fas fa-envelope"></i></span>
                                <div class="info-box-content">
                                    <span class="info-box-text">{{ $estado->etiqueta() }}</span>
                                    <span class="info-box-number">{{ $conteos[$estado->value] ?? 0 }}</span>
                                </div>
                            </div>
                        </a>
                    </div>
                @endforeach
            </div>

            <div class="callout callout-warning py-2">
                <small>
                    <i class="fas fa-balance-scale mr-1"></i>
                    El estado (<em>Nueva, Revisada…</em>) es <strong>interno de Bóveda Fiscal</strong>. El SPPLD no informa estado de lectura por
                    notificación, y consultar su módulo de Notificaciones <strong>da por efectuadas</strong> las notificaciones ese día.
                    @if ($ultimaConsulta)
                        Última consulta al SAT: <strong>{{ $ultimaConsulta->consulta_sat_at->format('d/m/Y H:i') }}</strong>
                        ({{ $ultimaConsulta->rfc }}@if ($ultimaConsulta->aviso_pendientes), con aviso de <em>notificaciones pendientes</em>@endif).
                    @else
                        Aún no hay consultas al SAT registradas.
                    @endif
                </small>
            </div>

            {{-- Filtros --}}
            <div class="card card-primary card-outline">
                <div class="card-body pb-1">
                    <form method="GET" action="{{ route('notificaciones-pld.index') }}">
                        <div class="row">
                            <div class="col-md-3 form-group">
                                <label class="small mb-1">Empresa</label>
                                <select name="empresa_id" class="form-control select2" style="width:100%">
                                    <option value="">Todas</option>
                                    @foreach ($empresas as $e)
                                        <option value="{{ $e->id }}" @selected(($filtros['empresa_id'] ?? null) == $e->id)>{{ $e->razonsocial }} ({{ $e->rfc }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2 form-group">
                                <label class="small mb-1">RFC</label>
                                <input type="text" name="rfc" maxlength="13" class="form-control text-uppercase" value="{{ $filtros['rfc'] ?? '' }}">
                            </div>
                            <div class="col-md-2 form-group">
                                <label class="small mb-1">Emitida desde</label>
                                <input type="date" name="desde" class="form-control" value="{{ $filtros['desde'] ?? '' }}">
                            </div>
                            <div class="col-md-2 form-group">
                                <label class="small mb-1">Emitida hasta</label>
                                <input type="date" name="hasta" class="form-control" value="{{ $filtros['hasta'] ?? '' }}">
                            </div>
                            <div class="col-md-3 form-group">
                                <label class="small mb-1">Remitente</label>
                                <select name="remitente" class="form-control select2" style="width:100%">
                                    <option value="">Todos</option>
                                    @foreach ($remitentes as $r)
                                        <option value="{{ $r }}" @selected(($filtros['remitente'] ?? null) === $r)>{{ $r }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-2 form-group">
                                <label class="small mb-1">Tipo</label>
                                <select name="seccion" class="form-control select2" style="width:100%">
                                    <option value="">Todos</option>
                                    <option value="comunicado" @selected(($filtros['seccion'] ?? null) === 'comunicado')>Comunicado</option>
                                    <option value="oficio" @selected(($filtros['seccion'] ?? null) === 'oficio')>Oficio</option>
                                </select>
                            </div>
                            <div class="col-md-2 form-group">
                                <label class="small mb-1">Estado interno</label>
                                <select name="estado" class="form-control select2" style="width:100%">
                                    <option value="">Todos</option>
                                    @foreach (\App\Enums\EstadoRevisionPld::cases() as $estado)
                                        <option value="{{ $estado->value }}" @selected(($filtros['estado'] ?? null) === $estado->value)>{{ $estado->etiqueta() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-5 form-group">
                                <label class="small mb-1">Folio o asunto</label>
                                <input type="text" name="q" maxlength="100" class="form-control" value="{{ $filtros['q'] ?? '' }}" placeholder="Ej. 5547 o «personas vinculadas»">
                            </div>
                            <div class="col-md-3 form-group d-flex align-items-end">
                                <button type="submit" class="btn btn-primary mr-2"><i class="fas fa-filter mr-1"></i>Filtrar</button>
                                <a href="{{ route('notificaciones-pld.index') }}" class="btn btn-outline-secondary">Limpiar</a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            {{-- Bandeja --}}
            <div class="card">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Emisión</th>
                                    <th>Empresa</th>
                                    <th>Folio</th>
                                    <th>Remitente</th>
                                    <th>Asunto</th>
                                    <th>Tipo</th>
                                    <th class="text-center"><i class="fas fa-paperclip" title="Adjuntos"></i></th>
                                    <th>Estado SAT</th>
                                    <th>Estado interno</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($notificaciones as $n)
                                    <tr style="cursor:pointer" onclick="window.location='{{ route('notificaciones-pld.show', $n) }}'"
                                        class="{{ $n->estado_revision === \App\Enums\EstadoRevisionPld::Nueva ? 'font-weight-bold' : '' }}">
                                        <td class="text-nowrap">{{ $n->fecha_emision?->format('d/m/Y') ?? ($n->metadata['fecha_texto'] ?? '—') }}</td>
                                        <td class="text-nowrap" title="{{ $n->empresa?->razonsocial }}"><span class="text-monospace">{{ $n->rfc }}</span></td>
                                        <td class="text-monospace">{{ $n->folio_sat }}</td>
                                        <td><small>{{ $n->remitente }}</small></td>
                                        <td>
                                            <a href="{{ route('notificaciones-pld.show', $n) }}" class="text-dark">{{ \Illuminate\Support\Str::limit($n->asunto, 110) }}</a>
                                        </td>
                                        <td><small>{{ ucfirst($n->seccion) }}</small></td>
                                        <td class="text-center"><small>{{ $n->documentos_count ?: '' }}</small></td>
                                        <td>
                                            <small class="text-muted" title="El SPPLD no informa estado de lectura por notificación">
                                                Listada {{ $n->vista_sat_at?->format('d/m/Y') }}
                                            </small>
                                        </td>
                                        <td><span class="badge {{ $n->estado_revision->badge() }}">{{ $n->estado_revision->etiqueta() }}</span></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="9" class="text-center text-muted py-4">No hay notificaciones con estos filtros.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                @if ($notificaciones->hasPages())
                    <div class="card-footer clearfix">
                        <small class="text-muted float-left mt-2">{{ $notificaciones->total() }} notificaciones</small>
                        <div class="float-right">{{ $notificaciones->links() }}</div>
                    </div>
                @endif
            </div>

        </div>
    </div>
</div>
@endsection

@section('scripts')
    @include('notificaciones-pld._select2')
@endsection

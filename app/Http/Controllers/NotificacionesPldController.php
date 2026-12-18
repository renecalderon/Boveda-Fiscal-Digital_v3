<?php

namespace App\Http\Controllers;

use App\Enums\EstadoRevisionPld;
use App\Enums\EstadoSincronizacionPld;
use App\Jobs\SincronizarPldJob;
use App\Models\PldAcceso;
use App\Models\PldNotificacion;
use App\Models\PldNotificacionDocumento;
use App\Models\PldSincronizacion;
use App\Models\SatCredential;
use App\Services\EmpresaAccesoService;
use App\Services\Pld\PldAvisoCorreoService;
use App\Services\Pld\PldSincronizacionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Módulo "Notificaciones PLD": réplica local del buzón de Notificaciones del
 * SPPLD. Todo se restringe a las empresas a las que el usuario tiene acceso
 * (EmpresaAccesoService). Nada de aquí abre notificaciones en el SAT; sólo la
 * sincronización consulta el SPPLD, y esa consulta tiene efecto legal.
 */
class NotificacionesPldController extends Controller
{
    public function __construct(private EmpresaAccesoService $acceso)
    {
        $this->middleware(['auth', 'active']);
        $this->middleware('permission:pld-notificaciones-ver')->except(['sincronizar']);
        $this->middleware('permission:pld-notificaciones-revisar')->only(['actualizarEstado']);
        $this->middleware('permission:pld-notificaciones-sincronizar')->only(['sincronizar', 'evidencia', 'reenviarAviso']);
    }

    /** Bandeja con filtros. */
    public function index(Request $request)
    {
        $empresas = $this->acceso->empresas($request->user());
        $empresaIds = $empresas->pluck('id')->all();

        $filtros = $request->validate([
            'empresa_id' => ['nullable', 'integer', Rule::in($empresaIds)],
            'rfc'        => ['nullable', 'string', 'max:13'],
            'desde'      => ['nullable', 'date'],
            'hasta'      => ['nullable', 'date', 'after_or_equal:desde'],
            'remitente'  => ['nullable', 'string', 'max:255'],
            'seccion'    => ['nullable', Rule::in([PldNotificacion::SECCION_COMUNICADO, PldNotificacion::SECCION_OFICIO])],
            'estado'     => ['nullable', Rule::in(array_column(EstadoRevisionPld::cases(), 'value'))],
            'q'          => ['nullable', 'string', 'max:100'],
        ]);

        // Sin ningún filtro en la URL (menú, «Limpiar»): últimos 30 días. Los enlaces
        // con filtros (correo, contadores por estado) no reciben rango de fechas.
        if (empty($request->except('page'))) {
            $filtros['desde'] = now()->subDays(30)->toDateString();
            $filtros['hasta'] = now()->toDateString();
        }

        $query = PldNotificacion::query()
            ->with('empresa:id,rfc,razonsocial')
            ->withCount('documentos')
            ->whereIn('empresa_id', $empresaIds)
            ->when($filtros['empresa_id'] ?? null, fn ($q, $v) => $q->where('empresa_id', $v))
            ->when($filtros['rfc'] ?? null, fn ($q, $v) => $q->where('rfc', 'like', strtoupper(trim($v)) . '%'))
            ->when($filtros['desde'] ?? null, fn ($q, $v) => $q->whereDate('fecha_emision', '>=', $v))
            ->when($filtros['hasta'] ?? null, fn ($q, $v) => $q->whereDate('fecha_emision', '<=', $v))
            ->when($filtros['remitente'] ?? null, fn ($q, $v) => $q->where('remitente', $v))
            ->when($filtros['seccion'] ?? null, fn ($q, $v) => $q->where('seccion', $v))
            ->when($filtros['estado'] ?? null, fn ($q, $v) => $q->where('estado_revision', $v))
            ->when($filtros['q'] ?? null, function ($q, $v) {
                $q->where(fn ($w) => $w->where('folio_sat', $v)->orWhere('asunto', 'like', '%' . $v . '%'));
            })
            ->orderByDesc('fecha_emision')
            ->orderByDesc('id');

        $notificaciones = $query->paginate(25)->withQueryString();

        $remitentes = PldNotificacion::whereIn('empresa_id', $empresaIds)
            ->whereNotNull('remitente')->distinct()->orderBy('remitente')->pluck('remitente');

        $conteos = PldNotificacion::whereIn('empresa_id', $empresaIds)
            ->selectRaw('estado_revision, count(*) as total')
            ->groupBy('estado_revision')->pluck('total', 'estado_revision');

        $ultimaConsulta = PldSincronizacion::whereIn('empresa_id', $empresaIds)
            ->whereNotNull('consulta_sat_at')->latest('consulta_sat_at')->first();

        // Select de Empresa: sólo las del usuario con "Consultar buzón PLD" activo.
        $empresas = $empresas->where('pld_habilitado', true)->values();

        return view('notificaciones-pld.index', compact(
            'notificaciones', 'empresas', 'remitentes', 'conteos', 'filtros', 'ultimaConsulta'
        ));
    }

    /** Detalle; registra quién lo consultó. */
    public function show(Request $request, PldNotificacion $notificacion)
    {
        $this->autorizarEmpresa($request, $notificacion->empresa_id);

        $this->registrarAcceso($request, $notificacion->empresa_id, PldAcceso::VER, $notificacion->id);

        $notificacion->load([
            'empresa:id,rfc,razonsocial',
            'documentos.documento',
            'revisor:id,name',
            'primeraSincronizacion',
            'ultimaSincronizacion',
        ]);

        $accesos = $notificacion->accesos()->with('user:id,name')->latest('created_at')->limit(50)->get();

        return view('notificaciones-pld.show', compact('notificacion', 'accesos'));
    }

    /** Cambia el estado INTERNO de revisión (no toca nada en el SAT). */
    public function actualizarEstado(Request $request, PldNotificacion $notificacion)
    {
        $this->autorizarEmpresa($request, $notificacion->empresa_id);

        $data = $request->validate([
            'estado_revision' => ['required', Rule::in(array_column(EstadoRevisionPld::cases(), 'value'))],
            'notas_revision'  => ['nullable', 'string', 'max:5000'],
        ]);

        $anterior = $notificacion->estado_revision;
        $nuevo = EstadoRevisionPld::from($data['estado_revision']);

        $notificacion->update([
            'estado_revision' => $nuevo,
            'notas_revision'  => $data['notas_revision'] ?? null,
            'revisada_por'    => $request->user()->id,
            'revisada_at'     => now(),
        ]);

        $this->registrarAcceso($request, $notificacion->empresa_id, PldAcceso::CAMBIAR_ESTADO, $notificacion->id, null,
            "{$anterior->etiqueta()} → {$nuevo->etiqueta()}");

        return redirect()->route('notificaciones-pld.show', $notificacion)
            ->with('success', "Estado interno actualizado a «{$nuevo->etiqueta()}».");
    }

    /** Descarga la copia local de un adjunto; no contacta al SAT. */
    public function descargar(Request $request, PldNotificacionDocumento $documento)
    {
        $documento->load('notificacion', 'documento');
        $this->autorizarEmpresa($request, $documento->notificacion->empresa_id);

        $binario = $documento->documento;
        abort_if($binario === null || !Storage::disk('local')->exists($binario->ruta_storage), 404,
            'El adjunto aún no se ha descargado del SAT.');

        $this->registrarAcceso($request, $documento->notificacion->empresa_id, PldAcceso::DESCARGAR,
            $documento->notificacion_id, $documento->id, $documento->nombre_original);

        return Storage::disk('local')->download(
            $binario->ruta_storage,
            $documento->nombre_original,
            ['Content-Type' => $binario->mime_type ?: 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff']
        );
    }

    /** Historial de consultas al SPPLD (evidencia) y formulario de sincronización manual. */
    public function sincronizaciones(Request $request)
    {
        $empresas = $this->acceso->empresas($request->user());
        $empresaIds = $empresas->pluck('id')->all();

        $sincronizaciones = PldSincronizacion::with(['empresa:id,rfc,razonsocial', 'user:id,name'])
            ->whereIn('empresa_id', $empresaIds)
            ->when($request->integer('empresa_id'), fn ($q, $v) => $q->where('empresa_id', $v))
            ->latest('id')
            ->paginate(25)->withQueryString();

        $conFiel = SatCredential::fiel()->where('activo', true)->pluck('rfc')->map(fn ($r) => strtoupper($r))->all();
        $sincronizables = $empresas->filter(fn ($e) => $e->pld_habilitado
            && in_array(strtoupper($e->rfc), $conFiel, true))->values();

        return view('notificaciones-pld.sincronizaciones', compact('sincronizaciones', 'empresas', 'sincronizables'));
    }

    /** Encola una sincronización manual. */
    public function sincronizar(Request $request, PldSincronizacionService $servicio)
    {
        $empresaIds = $this->acceso->empresaIds($request->user());

        $data = $request->validate([
            'empresa_id' => ['required', 'integer', Rule::in($empresaIds)],
            'confirmo'   => ['accepted'],
        ], [
            'confirmo.accepted' => 'Debes confirmar que entiendes el efecto legal de consultar el buzón del SPPLD.',
        ]);

        $empresa = $this->acceso->empresaAutorizadaOFallar($request->user(), (int) $data['empresa_id']);

        if (!PldSincronizacionService::rfcHabilitado($empresa->rfc)) {
            return back()->with('error', "El RFC {$empresa->rfc} no está habilitado para consultar el SPPLD.");
        }

        $enCurso = PldSincronizacion::where('empresa_id', $empresa->id)
            ->whereIn('estado', [EstadoSincronizacionPld::Pendiente->value, EstadoSincronizacionPld::EnProceso->value])
            ->where('created_at', '>=', now()->subMinutes(30))
            ->exists();
        if ($enCurso) {
            return back()->with('error', "Ya hay una sincronización en curso para {$empresa->rfc}.");
        }

        $sinc = $servicio->registrar($empresa, $request->user()->id, PldSincronizacion::ORIGEN_MANUAL);
        SincronizarPldJob::dispatch($sinc->id);

        $this->registrarAcceso($request, $empresa->id, PldAcceso::SINCRONIZAR, null, null, "Sincronización #{$sinc->id}");

        return redirect()->route('notificaciones-pld.sincronizaciones')
            ->with('success', "Sincronización #{$sinc->id} de {$empresa->rfc} encolada. El estado se actualizará en segundo plano.")
            ->with('sincronizacion_id', $sinc->id);
    }

    /** Reenvía el aviso por correo de las notificaciones nuevas de una sincronización. */
    public function reenviarAviso(Request $request, PldSincronizacion $sincronizacion, PldAvisoCorreoService $aviso)
    {
        $this->autorizarEmpresa($request, $sincronizacion->empresa_id);

        $aviso->enviar($sincronizacion, forzar: true);
        $sincronizacion->refresh();

        $this->registrarAcceso($request, $sincronizacion->empresa_id, PldAcceso::REENVIAR_AVISO, null, null,
            "Sincronización #{$sincronizacion->id}: " . $sincronizacion->aviso_resultado);

        $exito = $sincronizacion->aviso_enviado_at !== null && str_starts_with((string) $sincronizacion->aviso_resultado, 'Enviado');

        return back()->with($exito ? 'success' : 'error', "Aviso de la sincronización #{$sincronizacion->id}: {$sincronizacion->aviso_resultado}");
    }

    /** Estado JSON de una sincronización (sondeo del front). */
    public function estado(Request $request, PldSincronizacion $sincronizacion)
    {
        $this->autorizarEmpresa($request, $sincronizacion->empresa_id);

        return response()->json([
            'estado'       => $sincronizacion->estado->value,
            'etiqueta'     => $sincronizacion->estado->etiqueta(),
            'badge'        => $sincronizacion->estado->badge(),
            'terminada'    => $sincronizacion->estado->terminada(),
            'nuevas'       => $sincronizacion->notificaciones_nuevas,
            'comunicados'  => $sincronizacion->comunicados_encontrados,
            'oficios'      => $sincronizacion->oficios_encontrados,
            'adjuntos'     => $sincronizacion->adjuntos_descargados,
            'consulta_sat' => $sincronizacion->consulta_sat_at?->format('d/m/Y H:i:s'),
            'mensaje'      => $sincronizacion->mensaje_error,
        ]);
    }

    /** Descarga la copia del listado del SAT guardada como evidencia de la consulta. */
    public function evidencia(Request $request, PldSincronizacion $sincronizacion)
    {
        $this->autorizarEmpresa($request, $sincronizacion->empresa_id);
        abort_if(!$sincronizacion->evidencia_ruta || !Storage::disk('local')->exists($sincronizacion->evidencia_ruta), 404);

        $nombre = sprintf('evidencia-sppld-%s-%s.html', $sincronizacion->rfc, $sincronizacion->consulta_sat_at?->format('Ymd-His'));

        // Como descarga (no inline): es HTML del SAT con sus scripts.
        return Storage::disk('local')->download($sincronizacion->evidencia_ruta, $nombre, [
            'Content-Type'           => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function autorizarEmpresa(Request $request, int $empresaId): void
    {
        abort_unless($this->acceso->puedeAccederEmpresa($request->user(), $empresaId), 403, 'No tienes acceso a esta empresa.');
    }

    private function registrarAcceso(Request $request, int $empresaId, string $accion, ?int $notificacionId = null, ?int $documentoId = null, ?string $detalle = null): void
    {
        PldAcceso::create([
            'user_id'                   => $request->user()->id,
            'empresa_id'                => $empresaId,
            'notificacion_id'           => $notificacionId,
            'notificacion_documento_id' => $documentoId,
            'accion'                    => $accion,
            'detalle'                   => $detalle ? mb_substr($detalle, 0, 255) : null,
            'ip'                        => $request->ip(),
        ]);
    }
}

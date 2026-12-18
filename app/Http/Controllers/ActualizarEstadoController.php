<?php

namespace App\Http\Controllers;

use App\Jobs\ActualizarEstadoSatJob;
use App\Models\SatCredential;
use App\Models\SatEstadoEjecucion;
use Illuminate\Http\Request;

class ActualizarEstadoController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'active']);
        $this->middleware('permission:actualizar-estado');
    }

    /** Formulario + historial de ejecuciones del usuario. */
    public function index()
    {
        $empresasDisponibles = $this->empresasDisponibles();

        // RFCs que además tienen una credencial FIEL activa cargada.
        $rfcsConCredencial = SatCredential::where('tipo', SatCredential::TIPO_FIEL)
            ->where('activo', true)
            ->pluck('rfc')
            ->map(fn ($r) => strtoupper($r))
            ->all();

        $ejecuciones = SatEstadoEjecucion::where('user_id', auth()->id())
            ->latest()
            ->limit(20)
            ->get();

        return view('actualizar-estado.index', compact(
            'empresasDisponibles', 'rfcsConCredencial', 'ejecuciones'
        ));
    }

    /** Valida, verifica credencial/acceso y encola el job. */
    public function procesar(Request $request)
    {
        $data = $request->validate([
            'rfc'           => 'required|string',
            'tipos'         => 'required|array|min:1',
            'tipos.*'       => 'in:Emitidas,Recibidas',
            'fecha_inicial' => 'required|date',
            'fecha_final'   => 'required|date|after_or_equal:fecha_inicial',
        ], [
            'tipos.required' => 'Selecciona al menos un tipo de comprobante (Emitidas o Recibidas).',
        ]);

        $rfc = strtoupper(trim($data['rfc']));

        // Tipos únicos en orden fijo (Emitidas antes que Recibidas).
        $tipos = array_values(array_intersect(['Emitidas', 'Recibidas'], $data['tipos']));

        // El RFC debe pertenecer a una empresa a la que el usuario tiene acceso.
        if (!$this->empresasDisponibles()->contains(fn ($e) => strtoupper($e->rfc) === $rfc)) {
            return back()->withInput()->with('error', 'No tienes acceso al RFC seleccionado.');
        }

        // Debe existir una credencial FIEL activa para poder consultar al SAT.
        $credencial = SatCredential::where('rfc', $rfc)
            ->where('tipo', SatCredential::TIPO_FIEL)
            ->where('activo', true)
            ->first();
        if (!$credencial) {
            return back()->withInput()->with('error', "No hay una credencial FIEL configurada para {$rfc}.");
        }

        // Una ejecución (y su job) por tipo seleccionado; cada una se rastrea aparte.
        $ids = [];
        foreach ($tipos as $tipo) {
            $ejecucion = SatEstadoEjecucion::create([
                'user_id'       => auth()->id(),
                'rfc'           => $rfc,
                'tipo'          => $tipo,
                'fecha_inicial' => $data['fecha_inicial'],
                'fecha_final'   => $data['fecha_final'],
                'status'        => 'pending',
            ]);
            ActualizarEstadoSatJob::dispatch($ejecucion->id);
            $ids[] = $ejecucion->id;
        }

        return redirect()
            ->route('actualizar-estado.index')
            ->with('success', "Proceso encolado para {$rfc} (" . implode(' y ', $tipos) . "). El estado se actualizará en segundo plano.")
            ->with('ejecucion_id', $ids[0]);
    }

    /** Estado JSON de una ejecución (para el sondeo del front). */
    public function estado(SatEstadoEjecucion $ejecucion)
    {
        abort_unless($ejecucion->user_id === auth()->id(), 403);

        return response()->json([
            'status'       => $ejecucion->status,
            'normalizados' => $ejecucion->normalizados,
            'cancelados'   => $ejecucion->cancelados,
            'mensaje'      => $ejecucion->mensaje,
            'completed_at' => optional($ejecucion->completed_at)->toDateTimeString(),
        ]);
    }

    /** Empresas (con RFC) a las que el usuario tiene acceso vía sus sucursales. */
    private function empresasDisponibles()
    {
        return auth()->user()->sucursales()->with('empresa')->get()
            ->filter(fn ($s) => $s->empresa !== null)
            ->map(fn ($s) => $s->empresa)
            ->unique('id')
            ->sortBy('razonsocial')
            ->values();
    }
}

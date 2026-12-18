<?php

namespace App\Http\Controllers;

use App\Jobs\ConsultarSolicitudCancelacionJob;
use App\Models\SolicitudCancelacion;

class CancelacionesCfdiController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:cancelaciones-consultar')->only(['index', 'show', 'dashboard']);
        $this->middleware('permission:cancelaciones-solicitar')->only('create');
        $this->middleware('permission:cancelaciones-masivas')->only('createMassive');
        $this->middleware('permission:cancelaciones-pendientes')->only('consultar');
    }

    public function index()
    {
        return view('cancelaciones.index');
    }

    public function dashboard()
    {
        return view('cancelaciones.dashboard');
    }

    public function create()
    {
        return view('cancelaciones.create');
    }

    public function createMassive()
    {
        return view('cancelaciones.massive');
    }

    public function show(SolicitudCancelacion $solicitud)
    {
        $this->authorize('view', $solicitud);

        return view('cancelaciones.show', compact('solicitud'));
    }

    public function consultar(SolicitudCancelacion $solicitud)
    {
        $this->authorize('view', $solicitud);

        ConsultarSolicitudCancelacionJob::dispatch((string) $solicitud->getKey());

        return redirect()->route('cancelaciones-cfdi.show', $solicitud)
            ->with('status', 'La consulta al SAT fue encolada. El estado se actualizará al procesarse.');
    }
}

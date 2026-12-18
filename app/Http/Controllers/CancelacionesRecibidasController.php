<?php

namespace App\Http\Controllers;

use App\Models\CancelacionRecibida;
use App\Services\Cancelaciones\SolicitudCancelacionRepository;
use Symfony\Component\HttpFoundation\Response;

class CancelacionesRecibidasController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:cancelaciones-recibidas');
    }

    /** Página del módulo (renderiza el componente Livewire). */
    public function index()
    {
        return view('cancelaciones.recibidas');
    }

    public function acuse(
        CancelacionRecibida $recibida,
        SolicitudCancelacionRepository $solicitudes,
    ): Response {
        $this->authorize('download', $recibida);

        $acuse = $solicitudes->acuseParaRecibida((int) $recibida->getKey());
        if ($acuse) {
            return app(AcuseCancelacionCfdiController::class)->show($acuse);
        }

        if (!is_string($recibida->acuse) || trim($recibida->acuse) === '') {
            abort(404);
        }

        return response($recibida->acuse)
            ->header('Content-Type', 'application/xml')
            ->header('Content-Disposition', 'inline; filename="' . $recibida->uuid . '-respuesta_pac.xml"')
            ->header('Cache-Control', 'private, max-age=3600')
            ->header('X-Content-Type-Options', 'nosniff');
    }
}

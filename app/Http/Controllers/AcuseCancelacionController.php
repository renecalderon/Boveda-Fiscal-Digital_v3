<?php

namespace App\Http\Controllers;

use App\Services\Sat\AcuseCancelacionService;
use App\Services\Sat\AcuseNoDisponibleException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Sirve los acuses de cancelación de un CFDI ('solicitud' o 'cancelacion').
 * Usa la copia local si existe; si no, los obtiene del portal del SAT con la
 * FIEL del RFC (ver AcuseCancelacionService).
 *
 * La colección ('emitidos' | 'recibidos') y el permiso los fija cada ruta. En
 * recibidos el SAT sólo entrega el acuse de cancelación: el de solicitud es
 * del emisor, que es quien solicita la cancelación.
 *
 * Los errores esperables se devuelven como JSON con un mensaje legible.
 */
class AcuseCancelacionController extends Controller
{
    public function descargar(Request $request, AcuseCancelacionService $acuses, string $rfc, string $uuid, string $tipo)
    {
        $coleccion = $request->route('coleccion') === 'recibidos' ? 'recibidos' : 'emitidos';
        $rfc  = strtoupper($rfc);
        $uuid = strtoupper($uuid);

        if (!in_array($tipo, AcuseCancelacionService::TIPOS, true)) {
            return response()->json(['error' => 'Solicitud no válida.'], 400);
        }
        if ($rechazo = $this->validar($request, $rfc, $uuid)) {
            return $rechazo;
        }

        try {
            $pdf = $acuses->obtener($rfc, $uuid, $tipo, $coleccion);
        } catch (AcuseNoDisponibleException $e) {
            return response()->json(['error' => $e->getMessage(), 'detalles' => $e->detalles], 422);
        } catch (\Throwable $e) {
            Log::error('acuseCancelacion: error inesperado', [
                'rfc' => $rfc, 'uuid' => $uuid, 'tipo' => $tipo, 'coleccion' => $coleccion, 'error' => $e->getMessage(),
            ]);
            return response()->json(['error' => 'Error inesperado al obtener el acuse del SAT.'], 500);
        }

        $nombre = $uuid . ($tipo === 'solicitud' ? '-acuse-solicitud' : '-acuse-cancelacion') . '.pdf';

        return response($pdf, 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="' . $nombre . '"')
            ->header('Cache-Control', 'private, max-age=3600');
    }

    /**
     * Datos del CFDI tal como los muestra el portal del SAT ("Info SAT"):
     * útil mientras la cancelación está en proceso, cuando aún no hay acuses
     * pero sí estatus de cancelación y fecha de la solicitud.
     */
    public function info(Request $request, AcuseCancelacionService $acuses, string $rfc, string $uuid)
    {
        $coleccion = $request->route('coleccion') === 'recibidos' ? 'recibidos' : 'emitidos';
        $rfc  = strtoupper($rfc);
        $uuid = strtoupper($uuid);

        if ($rechazo = $this->validar($request, $rfc, $uuid)) {
            return $rechazo;
        }

        try {
            $campos = $acuses->infoSat($rfc, $uuid, $coleccion);
        } catch (AcuseNoDisponibleException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('infoSat: error inesperado', [
                'rfc' => $rfc, 'uuid' => $uuid, 'coleccion' => $coleccion, 'error' => $e->getMessage(),
            ]);
            return response()->json(['error' => 'Error inesperado al consultar el CFDI en el SAT.'], 500);
        }

        return response()->json(['campos' => $campos]);
    }

    /**
     * Valida RFC/UUID y que el usuario tenga acceso a la empresa (la consulta
     * inicia sesión en el SAT con su FIEL). Devuelve la respuesta de rechazo o
     * null si todo está bien; además amplía el límite de tiempo.
     */
    private function validar(Request $request, string $rfc, string $uuid)
    {
        if (!preg_match('/^[A-Z&Ñ]{3,4}\d{6}[A-Z0-9]{3}$/u', $rfc)
            || !preg_match('/^[A-F0-9]{8}-[A-F0-9]{4}-[A-F0-9]{4}-[A-F0-9]{4}-[A-F0-9]{12}$/', $uuid)) {
            return response()->json(['error' => 'Solicitud no válida.'], 400);
        }

        $permitido = $request->user()->sucursales()
            ->whereHas('empresa', fn ($q) => $q->where('rfc', $rfc))
            ->exists();
        if (!$permitido) {
            return response()->json(['error' => 'No tiene acceso a la empresa ' . $rfc . '.'], 403);
        }

        // Iniciar sesión en el SAT puede tardar más que el límite por defecto.
        @set_time_limit(180);

        return null;
    }
}

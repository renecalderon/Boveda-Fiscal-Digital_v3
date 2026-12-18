<?php

namespace App\Http\Livewire\Cancelaciones;

use App\Services\Cancelaciones\CancelacionPacException;
use App\Services\Cancelaciones\CancelacionesPacClient;
use App\Services\Sw\SwCancelacionesService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Component;

/**
 * Pantalla del módulo "Cancelaciones recibidas": el receptor consulta en el PAC
 * configurado las solicitudes de cancelación que pidieron sus proveedores y las
 * acepta o rechaza.
 */
class CancelacionesRecibidas extends Component
{
    /** RFC de la empresa seleccionada. */
    public string $rfc = '';

    public string $vista = 'pendientes';

    /** Mensajes para la UI. */
    public ?string $error = null;
    public ?string $exito = null;

    /** Estado de la confirmación (modal). */
    public ?string $confirmUuid = null;
    public ?string $confirmAccion = null; // 'aceptar' | 'rechazar'
    public ?string $confirmRfc = null;    // RFC receptor del registro a responder

    /** Empresas a las que el usuario tiene acceso: [['rfc'=>..,'nombre'=>..], ...]. */
    public array $empresas = [];

    /** Bandera para mostrar spinner mientras se sincroniza. */
    public bool $cargando = false;

    /** PAC activo (para etiquetas de la UI): nombre legible y ambiente. */
    public string $pacNombre = '';
    public ?string $pacAmbiente = null;

    public function mount(CancelacionesPacClient $pac): void
    {
        abort_unless(Auth::user()->can('cancelaciones-recibidas'), 403);

        // PAC en uso según config('cancelaciones.pac'); cada PAC publica su propio
        // ambiente en su archivo de config (config/sw.php, config/finkok.php).
        $pacKey = config('cancelaciones.pac');
        $this->pacNombre   = $pacKey === 'finkok' ? 'Finkok' : 'SW sapien';
        $this->pacAmbiente = config($pacKey . '.ambiente');

        // Solo se trabajan las empresas que tienen configuradas las variables de
        // entorno necesarias para CONSULTAR sus pendientes en el PAC activo; las
        // demás se omiten en vez de fallar al revisarlas.
        $this->empresas = Auth::user()->sucursales()->with('empresa')->get()
            ->filter(fn ($s) => $s->empresa !== null)
            ->map(fn ($s) => ['rfc' => $s->empresa->rfc, 'nombre' => $s->empresa->razonsocial])
            ->unique('rfc')
            ->filter(fn ($e) => $pac->puedeRevisar($e['rfc']))
            ->sortBy('nombre')
            ->values()
            ->all();
    }

    /**
     * Consulta al PAC las solicitudes pendientes y refresca la bitácora.
     * Si hay una empresa seleccionada sincroniza solo esa; si no, todas las del usuario.
     */
    public function consultar(SwCancelacionesService $servicio): void
    {
        $this->resetMensajes();

        $rfcs = $this->rfcsObjetivo();
        if (empty($rfcs)) {
            $this->error = 'No tienes empresas asignadas para consultar.';
            return;
        }
        foreach ($rfcs as $rfc) {
            $this->autorizarRfc($rfc);
        }

        $this->cargando = true;
        $errores = [];
        try {
            foreach ($rfcs as $rfc) {
                try {
                    $servicio->sincronizar($rfc);
                } catch (CancelacionPacException $e) {
                    $errores[] = $this->nombreEmpresa($rfc) . ': ' . $e->getMessage();
                } catch (\Throwable $e) {
                    Log::error('[Cancelaciones] fallo al sincronizar', ['rfc' => $rfc, 'ex' => $e->getMessage()]);
                    $errores[] = $this->nombreEmpresa($rfc) . ': no fue posible consultar el PAC.';
                }
            }
        } finally {
            $this->cargando = false;
        }

        if (!empty($errores)) {
            $this->error = implode(' | ', $errores);
        }
    }

    /** Paso 1: pedir confirmación antes de responder. */
    public function pedirConfirmacion(string $uuid, string $accion, string $rfc): void
    {
        $this->resetMensajes();
        if (!in_array($accion, ['aceptar', 'rechazar'], true)) {
            return;
        }
        $this->autorizarRfc($rfc);
        $this->autorizarAccion($accion);

        $this->confirmUuid   = $uuid;
        $this->confirmAccion = $accion;
        $this->confirmRfc    = $rfc;
    }

    public function cancelarConfirmacion(): void
    {
        $this->confirmUuid = null;
        $this->confirmAccion = null;
        $this->confirmRfc = null;
    }

    /** Paso 2: ejecutar aceptar/rechazar contra el PAC configurado. */
    public function confirmar(SwCancelacionesService $servicio): void
    {
        $uuid   = $this->confirmUuid;
        $accion = $this->confirmAccion;
        $rfc    = $this->confirmRfc;
        $this->cancelarConfirmacion();
        $this->resetMensajes();

        if (!$uuid || !$accion || !$rfc) {
            return;
        }
        $this->autorizarRfc($rfc);
        $this->autorizarAccion($accion);

        try {
            $accion === 'aceptar'
                ? $servicio->aceptar($rfc, $uuid)
                : $servicio->rechazar($rfc, $uuid);

            $this->exito = $accion === 'aceptar'
                ? "Se aceptó la cancelación del UUID {$uuid}."
                : "Se rechazó la cancelación del UUID {$uuid}.";
        } catch (CancelacionPacException $e) {
            $this->error = $e->getMessage();
        } catch (\Throwable $e) {
            Log::error('[Cancelaciones] fallo al responder', ['rfc' => $rfc, 'uuid' => $uuid, 'ex' => $e->getMessage()]);
            $this->error = 'No fue posible registrar la respuesta en el PAC.';
        }
    }

    public function cambiarVista(string $vista): void
    {
        if (!in_array($vista, ['pendientes', 'historial'], true)) {
            return;
        }

        $this->resetMensajes();
        $this->vista = $vista;
    }

    public function render(SwCancelacionesService $servicio)
    {
        $pendientes = $this->vista === 'historial'
            ? $servicio->historialDe($this->rfcsObjetivo())
            : $servicio->pendientesDe($this->rfcsObjetivo());

        return view('livewire.cancelaciones.recibidas', [
            'pendientes' => $pendientes,
        ]);
    }

    /* ----------------------------------------------------------------- */

    /** RFC objetivo: la empresa seleccionada o, si no hay, todas las del usuario. */
    protected function rfcsObjetivo(): array
    {
        if ($this->rfc === '') {
            return array_column($this->empresas, 'rfc');
        }

        $rfc = strtoupper(trim($this->rfc));
        $this->autorizarRfc($rfc);

        return [$rfc];
    }

    protected function nombreEmpresa(string $rfc): string
    {
        $rfc = strtoupper(trim($rfc));
        foreach ($this->empresas as $e) {
            if ($e['rfc'] === $rfc) {
                return $e['nombre'];
            }
        }
        return $rfc;
    }

    protected function autorizarRfc(string $rfc): void
    {
        abort_unless(Auth::user()->can('cancelaciones-recibidas'), 403);

        $permitidos = array_column($this->empresas, 'rfc');
        abort_unless(in_array(strtoupper(trim($rfc)), $permitidos, true), 403);
    }

    protected function autorizarAccion(string $accion): void
    {
        $permiso = match ($accion) {
            'aceptar' => 'cancelaciones-recibidas-aceptar',
            'rechazar' => 'cancelaciones-recibidas-rechazar',
            default => null,
        };

        abort_unless($permiso !== null && Auth::user()->can($permiso), 403);
    }

    protected function resetMensajes(): void
    {
        $this->error = null;
        $this->exito = null;
    }
}

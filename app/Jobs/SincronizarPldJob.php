<?php

namespace App\Jobs;

use App\Enums\EstadoSincronizacionPld;
use App\Models\PldSincronizacion;
use App\Services\Pld\PldSincronizacionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Ejecuta en la cola del SAT una sincronización del buzón PLD ya registrada.
 * Los reintentos ante errores de red los maneja el servicio; el Job no se
 * reintenta (cada intento sería otra consulta formal al SPPLD).
 */
class SincronizarPldJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout;

    public function __construct(public int $sincronizacionId)
    {
        $this->timeout = (int) config('pld.job_timeout', 1200);
        $this->onQueue(config('sat.queue', 'sat'));
    }

    public function handle(PldSincronizacionService $servicio): void
    {
        $sinc = PldSincronizacion::find($this->sincronizacionId);
        if (!$sinc || $sinc->estado !== EstadoSincronizacionPld::Pendiente) {
            return;
        }

        $servicio->ejecutar($sinc);
    }

    public function failed(\Throwable $e): void
    {
        PldSincronizacion::whereKey($this->sincronizacionId)
            ->whereNotIn('estado', [EstadoSincronizacionPld::Completada->value, EstadoSincronizacionPld::Parcial->value])
            ->update([
                'estado'        => EstadoSincronizacionPld::Fallida->value,
                'mensaje_error' => mb_substr('El proceso terminó inesperadamente (' . class_basename($e) . '): '
                    . PldSincronizacionService::mensajeSeguro($e), 0, 1000),
                'finalizada_at' => now(),
            ]);
    }
}

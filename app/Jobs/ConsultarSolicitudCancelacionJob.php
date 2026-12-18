<?php

namespace App\Jobs;

use App\Services\Cancelaciones\SincronizarSolicitudCancelacionService;
use App\Services\Cancelaciones\SolicitudCancelacionRepository;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;

class ConsultarSolicitudCancelacionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout;

    public function __construct(public string $solicitudId)
    {
        $this->timeout = (int) config('sat.consulta_timeout', 15) + 30;
        $this->onQueue(config('sat.queue', 'sat'));
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('cancelacion-sat-' . $this->solicitudId))->dontRelease()];
    }

    public function handle(
        SolicitudCancelacionRepository $solicitudes,
        SincronizarSolicitudCancelacionService $sincronizacion,
    ): void {
        $solicitud = $solicitudes->buscarPorId($this->solicitudId);
        if ($solicitud) {
            $sincronizacion->sincronizar($solicitud);
        }
    }
}

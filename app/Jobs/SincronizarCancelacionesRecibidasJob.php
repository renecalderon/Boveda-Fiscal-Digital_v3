<?php

namespace App\Jobs;

use App\Services\Sw\SwCancelacionesService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;

class SincronizarCancelacionesRecibidasJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries;
    public int $backoff;
    public int $timeout;

    public function __construct(public string $rfc)
    {
        $this->rfc = strtoupper(trim($this->rfc));
        $this->tries = max(1, (int) config('cancelaciones.recibidas.tries', 3));
        $this->backoff = max(1, (int) config('cancelaciones.recibidas.backoff', 60));
        $this->timeout = max(30, (int) config('cancelaciones.recibidas.job_timeout', 90));
        $this->onQueue(config('sat.queue', 'sat'));
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('cancelacion-recibidas-' . $this->rfc))->dontRelease()];
    }

    public function handle(SwCancelacionesService $servicio): void
    {
        $servicio->sincronizar($this->rfc);
    }
}

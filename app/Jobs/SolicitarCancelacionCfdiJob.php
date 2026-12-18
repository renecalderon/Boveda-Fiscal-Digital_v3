<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Cancelaciones\Data\SolicitudCancelacionData;
use App\Services\Cancelaciones\SolicitudCancelacionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SolicitarCancelacionCfdiJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout;

    public function __construct(
        public int $usuarioId,
        public int $empresaId,
        public string $rfcEmisor,
        public string $uuid,
        public string $motivo,
        public ?string $uuidSustituto,
        public string $idempotencia,
        public string $loteId,
    ) {
        $this->timeout = (int) config('cancelaciones.masivas.job_timeout', 120);
        $this->onQueue(config('sat.queue', 'sat'));
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping("cancelacion-envio-{$this->empresaId}-{$this->uuid}"))->dontRelease()];
    }

    public function handle(SolicitudCancelacionService $solicitudes): void
    {
        $usuario = User::query()->find($this->usuarioId);
        if (!$usuario || !$usuario->active || !$usuario->can('cancelaciones-masivas')) {
            Log::warning('[Cancelaciones] job masivo omitido por usuario inactivo o sin permiso', [
                'usuario_id' => $this->usuarioId,
                'empresa_id' => $this->empresaId,
                'uuid' => $this->uuid,
                'lote_id' => $this->loteId,
            ]);
            return;
        }

        $solicitudes->ejecutar(
            $usuario,
            $this->empresaId,
            new SolicitudCancelacionData($this->rfcEmisor, $this->uuid, $this->motivo, $this->uuidSustituto),
            $this->idempotencia,
            $this->loteId,
        );
    }
}

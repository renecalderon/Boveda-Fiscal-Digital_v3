<?php

namespace App\Console\Commands;

use App\Jobs\ConsultarSolicitudCancelacionJob;
use App\Services\Cancelaciones\SolicitudCancelacionRepository;
use Illuminate\Console\Command;

class ConsultarCancelacionesPendientes extends Command
{
    protected $signature = 'cancelaciones:consultar-pendientes
                            {--limite=50 : Máximo de solicitudes por ejecución}
                            {--rfc= : Limitar la consulta a un RFC emisor}';

    protected $description = 'Encola la consulta SAT de solicitudes de cancelación emitidas pendientes';

    public function handle(SolicitudCancelacionRepository $solicitudes): int
    {
        $limite = max(1, (int) $this->option('limite'));
        $rfc = $this->option('rfc') ? strtoupper(trim($this->option('rfc'))) : null;
        $pendientes = $solicitudes->pendientes($limite, $rfc);

        foreach ($pendientes as $solicitud) {
            ConsultarSolicitudCancelacionJob::dispatch((string) $solicitud->getKey());
        }

        $this->info("Solicitudes encoladas: {$pendientes->count()}.");

        return self::SUCCESS;
    }
}

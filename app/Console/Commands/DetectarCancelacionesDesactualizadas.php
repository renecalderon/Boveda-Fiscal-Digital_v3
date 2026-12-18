<?php

namespace App\Console\Commands;

use App\Services\Cancelaciones\SolicitudCancelacionRepository;
use Illuminate\Console\Command;

class DetectarCancelacionesDesactualizadas extends Command
{
    protected $signature = 'cancelaciones:detectar-desactualizadas
                            {--limite=100 : Máximo de solicitudes por ejecución}
                            {--rfc= : Limitar el diagnóstico a un RFC emisor}';

    protected $description = 'Detecta solicitudes emitidas cuyo seguimiento supera el tiempo máximo sin actualización';

    public function handle(SolicitudCancelacionRepository $solicitudes): int
    {
        $limite = max(1, (int) $this->option('limite'));
        $rfc = $this->option('rfc') ? strtoupper(trim($this->option('rfc'))) : null;
        $desactualizadas = $solicitudes->desactualizadas($limite, $rfc);

        if ($desactualizadas->isEmpty()) {
            $this->info('No se encontraron solicitudes con seguimiento desactualizado.');

            return self::SUCCESS;
        }

        $horas = max(1, (int) config('cancelaciones.consulta.horas_alerta', 24));
        $this->warn("Se detectaron {$desactualizadas->count()} solicitudes con más de {$horas} horas sin actualización.");

        foreach ($desactualizadas as $solicitud) {
            $fecha = $solicitud->ultima_consulta_at ?: $solicitud->solicitado_at;
            $this->line(sprintf(
                '- %s %s | referencia: %s | estado: %s',
                $solicitud->rfc,
                $solicitud->uuid,
                $fecha?->format('Y-m-d H:i:s') ?? 'sin fecha',
                $solicitud->estado_solicitud,
            ));
        }

        return self::SUCCESS;
    }
}

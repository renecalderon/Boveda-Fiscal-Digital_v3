<?php

namespace App\Services\Cancelaciones;

use App\Models\SolicitudCancelacion;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class SeguimientoCancelacionService
{
    public function desactualizada(SolicitudCancelacion $solicitud, ?CarbonInterface $referencia = null): bool
    {
        if (!in_array($solicitud->estado_solicitud, $this->estadosConsultables(), true)) {
            return false;
        }

        $fecha = $solicitud->ultima_consulta_at ?: $solicitud->solicitado_at;

        return $fecha instanceof CarbonInterface
            && $fecha->lessThanOrEqualTo($this->fechaLimite($referencia));
    }

    public function fechaLimite(?CarbonInterface $referencia = null): CarbonImmutable
    {
        $referencia = $referencia === null ? CarbonImmutable::now() : CarbonImmutable::instance($referencia);

        return $referencia->subHours(max(1, (int) config('cancelaciones.consulta.horas_alerta', 24)));
    }

    public function estadosConsultables(): array
    {
        return [
            SolicitudCancelacion::ENVIADA,
            SolicitudCancelacion::EN_PROCESO,
            SolicitudCancelacion::RESULTADO_DESCONOCIDO,
        ];
    }
}

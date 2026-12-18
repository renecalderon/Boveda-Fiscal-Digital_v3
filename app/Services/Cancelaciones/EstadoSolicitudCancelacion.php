<?php

namespace App\Services\Cancelaciones;

use App\Models\SolicitudCancelacion;

class EstadoSolicitudCancelacion
{
    private const ETIQUETAS = [
        SolicitudCancelacion::BORRADOR => 'Borrador',
        SolicitudCancelacion::CONFIRMADA => 'Confirmada',
        SolicitudCancelacion::ENVIANDO => 'Enviando',
        SolicitudCancelacion::ENVIADA => 'Enviada',
        SolicitudCancelacion::EN_PROCESO => 'En proceso',
        SolicitudCancelacion::CANCELADA => 'Cancelada',
        SolicitudCancelacion::RECHAZADA => 'Solicitud rechazada',
        SolicitudCancelacion::PLAZO_VENCIDO => 'Cancelada por plazo vencido',
        SolicitudCancelacion::RESULTADO_DESCONOCIDO => 'Resultado desconocido',
    ];

    public static function etiqueta(?string $estado): string
    {
        return self::ETIQUETAS[$estado] ?? 'Estado desconocido';
    }

    public static function clase(?string $estado): string
    {
        return match ($estado) {
            SolicitudCancelacion::CANCELADA, SolicitudCancelacion::PLAZO_VENCIDO => 'badge-success',
            SolicitudCancelacion::RECHAZADA => 'badge-danger',
            SolicitudCancelacion::RESULTADO_DESCONOCIDO => 'badge-warning',
            SolicitudCancelacion::EN_PROCESO, SolicitudCancelacion::ENVIADA, SolicitudCancelacion::ENVIANDO => 'badge-info',
            default => 'badge-secondary',
        };
    }
}

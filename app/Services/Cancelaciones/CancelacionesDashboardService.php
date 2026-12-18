<?php

namespace App\Services\Cancelaciones;

use App\Models\CancelacionRecibida;
use App\Models\SolicitudCancelacion;
use InvalidArgumentException;

class CancelacionesDashboardService
{
    public function __construct(
        private SolicitudCancelacionRepository $solicitudes,
        private EmitidaCancelacionRepository $emitidas,
    ) {
    }

    public function resumen(array $empresas, string $periodo): array
    {
        [$fechaInicio, $fechaFin] = $this->rango($periodo);
        $empresaIds = array_map('intval', array_column($empresas, 'id'));
        $rfcs = array_column($empresas, 'rfc');
        $filtros = ['fecha_inicio' => $fechaInicio, 'fecha_fin' => $fechaFin];

        if ($empresaIds === []) {
            return $this->vacio();
        }

        $vigentes = 0;
        foreach ($rfcs as $rfc) {
            $vigentes += $this->emitidas->contarVigentes($rfc, $fechaInicio, $fechaFin);
        }

        return [
            'cfdi_vigentes' => $vigentes,
            'solicitudes_enviadas' => $this->solicitudes->contarParaDashboard($empresaIds, $filtros + ['solicitadas' => true]),
            'pendientes' => $this->solicitudes->contarParaDashboard($empresaIds, $filtros + [
                'estados' => [SolicitudCancelacion::ENVIADA, SolicitudCancelacion::EN_PROCESO],
            ]),
            'rechazadas' => $this->solicitudes->contarParaDashboard($empresaIds, $filtros + [
                'estados' => [SolicitudCancelacion::RECHAZADA],
            ]),
            'canceladas' => $this->solicitudes->contarParaDashboard($empresaIds, $filtros + [
                'estados' => [SolicitudCancelacion::CANCELADA, SolicitudCancelacion::PLAZO_VENCIDO],
            ]),
            'recibidas_pendientes' => CancelacionRecibida::query()
                ->whereIn('rfc_receptor', $rfcs)
                ->where('estatus', CancelacionRecibida::ESTATUS_PENDIENTE)
                ->where('fecha_solicitud', '>=', $fechaInicio . ' 00:00:00')
                ->where('fecha_solicitud', '<=', $fechaFin . ' 23:59:59')
                ->count(),
            'errores_comunicacion' => $this->solicitudes->contarParaDashboard($empresaIds, $filtros + [
                'comunicacion' => SolicitudCancelacion::COMUNICACION_ERROR,
            ]),
        ];
    }

    private function rango(string $periodo): array
    {
        if (!preg_match('/^(\d{4})-(\d{2})$/', $periodo, $coincidencias)
            || !checkdate((int) $coincidencias[2], 1, (int) $coincidencias[1])) {
            throw new InvalidArgumentException('El periodo debe tener un formato válido: AAAA-MM.');
        }

        $inicio = $periodo . '-01';

        return [$inicio, date('Y-m-t', strtotime($inicio))];
    }

    private function vacio(): array
    {
        return [
            'cfdi_vigentes' => 0,
            'solicitudes_enviadas' => 0,
            'pendientes' => 0,
            'rechazadas' => 0,
            'canceladas' => 0,
            'recibidas_pendientes' => 0,
            'errores_comunicacion' => 0,
        ];
    }
}

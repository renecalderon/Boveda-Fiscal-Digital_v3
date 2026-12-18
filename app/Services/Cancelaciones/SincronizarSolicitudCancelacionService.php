<?php

namespace App\Services\Cancelaciones;

use App\Models\SolicitudCancelacion;
use App\Services\Sat\ConsultaEstadoCfdiService;
use App\Services\Sat\EstadoCfdiActualizador;
use RuntimeException;
use Throwable;

class SincronizarSolicitudCancelacionService
{
    public function __construct(
        private ConsultaEstadoCfdiService $consulta,
        private EstadoCfdiActualizador $boveda,
        private SolicitudCancelacionRepository $solicitudes,
        private AuditoriaCancelacionService $auditoria,
    ) {
    }

    public function sincronizar(SolicitudCancelacion $solicitud): array
    {
        if (!in_array($solicitud->estado_solicitud, $this->estadosConsultables(), true)) {
            return ['resultado' => 'omitida', 'estado_nuevo' => $solicitud->estado_solicitud];
        }

        $anterior = $solicitud->estado_solicitud;

        try {
            $comprobante = $this->boveda->comprobanteParaConsulta(
                $solicitud->rfc,
                'EmitidasSAT',
                $solicitud->uuid,
            );
            if ($comprobante === null) {
                throw new RuntimeException('No se encontró el CFDI emitido en la bóveda.');
            }

            $sat = $this->consulta->consultar($comprobante, $solicitud->uuid);
            if ($sat === null) {
                throw new RuntimeException('No fue posible obtener una respuesta del servicio de estado del SAT.');
            }
        } catch (Throwable $e) {
            return $this->registrarError($solicitud, $anterior, $e);
        }

        $solicitud->estado_comunicacion = SolicitudCancelacion::COMUNICACION_CORRECTA;
        $solicitud->estado_cfdi_sat = $sat['estado'];
        $solicitud->estatus_cancelacion_sat = $sat['estatus_cancelacion'];
        $solicitud->ultima_consulta_at = now();
        $solicitud->proxima_consulta_at = now()->addMinutes($this->minutosConsulta());
        $solicitud->intentos = ((int) $solicitud->intentos) + 1;
        $solicitud->ultimo_error = null;

        if ($sat['estado'] === 'Cancelado') {
            $solicitud->estado_solicitud = $sat['estatus_cancelacion'] === 'Plazo vencido'
                ? SolicitudCancelacion::PLAZO_VENCIDO
                : SolicitudCancelacion::CANCELADA;
            $solicitud->proxima_consulta_at = null;
            $solicitud->solicitud_activa_key = null;
        } elseif ($sat['estatus_cancelacion'] === 'Solicitud rechazada') {
            $solicitud->estado_solicitud = SolicitudCancelacion::RECHAZADA;
            $solicitud->proxima_consulta_at = null;
            $solicitud->solicitud_activa_key = null;
        } elseif ($sat['estado'] === null) {
            $solicitud->estado_solicitud = SolicitudCancelacion::RESULTADO_DESCONOCIDO;
        } else {
            $solicitud->estado_solicitud = SolicitudCancelacion::EN_PROCESO;
        }

        $this->solicitudes->guardar($solicitud);
        $this->auditoria->registrar($solicitud, 'consulta_sat', $sat, null, $anterior, $solicitud->estado_solicitud);

        if ($sat['estado'] === 'Cancelado') {
            $this->actualizarBoveda($solicitud);
        }

        return [
            'resultado' => 'actualizada',
            'estado_anterior' => $anterior,
            'estado_nuevo' => $solicitud->estado_solicitud,
            'sat' => $sat,
        ];
    }

    private function registrarError(
        SolicitudCancelacion $solicitud,
        string $anterior,
        Throwable $e,
    ): array {
        $solicitud->estado_comunicacion = SolicitudCancelacion::COMUNICACION_ERROR;
        $solicitud->ultima_consulta_at = now();
        $solicitud->proxima_consulta_at = now()->addMinutes($this->minutosReintento());
        $solicitud->intentos = ((int) $solicitud->intentos) + 1;
        $solicitud->ultimo_error = mb_substr($e->getMessage(), 0, 4000);
        $this->solicitudes->guardar($solicitud);
        $this->auditoria->registrar($solicitud, 'consulta_error', [
            'error' => $e->getMessage(),
        ], null, $anterior, $solicitud->estado_solicitud);

        return [
            'resultado' => 'error',
            'estado_anterior' => $anterior,
            'estado_nuevo' => $solicitud->estado_solicitud,
            'error' => $e->getMessage(),
        ];
    }

    private function actualizarBoveda(SolicitudCancelacion $solicitud): void
    {
        try {
            $this->boveda->marcarCancelados($solicitud->rfc, 'Emitidas', [[
                'uuid' => $solicitud->uuid,
                'estado' => 'Cancelado',
            ]]);
        } catch (Throwable $e) {
            $solicitud->ultimo_error = mb_substr('El SAT confirmó la cancelación, pero la bóveda no pudo actualizarse: ' . $e->getMessage(), 0, 4000);
            $this->solicitudes->guardar($solicitud);
            $this->auditoria->registrar($solicitud, 'boveda_error', ['error' => $e->getMessage()]);
        }
    }

    private function estadosConsultables(): array
    {
        return [
            SolicitudCancelacion::ENVIADA,
            SolicitudCancelacion::EN_PROCESO,
            SolicitudCancelacion::RESULTADO_DESCONOCIDO,
        ];
    }

    private function minutosConsulta(): int
    {
        return max(1, (int) config('cancelaciones.minutos_proxima_consulta', 60));
    }

    private function minutosReintento(): int
    {
        return max(1, (int) config('cancelaciones.consulta.minutos_reintento', 15));
    }
}

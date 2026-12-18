<?php

namespace App\Services\Cancelaciones;

use App\Models\SolicitudCancelacion;
use App\Models\User;
use App\Services\Cancelaciones\Data\ResultadoCancelacion;
use App\Services\Cancelaciones\Data\SolicitudCancelacionData;
use InvalidArgumentException;
use Throwable;

class SolicitudCancelacionService
{
    public function __construct(
        private CancelacionCfdiService $cancelacion,
        private SolicitudCancelacionRepository $solicitudes,
        private AcuseCancelacionStorage $acuses,
        private AuditoriaCancelacionService $auditoria,
    ) {
    }

    public function ejecutar(
        User $usuario,
        int $empresaId,
        SolicitudCancelacionData $datos,
        string $idempotencia,
        ?string $loteId = null,
    ): SolicitudCancelacion {
        $idempotencia = trim($idempotencia);
        if ($idempotencia === '' || strlen($idempotencia) > 128) {
            throw new InvalidArgumentException('La clave de idempotencia debe tener entre 1 y 128 caracteres.');
        }

        $claveIdempotencia = hash('sha256', $empresaId . '|' . $idempotencia);
        $existente = $this->solicitudes->buscarPorIdempotencia($claveIdempotencia);
        if ($existente) {
            $this->validarCoincidencia($existente, $empresaId, $datos);

            return $existente;
        }

        $claveActiva = $this->claveActiva($empresaId, $datos);
        if ($this->solicitudes->buscarActiva($claveActiva)) {
            throw new CancelacionOperacionException('El CFDI ya tiene una solicitud de cancelación activa.');
        }

        try {
            $solicitud = $this->solicitudes->crear([
                'empresa_id' => $empresaId,
                'rfc' => $datos->rfcEmisor,
                'uuid' => $datos->uuid,
                'direccion' => SolicitudCancelacion::DIRECCION_EMITIDA,
                'lote_id' => $loteId,
                'motivo' => $datos->motivo,
                'uuid_sustituto' => $datos->uuidSustituto,
                'estado_solicitud' => SolicitudCancelacion::CONFIRMADA,
                'estado_comunicacion' => SolicitudCancelacion::COMUNICACION_SIN_CONSULTA,
                'solicitado_por' => $usuario->getKey(),
                'confirmado_por' => $usuario->getKey(),
                'confirmado_at' => now(),
                'idempotency_key' => $claveIdempotencia,
                'payload_hash' => $datos->huella(),
                'solicitud_activa_key' => $claveActiva,
            ]);
        } catch (Throwable $e) {
            if (!$this->esDuplicado($e)) {
                throw $e;
            }

            $existente = $this->solicitudes->buscarPorIdempotencia($claveIdempotencia);
            if ($existente) {
                $this->validarCoincidencia($existente, $empresaId, $datos);

                return $existente;
            }

            if ($this->solicitudes->buscarActiva($claveActiva)) {
                throw new CancelacionOperacionException('El CFDI ya tiene una solicitud de cancelación activa.', 0, $e);
            }

            throw $e;
        }

        $this->auditoria->registrar($solicitud, 'solicitud_confirmada', [
            'motivo' => $datos->motivo,
            'uuid_sustituto' => $datos->uuidSustituto,
            'payload_hash' => $datos->huella(),
        ], $usuario, null, SolicitudCancelacion::CONFIRMADA);

        $solicitud->estado_solicitud = SolicitudCancelacion::ENVIANDO;
        $solicitud->solicitado_at = now();
        $this->solicitudes->guardar($solicitud);

        try {
            $resultado = $this->cancelacion->solicitar($usuario, $empresaId, $datos);
        } catch (Throwable $e) {
            $solicitud->estado_solicitud = SolicitudCancelacion::RESULTADO_DESCONOCIDO;
            $solicitud->estado_comunicacion = SolicitudCancelacion::COMUNICACION_ERROR;
            $solicitud->ultima_consulta_at = now();
            $solicitud->proxima_consulta_at = now()->addMinutes($this->minutosProximaConsulta());
            $solicitud->intentos = ((int) $solicitud->intentos) + 1;
            $solicitud->ultimo_error = mb_substr($e->getMessage(), 0, 4000);
            $this->solicitudes->guardar($solicitud);
            $this->auditoria->registrar($solicitud, 'error_comunicacion_sat', [
                'error' => $e->getMessage(),
            ], $usuario, SolicitudCancelacion::ENVIANDO, SolicitudCancelacion::RESULTADO_DESCONOCIDO);

            throw $e;
        }

        $this->aplicarResultado($solicitud, $resultado, $usuario);
        $this->guardarAcuse($solicitud, $resultado, $usuario);

        return $solicitud;
    }

    private function aplicarResultado(
        SolicitudCancelacion $solicitud,
        ResultadoCancelacion $resultado,
        User $usuario,
    ): void {
        $solicitud->estado_comunicacion = SolicitudCancelacion::COMUNICACION_CORRECTA;
        $solicitud->codigo_respuesta = $resultado->codigo;
        $solicitud->mensaje_respuesta = $resultado->mensaje;
        $solicitud->respuesta_sat = $resultado->raw;
        $solicitud->ultima_consulta_at = now();
        $solicitud->proxima_consulta_at = null;
        $solicitud->intentos = ((int) $solicitud->intentos) + 1;
        $solicitud->ultimo_error = null;

        if ($resultado->canceladoConfirmado) {
            $solicitud->estado_solicitud = SolicitudCancelacion::CANCELADA;
            $solicitud->estado_cfdi_sat = 'Cancelado';
            $solicitud->estatus_cancelacion_sat = 'Cancelado';
            $solicitud->solicitud_activa_key = null;
        } elseif ($resultado->solicitudAceptada) {
            $solicitud->estado_solicitud = SolicitudCancelacion::EN_PROCESO;
            $solicitud->proxima_consulta_at = now()->addMinutes($this->minutosProximaConsulta());
        } else {
            $solicitud->estado_solicitud = SolicitudCancelacion::RECHAZADA;
            $solicitud->solicitud_activa_key = null;
        }

        $this->solicitudes->guardar($solicitud);
        $this->auditoria->registrar($solicitud, 'respuesta_sat', [
            'codigo' => $resultado->codigo,
            'mensaje' => $resultado->mensaje,
            'solicitud_aceptada' => $resultado->solicitudAceptada,
            'cancelado_confirmado' => $resultado->canceladoConfirmado,
            'respuesta' => $resultado->raw,
        ], $usuario, SolicitudCancelacion::ENVIANDO, $solicitud->estado_solicitud);
    }

    private function guardarAcuse(
        SolicitudCancelacion $solicitud,
        ResultadoCancelacion $resultado,
        User $usuario,
    ): void {
        if ($resultado->acuse === null || trim($resultado->acuse) === '') {
            return;
        }

        try {
            $archivo = $this->acuses->guardar($solicitud, $resultado->acuse);
            $acuse = $this->solicitudes->registrarAcuse(array_merge($archivo, [
                'solicitud_id' => (string) $solicitud->getKey(),
                'empresa_id' => (int) $solicitud->empresa_id,
                'rfc' => $solicitud->rfc,
                'uuid' => $solicitud->uuid,
                'tipo' => 'respuesta_sat',
                'origen' => 'sat',
                'obtenido_at' => now(),
                'metadata' => $resultado->raw,
            ]));
            $this->auditoria->registrar($solicitud, 'acuse_almacenado', [
                'acuse_id' => (string) $acuse->getKey(),
                'disk' => $acuse->disk,
                'path' => $acuse->path,
                'sha256' => $acuse->sha256,
            ], $usuario);
        } catch (Throwable $e) {
            $solicitud->ultimo_error = mb_substr('El SAT respondió, pero el acuse no pudo registrarse: ' . $e->getMessage(), 0, 4000);
            $this->solicitudes->guardar($solicitud);
            $this->auditoria->registrar($solicitud, 'acuse_error', [
                'error' => $e->getMessage(),
            ], $usuario);
        }
    }

    private function validarCoincidencia(
        SolicitudCancelacion $solicitud,
        int $empresaId,
        SolicitudCancelacionData $datos,
    ): void {
        if ((int) $solicitud->empresa_id !== $empresaId || $solicitud->payload_hash !== $datos->huella()) {
            throw new CancelacionOperacionException('La clave de idempotencia ya fue utilizada para otra operación.');
        }
    }

    private function claveActiva(int $empresaId, SolicitudCancelacionData $datos): string
    {
        return hash('sha256', implode('|', [$empresaId, $datos->rfcEmisor, $datos->uuid]));
    }

    private function minutosProximaConsulta(): int
    {
        return max(1, (int) config('cancelaciones.minutos_proxima_consulta', 60));
    }

    private function esDuplicado(Throwable $e): bool
    {
        return str_contains(strtolower($e->getMessage()), 'duplicate');
    }
}

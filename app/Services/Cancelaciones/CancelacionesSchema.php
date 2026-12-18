<?php

namespace App\Services\Cancelaciones;

class CancelacionesSchema
{
    public static function indices(): array
    {
        return [
            'SolicitudesCancelacion' => [
                ['name' => 'cancel_idempotencia_unico', 'key' => ['idempotency_key' => 1], 'unique' => true],
                ['name' => 'cancel_empresa_uuid_estado', 'key' => ['empresa_id' => 1, 'rfc' => 1, 'uuid' => 1, 'estado_solicitud' => 1]],
                ['name' => 'cancel_activa_unico', 'key' => ['solicitud_activa_key' => 1], 'unique' => true, 'sparse' => true],
                ['name' => 'cancel_proxima_consulta', 'key' => ['estado_solicitud' => 1, 'proxima_consulta_at' => 1]],
                ['name' => 'cancel_ultima_consulta', 'key' => ['estado_solicitud' => 1, 'ultima_consulta_at' => 1, 'solicitado_at' => 1]],
                ['name' => 'cancel_lote', 'key' => ['lote_id' => 1, 'uuid' => 1]],
            ],
            'HistorialCancelaciones' => [
                ['name' => 'cancel_hist_secuencia_unico', 'key' => ['solicitud_id' => 1, 'secuencia' => 1], 'unique' => true],
                ['name' => 'cancel_hist_empresa_fecha', 'key' => ['empresa_id' => 1, 'rfc' => 1, 'fecha' => -1]],
                ['name' => 'cancel_hist_uuid_fecha', 'key' => ['uuid' => 1, 'fecha' => -1]],
            ],
            'AcusesCancelacion' => [
                ['name' => 'cancel_acuse_path_unico', 'key' => ['disk' => 1, 'path' => 1], 'unique' => true],
                ['name' => 'cancel_acuse_solicitud', 'key' => ['solicitud_id' => 1, 'obtenido_at' => -1]],
                ['name' => 'cancel_acuse_recibida', 'key' => ['recibida_id' => 1, 'obtenido_at' => -1]],
                ['name' => 'cancel_acuse_empresa_uuid', 'key' => ['empresa_id' => 1, 'rfc' => 1, 'uuid' => 1, 'obtenido_at' => -1]],
                ['name' => 'cancel_acuse_sha256', 'key' => ['sha256' => 1]],
            ],
            'ConfiguracionCancelaciones' => [
                ['name' => 'cancel_config_clave_unico', 'key' => ['clave' => 1], 'unique' => true],
                ['name' => 'cancel_config_empresa', 'key' => ['empresa_id' => 1, 'rfc' => 1, 'activo' => 1]],
                ['name' => 'cancel_config_vigencia', 'key' => ['vigente_desde' => 1, 'vigente_hasta' => 1]],
            ],
        ];
    }
}

<?php

namespace App\Services\Declaraciones;

class DeclaracionesSchema
{
    public static function indices(): array
    {
        return [
            'declaraciones' => [
                ['name' => 'decl_empresa_periodo', 'key' => ['empresa_id' => 1, 'ejercicio' => 1, 'periodo' => 1]],
                ['name' => 'decl_rfc_periodo', 'key' => ['rfc' => 1, 'ejercicio' => 1, 'periodo' => 1]],
                ['name' => 'decl_tipo_presentacion', 'key' => ['tipo_declaracion' => 1, 'tipo_presentacion' => 1]],
                ['name' => 'decl_estado_extraccion', 'key' => ['estado_extraccion' => 1]],
                ['name' => 'decl_estado_pago', 'key' => ['estado_pago' => 1]],
                ['name' => 'decl_fecha_presentacion', 'key' => ['fecha_presentacion' => -1]],
                ['name' => 'decl_rfc_operacion', 'key' => ['rfc' => 1, 'numero_operacion' => 1]],
                ['name' => 'decl_impuesto_periodo', 'key' => ['empresa_id' => 1, 'impuestos.clave' => 1, 'ejercicio' => 1, 'periodo' => 1]],
            ],
            'declaraciones_documentos' => [
                ['name' => 'decl_doc_sha256_unico', 'key' => ['sha256' => 1], 'unique' => true],
                ['name' => 'decl_doc_declaracion', 'key' => ['declaracion_id' => 1]],
                ['name' => 'decl_doc_empresa_fecha', 'key' => ['empresa_id' => 1, 'created_at' => -1]],
                ['name' => 'decl_doc_rfc_tipo', 'key' => ['rfc' => 1, 'tipo_documento' => 1]],
                ['name' => 'decl_doc_estado', 'key' => ['estado_procesamiento' => 1]],
            ],
            'declaraciones_importaciones' => [
                ['name' => 'decl_imp_fecha', 'key' => ['fecha_inicio' => -1]],
                ['name' => 'decl_imp_origen_fecha', 'key' => ['origen' => 1, 'fecha_inicio' => -1]],
                ['name' => 'decl_imp_empresa_fecha', 'key' => ['empresa_id' => 1, 'fecha_inicio' => -1]],
            ],
            'declaraciones_historial' => [
                ['name' => 'decl_hist_declaracion_fecha', 'key' => ['declaracion_id' => 1, 'fecha' => -1]],
                ['name' => 'decl_hist_documento_fecha', 'key' => ['documento_id' => 1, 'fecha' => -1]],
                ['name' => 'decl_hist_empresa_fecha', 'key' => ['empresa_id' => 1, 'fecha' => -1]],
                ['name' => 'decl_hist_usuario_fecha', 'key' => ['usuario_id' => 1, 'fecha' => -1]],
            ],
        ];
    }
}

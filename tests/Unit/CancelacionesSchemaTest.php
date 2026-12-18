<?php

namespace Tests\Unit;

use App\Services\Cancelaciones\CancelacionesSchema;
use PHPUnit\Framework\TestCase;

class CancelacionesSchemaTest extends TestCase
{
    public function test_define_las_colecciones_centrales(): void
    {
        $this->assertSame([
            'SolicitudesCancelacion',
            'HistorialCancelaciones',
            'AcusesCancelacion',
            'ConfiguracionCancelaciones',
        ], array_keys(CancelacionesSchema::indices()));
    }

    public function test_idempotencia_y_solicitud_activa_son_unicos(): void
    {
        $indices = collect(CancelacionesSchema::indices()['SolicitudesCancelacion']);

        $idempotencia = $indices->firstWhere('name', 'cancel_idempotencia_unico');
        $this->assertSame(['idempotency_key' => 1], $idempotencia['key']);
        $this->assertTrue($idempotencia['unique']);

        $activa = $indices->firstWhere('name', 'cancel_activa_unico');
        $this->assertSame(['solicitud_activa_key' => 1], $activa['key']);
        $this->assertTrue($activa['unique']);
        $this->assertTrue($activa['sparse']);
    }

    public function test_seguimiento_desactualizado_tiene_indice_de_consultas(): void
    {
        $indice = collect(CancelacionesSchema::indices()['SolicitudesCancelacion'])
            ->firstWhere('name', 'cancel_ultima_consulta');

        $this->assertSame([
            'estado_solicitud' => 1,
            'ultima_consulta_at' => 1,
            'solicitado_at' => 1,
        ], $indice['key']);
    }

    public function test_historial_tiene_secuencia_unica_por_solicitud(): void
    {
        $indice = collect(CancelacionesSchema::indices()['HistorialCancelaciones'])
            ->firstWhere('name', 'cancel_hist_secuencia_unico');

        $this->assertSame(['solicitud_id' => 1, 'secuencia' => 1], $indice['key']);
        $this->assertTrue($indice['unique']);
    }

    public function test_acuses_recibidas_tienen_indice_de_expediente(): void
    {
        $indice = collect(CancelacionesSchema::indices()['AcusesCancelacion'])
            ->firstWhere('name', 'cancel_acuse_recibida');

        $this->assertSame(['recibida_id' => 1, 'obtenido_at' => -1], $indice['key']);
    }

    public function test_acuses_no_pueden_sobrescribir_una_ruta(): void
    {
        $indice = collect(CancelacionesSchema::indices()['AcusesCancelacion'])
            ->firstWhere('name', 'cancel_acuse_path_unico');

        $this->assertSame(['disk' => 1, 'path' => 1], $indice['key']);
        $this->assertTrue($indice['unique']);
    }
}

<?php

namespace Tests\Unit;

use App\Models\SolicitudCancelacion;
use App\Services\Cancelaciones\SeguimientoCancelacionService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class SeguimientoCancelacionServiceTest extends TestCase
{
    private CarbonImmutable $referencia;

    protected function setUp(): void
    {
        parent::setUp();
        $this->referencia = CarbonImmutable::parse('2026-11-14 12:00:00');
        config()->set('cancelaciones.consulta.horas_alerta', 24);
    }

    public function test_detecta_la_ultima_consulta_que_alcanza_el_umbral(): void
    {
        $solicitud = $this->solicitud([
            'ultima_consulta_at' => $this->referencia->subHours(24),
            'solicitado_at' => $this->referencia->subDays(3),
        ]);

        $this->assertTrue((new SeguimientoCancelacionService())->desactualizada($solicitud, $this->referencia));
    }

    public function test_una_consulta_reciente_no_genera_alerta(): void
    {
        $solicitud = $this->solicitud([
            'ultima_consulta_at' => $this->referencia->subHours(23)->subMinutes(59),
            'solicitado_at' => $this->referencia->subDays(3),
        ]);

        $this->assertFalse((new SeguimientoCancelacionService())->desactualizada($solicitud, $this->referencia));
    }

    public function test_usa_la_fecha_de_solicitud_si_nunca_se_ha_consultado(): void
    {
        $solicitud = $this->solicitud([
            'ultima_consulta_at' => null,
            'solicitado_at' => $this->referencia->subDays(2),
        ]);

        $this->assertTrue((new SeguimientoCancelacionService())->desactualizada($solicitud, $this->referencia));
    }

    public function test_los_estados_terminales_no_generan_alerta(): void
    {
        $solicitud = $this->solicitud([
            'estado_solicitud' => SolicitudCancelacion::CANCELADA,
            'ultima_consulta_at' => $this->referencia->subDays(10),
        ]);

        $this->assertFalse((new SeguimientoCancelacionService())->desactualizada($solicitud, $this->referencia));
    }

    public function test_no_inventa_una_antiguedad_si_faltan_las_fechas(): void
    {
        $solicitud = $this->solicitud([
            'ultima_consulta_at' => null,
            'solicitado_at' => null,
        ]);

        $this->assertFalse((new SeguimientoCancelacionService())->desactualizada($solicitud, $this->referencia));
    }

    public function test_el_umbral_es_configurable(): void
    {
        config()->set('cancelaciones.consulta.horas_alerta', 48);
        $solicitud = $this->solicitud([
            'ultima_consulta_at' => $this->referencia->subHours(30),
        ]);

        $this->assertFalse((new SeguimientoCancelacionService())->desactualizada($solicitud, $this->referencia));
    }

    private function solicitud(array $atributos): SolicitudCancelacion
    {
        return new class(array_merge([
            'direccion' => SolicitudCancelacion::DIRECCION_EMITIDA,
            'estado_solicitud' => SolicitudCancelacion::EN_PROCESO,
            'solicitado_at' => $this->referencia->subDay(),
            'ultima_consulta_at' => $this->referencia->subDay(),
        ], $atributos)) extends SolicitudCancelacion {
            protected $casts = [];
        };
    }
}

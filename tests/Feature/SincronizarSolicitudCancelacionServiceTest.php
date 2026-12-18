<?php

namespace Tests\Feature;

use App\Models\HistorialCancelacion;
use App\Models\SolicitudCancelacion;
use App\Services\Cancelaciones\AuditoriaCancelacionService;
use App\Services\Cancelaciones\SincronizarSolicitudCancelacionService;
use App\Services\Cancelaciones\SolicitudCancelacionRepository;
use App\Services\Sat\ConsultaEstadoCfdiService;
use App\Services\Sat\EstadoCfdiActualizador;
use Mockery;
use Tests\TestCase;

class SincronizarSolicitudCancelacionServiceTest extends TestCase
{
    private const UUID = 'F383B7FA-8404-46D2-99DE-68455590249E';

    private $consulta;
    private $boveda;
    private $solicitudes;
    private $auditoria;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cancelaciones.minutos_proxima_consulta' => 60,
            'cancelaciones.consulta.minutos_reintento' => 15,
        ]);
        $this->consulta = Mockery::mock(ConsultaEstadoCfdiService::class);
        $this->boveda = Mockery::mock(EstadoCfdiActualizador::class);
        $this->solicitudes = Mockery::mock(SolicitudCancelacionRepository::class);
        $this->auditoria = Mockery::mock(AuditoriaCancelacionService::class);
        $this->solicitudes->shouldReceive('guardar')->zeroOrMoreTimes()->andReturnUsing(fn ($solicitud) => $solicitud);
        $this->auditoria->shouldReceive('registrar')->zeroOrMoreTimes()->andReturn(new HistorialCancelacion());
    }

    public function test_vigente_en_proceso_conserva_seguimiento_y_programa_otra_consulta(): void
    {
        $solicitud = $this->prepararConsulta(['estado' => 'Vigente', 'estatus_cancelacion' => 'En proceso']);
        $this->boveda->shouldReceive('marcarCancelados')->never();

        $resultado = $this->servicio()->sincronizar($solicitud);

        $this->assertSame('actualizada', $resultado['resultado']);
        $this->assertSame(SolicitudCancelacion::EN_PROCESO, $solicitud->estado_solicitud);
        $this->assertSame(SolicitudCancelacion::COMUNICACION_CORRECTA, $solicitud->estado_comunicacion);
        $this->assertNotNull($solicitud->proxima_consulta_at);
        $this->assertSame('activa-1', $solicitud->solicitud_activa_key);
    }

    public function test_cancelado_con_aceptacion_actualiza_solicitud_y_boveda(): void
    {
        $solicitud = $this->prepararConsulta(['estado' => 'Cancelado', 'estatus_cancelacion' => 'Cancelado con aceptación']);
        $this->boveda->shouldReceive('marcarCancelados')->once()->with('EKU9003173C9', 'Emitidas', [[
            'uuid' => self::UUID,
            'estado' => 'Cancelado',
        ]])->andReturn(1);

        $this->servicio()->sincronizar($solicitud);

        $this->assertSame(SolicitudCancelacion::CANCELADA, $solicitud->estado_solicitud);
        $this->assertSame('Cancelado', $solicitud->estado_cfdi_sat);
        $this->assertNull($solicitud->solicitud_activa_key);
        $this->assertNull($solicitud->proxima_consulta_at);
    }

    public function test_cancelado_por_plazo_vencido_conserva_estado_distinguido(): void
    {
        $solicitud = $this->prepararConsulta(['estado' => 'Cancelado', 'estatus_cancelacion' => 'Plazo vencido']);
        $this->boveda->shouldReceive('marcarCancelados')->once()->andReturn(1);

        $this->servicio()->sincronizar($solicitud);

        $this->assertSame(SolicitudCancelacion::PLAZO_VENCIDO, $solicitud->estado_solicitud);
        $this->assertSame('Cancelado', $solicitud->estado_cfdi_sat);
    }

    public function test_solicitud_rechazada_no_actualiza_boveda_como_cancelada(): void
    {
        $solicitud = $this->prepararConsulta(['estado' => 'Vigente', 'estatus_cancelacion' => 'Solicitud rechazada']);
        $this->boveda->shouldReceive('marcarCancelados')->never();

        $this->servicio()->sincronizar($solicitud);

        $this->assertSame(SolicitudCancelacion::RECHAZADA, $solicitud->estado_solicitud);
        $this->assertSame('Vigente', $solicitud->estado_cfdi_sat);
        $this->assertNull($solicitud->solicitud_activa_key);
    }

    public function test_respuesta_sin_estado_no_se_convierte_en_cancelacion(): void
    {
        $solicitud = $this->prepararConsulta(['estado' => null, 'estatus_cancelacion' => '']);
        $this->boveda->shouldReceive('marcarCancelados')->never();

        $this->servicio()->sincronizar($solicitud);

        $this->assertSame(SolicitudCancelacion::RESULTADO_DESCONOCIDO, $solicitud->estado_solicitud);
        $this->assertSame(SolicitudCancelacion::COMUNICACION_CORRECTA, $solicitud->estado_comunicacion);
        $this->assertNotNull($solicitud->proxima_consulta_at);
    }

    public function test_error_de_comunicacion_conserva_estado_y_programa_reintento(): void
    {
        $solicitud = $this->modelo();
        $this->boveda->shouldReceive('comprobanteParaConsulta')->once()->andReturn(['@version' => '4.0']);
        $this->consulta->shouldReceive('consultar')->once()->andReturn(null);
        $this->boveda->shouldReceive('marcarCancelados')->never();

        $resultado = $this->servicio()->sincronizar($solicitud);

        $this->assertSame('error', $resultado['resultado']);
        $this->assertSame(SolicitudCancelacion::EN_PROCESO, $solicitud->estado_solicitud);
        $this->assertSame(SolicitudCancelacion::COMUNICACION_ERROR, $solicitud->estado_comunicacion);
        $this->assertNotNull($solicitud->proxima_consulta_at);
        $this->assertSame('activa-1', $solicitud->solicitud_activa_key);
    }

    public function test_una_solicitud_terminal_no_vuelve_a_consultarse(): void
    {
        $solicitud = $this->modelo(['estado_solicitud' => SolicitudCancelacion::CANCELADA]);
        $this->boveda->shouldReceive('comprobanteParaConsulta')->never();
        $this->consulta->shouldReceive('consultar')->never();

        $resultado = $this->servicio()->sincronizar($solicitud);

        $this->assertSame('omitida', $resultado['resultado']);
        $this->assertSame(SolicitudCancelacion::CANCELADA, $resultado['estado_nuevo']);
    }

    private function prepararConsulta(array $respuesta): SolicitudCancelacion
    {
        $solicitud = $this->modelo();
        $this->boveda->shouldReceive('comprobanteParaConsulta')
            ->once()
            ->with('EKU9003173C9', 'EmitidasSAT', self::UUID)
            ->andReturn(['@version' => '4.0']);
        $this->consulta->shouldReceive('consultar')->once()->andReturn($respuesta);

        return $solicitud;
    }

    private function servicio(): SincronizarSolicitudCancelacionService
    {
        return new SincronizarSolicitudCancelacionService(
            $this->consulta,
            $this->boveda,
            $this->solicitudes,
            $this->auditoria,
        );
    }

    private function modelo(array $atributos = []): SolicitudCancelacion
    {
        $solicitud = new class extends SolicitudCancelacion {
            protected $casts = [];
        };
        $solicitud->fill(array_merge([
            'empresa_id' => 2,
            'rfc' => 'EKU9003173C9',
            'uuid' => self::UUID,
            'estado_solicitud' => SolicitudCancelacion::EN_PROCESO,
            'solicitud_activa_key' => 'activa-1',
            'intentos' => 1,
        ], $atributos));
        $solicitud->setAttribute('_id', 'solicitud-1');

        return $solicitud;
    }
}

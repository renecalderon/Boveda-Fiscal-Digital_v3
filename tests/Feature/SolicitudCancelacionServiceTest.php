<?php

namespace Tests\Feature;

use App\Models\AcuseCancelacion;
use App\Models\HistorialCancelacion;
use App\Models\SolicitudCancelacion;
use App\Models\User;
use App\Services\Cancelaciones\AcuseCancelacionStorage;
use App\Services\Cancelaciones\AuditoriaCancelacionService;
use App\Services\Cancelaciones\CancelacionCfdiService;
use App\Services\Cancelaciones\CancelacionOperacionException;
use App\Services\Cancelaciones\Data\ResultadoCancelacion;
use App\Services\Cancelaciones\Data\SolicitudCancelacionData;
use App\Services\Cancelaciones\SolicitudCancelacionRepository;
use App\Services\Cancelaciones\SolicitudCancelacionService;
use App\Services\Sat\SatCancelacionException;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class SolicitudCancelacionServiceTest extends TestCase
{
    private const UUID = 'F383B7FA-8404-46D2-99DE-68455590249E';

    private $cancelacion;
    private $solicitudes;
    private $acuses;
    private $auditoria;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cancelaciones.minutos_proxima_consulta' => 60]);
        $this->cancelacion = Mockery::mock(CancelacionCfdiService::class);
        $this->solicitudes = Mockery::mock(SolicitudCancelacionRepository::class);
        $this->acuses = Mockery::mock(AcuseCancelacionStorage::class);
        $this->auditoria = Mockery::mock(AuditoriaCancelacionService::class);
        $this->auditoria->shouldReceive('registrar')->zeroOrMoreTimes()->andReturn(new HistorialCancelacion());
    }

    public function test_repetir_la_misma_idempotencia_no_envia_dos_veces_al_sat(): void
    {
        $datos = $this->datos();
        $existente = $this->modelo([
            'empresa_id' => 2,
            'payload_hash' => $datos->huella(),
            'estado_solicitud' => SolicitudCancelacion::EN_PROCESO,
        ]);
        $this->solicitudes->shouldReceive('buscarPorIdempotencia')->once()->andReturn($existente);
        $this->solicitudes->shouldReceive('buscarActiva')->never();
        $this->solicitudes->shouldReceive('crear')->never();
        $this->cancelacion->shouldReceive('solicitar')->never();

        $resultado = $this->servicio()->ejecutar($this->usuario(), 2, $datos, 'confirmacion-1');

        $this->assertSame($existente, $resultado);
    }

    public function test_una_clave_reutilizada_con_otro_payload_es_rechazada(): void
    {
        $existente = $this->modelo(['empresa_id' => 2, 'payload_hash' => 'otro-payload']);
        $this->solicitudes->shouldReceive('buscarPorIdempotencia')->once()->andReturn($existente);
        $this->cancelacion->shouldReceive('solicitar')->never();

        $this->expectException(CancelacionOperacionException::class);
        $this->expectExceptionMessage('otra operación');

        $this->servicio()->ejecutar($this->usuario(), 2, $this->datos(), 'confirmacion-1');
    }

    public function test_201_registra_proceso_pendiente_y_programa_consulta(): void
    {
        $this->prepararNuevaSolicitud();
        $this->cancelacion->shouldReceive('solicitar')->once()->andReturn(
            $this->resultado('201', true, false)
        );
        $this->acuses->shouldReceive('guardar')->never();

        $solicitud = $this->servicio()->ejecutar($this->usuario(), 2, $this->datos(), 'confirmacion-1');

        $this->assertSame(SolicitudCancelacion::EN_PROCESO, $solicitud->estado_solicitud);
        $this->assertSame(SolicitudCancelacion::COMUNICACION_CORRECTA, $solicitud->estado_comunicacion);
        $this->assertSame('201', $solicitud->codigo_respuesta);
        $this->assertNotNull($solicitud->proxima_consulta_at);
        $this->assertNotNull($solicitud->solicitud_activa_key);
        $this->assertNotSame(SolicitudCancelacion::CANCELADA, $solicitud->estado_solicitud);
    }

    public function test_202_confirma_cancelacion_y_conserva_el_acuse(): void
    {
        $this->prepararNuevaSolicitud();
        $this->cancelacion->shouldReceive('solicitar')->once()->andReturn(
            $this->resultado('202', true, true, '<CancelaCFDResult/>')
        );
        $this->acuses->shouldReceive('guardar')->once()->andReturn([
            'disk' => 's3',
            'path' => 'CancelacionesCFDI/acuse.xml',
            'mime' => 'application/xml',
            'tamano' => 18,
            'sha256' => hash('sha256', '<CancelaCFDResult/>'),
        ]);
        $this->solicitudes->shouldReceive('registrarAcuse')->once()->andReturnUsing(function (array $atributos) {
            $this->assertSame('sat', $atributos['origen']);
            $this->assertSame('solicitud-1', $atributos['solicitud_id']);

            $acuse = new class extends AcuseCancelacion {
                protected $casts = [];
            };
            $acuse->fill($atributos);
            $acuse->setAttribute('_id', 'acuse-1');

            return $acuse;
        });

        $solicitud = $this->servicio()->ejecutar($this->usuario(), 2, $this->datos(), 'confirmacion-1');

        $this->assertSame(SolicitudCancelacion::CANCELADA, $solicitud->estado_solicitud);
        $this->assertSame('Cancelado', $solicitud->estado_cfdi_sat);
        $this->assertNull($solicitud->solicitud_activa_key);
        $this->assertNull($solicitud->proxima_consulta_at);
    }

    public function test_respuesta_no_aceptada_queda_rechazada_y_libera_el_activo(): void
    {
        $this->prepararNuevaSolicitud();
        $this->cancelacion->shouldReceive('solicitar')->once()->andReturn(
            $this->resultado('205', false, false)
        );

        $solicitud = $this->servicio()->ejecutar($this->usuario(), 2, $this->datos(), 'confirmacion-1');

        $this->assertSame(SolicitudCancelacion::RECHAZADA, $solicitud->estado_solicitud);
        $this->assertNull($solicitud->solicitud_activa_key);
        $this->assertNotSame('Cancelado', $solicitud->estado_cfdi_sat);
    }

    public function test_error_de_comunicacion_conserva_resultado_desconocido_y_no_cancela(): void
    {
        $solicitud = $this->modelo(['solicitud_activa_key' => 'activa-1']);
        $this->solicitudes->shouldReceive('buscarPorIdempotencia')->once()->andReturn(null);
        $this->solicitudes->shouldReceive('buscarActiva')->once()->andReturn(null);
        $this->solicitudes->shouldReceive('crear')->once()->andReturn($solicitud);
        $this->solicitudes->shouldReceive('guardar')->zeroOrMoreTimes()->andReturn($solicitud);
        $this->cancelacion->shouldReceive('solicitar')->once()->andThrow(
            new SatCancelacionException('El SAT no respondió.')
        );

        try {
            $this->servicio()->ejecutar($this->usuario(), 2, $this->datos(), 'confirmacion-1');
            $this->fail('Debió propagarse el error de comunicación.');
        } catch (SatCancelacionException $e) {
            $this->assertSame('El SAT no respondió.', $e->getMessage());
        }

        $this->assertSame(SolicitudCancelacion::RESULTADO_DESCONOCIDO, $solicitud->estado_solicitud);
        $this->assertSame(SolicitudCancelacion::COMUNICACION_ERROR, $solicitud->estado_comunicacion);
        $this->assertSame('El SAT no respondió.', $solicitud->ultimo_error);
        $this->assertNotNull($solicitud->proxima_consulta_at);
        $this->assertNotNull($solicitud->solicitud_activa_key);
        $this->assertNotSame(SolicitudCancelacion::CANCELADA, $solicitud->estado_solicitud);
    }

    public function test_duplicado_concurrente_recupera_la_solicitud_sin_reenviar(): void
    {
        $datos = $this->datos();
        $existente = $this->modelo(['empresa_id' => 2, 'payload_hash' => $datos->huella()]);
        $this->solicitudes->shouldReceive('buscarPorIdempotencia')->twice()->andReturn(null, $existente);
        $this->solicitudes->shouldReceive('buscarActiva')->once()->andReturn(null);
        $this->solicitudes->shouldReceive('crear')->once()->andThrow(new RuntimeException('Duplicate key'));
        $this->cancelacion->shouldReceive('solicitar')->never();

        $this->assertSame(
            $existente,
            $this->servicio()->ejecutar($this->usuario(), 2, $datos, 'confirmacion-1')
        );
    }

    private function prepararNuevaSolicitud(): void
    {
        $this->solicitudes->shouldReceive('buscarPorIdempotencia')->once()->andReturn(null);
        $this->solicitudes->shouldReceive('buscarActiva')->once()->andReturn(null);
        $this->solicitudes->shouldReceive('crear')->once()->andReturnUsing(fn (array $atributos) => $this->modelo($atributos));
        $this->solicitudes->shouldReceive('guardar')->zeroOrMoreTimes()->andReturnUsing(fn ($solicitud) => $solicitud);
    }

    private function servicio(): SolicitudCancelacionService
    {
        return new SolicitudCancelacionService(
            $this->cancelacion,
            $this->solicitudes,
            $this->acuses,
            $this->auditoria,
        );
    }

    private function usuario(): User
    {
        $usuario = new User();
        $usuario->setAttribute('id', 63);

        return $usuario;
    }

    private function datos(): SolicitudCancelacionData
    {
        return new SolicitudCancelacionData('EKU9003173C9', self::UUID, '02');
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
            'direccion' => SolicitudCancelacion::DIRECCION_EMITIDA,
        ], $atributos));
        $solicitud->setAttribute('_id', 'solicitud-1');

        return $solicitud;
    }

    private function resultado(
        string $codigo,
        bool $aceptada,
        bool $cancelada,
        ?string $acuse = null,
    ): ResultadoCancelacion {
        return new ResultadoCancelacion(
            self::UUID,
            $aceptada,
            $cancelada,
            $codigo,
            'Respuesta SAT',
            null,
            $acuse,
            ['folios' => [['uuid' => self::UUID, 'estatus' => $codigo]]],
        );
    }
}

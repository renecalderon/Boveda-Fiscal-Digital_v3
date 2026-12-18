<?php

namespace Tests\Feature;

use App\Models\CancelacionRecibida;
use App\Models\SolicitudCancelacion;
use App\Services\Cancelaciones\CancelacionesDashboardService;
use App\Services\Cancelaciones\EmitidaCancelacionRepository;
use App\Services\Cancelaciones\SolicitudCancelacionRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Mockery;
use Tests\TestCase;

class CancelacionesDashboardServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        Schema::create('cancelaciones_recibidas', function (Blueprint $table) {
            $table->id();
            $table->string('rfc_receptor');
            $table->string('uuid');
            $table->timestamp('fecha_solicitud')->nullable();
            $table->string('estatus');
            $table->timestamps();
        });
    }

    public function test_resume_por_periodo_y_separa_los_estados_de_las_operaciones(): void
    {
        $solicitudes = Mockery::mock(SolicitudCancelacionRepository::class);
        $solicitudes->shouldReceive('contarParaDashboard')->times(5)->andReturnUsing(
            function (array $empresaIds, array $filtros) {
                $this->assertSame([7], $empresaIds);
                $this->assertSame('2026-11-01', $filtros['fecha_inicio']);
                $this->assertSame('2026-11-30', $filtros['fecha_fin']);

                if (($filtros['comunicacion'] ?? null) === SolicitudCancelacion::COMUNICACION_ERROR) {
                    return 1;
                }
                if (!empty($filtros['solicitadas'])) {
                    return 12;
                }

                return match ($filtros['estados']) {
                    [SolicitudCancelacion::ENVIADA, SolicitudCancelacion::EN_PROCESO] => 4,
                    [SolicitudCancelacion::RECHAZADA] => 2,
                    [SolicitudCancelacion::CANCELADA, SolicitudCancelacion::PLAZO_VENCIDO] => 3,
                    default => $this->fail('Filtro de estados no esperado.'),
                };
            }
        );
        $emitidas = Mockery::mock(EmitidaCancelacionRepository::class);
        $emitidas->shouldReceive('contarVigentes')->once()->with('AAA010101AA1', '2026-11-01', '2026-11-30')->andReturn(5);

        CancelacionRecibida::create([
            'rfc_receptor' => 'AAA010101AA1', 'uuid' => 'dentro', 'estatus' => 'pendiente', 'fecha_solicitud' => '2026-11-30 23:59:59',
        ]);
        CancelacionRecibida::create([
            'rfc_receptor' => 'AAA010101AA1', 'uuid' => 'fuera', 'estatus' => 'pendiente', 'fecha_solicitud' => '2026-12-01 00:00:00',
        ]);
        CancelacionRecibida::create([
            'rfc_receptor' => 'AAA010101AA1', 'uuid' => 'aceptada', 'estatus' => 'aceptada', 'fecha_solicitud' => '2026-11-15 10:00:00',
        ]);
        CancelacionRecibida::create([
            'rfc_receptor' => 'BBB010101BB2', 'uuid' => 'otra-empresa', 'estatus' => 'pendiente', 'fecha_solicitud' => '2026-11-15 10:00:00',
        ]);

        $resumen = (new CancelacionesDashboardService($solicitudes, $emitidas))->resumen([
            ['id' => 7, 'rfc' => 'AAA010101AA1'],
        ], '2026-11');

        $this->assertSame([
            'cfdi_vigentes' => 5,
            'solicitudes_enviadas' => 12,
            'pendientes' => 4,
            'rechazadas' => 2,
            'canceladas' => 3,
            'recibidas_pendientes' => 1,
            'errores_comunicacion' => 1,
        ], $resumen);
    }

    public function test_sin_empresas_devuelve_indicadores_en_cero(): void
    {
        $solicitudes = Mockery::mock(SolicitudCancelacionRepository::class);
        $solicitudes->shouldReceive('contarParaDashboard')->never();
        $emitidas = Mockery::mock(EmitidaCancelacionRepository::class);
        $emitidas->shouldReceive('contarVigentes')->never();

        $resumen = (new CancelacionesDashboardService($solicitudes, $emitidas))->resumen([], '2026-11');

        $this->assertSame(0, $resumen['solicitudes_enviadas']);
        $this->assertSame(0, $resumen['canceladas']);
        $this->assertSame(0, $resumen['recibidas_pendientes']);
    }

    public function test_rechaza_un_periodo_invalido(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $servicio = new CancelacionesDashboardService(
            Mockery::mock(SolicitudCancelacionRepository::class),
            Mockery::mock(EmitidaCancelacionRepository::class),
        );

        $servicio->resumen([['id' => 7, 'rfc' => 'AAA010101AA1']], '2026-13');
    }
}

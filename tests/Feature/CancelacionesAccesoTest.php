<?php

namespace Tests\Feature;

use App\Http\Controllers\AcuseCancelacionCfdiController;
use App\Http\Livewire\Cancelaciones\BandejaCancelaciones;
use App\Http\Livewire\Cancelaciones\CancelacionMasiva;
use App\Http\Livewire\Cancelaciones\CancelacionesRecibidas;
use App\Http\Livewire\Cancelaciones\DashboardCancelaciones;
use App\Http\Livewire\Cancelaciones\SolicitarCancelacion;
use App\Jobs\SolicitarCancelacionCfdiJob;
use App\Models\AcuseCancelacion;
use App\Models\CancelacionRecibida;
use App\Models\Empresa;
use App\Models\SolicitudCancelacion;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\Cancelaciones\CancelacionesDashboardService;
use App\Services\Cancelaciones\CancelacionesPacClient;
use App\Services\Cancelaciones\Data\SolicitudCancelacionData;
use App\Services\Cancelaciones\EmitidaCancelacionRepository;
use App\Services\Cancelaciones\SolicitudCancelacionRepository;
use App\Services\Cancelaciones\SolicitudCancelacionService;
use App\Services\EmpresaAccesoService;
use App\Services\Sw\SwCancelacionesService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mockery;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CancelacionesAccesoTest extends TestCase
{
    private Empresa $empresaA;
    private Empresa $empresaB;
    private User $usuarioA;
    private User $usuarioB;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
        $this->crearEsquema();

        $this->empresaA = Empresa::create(['rfc' => 'AAA010101AA1', 'razonsocial' => 'Empresa A']);
        $this->empresaB = Empresa::create(['rfc' => 'BBB010101BB2', 'razonsocial' => 'Empresa B']);
        $this->usuarioA = $this->crearUsuario('a@example.test', $this->empresaA);
        $this->usuarioB = $this->crearUsuario('b@example.test', $this->empresaB);

        foreach ($this->permisos() as $nombre) {
            $permiso = Permission::create(['name' => $nombre, 'guard_name' => 'web']);
            $this->usuarioA->givePermissionTo($permiso);
            $this->usuarioB->givePermissionTo($permiso);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function test_resuelve_empresas_por_las_sucursales_del_usuario(): void
    {
        $servicio = app(EmpresaAccesoService::class);

        $this->assertSame([$this->empresaA->id], $servicio->empresaIds($this->usuarioA));
        $this->assertSame(['AAA010101AA1'], $servicio->rfcs($this->usuarioA));
        $this->assertTrue($servicio->puedeAccederEmpresa($this->usuarioA, $this->empresaA->id));
        $this->assertFalse($servicio->puedeAccederEmpresa($this->usuarioA, $this->empresaB->id));
        $this->assertTrue($servicio->empresaAutorizadaPorRfc($this->usuarioA, 'aaa010101aa1')->is($this->empresaA));
        $this->assertNull($servicio->empresaAutorizadaPorRfc($this->usuarioA, 'BBB010101BB2'));
    }

    public function test_policy_no_permite_consultar_ni_descargar_entre_empresas(): void
    {
        $solicitudA = new SolicitudCancelacion(['empresa_id' => $this->empresaA->id]);
        $solicitudB = new SolicitudCancelacion(['empresa_id' => $this->empresaB->id]);
        $acuseB = new AcuseCancelacion(['empresa_id' => $this->empresaB->id]);

        $this->assertTrue(Gate::forUser($this->usuarioA)->allows('view', $solicitudA));
        $this->assertFalse(Gate::forUser($this->usuarioA)->allows('view', $solicitudB));
        $this->assertFalse(Gate::forUser($this->usuarioA)->allows('download', $acuseB));
        $this->assertTrue(Gate::forUser($this->usuarioB)->allows('view', $solicitudB));
    }

    public function test_aceptar_y_rechazar_son_permisos_independientes_y_solo_para_recibidas(): void
    {
        $recibida = new SolicitudCancelacion([
            'empresa_id' => $this->empresaA->id,
            'direccion' => SolicitudCancelacion::DIRECCION_RECIBIDA,
        ]);
        $emitida = new SolicitudCancelacion([
            'empresa_id' => $this->empresaA->id,
            'direccion' => SolicitudCancelacion::DIRECCION_EMITIDA,
        ]);

        $this->usuarioA->revokePermissionTo('cancelaciones-recibidas-rechazar');

        $this->assertTrue(Gate::forUser($this->usuarioA)->allows('accept', $recibida));
        $this->assertFalse(Gate::forUser($this->usuarioA)->allows('reject', $recibida));
        $this->assertFalse(Gate::forUser($this->usuarioA)->allows('accept', $emitida));
    }

    public function test_recibidas_requiere_permiso_general_de_consulta(): void
    {
        $this->usuarioA->revokePermissionTo('cancelaciones-recibidas');

        $this->actingAs($this->usuarioA)
            ->get(route('cancelaciones-recibidas.index'))
            ->assertForbidden();
    }

    public function test_recibidas_oculta_y_bloquea_la_accion_sin_permiso(): void
    {
        $uuid = '11111111-1111-1111-1111-111111111111';
        CancelacionRecibida::create([
            'rfc_receptor' => $this->empresaA->rfc,
            'uuid' => $uuid,
            'estatus' => CancelacionRecibida::ESTATUS_PENDIENTE,
        ]);
        $this->usuarioA->revokePermissionTo('cancelaciones-recibidas-rechazar');
        $this->registrarPacRecibidas();

        Livewire::actingAs($this->usuarioA)
            ->test(CancelacionesRecibidas::class)
            ->assertSee('Aceptar')
            ->assertDontSee('Rechazar')
            ->call('pedirConfirmacion', $uuid, 'rechazar', $this->empresaA->rfc)
            ->assertForbidden();
    }

    public function test_confirmar_recibida_vuelve_a_validar_el_permiso(): void
    {
        $uuid = '11111111-1111-1111-1111-111111111111';
        $this->usuarioA->revokePermissionTo('cancelaciones-recibidas-aceptar');
        $this->registrarPacRecibidas();
        $servicio = Mockery::mock(SwCancelacionesService::class);
        $servicio->shouldReceive('pendientesDe')->andReturn(collect());
        $servicio->shouldReceive('aceptar')->never();
        $this->instance(SwCancelacionesService::class, $servicio);

        Livewire::actingAs($this->usuarioA)
            ->test(CancelacionesRecibidas::class)
            ->set('confirmUuid', $uuid)
            ->set('confirmAccion', 'aceptar')
            ->set('confirmRfc', $this->empresaA->rfc)
            ->call('confirmar')
            ->assertForbidden();
    }

    public function test_confirmar_recibida_permite_la_accion_autorizada(): void
    {
        $uuid = '11111111-1111-1111-1111-111111111111';
        $registro = new CancelacionRecibida([
            'rfc_receptor' => $this->empresaA->rfc,
            'uuid' => $uuid,
            'estatus' => CancelacionRecibida::ESTATUS_ACEPTADA,
        ]);
        $this->registrarPacRecibidas();
        $servicio = Mockery::mock(SwCancelacionesService::class);
        $servicio->shouldReceive('pendientesDe')->andReturn(collect());
        $servicio->shouldReceive('aceptar')
            ->once()
            ->with($this->empresaA->rfc, $uuid)
            ->andReturn($registro);
        $servicio->shouldReceive('rechazar')->never();
        $this->instance(SwCancelacionesService::class, $servicio);

        Livewire::actingAs($this->usuarioA)
            ->test(CancelacionesRecibidas::class)
            ->set('confirmUuid', $uuid)
            ->set('confirmAccion', 'aceptar')
            ->set('confirmRfc', $this->empresaA->rfc)
            ->call('confirmar')
            ->assertSet('exito', "Se aceptó la cancelación del UUID {$uuid}.");
    }

    public function test_recibidas_no_permite_seleccionar_una_empresa_ajena(): void
    {
        $this->registrarPacRecibidas();

        Livewire::actingAs($this->usuarioA)
            ->test(CancelacionesRecibidas::class)
            ->set('rfc', $this->empresaB->rfc)
            ->assertForbidden();
    }

    public function test_historial_recibidas_muestra_respuesta_y_acuse(): void
    {
        CancelacionRecibida::create([
            'rfc_receptor' => $this->empresaA->rfc,
            'uuid' => '11111111-1111-1111-1111-111111111111',
            'estatus' => CancelacionRecibida::ESTATUS_ACEPTADA,
            'respondido_at' => now(),
            'acuse' => '<acuse/>',
        ]);
        $this->registrarPacRecibidas();

        Livewire::actingAs($this->usuarioA)
            ->test(CancelacionesRecibidas::class)
            ->call('cambiarVista', 'historial')
            ->assertSee('Historial de respuestas')
            ->assertSee('Aceptada')
            ->assertSee('Ver acuse');
    }

    public function test_acuse_recibido_anterior_se_consulta_desde_la_bitacora(): void
    {
        $recibida = CancelacionRecibida::create([
            'rfc_receptor' => $this->empresaA->rfc,
            'uuid' => '11111111-1111-1111-1111-111111111111',
            'estatus' => CancelacionRecibida::ESTATUS_ACEPTADA,
            'acuse' => '<acuse/>',
        ]);
        $repositorio = Mockery::mock(SolicitudCancelacionRepository::class);
        $repositorio->shouldReceive('acuseParaRecibida')
            ->once()
            ->with($recibida->id)
            ->andReturnNull();

        $this->actingAs($this->usuarioA);
        $respuesta = app(\App\Http\Controllers\CancelacionesRecibidasController::class)
            ->acuse($recibida, $repositorio);

        $this->assertSame(200, $respuesta->getStatusCode());
        $this->assertSame('<acuse/>', $respuesta->getContent());
        $this->assertSame('application/xml', $respuesta->headers->get('Content-Type'));
    }

    public function test_acuse_recibido_de_otra_empresa_es_denegado(): void
    {
        $recibida = CancelacionRecibida::create([
            'rfc_receptor' => $this->empresaA->rfc,
            'uuid' => '11111111-1111-1111-1111-111111111111',
            'estatus' => CancelacionRecibida::ESTATUS_ACEPTADA,
            'acuse' => '<acuse/>',
        ]);
        $repositorio = Mockery::mock(SolicitudCancelacionRepository::class);
        $repositorio->shouldReceive('acuseParaRecibida')->never();
        $this->actingAs($this->usuarioB);

        $this->expectException(AuthorizationException::class);
        app(\App\Http\Controllers\CancelacionesRecibidasController::class)
            ->acuse($recibida, $repositorio);
    }

    public function test_acuse_con_contenido_alterado_no_se_entrega(): void
    {
        Storage::fake('s3');
        Storage::disk('s3')->put('CancelacionesCFDI/acuse.xml', '<contenido-alterado/>');
        $this->actingAs($this->usuarioA);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->expectExceptionMessage('validación de integridad');
        app(AcuseCancelacionCfdiController::class)->show($this->acuse($this->empresaA));
    }

    public function test_bandeja_solo_consulta_las_empresas_autorizadas(): void
    {
        $solicitud = new class([
            'uuid' => '11111111-1111-1111-1111-111111111111',
            'empresa_id' => $this->empresaA->id,
            'rfc' => $this->empresaA->rfc,
            'motivo' => '02',
            'estado_solicitud' => SolicitudCancelacion::EN_PROCESO,
            'solicitado_at' => now(),
        ]) extends SolicitudCancelacion {
            protected $casts = [];
        };
        $solicitud->forceFill(['_id' => 'solicitud-a']);
        $paginador = new LengthAwarePaginator([$solicitud], 1, 15);

        $repositorio = Mockery::mock(SolicitudCancelacionRepository::class);
        $repositorio->shouldReceive('bandeja')
            ->once()
            ->with([$this->empresaA->id], Mockery::on(fn (array $filtros) => $filtros['empresa_id'] === ''))
            ->andReturn($paginador);
        $this->instance(SolicitudCancelacionRepository::class, $repositorio);

        Livewire::actingAs($this->usuarioA)
            ->test(BandejaCancelaciones::class)
            ->assertSee('Seguimiento de solicitudes emitidas')
            ->assertSee($solicitud->uuid)
            ->assertSee($this->empresaA->razonsocial);
    }

    public function test_bandeja_filtra_y_etiqueta_solicitudes_desactualizadas(): void
    {
        $solicitud = new class([
            'uuid' => '11111111-1111-1111-1111-111111111111',
            'empresa_id' => $this->empresaA->id,
            'rfc' => $this->empresaA->rfc,
            'direccion' => SolicitudCancelacion::DIRECCION_EMITIDA,
            'motivo' => '02',
            'estado_solicitud' => SolicitudCancelacion::EN_PROCESO,
            'solicitado_at' => now()->subDays(3),
            'ultima_consulta_at' => now()->subDays(2),
        ]) extends SolicitudCancelacion {
            protected $casts = [];
        };
        $solicitud->setAttribute('_id', 'stale-1');
        $paginador = new LengthAwarePaginator([$solicitud], 1, 15);
        $repositorio = Mockery::mock(SolicitudCancelacionRepository::class);
        $repositorio->shouldReceive('bandeja')->once()->with(
            [$this->empresaA->id],
            Mockery::on(fn (array $filtros) => $filtros['desactualizadas'] === false),
        )->andReturn($paginador);
        $repositorio->shouldReceive('bandeja')->once()->with(
            [$this->empresaA->id],
            Mockery::on(fn (array $filtros) => $filtros['desactualizadas'] === true),
        )->andReturn($paginador);
        $this->instance(SolicitudCancelacionRepository::class, $repositorio);

        Livewire::actingAs($this->usuarioA)
            ->test(BandejaCancelaciones::class)
            ->set('soloDesactualizadas', true)
            ->assertSet('soloDesactualizadas', true)
            ->assertSee('Desactualizada (24 h)');
    }

    public function test_bandeja_rechaza_usuario_sin_permiso_de_consulta(): void
    {
        $this->usuarioA->revokePermissionTo('cancelaciones-consultar');

        $this->actingAs($this->usuarioA)
            ->get(route('cancelaciones-cfdi.index'))
            ->assertForbidden();
    }

    public function test_usuario_autorizado_visualiza_acuse_desde_almacenamiento_privado(): void
    {
        Storage::fake('s3');
        Storage::disk('s3')->put('CancelacionesCFDI/acuse.xml', '<acuse/>');
        $acuse = $this->acuse($this->empresaA);

        $this->actingAs($this->usuarioA);
        $respuesta = app(AcuseCancelacionCfdiController::class)->show($acuse);

        $this->assertSame(200, $respuesta->getStatusCode());
        $this->assertSame('<acuse/>', $respuesta->getContent());
        $this->assertSame('application/xml', $respuesta->headers->get('Content-Type'));
        $this->assertStringContainsString('private', $respuesta->headers->get('Cache-Control'));
    }

    public function test_controlador_deniega_acuse_de_otra_empresa(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->actingAs($this->usuarioB);

        app(AcuseCancelacionCfdiController::class)->show($this->acuse($this->empresaA));
    }

    public function test_buscar_y_revisar_un_cfdi_no_envia_la_cancelacion(): void
    {
        $cfdi = $this->cfdi();
        $emitidas = Mockery::mock(EmitidaCancelacionRepository::class);
        $emitidas->shouldReceive('buscarPorUuid')->twice()->with($this->empresaA->rfc, $cfdi['uuid'])->andReturn($cfdi);
        $this->instance(EmitidaCancelacionRepository::class, $emitidas);
        $servicio = Mockery::mock(SolicitudCancelacionService::class);
        $servicio->shouldReceive('ejecutar')->never();
        $this->instance(SolicitudCancelacionService::class, $servicio);

        Livewire::actingAs($this->usuarioA)
            ->test(SolicitarCancelacion::class)
            ->set('empresaId', (string) $this->empresaA->id)
            ->set('uuid', strtolower($cfdi['uuid']))
            ->call('buscar')
            ->assertSet('cfdi.uuid', $cfdi['uuid'])
            ->assertSee('Receptor A')
            ->call('prepararConfirmacion')
            ->assertSet('confirmacion', true)
            ->assertSee('Confirmar envío directo al SAT');
    }

    public function test_revision_muestra_la_evaluacion_antes_de_confirmar(): void
    {
        $cfdi = $this->cfdi(['estatus_cancelacion_sat' => 'Cancelable con aceptación']);
        $emitidas = Mockery::mock(EmitidaCancelacionRepository::class);
        $emitidas->shouldReceive('buscarPorUuid')->twice()->with($this->empresaA->rfc, $cfdi['uuid'])->andReturn($cfdi);
        $this->instance(EmitidaCancelacionRepository::class, $emitidas);
        $servicio = Mockery::mock(SolicitudCancelacionService::class);
        $servicio->shouldReceive('ejecutar')->never();
        $this->instance(SolicitudCancelacionService::class, $servicio);

        Livewire::actingAs($this->usuarioA)
            ->test(SolicitarCancelacion::class)
            ->set('empresaId', (string) $this->empresaA->id)
            ->set('uuid', $cfdi['uuid'])
            ->call('buscar')
            ->call('prepararConfirmacion')
            ->assertSet('confirmacion', true)
            ->assertSet('evaluacion.aceptacion', 'con_aceptacion')
            ->assertSee('Requiere aceptación del receptor')
            ->assertSee('El SAT reporta el CFDI como cancelable con aceptación del receptor.');
    }

    public function test_relacionados_con_motivo_distinto_de_01_bloquean_la_confirmacion(): void
    {
        $cfdi = $this->cfdi([
            'relacionados' => [[
                'uuid' => '22222222-2222-2222-2222-222222222222',
                'tipo_relacion' => '01',
            ]],
        ]);
        $emitidas = Mockery::mock(EmitidaCancelacionRepository::class);
        $emitidas->shouldReceive('buscarPorUuid')->twice()->with($this->empresaA->rfc, $cfdi['uuid'])->andReturn($cfdi);
        $this->instance(EmitidaCancelacionRepository::class, $emitidas);
        $servicio = Mockery::mock(SolicitudCancelacionService::class);
        $servicio->shouldReceive('ejecutar')->never();
        $this->instance(SolicitudCancelacionService::class, $servicio);

        Livewire::actingAs($this->usuarioA)
            ->test(SolicitarCancelacion::class)
            ->set('empresaId', (string) $this->empresaA->id)
            ->set('uuid', $cfdi['uuid'])
            ->call('buscar')
            ->call('prepararConfirmacion')
            ->assertSet('confirmacion', false)
            ->assertSet('evaluacion', [])
            ->assertSee('El CFDI tiene documentos relacionados')
            ->call('confirmar');
    }

    public function test_consulta_relacionados_actualiza_sus_estados_sin_enviar_cancelacion(): void
    {
        $cfdi = $this->cfdi([
            'relacionados' => [[
                'uuid' => '22222222-2222-2222-2222-222222222222',
                'tipo_relacion' => '04',
            ]],
        ]);
        $emitidas = Mockery::mock(EmitidaCancelacionRepository::class);
        $emitidas->shouldReceive('buscarPorUuid')->once()->with($this->empresaA->rfc, $cfdi['uuid'])->andReturn($cfdi);
        $this->instance(EmitidaCancelacionRepository::class, $emitidas);
        $relacionados = Mockery::mock(\App\Services\Cancelaciones\ConsultaRelacionadosCfdiService::class);
        $relacionados->shouldReceive('consultar')->once()->with($cfdi, $this->empresaA->rfc)->andReturn([[
            'uuid' => '22222222-2222-2222-2222-222222222222',
            'tipo_relacion' => '04',
            'localizado' => true,
            'coleccion' => 'EmitidasSAT',
            'estado_sat' => 'Vigente',
            'estatus_cancelacion_sat' => 'En proceso',
            'estado_sat_consultado' => true,
            'rfc_emisor' => $this->empresaA->rfc,
            'rfc_receptor' => 'XAXX010101000',
        ]]);
        $this->instance(\App\Services\Cancelaciones\ConsultaRelacionadosCfdiService::class, $relacionados);
        $servicio = Mockery::mock(SolicitudCancelacionService::class);
        $servicio->shouldReceive('ejecutar')->never();
        $this->instance(SolicitudCancelacionService::class, $servicio);

        Livewire::actingAs($this->usuarioA)
            ->test(SolicitarCancelacion::class)
            ->set('empresaId', (string) $this->empresaA->id)
            ->set('uuid', $cfdi['uuid'])
            ->call('buscar')
            ->call('consultarRelacionados')
            ->assertSet('cfdi.relacionados_consultados', true)
            ->assertSet('cfdi.relacionados.0.estado_sat', 'Vigente')
            ->assertSee('Estado actualizado mediante el servicio público del SAT.')
            ->assertSee('En proceso');
    }

    public function test_confirmar_envia_una_sola_solicitud_con_la_misma_idempotencia(): void
    {
        $cfdi = $this->cfdi();
        $emitidas = Mockery::mock(EmitidaCancelacionRepository::class);
        $emitidas->shouldReceive('buscarPorUuid')->times(3)->with($this->empresaA->rfc, $cfdi['uuid'])->andReturn($cfdi);
        $this->instance(EmitidaCancelacionRepository::class, $emitidas);

        $solicitud = new class([
            'empresa_id' => $this->empresaA->id,
            'uuid' => $cfdi['uuid'],
            'estado_solicitud' => SolicitudCancelacion::EN_PROCESO,
        ]) extends SolicitudCancelacion {
            protected $casts = [];
        };
        $solicitud->forceFill(['_id' => 'solicitud-individual']);
        $idempotencia = null;
        $servicio = Mockery::mock(SolicitudCancelacionService::class);
        $servicio->shouldReceive('ejecutar')->once()->withArgs(
            function (User $usuario, int $empresaId, SolicitudCancelacionData $datos, string $clave) use ($cfdi, &$idempotencia) {
                return $usuario->is($this->usuarioA)
                    && $empresaId === $this->empresaA->id
                    && $datos->uuid === $cfdi['uuid']
                    && $datos->motivo === '02'
                    && $idempotencia !== null
                    && $clave === $idempotencia;
            }
        )->andReturn($solicitud);
        $this->instance(SolicitudCancelacionService::class, $servicio);

        $componente = Livewire::actingAs($this->usuarioA)
            ->test(SolicitarCancelacion::class)
            ->set('empresaId', (string) $this->empresaA->id)
            ->set('uuid', $cfdi['uuid'])
            ->call('buscar')
            ->call('prepararConfirmacion');
        $idempotencia = $componente->get('idempotencia');

        $componente->call('confirmar')
            ->assertSet('confirmacion', false)
            ->assertSet('solicitudId', 'solicitud-individual')
            ->assertSee('la cancelación sigue en proceso');
    }

    public function test_motivo_01_valida_y_presenta_el_cfdi_sustituto(): void
    {
        $cfdi = $this->cfdi();
        $sustituto = $this->cfdi(['uuid' => '22222222-2222-2222-2222-222222222222']);
        $emitidas = Mockery::mock(EmitidaCancelacionRepository::class);
        $emitidas->shouldReceive('buscarPorUuid')->twice()->with($this->empresaA->rfc, $cfdi['uuid'])->andReturn($cfdi);
        $emitidas->shouldReceive('buscarPorUuid')->once()->with($this->empresaA->rfc, $sustituto['uuid'])->andReturn($sustituto);
        $this->instance(EmitidaCancelacionRepository::class, $emitidas);
        $servicio = Mockery::mock(SolicitudCancelacionService::class);
        $servicio->shouldReceive('ejecutar')->never();
        $this->instance(SolicitudCancelacionService::class, $servicio);

        Livewire::actingAs($this->usuarioA)
            ->test(SolicitarCancelacion::class)
            ->set('empresaId', (string) $this->empresaA->id)
            ->set('uuid', $cfdi['uuid'])
            ->set('motivo', '01')
            ->set('uuidSustituto', $sustituto['uuid'])
            ->call('buscar')
            ->call('prepararConfirmacion')
            ->assertSet('sustituto.uuid', $sustituto['uuid'])
            ->assertSet('confirmacion', true)
            ->assertSee($sustituto['uuid']);
    }

    public function test_motivo_01_no_abre_confirmacion_sin_uuid_sustituto(): void
    {
        $cfdi = $this->cfdi();
        $emitidas = Mockery::mock(EmitidaCancelacionRepository::class);
        $emitidas->shouldReceive('buscarPorUuid')->twice()->andReturn($cfdi);
        $this->instance(EmitidaCancelacionRepository::class, $emitidas);

        Livewire::actingAs($this->usuarioA)
            ->test(SolicitarCancelacion::class)
            ->set('empresaId', (string) $this->empresaA->id)
            ->set('uuid', $cfdi['uuid'])
            ->set('motivo', '01')
            ->call('buscar')
            ->call('prepararConfirmacion')
            ->assertSet('confirmacion', false)
            ->assertSet('error', 'El motivo 01 requiere el UUID del CFDI sustituto.');
    }

    public function test_no_permite_buscar_un_cfdi_en_una_empresa_no_asignada(): void
    {
        $emitidas = Mockery::mock(EmitidaCancelacionRepository::class);
        $emitidas->shouldReceive('buscarPorUuid')->never();
        $this->instance(EmitidaCancelacionRepository::class, $emitidas);

        Livewire::actingAs($this->usuarioA)
            ->test(SolicitarCancelacion::class)
            ->set('empresaId', (string) $this->empresaB->id)
            ->set('uuid', '11111111-1111-1111-1111-111111111111')
            ->call('buscar')
            ->assertForbidden();
    }

    public function test_formulario_rechaza_usuario_sin_permiso_para_solicitar(): void
    {
        $this->usuarioA->revokePermissionTo('cancelaciones-solicitar');

        $this->actingAs($this->usuarioA)
            ->get(route('cancelaciones-cfdi.create'))
            ->assertForbidden();
    }

    public function test_busqueda_masiva_aplica_filtros_y_no_encola_solicitudes(): void
    {
        Queue::fake();
        $cfdi = $this->cfdi();
        $emitidas = Mockery::mock(EmitidaCancelacionRepository::class);
        $emitidas->shouldReceive('buscar')->once()->with(
            $this->empresaA->rfc,
            Mockery::on(fn (array $filtros) => $filtros['fecha_inicio'] === '2026-11-01'
                && $filtros['fecha_fin'] === '2026-11-30'
                && $filtros['rfc_receptor'] === 'XAXX010101000'),
            100,
        )->andReturn([$cfdi]);
        $this->instance(EmitidaCancelacionRepository::class, $emitidas);

        Livewire::actingAs($this->usuarioA)
            ->test(CancelacionMasiva::class)
            ->set('empresaId', (string) $this->empresaA->id)
            ->set('fechaInicio', '2026-11-01')
            ->set('fechaFin', '2026-11-30')
            ->set('rfcReceptor', 'XAXX010101000')
            ->call('buscar')
            ->assertCount('resultados', 1)
            ->assertSee($cfdi['uuid']);

        Queue::assertNothingPushed();
    }

    public function test_confirmacion_masiva_encola_un_job_por_cfdi_con_idempotencia_estable(): void
    {
        Queue::fake();
        $cfdiA = $this->cfdi();
        $cfdiB = $this->cfdi(['uuid' => '22222222-2222-2222-2222-222222222222']);
        $emitidas = Mockery::mock(EmitidaCancelacionRepository::class);
        $emitidas->shouldReceive('buscar')->once()->andReturn([$cfdiA, $cfdiB]);
        $emitidas->shouldReceive('buscarPorUuid')->twice()->with($this->empresaA->rfc, $cfdiA['uuid'], false)->andReturn($cfdiA);
        $emitidas->shouldReceive('buscarPorUuid')->twice()->with($this->empresaA->rfc, $cfdiB['uuid'], false)->andReturn($cfdiB);
        $this->instance(EmitidaCancelacionRepository::class, $emitidas);

        $componente = Livewire::actingAs($this->usuarioA)
            ->test(CancelacionMasiva::class)
            ->set('empresaId', (string) $this->empresaA->id)
            ->set('fechaInicio', '2026-11-01')
            ->set('fechaFin', '2026-11-30')
            ->call('buscar')
            ->set('seleccionados', [$cfdiA['uuid'], $cfdiB['uuid']])
            ->call('prepararConfirmacion')
            ->assertSet('confirmacion', true);
        $loteId = $componente->get('loteId');
        $componente->call('confirmar')->assertSet('confirmacion', false);

        Queue::assertPushed(SolicitarCancelacionCfdiJob::class, 2);
        Queue::assertPushed(fn (SolicitarCancelacionCfdiJob $job) => $job->uuid === $cfdiA['uuid']
            && $job->loteId === $loteId
            && $job->idempotencia === $loteId . '|' . $cfdiA['uuid']);
        Queue::assertPushed(fn (SolicitarCancelacionCfdiJob $job) => $job->uuid === $cfdiB['uuid']
            && $job->loteId === $loteId
            && $job->idempotencia === $loteId . '|' . $cfdiB['uuid']);
    }

    public function test_lote_motivo_01_conserva_el_sustituto_de_cada_cfdi(): void
    {
        Queue::fake();
        $cfdi = $this->cfdi();
        $sustituto = $this->cfdi(['uuid' => '22222222-2222-2222-2222-222222222222']);
        $emitidas = Mockery::mock(EmitidaCancelacionRepository::class);
        $emitidas->shouldReceive('buscar')->once()->andReturn([$cfdi]);
        $emitidas->shouldReceive('buscarPorUuid')->twice()->with($this->empresaA->rfc, $cfdi['uuid'], false)->andReturn($cfdi);
        $emitidas->shouldReceive('buscarPorUuid')->twice()->with($this->empresaA->rfc, $sustituto['uuid'], false)->andReturn($sustituto);
        $this->instance(EmitidaCancelacionRepository::class, $emitidas);

        Livewire::actingAs($this->usuarioA)
            ->test(CancelacionMasiva::class)
            ->set('empresaId', (string) $this->empresaA->id)
            ->set('fechaInicio', '2026-11-01')
            ->set('fechaFin', '2026-11-30')
            ->call('buscar')
            ->set('seleccionados', [$cfdi['uuid']])
            ->set('motivo', '01')
            ->set('uuidSustitutos', [$cfdi['uuid'] => $sustituto['uuid']])
            ->call('prepararConfirmacion')
            ->assertSet('confirmacion', true)
            ->call('confirmar');

        Queue::assertPushed(fn (SolicitarCancelacionCfdiJob $job) => $job->motivo === '01'
            && $job->uuid === $cfdi['uuid']
            && $job->uuidSustituto === $sustituto['uuid']);
    }

    public function test_lote_motivo_01_exige_un_sustituto_por_cfdi(): void
    {
        Queue::fake();
        $cfdi = $this->cfdi();
        $emitidas = Mockery::mock(EmitidaCancelacionRepository::class);
        $emitidas->shouldReceive('buscar')->once()->andReturn([$cfdi]);
        $emitidas->shouldReceive('buscarPorUuid')->once()->with($this->empresaA->rfc, $cfdi['uuid'], false)->andReturn($cfdi);
        $this->instance(EmitidaCancelacionRepository::class, $emitidas);

        Livewire::actingAs($this->usuarioA)
            ->test(CancelacionMasiva::class)
            ->set('empresaId', (string) $this->empresaA->id)
            ->set('fechaInicio', '2026-11-01')
            ->set('fechaFin', '2026-11-30')
            ->call('buscar')
            ->set('seleccionados', [$cfdi['uuid']])
            ->set('motivo', '01')
            ->call('prepararConfirmacion')
            ->assertSet('confirmacion', false)
            ->assertSet('error', 'Captura el UUID sustituto para ' . $cfdi['uuid'] . '.');

        Queue::assertNothingPushed();
    }

    public function test_busqueda_masiva_bloquea_empresa_no_asignada(): void
    {
        $emitidas = Mockery::mock(EmitidaCancelacionRepository::class);
        $emitidas->shouldReceive('buscar')->never();
        $this->instance(EmitidaCancelacionRepository::class, $emitidas);

        Livewire::actingAs($this->usuarioA)
            ->test(CancelacionMasiva::class)
            ->set('empresaId', (string) $this->empresaB->id)
            ->set('fechaInicio', '2026-11-01')
            ->set('fechaFin', '2026-11-30')
            ->call('buscar')
            ->assertForbidden();
    }

    public function test_job_masivo_verifica_permiso_antes_de_invocar_el_servicio(): void
    {
        $cfdi = $this->cfdi();
        $servicio = Mockery::mock(SolicitudCancelacionService::class);
        $servicio->shouldReceive('ejecutar')->once()->withArgs(
            fn (User $usuario, int $empresaId, SolicitudCancelacionData $datos, string $idempotencia, string $loteId) => $usuario->is($this->usuarioA)
                && $empresaId === $this->empresaA->id
                && $datos->uuid === $cfdi['uuid']
                && $idempotencia === 'lote-1|' . $cfdi['uuid']
                && $loteId === 'lote-1'
        )->andReturn(new SolicitudCancelacion());
        $job = new SolicitarCancelacionCfdiJob(
            $this->usuarioA->id,
            $this->empresaA->id,
            $this->empresaA->rfc,
            $cfdi['uuid'],
            '02',
            null,
            'lote-1|' . $cfdi['uuid'],
            'lote-1',
        );

        $job->handle($servicio);
        $this->usuarioA->revokePermissionTo('cancelaciones-masivas');
        $job->handle($servicio);

        $this->assertSame(1, $job->tries);
        $this->assertSame('sat', $job->queue);
    }

    public function test_formulario_masivo_rechaza_usuario_sin_permiso(): void
    {
        $this->usuarioA->revokePermissionTo('cancelaciones-masivas');

        $this->actingAs($this->usuarioA)
            ->get(route('cancelaciones-cfdi.create-massive'))
            ->assertForbidden();
    }

    public function test_dashboard_consulta_solo_las_empresas_del_usuario(): void
    {
        $dashboard = Mockery::mock(CancelacionesDashboardService::class);
        $dashboard->shouldReceive('resumen')->once()->with(
            [[
                'id' => $this->empresaA->id,
                'rfc' => $this->empresaA->rfc,
                'nombre' => $this->empresaA->razonsocial,
            ]],
            now()->format('Y-m'),
        )->andReturn([
            'cfdi_vigentes' => 11,
            'solicitudes_enviadas' => 9,
            'pendientes' => 4,
            'rechazadas' => 2,
            'canceladas' => 3,
            'recibidas_pendientes' => 1,
            'errores_comunicacion' => 1,
        ]);
        $this->instance(CancelacionesDashboardService::class, $dashboard);

        Livewire::actingAs($this->usuarioA)
            ->test(DashboardCancelaciones::class)
            ->assertSee('CFDI vigentes registrados')
            ->assertSee('11')
            ->assertSee('Solicitudes enviadas');
    }

    public function test_dashboard_bloquea_filtro_de_empresa_no_asignada(): void
    {
        $dashboard = Mockery::mock(CancelacionesDashboardService::class);
        $dashboard->shouldReceive('resumen')->once()->andReturn([
            'cfdi_vigentes' => 0,
            'solicitudes_enviadas' => 0,
            'pendientes' => 0,
            'rechazadas' => 0,
            'canceladas' => 0,
            'recibidas_pendientes' => 0,
            'errores_comunicacion' => 0,
        ]);
        $this->instance(CancelacionesDashboardService::class, $dashboard);

        Livewire::actingAs($this->usuarioA)
            ->test(DashboardCancelaciones::class)
            ->set('empresaId', (string) $this->empresaB->id)
            ->assertForbidden();
    }

    private function cfdi(array $cambios = []): array
    {
        return array_merge([
            'uuid' => '11111111-1111-1111-1111-111111111111',
            'rfc_emisor' => $this->empresaA->rfc,
            'emisor' => $this->empresaA->razonsocial,
            'rfc_receptor' => 'XAXX010101000',
            'receptor' => 'Receptor A',
            'fecha' => '2026-11-01T12:00:00',
            'fecha_timbrado' => '2026-11-01T12:01:00',
            'serie' => 'A',
            'folio' => '100',
            'tipo' => 'I',
            'version' => '4.0',
            'moneda' => 'MXN',
            'total' => '1250.00',
            'estado_sat' => 'Vigente',
            'estatus_cancelacion_sat' => '',
            'estado_sat_consultado' => true,
            'relacionados' => [],
        ], $cambios);
    }

    private function acuse(Empresa $empresa): AcuseCancelacion
    {
        return new class([
            'empresa_id' => $empresa->id,
            'rfc' => $empresa->rfc,
            'uuid' => '11111111-1111-1111-1111-111111111111',
            'tipo' => 'consulta',
            'origen' => 'sat',
            'disk' => 's3',
            'path' => 'CancelacionesCFDI/acuse.xml',
            'mime' => 'application/xml',
            'sha256' => hash('sha256', '<acuse/>'),
            'obtenido_at' => now(),
        ]) extends AcuseCancelacion {
            protected $casts = [];
        };
    }

    private function registrarPacRecibidas(): void
    {
        $pac = Mockery::mock(CancelacionesPacClient::class);
        $pac->shouldReceive('puedeRevisar')
            ->with($this->empresaA->rfc)
            ->andReturnTrue();
        $this->instance(CancelacionesPacClient::class, $pac);
    }

    private function permisos(): array
    {
        return [
            'cancelaciones-consultar',
            'cancelaciones-recibidas',
            'cancelaciones-solicitar',
            'cancelaciones-masivas',
            'cancelaciones-pendientes',
            'cancelaciones-recibidas-aceptar',
            'cancelaciones-recibidas-rechazar',
            'cancelaciones-acuses-descargar',
            'cancelaciones-configurar',
        ];
    }

    private function crearUsuario(string $email, Empresa $empresa): User
    {
        $usuario = User::create([
            'name' => $email,
            'email' => $email,
            'password' => 'no-usado',
            'active' => true,
        ]);
        $sucursal = Sucursal::create(['nombre' => 'Sucursal ' . $email, 'empresa_id' => $empresa->id]);
        $usuario->sucursales()->attach($sucursal->id);

        return $usuario->fresh();
    }

    private function crearEsquema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('empresas', function (Blueprint $table) {
            $table->id();
            $table->string('rfc')->unique();
            $table->string('razonsocial');
            $table->timestamps();
        });
        Schema::create('sucursales', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->unsignedBigInteger('empresa_id');
            $table->timestamps();
        });
        Schema::create('sucursal_user', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('sucursal_id');
            $table->timestamps();
        });
        Schema::create('cancelaciones_recibidas', function (Blueprint $table) {
            $table->id();
            $table->string('rfc_receptor');
            $table->string('uuid');
            $table->string('estatus')->default('pendiente');
            $table->dateTime('fecha_solicitud')->nullable();
            $table->dateTime('respondido_at')->nullable();
            $table->longText('acuse')->nullable();
            $table->json('acuse_raw')->nullable();
            $table->timestamps();
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });
        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
    }
}

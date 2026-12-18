<?php

namespace Tests\Feature;

use App\Models\AcuseCancelacion;
use App\Models\CancelacionRecibida;
use App\Models\Empresa;
use App\Services\Cancelaciones\AcuseCancelacionStorage;
use App\Services\Cancelaciones\CancelacionesPacClient;
use App\Services\Cancelaciones\SolicitudCancelacionRepository;
use App\Services\Sw\SwCancelacionesService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class SwCancelacionesServiceTest extends TestCase
{
    private const RFC = 'AAA010101AA1';
    private const UUID = '11111111-1111-1111-1111-111111111111';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cancelaciones.storage_disk' => 's3',
            'cancelaciones.storage_prefix' => 'CancelacionesCFDI',
            'cancelaciones.pac' => 'sw',
        ]);
        DB::purge('sqlite');
        $this->crearEsquema();
        Empresa::create(['rfc' => self::RFC, 'razonsocial' => 'Empresa A']);
    }

    public function test_respuesta_aplicada_guarda_acuse_privado_y_sus_metadatos(): void
    {
        Storage::fake('s3');
        $archivo = null;
        $repositorio = Mockery::mock(SolicitudCancelacionRepository::class);
        $repositorio->shouldReceive('registrarAcuse')
            ->once()
            ->with(Mockery::on(fn (array $atributos) => $atributos['recibida_id'] === 1
                && $atributos['empresa_id'] === 1
                && $atributos['rfc'] === self::RFC
                && $atributos['uuid'] === self::UUID
                && $atributos['tipo'] === 'respuesta_pac'
                && $atributos['sha256'] === hash('sha256', '<acuse/>')))
            ->andReturnUsing(function (array $atributos) use (&$archivo) {
                $archivo = $atributos;

                return new AcuseCancelacion($atributos);
            });

        $resultado = $this->servicio($this->cliente(), new AcuseCancelacionStorage(), $repositorio)
            ->aceptar(self::RFC, strtolower(self::UUID));

        $this->assertSame(CancelacionRecibida::ESTATUS_ACEPTADA, $resultado->estatus);
        $this->assertSame('<acuse/>', $resultado->acuse);
        $this->assertNotNull($archivo);
        $this->assertStringContainsString('/recibida-1/respuesta_pac-', $archivo['path']);
        Storage::disk('s3')->assertExists($archivo['path']);
        $this->assertSame('<acuse/>', Storage::disk('s3')->get($archivo['path']));
    }

    public function test_falla_de_almacenamiento_no_revierte_la_respuesta_del_pac(): void
    {
        $almacenamiento = Mockery::mock(AcuseCancelacionStorage::class);
        $almacenamiento->shouldReceive('guardarRecibida')
            ->once()
            ->andThrow(new RuntimeException('S3 no disponible'));
        $repositorio = Mockery::mock(SolicitudCancelacionRepository::class);
        $repositorio->shouldReceive('registrarAcuse')->never();

        $resultado = $this->servicio($this->cliente(), $almacenamiento, $repositorio)
            ->rechazar(self::RFC, self::UUID);

        $this->assertSame(CancelacionRecibida::ESTATUS_RECHAZADA, $resultado->estatus);
        $this->assertSame('<acuse/>', $resultado->acuse);
        $this->assertSame('S3 no disponible', $resultado->acuse_raw['almacenamiento_error']);
    }

    public function test_historial_separa_pendientes_y_empresas(): void
    {
        $this->recibida(self::RFC, CancelacionRecibida::ESTATUS_ACEPTADA);
        $this->recibida(self::RFC, CancelacionRecibida::ESTATUS_PENDIENTE, '22222222-2222-2222-2222-222222222222');
        $this->recibida('BBB010101BB2', CancelacionRecibida::ESTATUS_RECHAZADA, '33333333-3333-3333-3333-333333333333');

        $historial = $this->servicio(
            Mockery::mock(CancelacionesPacClient::class),
            new AcuseCancelacionStorage(),
            Mockery::mock(SolicitudCancelacionRepository::class),
        )->historialDe([self::RFC]);

        $this->assertCount(1, $historial);
        $this->assertSame(self::UUID, $historial->first()->uuid);
    }

    private function servicio(
        CancelacionesPacClient $client,
        AcuseCancelacionStorage $almacenamiento,
        SolicitudCancelacionRepository $repositorio,
    ): SwCancelacionesService {
        return new SwCancelacionesService($client, $almacenamiento, $repositorio);
    }

    private function cliente(): CancelacionesPacClient
    {
        $client = Mockery::mock(CancelacionesPacClient::class);
        $client->shouldReceive('responder')
            ->once()
            ->andReturn([
                'exito' => true,
                'aplicado' => true,
                'codigo' => '1000',
                'mensaje' => 'Aplicada',
                'acuse' => '<acuse/>',
                'raw' => ['codigo' => '1000'],
            ]);

        return $client;
    }

    private function recibida(string $rfc, string $estatus, string $uuid = self::UUID): CancelacionRecibida
    {
        return CancelacionRecibida::create([
            'rfc_receptor' => $rfc,
            'uuid' => $uuid,
            'estatus' => $estatus,
            'fecha_solicitud' => now()->subDay(),
            'respondido_at' => $estatus === CancelacionRecibida::ESTATUS_PENDIENTE ? null : now(),
        ]);
    }

    private function crearEsquema(): void
    {
        Schema::create('empresas', function (Blueprint $table) {
            $table->id();
            $table->string('rfc')->unique();
            $table->string('razonsocial');
            $table->timestamps();
        });
        Schema::create('cancelaciones_recibidas', function (Blueprint $table) {
            $table->id();
            $table->string('rfc_receptor');
            $table->string('uuid');
            $table->string('estatus')->default('pendiente');
            $table->string('decision')->nullable();
            $table->unsignedBigInteger('respondido_por')->nullable();
            $table->dateTime('fecha_solicitud')->nullable();
            $table->dateTime('respondido_at')->nullable();
            $table->longText('acuse')->nullable();
            $table->string('acuse_codigo')->nullable();
            $table->string('acuse_mensaje')->nullable();
            $table->json('acuse_raw')->nullable();
            $table->timestamps();
        });
    }
}

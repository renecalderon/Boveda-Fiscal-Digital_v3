<?php

namespace Tests\Feature;

use App\Http\Controllers\DeclaracionController;
use App\Models\Declaracion;
use App\Models\DeclaracionDocumento;
use App\Models\DeclaracionHistorial;
use App\Models\Empresa;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\Declaraciones\EmpresaAccesoService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DeclaracionesAccesoTest extends TestCase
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

        foreach (['declaraciones-sat-ver', 'declaraciones-sat-cargar', 'declaraciones-sat-corregir', 'declaraciones-sat-validar', 'declaraciones-sat-exportar'] as $nombre) {
            $permiso = Permission::create(['name' => $nombre, 'guard_name' => 'web']);
            $this->usuarioA->givePermissionTo($permiso);
            $this->usuarioB->givePermissionTo($permiso);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function test_resuelve_solo_empresas_relacionadas_por_sucursales(): void
    {
        $servicio = app(EmpresaAccesoService::class);

        $this->assertSame([$this->empresaA->id], $servicio->empresaIds($this->usuarioA));
        $this->assertSame(['AAA010101AA1'], $servicio->rfcs($this->usuarioA));
        $this->assertTrue($servicio->puedeAccederEmpresa($this->usuarioA, $this->empresaA->id));
        $this->assertFalse($servicio->puedeAccederEmpresa($this->usuarioA, $this->empresaB->id));
        $this->assertTrue($servicio->puedeAccederRfc($this->usuarioA, 'aaa010101aa1'));
        $this->assertFalse($servicio->puedeAccederRfc($this->usuarioA, 'BBB010101BB2'));
    }

    public function test_policy_impide_consultar_declaracion_de_otra_empresa(): void
    {
        $declaracionA = new Declaracion(['empresa_id' => $this->empresaA->id]);
        $declaracionB = new Declaracion(['empresa_id' => $this->empresaB->id]);

        $this->assertTrue(Gate::forUser($this->usuarioA)->allows('view', $declaracionA));
        $this->assertFalse(Gate::forUser($this->usuarioA)->allows('view', $declaracionB));
        $this->assertTrue(Gate::forUser($this->usuarioB)->allows('view', $declaracionB));
        $this->assertFalse(Gate::forUser($this->usuarioB)->allows('view', $declaracionA));
        $this->assertFalse(Gate::forUser($this->usuarioA)->allows('view', new Declaracion()));
    }

    public function test_policy_aplica_empresa_y_permiso_en_modificaciones_y_documentos(): void
    {
        $declaracionA = new Declaracion(['empresa_id' => $this->empresaA->id]);
        $documentoA = new DeclaracionDocumento(['empresa_id' => $this->empresaA->id]);
        $documentoB = new DeclaracionDocumento(['empresa_id' => $this->empresaB->id]);

        $this->assertTrue(Gate::forUser($this->usuarioA)->allows('update', $declaracionA));
        $this->assertTrue(Gate::forUser($this->usuarioA)->allows('validate', $declaracionA));
        $this->assertTrue(Gate::forUser($this->usuarioA)->allows('export', $declaracionA));
        $this->assertTrue(Gate::forUser($this->usuarioA)->allows('view', $documentoA));
        $this->assertFalse(Gate::forUser($this->usuarioA)->allows('view', $documentoB));

        $this->usuarioA->revokePermissionTo('declaraciones-sat-corregir');
        $this->assertFalse(Gate::forUser($this->usuarioA)->allows('update', $declaracionA));
    }

    public function test_detalle_renderiza_empresa_y_usuario_desde_la_conexion_sql(): void
    {
        $modelo = new Declaracion;
        $modelo->setRawAttributes(['empresa_id' => $this->empresaA->id]);
        $modelo->setRelation('empresa', $modelo->empresa()->getResults());
        $this->assertTrue($modelo->empresa->is($this->empresaA));

        $declaracion = \Mockery::mock(Declaracion::class)->makePartial();
        $declaracion->setRawAttributes([
            '_id' => '6af6cbd8c3cf0594df090992',
            'empresa_id' => $this->empresaA->id,
        ]);

        $documentos = \Mockery::mock();
        $documentos->shouldReceive('orderBy')->once()->with('created_at')->andReturnSelf();
        $documentos->shouldReceive('get')->once()->andReturn(collect());
        $declaracion->shouldReceive('documentos')->once()->andReturn($documentos);

        $evento = new DeclaracionHistorial;
        $evento->setRawAttributes([
            'usuario_id' => $this->usuarioA->id,
            'accion' => 'carga_manual',
            'datos_nuevos' => ['documento' => 'declaracion.pdf'],
            'fecha' => '2026-11-13 08:00:00',
        ]);

        $historial = \Mockery::mock();
        $historial->shouldReceive('latest')->once()->with('fecha')->andReturnSelf();
        $historial->shouldReceive('limit')->once()->with(50)->andReturnSelf();
        $historial->shouldReceive('get')->once()->andReturn(collect([$evento]));
        $declaracion->shouldReceive('historial')->once()->andReturn($historial);

        $novedades = \Mockery::mock(\App\Services\NovedadesUsuario::class);
        $novedades->shouldReceive('resumenPendientes')->andReturn(['total' => 0, 'criticas' => 0]);
        $novedades->shouldReceive('pendientes')->andReturn(collect());
        $this->app->instance(\App\Services\NovedadesUsuario::class, $novedades);

        $this->actingAs($this->usuarioA);
        $vista = app(DeclaracionController::class)->show($declaracion);
        $html = $vista->render();

        $this->assertSame('declaraciones.show', $vista->name());
        $this->assertTrue($vista->getData()['declaracion']->empresa->is($this->empresaA));
        $this->assertSame('sqlite', $vista->getData()['declaracion']->empresa->getConnectionName());
        $this->assertSame('sqlite', $evento->usuario->getConnectionName());
        $this->assertStringContainsString('a@example.test', $html);
    }

    private function crearUsuario(string $email, Empresa $empresa): User
    {
        $usuario = User::create([
            'name' => $email,
            'email' => $email,
            'password' => 'no-usado',
            'active' => true,
        ]);
        $sucursal = Sucursal::create([
            'nombre' => 'Sucursal ' . $email,
            'empresa_id' => $empresa->id,
        ]);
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

<?php

namespace Tests\Feature;

use App\Exceptions\CertificadoEmpresaException;
use App\Models\Empresa;
use App\Models\SatCredential;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\Cancelaciones\CompanyCertificateService;
use App\Services\EmpresaAccesoService;
use App\Services\Sat\EstadoCertificadoSat;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PhpCfdi\Credentials\Certificate;
use PhpCfdi\Credentials\Credential;
use Tests\TestCase;

class CompanyCertificateServiceTest extends TestCase
{
    private Empresa $empresa;
    private User $usuario;
    private array $archivos = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        $this->crearEsquema();

        $this->empresa = Empresa::create(['rfc' => 'AAA010101AA1', 'razonsocial' => 'Empresa A']);
        $this->usuario = User::create([
            'name' => 'Usuario',
            'email' => 'usuario@example.test',
            'password' => 'no-usado',
            'active' => true,
        ]);
        $sucursal = Sucursal::create(['nombre' => 'Matriz', 'empresa_id' => $this->empresa->id]);
        $this->usuario->sucursales()->attach($sucursal->id);
        $this->usuario = $this->usuario->fresh();
    }

    protected function tearDown(): void
    {
        foreach ($this->archivos as $archivo) {
            @unlink($archivo);
        }

        parent::tearDown();
    }

    public function test_entrega_un_csd_valido_solo_dentro_de_la_operacion(): void
    {
        $registro = $this->registrar(SatCredential::TIPO_CSD);
        $credencial = $this->credencial('AAA010101AA1', true);
        $servicio = $this->servicio($credencial);

        $resultado = $servicio->usarCsd(
            $this->usuario,
            $this->empresa->id,
            function (Credential $recibida, Empresa $empresa, SatCredential $seleccionada) use ($credencial, $registro) {
                $this->assertSame($credencial, $recibida);
                $this->assertTrue($empresa->is($this->empresa));
                $this->assertTrue($seleccionada->is($registro));

                return 'operacion-validada';
            }
        );

        $this->assertSame('operacion-validada', $resultado);
    }

    public function test_bloquea_una_empresa_no_autorizada_antes_de_abrir_el_certificado(): void
    {
        $otra = Empresa::create(['rfc' => 'BBB010101BB2', 'razonsocial' => 'Empresa B']);
        $servicio = $this->servicio($this->credencial('AAA010101AA1', true), false);

        $this->expectException(AuthorizationException::class);
        $servicio->usarCsd($this->usuario, $otra->id, fn () => null);
    }

    public function test_una_persona_moral_no_puede_usar_fiel_aunque_el_canal_la_admita(): void
    {
        $this->registrar(SatCredential::TIPO_FIEL);
        $servicio = $this->servicio($this->credencial('AAA010101AA1', false));

        $this->expectException(CertificadoEmpresaException::class);
        $this->expectExceptionMessage('personas morales deben utilizar un CSD');

        $servicio->usarParaCancelacion($this->usuario, $this->empresa->id, fn () => null, true);
    }

    public function test_una_persona_fisica_puede_usar_fiel_solo_en_un_canal_compatible(): void
    {
        $this->empresa->update(['rfc' => 'AAAA010101AAA']);
        $this->registrar(SatCredential::TIPO_FIEL, 'AAAA010101AAA');
        $servicio = $this->servicio($this->credencial('AAAA010101AAA', false));

        $resultado = $servicio->usarParaCancelacion(
            $this->usuario,
            $this->empresa->id,
            fn () => 'fiel-admitida',
            true
        );

        $this->assertSame('fiel-admitida', $resultado);
    }

    public function test_bloquea_un_certificado_revocado_en_el_registro(): void
    {
        $this->registrar(SatCredential::TIPO_CSD, null, now());
        $servicio = $this->servicio($this->credencial('AAA010101AA1', true), false);

        $this->expectException(CertificadoEmpresaException::class);
        $this->expectExceptionMessage('revocado');

        $servicio->usarCsd($this->usuario, $this->empresa->id, fn () => null);
    }

    public function test_bloquea_un_certificado_de_otro_rfc(): void
    {
        $this->registrar(SatCredential::TIPO_CSD);
        $servicio = $this->servicio($this->credencial('BBB010101BB2', true));

        $this->expectException(CertificadoEmpresaException::class);
        $this->expectExceptionMessage('no corresponde al RFC');

        $servicio->usarCsd($this->usuario, $this->empresa->id, fn () => null);
    }

    private function registrar(string $tipo, ?string $rfc = null, mixed $revocadoEl = null): SatCredential
    {
        $cer = tempnam(sys_get_temp_dir(), 'bfd-cer-');
        $key = tempnam(sys_get_temp_dir(), 'bfd-key-');
        file_put_contents($cer, 'cer-prueba');
        file_put_contents($key, 'key-prueba');
        $this->archivos[] = $cer;
        $this->archivos[] = $key;

        return SatCredential::create([
            'rfc' => $rfc ?? $this->empresa->rfc,
            'tipo' => $tipo,
            'password' => 'secreto-prueba',
            'cer_path' => $cer,
            'key_path' => $key,
            'activo' => true,
            'revocado_el' => $revocadoEl,
        ]);
    }

    private function credencial(string $rfc, bool $csd): Credential
    {
        $certificado = Mockery::mock(Certificate::class);
        $certificado->shouldReceive('validOn')->andReturn(true);

        $credencial = Mockery::mock(Credential::class);
        $credencial->shouldReceive('rfc')->andReturn($rfc);
        $credencial->shouldReceive('isCsd')->andReturn($csd);
        $credencial->shouldReceive('isFiel')->andReturn(!$csd);
        $credencial->shouldReceive('certificate')->andReturn($certificado);

        return $credencial;
    }

    private function servicio(Credential $credencial, bool $permitirApertura = true): CompanyCertificateService
    {
        $estado = Mockery::mock(EstadoCertificadoSat::class);
        $estado->shouldReceive('consultar')->andReturn([
            'estado' => EstadoCertificadoSat::VIGENTE,
            'revocado_el' => null,
            'motivo' => null,
        ]);

        $servicio = Mockery::mock(
            CompanyCertificateService::class,
            [app(EmpresaAccesoService::class), $estado]
        )->makePartial()->shouldAllowMockingProtectedMethods();

        $expectativa = $servicio->shouldReceive('abrirCredencial')->andReturn($credencial);
        $permitirApertura ? $expectativa->zeroOrMoreTimes() : $expectativa->never();

        return $servicio;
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
        Schema::create('sat_credentials', function (Blueprint $table) {
            $table->id();
            $table->string('rfc');
            $table->string('tipo')->default('fiel');
            $table->string('razon_social')->nullable();
            $table->text('password');
            $table->string('cer_path')->nullable();
            $table->string('key_path')->nullable();
            $table->string('numero_certificado')->nullable();
            $table->dateTime('valido_desde')->nullable();
            $table->dateTime('valido_hasta')->nullable();
            $table->dateTime('revocado_el')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamp('validado_at')->nullable();
            $table->boolean('validacion_sat')->nullable();
            $table->text('validacion_mensaje')->nullable();
            $table->unsignedBigInteger('cargada_por')->nullable();
            $table->timestamps();
        });
    }
}

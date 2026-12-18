<?php

namespace Tests\Feature;

use App\Services\Sw\SwClient;
use App\Services\Sw\SwException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Valida que SwClient arma las peticiones y parsea las respuestas de SW sapien
 * según el contrato documentado, sin pegarle al PAC real (Http::fake).
 */
class SwClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sw.base_url'           => 'https://services.test.sw.com.mx',
            'sw.timeout'            => 30,
            'sw.verify_ssl'         => true,
            'sw.endpoints.auth'             => '/v2/security/authenticate',
            'sw.endpoints.pendientes'       => '/pendings',
            'sw.endpoints.responder_portal' => '/acceptreject',
            'sw.endpoints.responder_csd'    => '/acceptreject/csd',
            // Por defecto, firma con CSD precargado en el portal (sin certificados en la app).
            'sw.firma_modo'    => 'portal',
            // Token permanente para evitar el login en la mayoría de los tests.
            'sw.auth.token'    => 'TOKEN_FIJO',
            'sw.auth.user'     => null,
            'sw.auth.password' => null,
        ]);
    }

    /** Crea archivos .cer/.key temporales y los registra como CSD del RFC. */
    private function registrarCsd(string $rfc): array
    {
        $cer = tempnam(sys_get_temp_dir(), 'cer');
        $key = tempnam(sys_get_temp_dir(), 'key');
        file_put_contents($cer, 'CONTENIDO_CER');
        file_put_contents($key, 'CONTENIDO_KEY');

        config(["sw.credenciales.$rfc" => [
            'csd_path'     => $cer,
            'key_path'     => $key,
            'key_password' => 'clave123',
        ]]);

        return [$cer, $key];
    }

    public function test_consultar_pendientes_devuelve_uuids_en_mayusculas(): void
    {
        Http::fake([
            'services.test.sw.com.mx/pendings/*' => Http::response([
                'codStatus' => '1100',
                'message'   => 'CA1100 - exitoso',
                'data'      => ['uuid' => ['f383b7fa-8404-46d2-99de-68455590249e'], 'codEstatus' => '1100'],
                'status'    => 'success',
            ], 200),
        ]);

        $uuids = (new SwClient())->consultarPendientes('eku9003173c9');

        $this->assertSame(['F383B7FA-8404-46D2-99DE-68455590249E'], $uuids);

        Http::assertSent(function ($request) {
            return $request->method() === 'GET'
                && $request->url() === 'https://services.test.sw.com.mx/pendings/EKU9003173C9'
                && $request->hasHeader('Authorization', 'Bearer TOKEN_FIJO');
        });
    }

    public function test_consultar_pendientes_sin_resultados_devuelve_vacio(): void
    {
        Http::fake([
            'services.test.sw.com.mx/pendings/*' => Http::response([
                'codStatus' => '1101',
                'message'   => 'CA1101 - No existen peticiones para el RFC Receptor.',
                'data'      => ['uuid' => null, 'codEstatus' => '1101'],
                'status'    => 'success',
            ], 200),
        ]);

        $this->assertSame([], (new SwClient())->consultarPendientes('XAXX010101000'));
    }

    public function test_responder_portal_pega_endpoint_simple_sin_certificados(): void
    {
        Http::fake([
            'services.test.sw.com.mx/acceptreject/*' => Http::response([
                'codStatus' => '1000',
                'status'    => 'success',
                'message'   => 'Petición procesada',
                'data'      => [
                    'folios' => [['uuid' => '362efe1f-c0b4-47dd-9979-91d068a2bc75', 'estatusUUID' => '1000']],
                    'acuse'  => '<?xml version="1.0"?><acuse/>',
                ],
            ], 200),
        ]);

        // Modo 'portal' por defecto: no se registra ningún CSD.
        $acuse = (new SwClient())->responder(
            'eku9003173c9',
            '362EFE1F-C0B4-47DD-9979-91D068A2BC75',
            SwClient::ACCION_ACEPTAR
        );

        $this->assertTrue($acuse['exito']);

        Http::assertSent(function ($request) {
            return $request->method() === 'POST'
                && $request->url() === 'https://services.test.sw.com.mx/acceptreject/EKU9003173C9/362efe1f-c0b4-47dd-9979-91d068a2bc75/Aceptacion'
                && $request->hasHeader('Authorization', 'Bearer TOKEN_FIJO')
                // No viaja ningún certificado ni cuerpo con llaves.
                && empty($request->data());
        });
    }

    public function test_responder_portal_usa_accion_rechazo_en_la_url(): void
    {
        Http::fake([
            'services.test.sw.com.mx/acceptreject/*' => Http::response([
                'codStatus' => '1000', 'status' => 'success',
                'data' => ['folios' => [['uuid' => 'x', 'estatusUUID' => '1000']], 'acuse' => '<a/>'],
            ], 200),
        ]);

        (new SwClient())->responder('EKU9003173C9', 'AAAA', SwClient::ACCION_RECHAZAR);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/EKU9003173C9/aaaa/Rechazo'));
    }

    public function test_responder_marca_no_aplicado_y_usa_mensaje_del_catalogo(): void
    {
        Http::fake([
            'services.test.sw.com.mx/acceptreject/*' => Http::response([
                'codStatus' => '1002',
                'status'    => 'success', // SW recibió la petición, pero no la aplicó al UUID
                'message'   => null,
                'data'      => ['folios' => [['uuid' => 'aaaa', 'estatusUUID' => '1002']], 'acuse' => null],
            ], 200),
        ]);

        $acuse = (new SwClient())->responder('EKU9003173C9', 'AAAA', SwClient::ACCION_ACEPTAR);

        $this->assertTrue($acuse['exito']);          // la petición HTTP fue válida
        $this->assertFalse($acuse['aplicado']);      // pero NO se aplicó
        $this->assertSame(SwClient::COD_YA_RESPONDIDA, $acuse['codigo']);
        // Al no traer message, usa la descripción del catálogo.
        $this->assertStringContainsString('Ya se había recibido una respuesta', $acuse['mensaje']);
    }

    public function test_responder_csd_envia_payload_y_parsea_acuse(): void
    {
        config(['sw.firma_modo' => 'csd']);
        $this->registrarCsd('JUFA7608212V6');

        Http::fake([
            'services.test.sw.com.mx/acceptreject/csd' => Http::response([
                'codStatus' => '1000',
                'status'    => 'success',
                'message'   => 'Petición procesada',
                'data'      => [
                    'folios' => [[
                        'uuid'        => '6424c644-abfd-4065-957f-78371ec66dbb',
                        'estatusUUID' => '1000',
                        'respuesta'   => 'Aceptacion',
                    ]],
                    'acuse' => '<?xml version="1.0"?><acuse/>',
                ],
            ], 200),
        ]);

        $acuse = (new SwClient())->responder(
            'jufa7608212v6',
            '6424C644-ABFD-4065-957F-78371EC66DBB',
            SwClient::ACCION_ACEPTAR
        );

        $this->assertTrue($acuse['exito']);
        $this->assertTrue($acuse['aplicado']);
        $this->assertSame('1000', $acuse['codigo']);
        $this->assertSame('Petición procesada', $acuse['mensaje']);
        $this->assertStringContainsString('<acuse', $acuse['acuse']);

        Http::assertSent(function ($request) {
            $body = $request->data();
            return $request->method() === 'POST'
                && $request->url() === 'https://services.test.sw.com.mx/acceptreject/csd'
                && $body['rfc'] === 'JUFA7608212V6'
                && $body['password'] === 'clave123'
                && $body['uuids'][0]['uuid'] === '6424c644-abfd-4065-957f-78371ec66dbb'
                && $body['uuids'][0]['action'] === 'Aceptacion'
                && $body['b64Cer'] === base64_encode('CONTENIDO_CER')
                && $body['b64Key'] === base64_encode('CONTENIDO_KEY');
        });
    }

    public function test_responder_csd_usa_accion_rechazo_en_el_cuerpo(): void
    {
        config(['sw.firma_modo' => 'csd']);
        $this->registrarCsd('JUFA7608212V6');

        Http::fake([
            'services.test.sw.com.mx/acceptreject/csd' => Http::response([
                'codStatus' => '1000',
                'status'    => 'success',
                'data'      => ['folios' => [['uuid' => 'x', 'estatusUUID' => '1000']], 'acuse' => '<a/>'],
            ], 200),
        ]);

        (new SwClient())->responder('JUFA7608212V6', 'AAAA', SwClient::ACCION_RECHAZAR);

        Http::assertSent(fn ($r) => $r->data()['uuids'][0]['action'] === 'Rechazo');
    }

    public function test_status_error_lanza_excepcion_con_mensaje(): void
    {
        Http::fake([
            'services.test.sw.com.mx/pendings/*' => Http::response([
                'message'       => 'CFDI40130',
                'messageDetail' => 'El RFC no está registrado.',
                'data'          => null,
                'status'        => 'error',
                'codStatus'     => '0',
            ], 200),
        ]);

        $this->expectException(SwException::class);
        $this->expectExceptionMessage('CFDI40130');

        (new SwClient())->consultarPendientes('XAXX010101000');
    }

    public function test_accion_invalida_lanza_excepcion(): void
    {
        $this->expectException(SwException::class);
        (new SwClient())->responder('JUFA7608212V6', 'AAAA', 'Tachado');
    }

    public function test_login_con_user_password_obtiene_token_y_lo_usa(): void
    {
        config(['sw.auth.token' => null, 'sw.auth.user' => 'demo@sw.mx', 'sw.auth.password' => 'secreto']);

        Http::fake([
            'services.test.sw.com.mx/v2/security/authenticate' => Http::response([
                'data'   => ['token' => 'TOKEN_TEMPORAL', 'expires_in' => 1630012447, 'token_type' => 'Bearer'],
                'status' => 'success',
            ], 200),
            'services.test.sw.com.mx/pendings/*' => Http::response([
                'data'   => ['uuid' => null, 'codEstatus' => '1101'],
                'status' => 'success',
            ], 200),
        ]);

        (new SwClient())->consultarPendientes('XAXX010101000');

        // El login se envió con user/password en el body...
        Http::assertSent(fn ($r) => str_contains($r->url(), '/v2/security/authenticate')
            && $r['user'] === 'demo@sw.mx' && $r['password'] === 'secreto');

        // ...y la consulta usó el token devuelto.
        Http::assertSent(fn ($r) => str_contains($r->url(), '/pendings/')
            && $r->hasHeader('Authorization', 'Bearer TOKEN_TEMPORAL'));
    }

    public function test_responder_csd_sin_csd_configurado_lanza_excepcion(): void
    {
        config(['sw.firma_modo' => 'csd', 'sw.credenciales' => []]);

        $this->expectException(SwException::class);
        $this->expectExceptionMessage('No hay CSD configurado');

        (new SwClient())->responder('ZZZ010101ZZ9', 'AAAA', SwClient::ACCION_ACEPTAR);
    }
}

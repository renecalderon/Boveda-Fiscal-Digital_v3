<?php

namespace Tests\Feature;

use App\Services\Cancelaciones\FinkokClient;
use Tests\TestCase;

class FinkokRecibidasTest extends TestCase
{
    private const UUID = 'F383B7FA-8404-46D2-99DE-68455590249E';

    public function test_accept_reject_exige_uuid_y_codigo_1000_para_marcar_aplicado(): void
    {
        $client = new class extends FinkokClient {
            public function normalizar($respuesta, string $uuid): array
            {
                return $this->normalizarRespuesta($respuesta, $uuid);
            }
        };

        $sinConfirmacion = $client->normalizar((object) [
            'accept_rejectResult' => (object) ['error' => ''],
        ], self::UUID);
        $confirmado = $client->normalizar((object) [
            'accept_rejectResult' => (object) [
                'error' => '',
                'aceptacion' => (object) [
                    'Acepta' => (object) ['uuid' => self::UUID, 'status' => '1000'],
                ],
            ],
        ], self::UUID);

        $this->assertTrue($sinConfirmacion['exito']);
        $this->assertFalse($sinConfirmacion['aplicado']);
        $this->assertNull($sinConfirmacion['codigo']);
        $this->assertTrue($confirmado['aplicado']);
        $this->assertSame('1000', $confirmado['codigo']);
    }
}

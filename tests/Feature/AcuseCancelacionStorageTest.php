<?php

namespace Tests\Feature;

use App\Models\CancelacionRecibida;
use App\Models\SolicitudCancelacion;
use App\Services\Cancelaciones\AcuseCancelacionStorage;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class AcuseCancelacionStorageTest extends TestCase
{
    public function test_guarda_acuse_privado_con_ruta_y_hash_de_integridad(): void
    {
        Storage::fake('s3');
        config([
            'cancelaciones.storage_disk' => 's3',
            'cancelaciones.storage_prefix' => 'CancelacionesCFDI',
        ]);
        $contenido = '<CancelaCFDResult><Folios/></CancelaCFDResult>';

        $archivo = (new AcuseCancelacionStorage())->guardar($this->solicitud(), $contenido);

        $this->assertSame('s3', $archivo['disk']);
        $this->assertSame(hash('sha256', $contenido), $archivo['sha256']);
        $this->assertSame(strlen($contenido), $archivo['tamano']);
        $this->assertStringContainsString('/EKU9003173C9/' . $this->solicitud()->uuid . '/solicitud-1/', $archivo['path']);
        Storage::disk('s3')->assertExists($archivo['path']);
        $this->assertSame($contenido, Storage::disk('s3')->get($archivo['path']));
    }

    public function test_guarda_acuse_recibido_en_su_expediente_propio(): void
    {
        Storage::fake('s3');
        config([
            'cancelaciones.storage_disk' => 's3',
            'cancelaciones.storage_prefix' => 'CancelacionesCFDI',
        ]);
        $recibida = new CancelacionRecibida([
            'rfc_receptor' => 'AAA010101AA1',
            'uuid' => '11111111-1111-1111-1111-111111111111',
        ]);
        $recibida->setAttribute('id', 42);

        $archivo = (new AcuseCancelacionStorage())->guardarRecibida($recibida, '<acuse/>');

        $this->assertStringContainsString(
            '/AAA010101AA1/11111111-1111-1111-1111-111111111111/recibida-42/respuesta_pac-',
            $archivo['path'],
        );
        Storage::disk('s3')->assertExists($archivo['path']);
        $this->assertSame(hash('sha256', '<acuse/>'), $archivo['sha256']);
    }

    public function test_no_sobrescribe_un_acuse_existente(): void
    {
        Storage::fake('s3');
        config(['cancelaciones.storage_disk' => 's3']);
        $storage = new AcuseCancelacionStorage();
        $storage->guardar($this->solicitud(), '<acuse/>');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('no se sobrescribirá');

        $storage->guardar($this->solicitud(), '<acuse/>');
    }

    private function solicitud(): SolicitudCancelacion
    {
        $solicitud = new SolicitudCancelacion([
            'rfc' => 'EKU9003173C9',
            'uuid' => 'F383B7FA-8404-46D2-99DE-68455590249E',
        ]);
        $solicitud->setAttribute('_id', 'solicitud-1');

        return $solicitud;
    }
}

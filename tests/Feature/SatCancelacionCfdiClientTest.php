<?php

namespace Tests\Feature;

use App\Services\Cancelaciones\Data\SolicitudCancelacionData;
use App\Services\Sat\FirmadorCancelacionSat;
use App\Services\Sat\SatCancelacionCfdiClient;
use App\Services\Sat\SatCancelacionException;
use Illuminate\Support\Facades\Http;
use Mockery;
use PhpCfdi\Credentials\Credential;
use Tests\TestCase;

class SatCancelacionCfdiClientTest extends TestCase
{
    private const UUID = 'F383B7FA-8404-46D2-99DE-68455590249E';
    private const SUSTITUTO = '6424C644-ABFD-4065-957F-78371EC66DBB';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sat.cancelacion_url' => 'https://sat.test/Cancelacion/CancelaCFDService.svc',
            'sat.cancelacion_timeout' => 30,
            'sat.ca_bundle' => null,
        ]);
    }

    public function test_motivo_01_conserva_sustituto_en_la_envoltura_soap(): void
    {
        Http::fake(['sat.test/*' => Http::response($this->respuesta('201'))]);

        $resultado = $this->cliente()->solicitarCancelacion(
            new SolicitudCancelacionData('EKU9003173C9', self::UUID, '01', self::SUSTITUTO),
            $this->credencial(),
        );

        $this->assertTrue($resultado->solicitudAceptada);
        $this->assertFalse($resultado->canceladoConfirmado);
        $this->assertSame('201', $resultado->codigo);
        $this->assertSame(self::UUID, $resultado->raw['folios'][0]['uuid']);
        $this->assertStringContainsString('CancelaCFDResult', $resultado->acuse);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://sat.test/Cancelacion/CancelaCFDService.svc'
                && $request->method() === 'POST'
                && $request->hasHeader('SOAPAction', '"http://cancelacfd.sat.gob.mx/ICancelaCFDService/CancelaCFD"')
                && str_contains($request->body(), '<CancelaCFD xmlns="http://cancelacfd.sat.gob.mx">')
                && str_contains($request->body(), 'Motivo="01"')
                && str_contains($request->body(), 'FolioSustitucion="' . self::SUSTITUTO . '"')
                && !str_contains($request->body(), '<?xml version="1.0" encoding="UTF-8"?><?xml');
        });
    }

    public function test_202_es_el_unico_codigo_que_confirma_cancelacion(): void
    {
        Http::fake(['sat.test/*' => Http::response($this->respuesta('202'))]);

        $resultado = $this->cliente()->solicitarCancelacion($this->solicitud(), $this->credencial());

        $this->assertTrue($resultado->solicitudAceptada);
        $this->assertTrue($resultado->canceladoConfirmado);
        $this->assertSame('202', $resultado->codigo);
    }

    public function test_205_no_se_interpreta_como_solicitud_aceptada_ni_cancelacion(): void
    {
        Http::fake(['sat.test/*' => Http::response($this->respuesta('205'))]);

        $resultado = $this->cliente()->solicitarCancelacion($this->solicitud(), $this->credencial());

        $this->assertFalse($resultado->solicitudAceptada);
        $this->assertFalse($resultado->canceladoConfirmado);
        $this->assertSame('205', $resultado->codigo);
        $this->assertSame('UUID no existe.', $resultado->mensaje);
    }

    public function test_http_500_genera_excepcion_sin_marcar_cancelacion(): void
    {
        Http::fake(['sat.test/*' => Http::response('Error interno', 500)]);

        $this->expectException(SatCancelacionException::class);
        $this->expectExceptionMessage('HTTP 500');

        $this->cliente()->solicitarCancelacion($this->solicitud(), $this->credencial());
    }

    public function test_falla_soap_genera_excepcion(): void
    {
        Http::fake(['sat.test/*' => Http::response(
            '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">'
            . '<soap:Body><soap:Fault><faultstring>Servicio no disponible</faultstring></soap:Fault></soap:Body>'
            . '</soap:Envelope>'
        )]);

        $this->expectException(SatCancelacionException::class);
        $this->expectExceptionMessage('Servicio no disponible');

        $this->cliente()->solicitarCancelacion($this->solicitud(), $this->credencial());
    }

    private function cliente(): SatCancelacionCfdiClient
    {
        $firmador = Mockery::mock(FirmadorCancelacionSat::class);
        $firmador->shouldReceive('firmar')->once()->andReturn(
            '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Cancelacion xmlns="http://cancelacfd.sat.gob.mx" RfcEmisor="EKU9003173C9">'
            . '<Folios><Folio UUID="' . self::UUID . '" Motivo="01" FolioSustitucion="' . self::SUSTITUTO . '"/>'
            . '</Folios><Signature/></Cancelacion>'
        );

        return new SatCancelacionCfdiClient($firmador);
    }

    private function solicitud(): SolicitudCancelacionData
    {
        return new SolicitudCancelacionData('EKU9003173C9', self::UUID, '01', self::SUSTITUTO);
    }

    private function credencial(): Credential
    {
        return Mockery::mock(Credential::class);
    }

    private function respuesta(string $estatus): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">'
            . '<soap:Body><CancelaCFDResponse xmlns="http://cancelacfd.sat.gob.mx">'
            . '<CancelaCFDResult Fecha="2026-11-13T10:00:00" RfcEmisor="EKU9003173C9">'
            . '<Folios><Folio><UUID>' . self::UUID . '</UUID>'
            . '<EstatusUUID>' . $estatus . '</EstatusUUID></Folio></Folios>'
            . '</CancelaCFDResult></CancelaCFDResponse></soap:Body></soap:Envelope>';
    }
}

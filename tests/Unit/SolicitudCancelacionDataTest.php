<?php

namespace Tests\Unit;

use App\Services\Cancelaciones\Data\SolicitudCancelacionData;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class SolicitudCancelacionDataTest extends TestCase
{
    private const UUID = 'F383B7FA-8404-46D2-99DE-68455590249E';
    private const SUSTITUTO = '6424C644-ABFD-4065-957F-78371EC66DBB';

    public function test_normaliza_la_solicitud_y_calcula_una_huella_estable(): void
    {
        $solicitud = new SolicitudCancelacionData('eku9003173c9', strtolower(self::UUID), '01', strtolower(self::SUSTITUTO));

        $this->assertSame('EKU9003173C9', $solicitud->rfcEmisor);
        $this->assertSame(self::UUID, $solicitud->uuid);
        $this->assertSame(self::SUSTITUTO, $solicitud->uuidSustituto);
        $this->assertSame(
            $solicitud->huella(),
            (new SolicitudCancelacionData('EKU9003173C9', self::UUID, '01', self::SUSTITUTO))->huella(),
        );
        $this->assertNotSame(
            $solicitud->huella(),
            (new SolicitudCancelacionData('EKU9003173C9', self::UUID, '02'))->huella(),
        );
    }

    public function test_motivo_01_requiere_sustituto(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('requiere el UUID');

        new SolicitudCancelacionData('EKU9003173C9', self::UUID, '01');
    }

    public function test_otros_motivos_rechazan_sustituto(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('sólo se admite con el motivo 01');

        new SolicitudCancelacionData('EKU9003173C9', self::UUID, '02', self::SUSTITUTO);
    }

    public function test_rechaza_un_uuid_invalido(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('formato válido');

        new SolicitudCancelacionData('EKU9003173C9', 'uuid-invalido', '02');
    }

    public function test_rechaza_un_motivo_desconocido(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('01, 02, 03 o 04');

        new SolicitudCancelacionData('EKU9003173C9', self::UUID, '05');
    }
}

<?php

namespace Tests\Unit;

use App\Services\Declaraciones\MontoFiscal;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MontoFiscalTest extends TestCase
{
    public function test_conserva_decimales_exactos(): void
    {
        if (!extension_loaded('mongodb')) {
            $this->markTestSkipped('Requiere la extensión mongodb.');
        }

        $this->assertSame('12345678901234567890.01', (string) MontoFiscal::decimal128('12345678901234567890.01'));
        $this->assertSame('0.00', (string) MontoFiscal::decimal128('0.00'));
        $this->assertNull(MontoFiscal::decimal128(null));
    }

    public function test_formatea_sin_convertir_a_float(): void
    {
        $this->assertSame('1,234,567.80', MontoFiscal::formatear('1234567.8'));
        $this->assertSame('0.00', MontoFiscal::formatear('0'));
        $this->assertSame('-9,999.123', MontoFiscal::formatear('-9999.123'));
        $this->assertNull(MontoFiscal::formatear(1.25));
        $this->assertNull(MontoFiscal::formatear(null));
    }

    public function test_suma_decimales_grandes_y_negativos_sin_float(): void
    {
        $this->assertSame('12345678901234567890.03', MontoFiscal::sumar(['12345678901234567890.01', '0.02']));
        $this->assertSame('1000.20', MontoFiscal::sumar(['1000', '0.10', '0.10']));
        $this->assertSame('-0.50', MontoFiscal::sumar(['1.50', '-2']));
        $this->assertSame('0', MontoFiscal::sumar(['1.00', '-1.00']));
        $this->assertNull(MontoFiscal::sumar([null, null]));
        $this->assertSame(0, MontoFiscal::comparar('1.00', '1'));
        $this->assertSame(-1, MontoFiscal::comparar('-2', '1'));
    }

    public function test_rechaza_float_y_formatos_no_normalizados(): void
    {
        foreach ([1.25, '1,250.00', '$10.00', '', true] as $valor) {
            try {
                MontoFiscal::decimal128($valor);
                $this->fail('Se esperaba que el monto fuera rechazado: ' . var_export($valor, true));
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }
}

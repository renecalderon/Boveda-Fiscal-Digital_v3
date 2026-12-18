<?php

namespace Tests\Unit;

use App\Exports\DeclaracionesSatExport;
use App\Models\Declaracion;
use App\Models\Empresa;
use Tests\TestCase;

class DeclaracionesSatExportTest extends TestCase
{
    public function test_exporta_importes_como_cadenas_exactas(): void
    {
        $declaracion = new Declaracion([
            'empresa_id' => 7,
            'rfc' => 'XAXX010101000',
            'ejercicio' => 2026,
            'periodo' => 2,
            'tipo_declaracion' => 'pagos_provisionales_isr',
            'tipo_presentacion' => 'normal',
            'impuestos' => [['nombre' => 'ISR']],
            'totales' => ['total_cargo' => '12345678901234567890.01', 'total_pagar' => '0'],
            'estado_pago' => 'sin_evidencia',
            'estado_extraccion' => 'procesada',
            'estado' => 'validada',
        ]);
        $empresa = new Empresa(['rfc' => 'XAXX010101000', 'razonsocial' => 'Empresa ficticia']);
        $empresa->id = 7;

        $filas = (new DeclaracionesSatExport(collect([$declaracion]), collect([7 => $empresa])))->array();

        $this->assertSame('12345678901234567890.01', $filas[0][9]);
        $this->assertSame('0', $filas[0][10]);
        $this->assertSame('Empresa ficticia', $filas[0][0]);
    }
}

<?php

namespace Tests\Feature;

use App\Services\Cancelaciones\ConsultaRelacionadosCfdiService;
use App\Services\Cancelaciones\RelacionadoCfdiRepository;
use App\Services\Sat\ConsultaEstadoCfdiService;
use Mockery;
use Tests\TestCase;

class ConsultaRelacionadosCfdiServiceTest extends TestCase
{
    private const RFC = 'AAA010101AA1';
    private const UUID_EMITIDA = '11111111-1111-1111-1111-111111111111';
    private const UUID_RECIBIDA = '22222222-2222-2222-2222-222222222222';
    private const UUID_AUSENTE = '33333333-3333-3333-3333-333333333333';

    public function test_consulta_estados_de_documentos_localizados_y_conserva_el_almacenado_si_falla(): void
    {
        $comprobanteEmitida = ['@version' => '4.0', '@total' => '100.00'];
        $comprobanteRecibida = ['@version' => '4.0', '@total' => '200.00'];
        $documentos = Mockery::mock(RelacionadoCfdiRepository::class);
        $documentos->shouldReceive('buscar')->once()->with(self::RFC, self::UUID_EMITIDA)->andReturn([
            'uuid' => self::UUID_EMITIDA,
            'coleccion' => 'EmitidasSAT',
            'comprobante' => $comprobanteEmitida,
            'estado_sat' => 'Vigente',
            'rfc_emisor' => self::RFC,
            'rfc_receptor' => 'BBB010101BB2',
        ]);
        $documentos->shouldReceive('buscar')->once()->with(self::RFC, self::UUID_RECIBIDA)->andReturn([
            'uuid' => self::UUID_RECIBIDA,
            'coleccion' => 'RecibidasSAT',
            'comprobante' => $comprobanteRecibida,
            'estado_sat' => 'Cancelado',
            'rfc_emisor' => 'BBB010101BB2',
            'rfc_receptor' => self::RFC,
        ]);

        $estado = Mockery::mock(ConsultaEstadoCfdiService::class);
        $estado->shouldReceive('consultar')->once()->with($comprobanteEmitida, self::UUID_EMITIDA)->andReturn([
            'estado' => 'Vigente',
            'estatus_cancelacion' => 'En proceso',
        ]);
        $estado->shouldReceive('consultar')->once()->with($comprobanteRecibida, self::UUID_RECIBIDA)->andReturnNull();

        $resultado = (new ConsultaRelacionadosCfdiService($documentos, $estado))->consultar($this->cfdi([
            ['uuid' => self::UUID_EMITIDA, 'tipo_relacion' => '04', 'estado_sat' => 'Cancelado', 'estado_sat_consultado' => false],
            ['uuid' => self::UUID_RECIBIDA, 'tipo_relacion' => '01'],
        ]), self::RFC);

        $this->assertTrue($resultado[0]['localizado']);
        $this->assertTrue($resultado[0]['estado_sat_consultado']);
        $this->assertSame('En proceso', $resultado[0]['estatus_cancelacion_sat']);
        $this->assertSame('04', $resultado[0]['tipo_relacion']);
        $this->assertSame('EmitidasSAT', $resultado[0]['coleccion']);
        $this->assertSame('Cancelado', $resultado[1]['estado_sat']);
        $this->assertFalse($resultado[1]['estado_sat_consultado']);
        $this->assertSame('RecibidasSAT', $resultado[1]['coleccion']);
    }

    public function test_no_consulta_estado_publico_si_el_comprobante_no_esta_en_boveda(): void
    {
        $documentos = Mockery::mock(RelacionadoCfdiRepository::class);
        $documentos->shouldReceive('buscar')->once()->with(self::RFC, self::UUID_AUSENTE)->andReturnNull();
        $estado = Mockery::mock(ConsultaEstadoCfdiService::class);
        $estado->shouldReceive('consultar')->never();

        $resultado = (new ConsultaRelacionadosCfdiService($documentos, $estado))->consultar($this->cfdi([
            ['uuid' => self::UUID_AUSENTE, 'tipo_relacion' => '07'],
        ]), self::RFC);

        $this->assertFalse($resultado[0]['localizado']);
        $this->assertFalse($resultado[0]['estado_sat_consultado']);
        $this->assertSame('No localizado en Bóveda', $resultado[0]['estado_sat']);
        $this->assertSame('07', $resultado[0]['tipo_relacion']);
    }

    private function cfdi(array $relacionados): array
    {
        return [
            'uuid' => '44444444-4444-4444-4444-444444444444',
            'relacionados' => $relacionados,
        ];
    }
}

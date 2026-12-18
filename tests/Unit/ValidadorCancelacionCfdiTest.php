<?php

namespace Tests\Unit;

use App\Services\Cancelaciones\ValidadorCancelacionCfdi;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Tests\TestCase;

class ValidadorCancelacionCfdiTest extends TestCase
{
    public function test_rechaza_un_cfdi_que_ya_esta_cancelado(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('ya figura como cancelado');

        (new ValidadorCancelacionCfdi())->validarPrincipal($this->cfdi(['estado_sat' => 'Cancelado']));
    }

    public function test_acepta_sustituto_del_mismo_emisor_receptor_y_tipo(): void
    {
        $validador = new ValidadorCancelacionCfdi();

        $validador->validarSustituto(
            $this->cfdi(),
            $this->cfdi(['uuid' => '22222222-2222-2222-2222-222222222222']),
        );

        $this->assertTrue(true);
    }

    public function test_rechaza_sustituto_de_otro_receptor(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('mismo emisor y receptor');

        (new ValidadorCancelacionCfdi())->validarSustituto(
            $this->cfdi(),
            $this->cfdi([
                'uuid' => '22222222-2222-2222-2222-222222222222',
                'rfc_receptor' => 'XEXX010101000',
            ]),
        );
    }

    public function test_estatus_sat_sin_aceptacion_tiene_prioridad(): void
    {
        $resultado = (new ValidadorCancelacionCfdi())->evaluar($this->cfdi([
            'estatus_cancelacion_sat' => 'Cancelable sin aceptación',
            'total' => '5000.00',
        ]), '02');

        $this->assertSame('sin_aceptacion', $resultado['aceptacion']);
        $this->assertSame('El SAT reporta el CFDI como cancelable sin aceptación.', $resultado['mensaje_aceptacion']);
    }

    public function test_estatus_sat_con_aceptacion_tiene_prioridad_sobre_las_excepciones(): void
    {
        $resultado = (new ValidadorCancelacionCfdi())->evaluar($this->cfdi([
            'estatus_cancelacion_sat' => 'Cancelable con aceptación',
            'tipo' => 'E',
            'total' => '0.00',
        ]), '02');

        $this->assertSame('con_aceptacion', $resultado['aceptacion']);
    }

    public function test_total_igual_al_limite_no_requiere_aceptacion(): void
    {
        $resultado = (new ValidadorCancelacionCfdi())->evaluar($this->cfdi([
            'total' => '1000.00',
        ]), '02');

        $this->assertSame('sin_aceptacion', $resultado['aceptacion']);
    }

    public function test_total_mayor_al_limite_queda_por_determinar_sin_estatus_sat(): void
    {
        $resultado = (new ValidadorCancelacionCfdi())->evaluar($this->cfdi([
            'total' => '1000.01',
        ]), '02');

        $this->assertSame('por_determinar', $resultado['aceptacion']);
    }

    public function test_no_aplica_el_limite_a_una_moneda_distinta_de_mxn(): void
    {
        $resultado = (new ValidadorCancelacionCfdi())->evaluar($this->cfdi([
            'moneda' => 'USD',
            'total' => '1.00',
        ]), '02');

        $this->assertSame('por_determinar', $resultado['aceptacion']);
    }

    public function test_tipos_configurados_no_requieren_aceptacion(): void
    {
        $validador = new ValidadorCancelacionCfdi();

        foreach (['N', 'E', 'T', 'P'] as $tipo) {
            $resultado = $validador->evaluar($this->cfdi(['tipo' => $tipo]), '02');
            $this->assertSame('sin_aceptacion', $resultado['aceptacion'], "Tipo {$tipo}");
        }
    }

    public function test_rfc_genericos_configurados_no_requieren_aceptacion(): void
    {
        $validador = new ValidadorCancelacionCfdi();

        foreach (['XAXX010101000', 'XEXX010101000'] as $rfc) {
            $resultado = $validador->evaluar($this->cfdi(['rfc_receptor' => $rfc]), '02');
            $this->assertSame('sin_aceptacion', $resultado['aceptacion'], "RFC {$rfc}");
        }
    }

    public function test_solicitud_dentro_de_veinticuatro_horas_no_requiere_aceptacion(): void
    {
        $referencia = CarbonImmutable::parse('2026-11-01 12:00:00');
        $resultado = (new ValidadorCancelacionCfdi())->evaluar($this->cfdi([
            'fecha' => '2026-10-31T12:00:00',
        ]), '02', $referencia);

        $this->assertSame('sin_aceptacion', $resultado['aceptacion']);
    }

    public function test_solicitud_fuera_de_veinticuatro_horas_queda_por_determinar(): void
    {
        $referencia = CarbonImmutable::parse('2026-11-01 12:00:00');
        $resultado = (new ValidadorCancelacionCfdi())->evaluar($this->cfdi([
            'fecha' => '2026-10-31T11:59:59',
        ]), '02', $referencia);

        $this->assertSame('por_determinar', $resultado['aceptacion']);
    }

    public function test_fecha_ausente_no_se_interpreta_como_emision_reciente(): void
    {
        $resultado = (new ValidadorCancelacionCfdi())->evaluar($this->cfdi([
            'fecha' => '',
        ]), '02', CarbonImmutable::parse('2026-11-01 12:00:00'));

        $this->assertSame('por_determinar', $resultado['aceptacion']);
    }

    public function test_motivo_01_admite_relacionados_y_conserva_advertencia(): void
    {
        $resultado = (new ValidadorCancelacionCfdi())->evaluar($this->cfdi([
            'relacionados' => [['uuid' => '22222222-2222-2222-2222-222222222222']],
        ]), '01');

        $this->assertCount(1, $resultado['advertencias']);
        $this->assertStringContainsString('motivo 01', $resultado['advertencias'][0]);
    }

    public function test_relacionados_con_otro_motivo_bloquean_si_sat_no_reporta_cancelable(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('documentos relacionados');

        (new ValidadorCancelacionCfdi())->evaluar($this->cfdi([
            'relacionados' => [['uuid' => '22222222-2222-2222-2222-222222222222']],
        ]), '02');
    }

    public function test_estatus_sat_cancelable_permite_relacionados_con_otro_motivo(): void
    {
        $resultado = (new ValidadorCancelacionCfdi())->evaluar($this->cfdi([
            'estatus_cancelacion_sat' => 'Cancelable con aceptación',
            'relacionados' => [['uuid' => '22222222-2222-2222-2222-222222222222']],
        ]), '03');

        $this->assertSame('con_aceptacion', $resultado['aceptacion']);
        $this->assertStringContainsString('SAT lo reporta como cancelable', $resultado['advertencias'][0]);
    }

    public function test_el_limite_de_monto_es_configurable(): void
    {
        config()->set('cancelaciones.reglas.monto_maximo_sin_aceptacion', '2000.00');

        $resultado = (new ValidadorCancelacionCfdi())->evaluar($this->cfdi([
            'total' => '1500.00',
        ]), '02');

        $this->assertSame('sin_aceptacion', $resultado['aceptacion']);
    }

    private function cfdi(array $cambios = []): array
    {
        return array_merge([
            'uuid' => '11111111-1111-1111-1111-111111111111',
            'rfc_emisor' => 'AAA010101AA1',
            'rfc_receptor' => 'BBB010101BB2',
            'tipo' => 'I',
            'estado_sat' => 'Vigente',
            'estatus_cancelacion_sat' => '',
            'moneda' => 'MXN',
            'total' => '1250.00',
            'fecha' => '2026-01-01T12:00:00',
            'relacionados' => [],
        ], $cambios);
    }
}

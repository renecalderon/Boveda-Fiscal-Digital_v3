<?php

namespace Tests\Unit;

use App\Models\Declaracion;
use App\Services\Declaraciones\DeclaracionesAnalysisService;
use App\Services\Declaraciones\DeclaracionesService;
use Mockery;
use Tests\TestCase;

class DeclaracionesAnalysisTest extends TestCase
{
    public function test_compara_periodos_suma_complementarias_y_conserva_referencias(): void
    {
        $servicio = new DeclaracionesAnalysisService(Mockery::mock(DeclaracionesService::class), Mockery::mock(\App\Services\Declaraciones\EmpresaAccesoService::class));
        $enero = $this->declaracion('ene', 2026, 1, '100.10');
        $febrero = $this->declaracion('feb', 2026, 2, '150.20');
        $febreroComplementaria = $this->declaracion('feb-comp', 2026, 2, '49.80');

        $resultado = $servicio->comparativo(collect([$enero, $febrero, $febreroComplementaria]), ['2026-01', '2026-02']);

        $this->assertSame('100.10', $resultado['isr_a_cargo']['2026-01']['valor']);
        $this->assertSame('200', $resultado['isr_a_cargo']['2026-02']['valor']);
        $this->assertSame(99.8, $resultado['isr_a_cargo']['2026-02']['variacion']);
        $this->assertSame(['feb', 'feb-comp'], $resultado['isr_a_cargo']['2026-02']['declaracion_ids']);
        $this->assertNull($resultado['iva_a_cargo']['2026-02']['valor']);
    }

    public function test_variacion_no_se_calcula_si_el_periodo_anterior_es_cero_o_no_existe(): void
    {
        $servicio = new DeclaracionesAnalysisService(Mockery::mock(DeclaracionesService::class), Mockery::mock(\App\Services\Declaraciones\EmpresaAccesoService::class));
        $resultado = $servicio->comparativo(collect([
            $this->declaracion('ene', 2026, 1, '0'),
            $this->declaracion('feb', 2026, 2, '100'),
        ]), ['2026-01', '2026-02']);

        $this->assertNull($resultado['isr_a_cargo']['2026-02']['variacion']);
    }

    public function test_matriz_distingue_estado_documental_y_conserva_empresas_sin_archivos(): void
    {
        $servicio = new DeclaracionesAnalysisService(Mockery::mock(DeclaracionesService::class), Mockery::mock(\App\Services\Declaraciones\EmpresaAccesoService::class));
        $empresaA = new \App\Models\Empresa(['rfc' => 'AAA010101AA1', 'razonsocial' => 'Empresa A']);
        $empresaA->id = 1;
        $empresaB = new \App\Models\Empresa(['rfc' => 'BBB010101BB2', 'razonsocial' => 'Empresa B']);
        $empresaB->id = 2;

        $declaracion = function (string $id, int $periodo, string $presentacion, string $extraccion) {
            $modelo = new Declaracion;
            $modelo->setRawAttributes([
                '_id' => $id,
                'empresa_id' => 1,
                'ejercicio' => 2026,
                'periodo' => $periodo,
                'tipo_presentacion' => $presentacion,
                'estado' => Declaracion::ESTADO_REGISTRADA,
                'estado_extraccion' => $extraccion,
            ]);

            return $modelo;
        };
        $documento = function (string $declaracionId, string $tipo) {
            $modelo = new \App\Models\DeclaracionDocumento;
            $modelo->setRawAttributes([
                'declaracion_id' => $declaracionId,
                'tipo_documento' => $tipo,
                'estado_procesamiento' => \App\Models\DeclaracionDocumento::PROCESAMIENTO_PROCESADO,
            ]);

            return $modelo;
        };

        $registros = collect([
            $declaracion('ene', 1, 'normal', Declaracion::EXTRACCION_PROCESADA),
            $declaracion('feb', 2, 'normal', Declaracion::EXTRACCION_PROCESADA),
            $declaracion('feb-comp', 2, 'complementaria', Declaracion::EXTRACCION_PROCESADA),
            $declaracion('mar', 3, 'normal', Declaracion::EXTRACCION_PENDIENTE_REVISION),
            $declaracion('may', 5, 'normal', Declaracion::EXTRACCION_PROCESANDO),
            $declaracion('jun', 6, 'normal', Declaracion::EXTRACCION_PROCESADA),
        ]);
        $documentos = collect([
            $documento('ene', 'declaracion'),
            $documento('ene', 'acuse_recibo'),
            $documento('feb', 'declaracion'),
            $documento('feb', 'acuse_recibo'),
            $documento('feb-comp', 'declaracion'),
            $documento('feb-comp', 'acuse_recibo'),
            $documento('mar', 'declaracion'),
            $documento('mar', 'acuse_recibo'),
            $documento('may', 'declaracion'),
            $documento('jun', 'declaracion'),
        ]);

        $resultado = $servicio->construirMatriz(collect([$empresaA, $empresaB]), $registros, $documentos, 2026);
        $celdas = $resultado['filas'][0]['periodos'];

        $this->assertSame('ok', $celdas[1]['estado']);
        $this->assertSame(2, $celdas[1]['documentos']);
        $this->assertSame('complementaria', $celdas[2]['estado']);
        $this->assertSame('feb-comp', $celdas[2]['declaracion_id']);
        $this->assertSame('revisar', $celdas[3]['estado']);
        $this->assertSame('sin_archivo', $celdas[4]['estado']);
        $this->assertSame('procesando', $celdas[5]['estado']);
        $this->assertSame('revisar', $celdas[6]['estado']);
        $this->assertSame('Empresa B', $resultado['filas'][1]['empresa']->razonsocial);
        $this->assertSame('sin_archivo', $resultado['filas'][1]['periodos'][1]['estado']);
        $this->assertStringContainsString('No se localizó', $celdas[4]['descripcion']);
    }

    private function declaracion(string $id, int $ejercicio, int $periodo, string $isr): Declaracion
    {
        $declaracion = new Declaracion([
            'empresa_id' => 1,
            'ejercicio' => $ejercicio,
            'periodo' => $periodo,
            'conceptos' => [[
                'clave' => 'isr_a_cargo',
                'impuesto' => 'ISR',
                'valor_normalizado' => $isr,
            ]],
        ]);
        $declaracion->setAttribute('_id', $id);

        return $declaracion;
    }
}

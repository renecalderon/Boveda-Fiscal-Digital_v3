<?php

namespace Tests\Unit;

use App\Services\Declaraciones\DeclaracionesOcrService;
use App\Services\Declaraciones\DeclaracionesPdfExtractorService;
use Barryvdh\DomPDF\Facade\Pdf;
use Mockery;
use Tests\TestCase;

class DeclaracionesPdfExtractorServiceTest extends TestCase
{
    private array $temporales = [];

    protected function tearDown(): void
    {
        foreach ($this->temporales as $temporal) {
            if (is_file($temporal)) {
                unlink($temporal);
            }
        }

        parent::tearDown();
    }

    public function test_prioriza_texto_nativo_y_conserva_paginas(): void
    {
        $ruta = $this->pdf('<h1>Declaración provisional de ISR personas morales</h1><p>RFC: XAXX010101000</p><p>Empresa ficticia de pruebas SA de CV</p><p>CANTIDAD A PAGAR: 0</p>');
        $ocr = Mockery::mock(DeclaracionesOcrService::class);
        $ocr->shouldReceive('extraer')->never();

        $resultado = (new DeclaracionesPdfExtractorService($ocr))->extraer($ruta);

        $this->assertContains($resultado['motor'], ['pdftotext', 'smalot']);
        $this->assertStringContainsString('XAXX010101000', $resultado['texto']);
        $this->assertSame(1, $resultado['paginas'][0]['pagina']);
        $this->assertNull($resultado['confianza']);
    }

    public function test_utiliza_ocr_solo_si_el_texto_nativo_es_insuficiente(): void
    {
        $ruta = $this->pdf('');
        $ocr = Mockery::mock(DeclaracionesOcrService::class);
        $ocr->shouldReceive('extraer')->once()->with($ruta)->andReturn([
            'motor' => 'tesseract',
            'paginas' => [['pagina' => 1, 'texto' => 'DECLARACIÓN ISR ESCANEADA', 'confianza' => 88.5]],
            'texto' => 'DECLARACIÓN ISR ESCANEADA',
            'confianza' => 88.5,
            'advertencias' => [],
        ]);

        $resultado = (new DeclaracionesPdfExtractorService($ocr))->extraer($ruta);

        $this->assertSame('tesseract', $resultado['motor']);
        $this->assertSame(88.5, $resultado['confianza']);
        $this->assertSame('DECLARACIÓN ISR ESCANEADA', $resultado['texto']);
    }

    private function pdf(string $html): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'declaracion-test-');
        $this->temporales[] = $ruta;
        file_put_contents($ruta, Pdf::loadHTML($html)->output());

        return $ruta;
    }
}

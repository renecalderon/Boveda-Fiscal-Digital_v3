<?php

namespace Tests\Unit;

use App\Services\Declaraciones\DeclaracionPdfValidator;
use App\Services\Declaraciones\DeclaracionesClassifierService;
use App\Services\Declaraciones\DeclaracionesImportService;
use App\Services\Declaraciones\DeclaracionesPdfExtractorService;
use App\Services\Declaraciones\DeclaracionesStorage;
use Mockery;
use Tests\TestCase;

class DeclaracionesImportServiceTest extends TestCase
{
    private string $directorio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directorio = sys_get_temp_dir() . '/declaraciones-import-' . bin2hex(random_bytes(6));
        mkdir($this->directorio . '/2026/01', 0700, true);
        mkdir($this->directorio . '/2026/02', 0700, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directorio . '/2026/*/*') ?: [] as $archivo) {
            unlink($archivo);
        }
        rmdir($this->directorio . '/2026/01');
        rmdir($this->directorio . '/2026/02');
        rmdir($this->directorio . '/2026');
        rmdir($this->directorio);

        parent::tearDown();
    }

    public function test_descubre_pdf_recursivamente_sin_exigir_estructura_fija(): void
    {
        file_put_contents($this->directorio . '/2026/02/acuse.pdf', '%PDF-1.4');
        file_put_contents($this->directorio . '/2026/01/declaracion.PDF', '%PDF-1.4');
        file_put_contents($this->directorio . '/2026/01/notas.txt', 'No importar');

        $servicio = new DeclaracionesImportService(
            app(DeclaracionPdfValidator::class),
            Mockery::mock(DeclaracionesPdfExtractorService::class),
            app(DeclaracionesClassifierService::class),
            Mockery::mock(DeclaracionesStorage::class)
        );
        $archivos = $servicio->archivosPdf($this->directorio);

        $this->assertCount(2, $archivos);
        $this->assertSame(['declaracion.PDF', 'acuse.pdf'], array_map('basename', $archivos));
    }

    public function test_rechaza_ruta_con_contenido_no_pdf(): void
    {
        $ruta = $this->directorio . '/2026/01/falso.pdf';
        file_put_contents($ruta, 'No es PDF');

        $this->expectException(\RuntimeException::class);
        app(DeclaracionPdfValidator::class)->validarRuta($ruta);
    }
}

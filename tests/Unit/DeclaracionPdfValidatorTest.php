<?php

namespace Tests\Unit;

use App\Services\Declaraciones\DeclaracionPdfValidator;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DeclaracionPdfValidatorTest extends TestCase
{
    public function test_acepta_pdf_y_calcula_sha256(): void
    {
        $contenido = "%PDF-1.4\n% documento ficticio\n%%EOF";
        $archivo = UploadedFile::fake()->createWithContent('declaracion.pdf', $contenido);

        $sha256 = app(DeclaracionPdfValidator::class)->validar($archivo, 0);

        $this->assertSame(hash('sha256', $contenido), $sha256);
    }

    public function test_rechaza_contenido_que_no_es_pdf_aunque_tenga_extension_pdf(): void
    {
        $archivo = UploadedFile::fake()->createWithContent('declaracion.pdf', 'contenido que no es PDF');

        $this->expectException(ValidationException::class);
        app(DeclaracionPdfValidator::class)->validar($archivo, 0);
    }

    public function test_rechaza_archivo_que_excede_el_limite_configurado(): void
    {
        config(['declaraciones.max_pdf_kb' => 0]);
        $archivo = UploadedFile::fake()->createWithContent('declaracion.pdf', '%PDF-1.4');

        $this->expectException(ValidationException::class);
        app(DeclaracionPdfValidator::class)->validar($archivo, 0);
    }
}

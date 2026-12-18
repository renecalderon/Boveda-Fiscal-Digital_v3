<?php

namespace Tests\Unit;

use App\Models\DeclaracionDocumento;
use App\Services\Declaraciones\DeclaracionesStorage;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class DeclaracionesStorageTest extends TestCase
{
    private string $disk = 'declaraciones_test';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake($this->disk);
        config(['declaraciones.storage_disk' => $this->disk]);
    }

    public function test_guarda_original_con_ruta_hash_y_metadatos(): void
    {
        $resultado = app(DeclaracionesStorage::class)->guardarOriginal(
            '%PDF-1.4 documento ficticio',
            'aaa010101aa1',
            2026,
            1
        );

        $this->assertSame($this->disk, $resultado['storage_disk']);
        $this->assertMatchesRegularExpression(
            '/^DeclaracionesSAT\/AAA010101AA1\/2026\/01\/originales\/[a-f0-9-]{36}\.pdf$/',
            $resultado['storage_path']
        );
        $this->assertSame(hash('sha256', '%PDF-1.4 documento ficticio'), $resultado['sha256']);
        Storage::disk($this->disk)->assertExists($resultado['storage_path']);

        $documento = new DeclaracionDocumento($resultado);
        $this->assertSame('%PDF-1.4 documento ficticio', app(DeclaracionesStorage::class)->leer($documento));
    }

    public function test_no_sobrescribe_un_texto_derivado_existente(): void
    {
        $storage = app(DeclaracionesStorage::class);
        $args = ['AAA010101AA1', 2026, 1, 'documento-1'];
        $resultado = $storage->guardarTexto('texto original', ...$args);

        try {
            $storage->guardarTexto('texto modificado', ...$args);
            $this->fail('Se esperaba una excepción por ruta duplicada.');
        } catch (RuntimeException) {
            $this->assertSame('texto original', Storage::disk($this->disk)->get($resultado['storage_path']));
        }
    }

    public function test_rechaza_rfc_y_periodo_invalidos(): void
    {
        $storage = app(DeclaracionesStorage::class);

        try {
            $storage->guardarOriginal('%PDF', '../../otra-empresa', 2026, 1);
            $this->fail('Se esperaba una excepción por RFC inválido.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);
        $storage->guardarOriginal('%PDF', 'AAA010101AA1', 2026, 13);
    }
}

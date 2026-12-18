<?php

namespace Tests\Unit;

use App\Services\Declaraciones\DeclaracionesSchema;
use PHPUnit\Framework\TestCase;

class DeclaracionesSchemaTest extends TestCase
{
    public function test_define_indices_de_tenancy_periodo_y_trazabilidad(): void
    {
        $indices = DeclaracionesSchema::indices();

        $this->assertSame(
            ['declaraciones', 'declaraciones_documentos', 'declaraciones_importaciones', 'declaraciones_historial'],
            array_keys($indices)
        );

        $declaracion = collect($indices['declaraciones'])->firstWhere('name', 'decl_empresa_periodo');
        $this->assertSame(['empresa_id' => 1, 'ejercicio' => 1, 'periodo' => 1], $declaracion['key']);

        $historial = collect($indices['declaraciones_historial'])->firstWhere('name', 'decl_hist_declaracion_fecha');
        $this->assertSame(['declaracion_id' => 1, 'fecha' => -1], $historial['key']);
    }

    public function test_sha256_de_documentos_es_unico(): void
    {
        $indice = collect(DeclaracionesSchema::indices()['declaraciones_documentos'])
            ->firstWhere('name', 'decl_doc_sha256_unico');

        $this->assertSame(['sha256' => 1], $indice['key']);
        $this->assertTrue($indice['unique']);
    }
}

<?php

namespace Tests\Unit;

use App\Services\Pld\SppldFormatoException;
use App\Services\Pld\SppldListadoParser;
use PHPUnit\Framework\TestCase;

/**
 * El fixture reproduce la estructura observada del listado de Notificaciones
 * del SPPLD (2026-12-10) con datos ficticios.
 */
class SppldListadoParserTest extends TestCase
{
    private function fixture(): string
    {
        return file_get_contents(__DIR__ . '/../Fixtures/pld/notificaciones.html');
    }

    public function test_interpreta_comunicados_y_oficios(): void
    {
        $r = (new SppldListadoParser())->parse($this->fixture());

        $this->assertCount(2, $r['comunicado']);
        $this->assertCount(1, $r['oficio']);

        $c = $r['comunicado'][0];
        $this->assertSame('9002', $c['folio']);
        $this->assertSame('UNIDAD DE INTELIGENCIA FINANCIERA', $c['remitente']);
        $this->assertSame('Modificación a la lista de personas vinculadas', $c['asunto']);
        $this->assertSame('2026-11-25', $c['fecha']);
        $this->assertSame([
            ['nombre' => '9002-25112026-Anexo I (Al Qaida).pdf', 'tipo' => 1],
            ['nombre' => '9002-25112026-Instructivo.docx', 'tipo' => 1],
        ], $c['adjuntos']);
    }

    public function test_oficios_se_mapean_por_encabezado_aunque_cambie_el_orden(): void
    {
        $o = (new SppldListadoParser())->parse($this->fixture())['oficio'][0];

        $this->assertSame('700', $o['folio']);
        $this->assertSame('2026-12-01', $o['fecha']);
        $this->assertSame('ADMINISTRACIÓN CENTRAL', $o['remitente']);
        $this->assertSame('Requerimiento de información', $o['asunto']);
        $this->assertSame([['nombre' => '700-oficio.pdf', 'tipo' => 2]], $o['adjuntos']);
    }

    public function test_fecha_invalida_queda_nula_y_conserva_el_texto(): void
    {
        $c = (new SppldListadoParser())->parse($this->fixture())['comunicado'][1];

        $this->assertNull($c['fecha']);
        $this->assertSame('31/02/2026', $c['fecha_texto']);
        $this->assertSame([], $c['adjuntos']);
    }

    public function test_falla_si_la_pagina_no_es_el_listado(): void
    {
        $this->expectException(SppldFormatoException::class);
        (new SppldListadoParser())->parse('<html><body>Access Manager Error</body></html>');
    }

    public function test_falla_si_cambian_los_encabezados(): void
    {
        $html = str_replace('<th>Autoridad emisora</th>', '<th>Emisor</th>', $this->fixture());

        $this->expectException(SppldFormatoException::class);
        (new SppldListadoParser())->parse($html);
    }

    public function test_falla_si_el_folio_no_es_numerico(): void
    {
        $html = str_replace('<td>9001</td>', '<td>Sin folio</td>', $this->fixture());

        $this->expectException(SppldFormatoException::class);
        (new SppldListadoParser())->parse($html);
    }
}

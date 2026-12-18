<?php

namespace Tests\Unit;

use App\Services\Declaraciones\DeclaracionesClassifierService;
use App\Services\Declaraciones\DeclaracionesFiscalExtractorService;
use PHPUnit\Framework\TestCase;

class DeclaracionesExtraccionTest extends TestCase
{
    private DeclaracionesClassifierService $classifier;
    private DeclaracionesFiscalExtractorService $extractor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->classifier = new DeclaracionesClassifierService();
        $this->extractor = new DeclaracionesFiscalExtractorService($this->classifier);
    }

    public function test_prioriza_retenciones_aunque_el_documento_mencione_isr(): void
    {
        $this->assertSame('retenciones', $this->classifier->identificarTipoDeclaracion('Declaración mensual de retenciones de ISR'));
    }

    public function test_clasifica_acuse_y_extrae_metadatos_con_ligaturas(): void
    {
        $paginas = $this->paginas(<<<TXT
ACUSE DE RECIBO
DECLARACIÓN PROVISIONAL O DEFINITIVA DE IMPUESTOS FEDERALES
RFC: XAXX010101000 Hoja 1 de 1
Denominación o razón social: EMPRESA FICTICIA SA DE CV
Tipo de declaración: Complementaria    Tipo de Complementaria: Modiﬁcación de Obligaciones
Periodicidad: Mensual    Período de la declaración: Febrero
Ejercicio: 2026    Fecha y hora de presentación: 17/03/2026 10:30
Vencimiento Obligación: 17/03/2026
Número de operación: 123456789012
Impuestos que declara:
Concepto de pago 1: ISR personas morales
TXT);

        $this->assertSame('acuse_recibo', $this->classifier->clasificar($paginas[0]['texto']));
        $resultado = $this->classifier->extraerMetadatos($paginas);

        $this->assertSame('XAXX010101000', $resultado['metadatos']['rfc']);
        $this->assertSame(2026, $resultado['metadatos']['ejercicio']);
        $this->assertSame(2, $resultado['metadatos']['periodo']);
        $this->assertSame('complementaria', $resultado['metadatos']['tipo_presentacion']);
        $this->assertSame('Modificación de Obligaciones', $resultado['metadatos']['tipo_complementaria']);
        $this->assertSame('2026-03-17 10:30:00', $resultado['metadatos']['fecha_presentacion']);
        $this->assertSame(1, $resultado['evidencias']['rfc']['pagina']);
    }

    public function test_extrae_isr_cero_explicito_y_no_inventa_campos_ausentes(): void
    {
        $texto = <<<TXT
Declaración Provisional o Definitiva de Impuestos Federales
ISR personas morales
INGRESOS NOMINALES FACTURADOS    1,234,567.89
COEFICIENTE DE UTILIDAD    0.1250
IMPUESTO CAUSADO    100,000
CANTIDAD A CARGO    100,000
CANTIDAD A PAGAR    0
TXT;
        $conceptos = $this->extractor->extraer($this->paginas($texto), 'declaracion', 'pagos_provisionales_isr', 'pdftotext');
        $porClave = collect($conceptos)->keyBy('clave');

        $this->assertSame('1234567.89', $porClave['ingresos_nominales_facturados']['valor_normalizado']);
        $this->assertSame('0.1250', $porClave['coeficiente_utilidad']['valor_normalizado']);
        $this->assertSame('0', $porClave['cantidad_a_pagar']['valor_normalizado']);
        $this->assertSame('CANTIDAD A PAGAR    0', $porClave['cantidad_a_pagar']['evidencia']);
        $this->assertFalse($porClave->has('utilidad_fiscal'));
        $this->assertFalse($porClave->has('iva_a_favor'));
    }

    public function test_extrae_iva_y_conserva_conceptos_adicionales(): void
    {
        $conceptos = $this->extractor->extraer($this->paginas(<<<TXT
Declaración Provisional o Definitiva de Impuestos Federales
IVA mensual
ACTOS O ACTIVIDADES GRAVADOS AL 16%    250,000.00
IVA TRASLADADO    40,000.00
IVA ACREDITABLE    25,000.00
OTRO CONCEPTO FISCAL IDENTIFICADO    1,500.00
CANTIDAD A PAGAR    15,000.00
TXT), 'declaracion', 'iva', 'pdftotext');
        $porClave = collect($conceptos)->keyBy('clave');

        $this->assertSame('250000.00', $porClave['actos_gravados_16']['valor_normalizado']);
        $this->assertSame('40000.00', $porClave['iva_trasladado']['valor_normalizado']);
        $this->assertSame('15000.00', $porClave['cantidad_a_pagar']['valor_normalizado']);
        $this->assertTrue(collect($conceptos)->contains(fn (array $concepto) => $concepto['es_adicional'] && $concepto['nombre'] === 'OTRO CONCEPTO FISCAL IDENTIFICADO'));
    }

    public function test_acuse_extrae_pago_explicito_y_linea_de_captura(): void
    {
        $paginas = $this->paginas(<<<TXT
ACUSE DE RECIBO
ISR personas morales
A cargo:    10,000
Fecha del pago realizado con anterioridad:    16/02/2026
Monto pagado con anterioridad:    10,000
Pagos identificados por el Servicio de Declaraciones
0426 7JW2    123456789012    BBVA BANCOMER    20/10/2026
2000 5134 1428
Cantidad a cargo:    0
Cantidad a pagar:    0
TXT);
        $conceptos = $this->extractor->extraer($paginas, 'acuse_recibo', 'pagos_provisionales_isr', 'pdftotext');
        $linea = $this->extractor->extraerLineaCaptura($paginas);

        $this->assertSame('10000', collect($conceptos)->firstWhere('clave', 'monto_pagado_con_anterioridad')['valor_normalizado']);
        $this->assertSame('04267JW2200051341428', $linea['valor_normalizado']);
    }

    private function paginas(string $texto): array
    {
        return [['pagina' => 1, 'texto' => $texto, 'confianza' => null]];
    }
}

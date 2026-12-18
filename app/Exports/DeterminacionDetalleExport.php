<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use App\Helpers\ComplementoPagoMapper;
use App\Helpers\EmitidaMapper;
use App\Services\DeterminacionImpuestosService;

/**
 * Detalle de los documentos que alimentan cada cédula del módulo
 * "Determinación de Impuestos", una hoja por tab. Cada hoja cierra con una fila
 * de totales que debe cuadrar con el dashboard, para auditar cobertura al 100%.
 */
class DeterminacionDetalleExport implements WithMultipleSheets
{
    public function __construct(
        private array $detalle,
        private string $etiqueta,
        private ?array $resumenDatos = null,
        private ?string $nombreMes = null,
        private array $encabezado = []  // ver DeterminacionResumenSheet::encabezado()
    ) {}

    /** Config por hoja: título, color, encabezados, claves y columnas numéricas a totalizar. */
    private function config(): array
    {
        return [
            'isr' => [
                'titulo'  => 'Ingresos ISR',
                'color'   => 'FF0D3B8E',
                // Columnas del Reporte Emitidas ya presentes en esta hoja (no duplicar).
                'omitirRep' => ['#', 'Categoria', 'Folio Fiscal', 'Fecha Factura', 'SerieFolio', 'Receptor', 'Receptor RFC', 'Subtotal', 'IVA', 'Total'],
                'headings'=> ['Categoría', 'UUID', 'Fecha', 'Serie-Folio', 'RFC Receptor', 'Nombre Receptor', 'Subtotal', 'ISAN', 'IVA', 'Total'],
                'claves'  => ['categoria', 'uuid', 'fecha', 'serie_folio', 'rfc_receptor', 'nombre_receptor', 'subtotal', 'isan', 'iva', 'total'],
                'num'     => ['subtotal', 'isan', 'iva', 'total'],
                'bloques' => [[
                    'grupo'    => 'categoria',
                    // Columnas de verificación fijas: todas las categorías ISR, en orden y
                    // siempre presentes (vacías si el mes no tuvo ese movimiento), para que
                    // el reporte tenga las mismas columnas mes con mes.
                    'grupos'   => DeterminacionImpuestosService::CATEGORIAS_ISR,
                    'metricas' => ['subtotal' => 'Subtotal sin ISAN', 'isan' => 'ISAN', 'iva' => 'IVA', 'total' => 'Total'],
                ]],
            ],
            'cancelaciones' => [
                'titulo'  => 'Cancelaciones',
                'color'   => 'FF842029',
                'omitirRep' => ['#', 'Categoria', 'Folio Fiscal', 'Fecha Factura', 'SerieFolio', 'F.Cancel', 'Receptor', 'Receptor RFC', 'Subtotal', 'IVA', 'Total'],
                'headings'=> ['Categoría', 'Origen', 'UUID', 'Fecha Emisión', 'Fecha Cancelación', 'Serie-Folio', 'RFC Receptor', 'Nombre Receptor', 'Subtotal', 'IVA', 'Total'],
                'claves'  => ['categoria', 'origen', 'uuid', 'fecha_emision', 'fecha_cancelacion', 'serie_folio', 'rfc_receptor', 'nombre_receptor', 'subtotal', 'iva', 'total'],
                'num'     => ['subtotal', 'iva', 'total'],
                'bloques' => [[
                    // Categoría × origen; "Anteriores" agrupa ejercicio + periodo anterior (como el resumen).
                    'grupoFn'  => fn(array $r) => ($r['categoria'] ?? '') . ' — ' . (($r['origen'] ?? '') === 'Mismo periodo' ? 'Mismo periodo' : 'Anteriores'),
                    'metricas' => ['subtotal' => 'Subtotal', 'iva' => 'IVA', 'total' => 'Total'],
                ]],
            ],
            'trasladado' => [
                'titulo'  => 'Flujo IVA Trasladado',
                'color'   => 'FF155724',
                'omitirRep' => ['#', 'Folio Fiscal', 'Fecha Factura', 'SerieFolio', 'IVA', 'ISR Ret', 'Total'],
                // Las filas de Complemento de Pagos llevan además las columnas del
                // reporte de Complementos de Pago (el resto de renglones van en blanco).
                'repPagos'  => true,
                'headings'=> ['Renglón', 'UUID', 'Fecha', 'Fecha de Pago', 'Serie-Folio', 'Contraparte RFC', 'Base de IVA', 'IVA', 'Retención ISR', 'Total'],
                'claves'  => ['renglon', 'uuid', 'fecha', 'fecha_pago', 'serie_folio', 'contraparte', 'base', 'iva', 'ret_isr', 'total'],
                'num'     => ['base', 'iva', 'ret_isr', 'total'],
                'bloques' => [[
                    'grupo'    => 'renglon',
                    'metricas' => ['base' => 'Base de IVA', 'iva' => 'IVA', 'ret_isr' => 'Retención ISR', 'total' => 'Total'],
                ]],
            ],
            'acreditable' => [
                'titulo'  => 'Flujo IVA Acreditable',
                'color'   => 'FF0C5460',
                'omitirRep' => ['#', 'Folio Fiscal', 'Fecha Factura', 'SerieFolio', 'IVA', 'ISR Ret', 'Total'],
                'repPagos'  => true,
                'headings'=> ['Renglón', 'UUID', 'Fecha', 'Fecha de Pago', 'Serie-Folio', 'Contraparte RFC', 'Base de IVA', 'IVA', 'Retención ISR', 'Total'],
                'claves'  => ['renglon', 'uuid', 'fecha', 'fecha_pago', 'serie_folio', 'contraparte', 'base', 'iva', 'ret_isr', 'total'],
                'num'     => ['base', 'iva', 'ret_isr', 'total'],
                'bloques' => [[
                    'grupo'    => 'renglon',
                    'metricas' => ['base' => 'Base de IVA', 'iva' => 'IVA', 'ret_isr' => 'Retención ISR', 'total' => 'Total'],
                ]],
            ],
            'deducciones' => [
                'titulo'  => 'Deducciones',
                'color'   => 'FF533F03',
                'omitirRep' => ['#', 'Folio Fiscal', 'Fecha Factura', 'Uso', 'Metodo', 'Emisor', 'Emisor RFC', 'ISR Ret', 'IVA Ret', 'Total'],
                'headings'=> ['Uso CFDI', 'Método', 'Factor', 'UUID', 'Fecha', 'RFC Emisor', 'Nombre Emisor', 'Tasa 0%', 'Exentos', 'Base 16%', 'IVA 16%', 'Ret. ISR', 'Ret. IVA', 'Total'],
                'claves'  => ['uso_cfdi', 'metodo', 'factor', 'uuid', 'fecha', 'rfc_emisor', 'nombre_emisor', 'tasa0', 'exento', 'base16', 'iva16', 'ret_isr', 'ret_iva', 'total'],
                'num'     => ['tasa0', 'exento', 'base16', 'iva16', 'ret_isr', 'ret_iva', 'total'],
                'bloques' => [[
                    'grupo'    => 'uso_cfdi',
                    'metricas' => ['tasa0' => 'Tasa 0%', 'exento' => 'Exentos', 'base16' => 'Base 16%', 'iva16' => 'IVA 16%', 'ret_isr' => 'Ret. ISR', 'ret_iva' => 'Ret. IVA', 'total' => 'Total'],
                ]],
            ],
            'retenciones' => [
                'titulo'  => 'Retenciones',
                'color'   => 'FF3D0C8C',
                'omitirRep' => ['#', 'R.Fiscal Emisor', 'Folio Fiscal', 'Fecha Factura', 'Emisor', 'Emisor RFC', 'ISR Ret', 'IVA Ret'],
                // Dos tablas, como las columnas de la cédula: Facturas PUE (por fecha
                // de emisión) y, debajo, los Complementos de Pago considerados (por
                // fecha de pago). Cierra con un total general que cuadra con la cédula.
                'filtroFilas'   => fn(array $r) => ($r['origen'] ?? '') !== 'Complemento de Pagos',
                'etiquetaTotal' => 'TOTAL FACTURAS PUE',
                'headings'=> ['Régimen', 'Concepto IVA', 'UUID', 'Fecha', 'RFC Emisor', 'Nombre Emisor', 'Base', 'Ret. ISR', 'Ret. IVA'],
                'claves'  => ['regimen', 'concepto_iva', 'uuid', 'fecha', 'rfc_emisor', 'nombre_emisor', 'base', 'ret_isr', 'ret_iva'],
                'num'     => ['base', 'ret_isr', 'ret_iva'],
                'segunda' => [
                    // UUID/Fecha/Total son de la factura pagada; Factor = ImpPagado / Total
                    // de la factura, y Base y retenciones son las de la factura × Factor.
                    'titulo'        => 'Complementos de Pago considerados para Retenciones (por fecha de pago; Base y retenciones = factura × ImpPagado / Total)',
                    'filtroFilas'   => fn(array $r) => ($r['origen'] ?? '') === 'Complemento de Pagos',
                    'etiquetaTotal' => 'TOTAL COMPLEMENTOS DE PAGO',
                    'repPagos'      => true,
                    'headings'      => ['UUID REP', 'Fecha de Pago', 'Régimen', 'Concepto IVA', 'UUID Factura', 'Fecha Factura', 'RFC Emisor', 'Nombre Emisor', 'Total Factura', 'Imp. Pagado', 'Factor Pagado', 'Base', 'Ret. ISR', 'Ret. IVA'],
                    'claves'        => ['uuid_rep', 'fecha_pago', 'regimen', 'concepto_iva', 'uuid', 'fecha', 'rfc_emisor', 'nombre_emisor', 'total_factura', 'imp_pagado', 'factor', 'base', 'ret_isr', 'ret_iva'],
                    'num'           => ['imp_pagado', 'base', 'ret_isr', 'ret_iva'],
                ],
                'granTotal' => ['etiqueta' => 'TOTAL RETENCIONES (Facturas PUE + Complementos de Pago)', 'num' => ['base', 'ret_isr', 'ret_iva']],
                'bloques' => [
                    [   // Retenciones de ISR: por régimen (solo filas con retención de ISR).
                        'grupo'    => 'regimen',
                        'prefijo'  => 'ISR · ',
                        'filtro'   => fn(array $r) => (float) ($r['ret_isr'] ?? 0) > 0,
                        'metricas' => ['base' => 'Base', 'ret_isr' => 'Ret. ISR'],
                    ],
                    [   // Retenciones de IVA: por concepto (solo filas con retención de IVA).
                        'grupo'    => 'concepto_iva',
                        'prefijo'  => 'IVA · ',
                        'filtro'   => fn(array $r) => (float) ($r['ret_iva'] ?? 0) > 0,
                        'metricas' => ['base' => 'Base', 'ret_iva' => 'Ret. IVA'],
                    ],
                ],
            ],
        ];
    }

    public function sheets(): array
    {
        $sheets = [];
        // Primera hoja: el mismo resumen (tablas + leyendas) que el PDF/botón Excel.
        if ($this->resumenDatos !== null) {
            $sheets[] = new \App\Exports\Sheets\DeterminacionResumenSheet($this->resumenDatos, $this->nombreMes ?? $this->etiqueta, $this->encabezado);
        }
        foreach ($this->config() as $key => $cfg) {
            $sheets[] = $this->hoja($cfg, $this->detalle[$key] ?? []);
        }
        return $sheets;
    }

    private function hoja(array $cfg, array $filas): object
    {
        // Columnas del Reporte Emitidas/Recibidas (clave '_rep' de cada fila), omitiendo
        // las que ya existen en la hoja para no duplicarlas. Van entre las columnas base
        // y las de verificación.
        $omitir     = array_flip($cfg['omitirRep'] ?? []);
        $repHeadings = [];  // encabezados a mostrar
        $repIdx      = [];  // índices (en EmitidaMapper::headings) que se conservan
        foreach (EmitidaMapper::headings() as $i => $h) {
            if (!isset($omitir[$h])) { $repIdx[] = $i; $repHeadings[] = $h; }
        }

        // Columnas de verificación: por cada bloque, cada valor de grupo (fila del
        // resumen) y cada métrica, una columna "<grupo> _ <métrica>" que aísla la
        // contribución de cada documento a esa celda; su total cuadra con la celda
        // del tab. Un bloque puede agrupar por una función y filtrar qué filas entran
        // (p. ej. Retenciones: régimen para ISR / concepto para IVA). Se calculan con
        // todas las filas de la hoja para que, si hay dos tablas, compartan columnas.
        $verif = [];         // [i => ['grupoFn'=>fn, 'filtro'=>fn, 'valor'=>v, 'metrica'=>clave]]
        $verifHeadings = [];
        foreach ($cfg['bloques'] ?? [] as $bloque) {
            $grupoFn = $bloque['grupoFn'] ?? (fn(array $r) => (string) ($r[$bloque['grupo']] ?? ''));
            $filtro  = $bloque['filtro']  ?? (fn(array $r) => true);
            $prefijo = $bloque['prefijo'] ?? '';

            // Se parte de la lista fija del bloque (si la hay) para tener columnas
            // estables entre meses; luego se agregan grupos presentes en los datos
            // que no estuvieran en la lista, para no perder ninguno.
            $grupos = array_values($bloque['grupos'] ?? []);
            foreach ($filas as $fila) {
                if (!$filtro($fila)) continue;
                $g = (string) $grupoFn($fila);
                if ($g !== '' && !in_array($g, $grupos, true)) $grupos[] = $g;
            }
            foreach ($grupos as $g) {
                foreach ($bloque['metricas'] as $mClave => $mLabel) {
                    $verif[] = ['grupoFn' => $grupoFn, 'filtro' => $filtro, 'valor' => $g, 'metrica' => $mClave];
                    $verifHeadings[] = $prefijo . $g . ' _ ' . $mLabel;
                }
            }
        }

        // Tablas de la hoja: la principal y, opcionalmente, una segunda debajo con sus
        // propios encabezados (p. ej. Retenciones: Facturas PUE / Complementos de Pago).
        // Cada una toma sus filas con 'filtroFilas' y cierra con su fila de totales.
        $tablas = [$cfg];
        if (isset($cfg['segunda'])) $tablas[] = $cfg['segunda'];

        $headings  = [];
        $data      = [];
        $estilos   = [];   // [numero de fila => 'titulo'|'encabezado'|'total'|'granTotal']
        $granNum   = array_fill_keys($cfg['granTotal']['num'] ?? [], 0.0);
        $granVerif = array_fill(0, count($verif), 0.0);
        $ultimo    = null; // layout de la última tabla (para alinear el total general)

        foreach ($tablas as $n => $t) {
            $claves = $t['claves'];
            $num    = array_flip($t['num']);
            $sub    = isset($t['filtroFilas']) ? array_values(array_filter($filas, $t['filtroFilas'])) : $filas;

            // Columnas del Reporte de Complementos de Pago (clave '_rep_pago'), sólo en
            // las tablas que tienen renglones de REP. Van prefijadas para no chocar con
            // las homónimas del bloque anterior y para que se vea de qué reporte salen.
            $pagoHeadings = [];
            $pagoIdx      = [];
            if (!empty($t['repPagos'])) {
                foreach (ComplementoPagoMapper::headings() as $i => $h) {
                    if ($h === '#') continue;   // duplicaría el consecutivo de la hoja
                    $pagoIdx[]      = $i;
                    $pagoHeadings[] = 'REP · ' . $h;
                }
            }
            $encabezados = array_merge($t['headings'], $repHeadings, $pagoHeadings, $verifHeadings);

            if ($n === 0) {
                $headings = $encabezados;   // fila 1 (WithHeadings)
            } else {
                $data[] = [''];             // separador (un arreglo vacío no genera fila y desfasaría los estilos)
                if (!empty($t['titulo'])) {
                    $data[] = [$t['titulo']];
                    $estilos[count($data) + 1] = 'titulo';
                }
                $data[] = $encabezados;
                $estilos[count($data) + 1] = 'encabezado';
            }

            // Filas de datos + acumulado de totales base y de verificación.
            $totales  = array_fill_keys($t['num'], 0.0);
            $verifTot = array_fill(0, count($verif), 0.0);
            foreach ($sub as $fila) {
                $linea = [];
                foreach ($claves as $c) {
                    $val = $fila[$c] ?? '';
                    if (isset($num[$c])) $totales[$c] += (float) $val;
                    $linea[] = $val;
                }
                // Columnas del reporte (mismo orden que EmitidaMapper::headings, filtrado).
                $rep = $fila['_rep'] ?? [];
                foreach ($repIdx as $ri) {
                    $linea[] = $rep[$ri] ?? '';
                }
                // Columnas del reporte de pagos: sólo las llenan las filas de REP.
                $repPago = $fila['_rep_pago'] ?? [];
                foreach ($pagoIdx as $pi) {
                    $linea[] = $repPago[$pi] ?? '';
                }
                foreach ($verif as $i => $v) {
                    if (($v['filtro'])($fila) && (string) ($v['grupoFn'])($fila) === $v['valor']) {
                        $monto = (float) ($fila[$v['metrica']] ?? 0);
                        $verifTot[$i] += $monto;
                        $linea[] = $monto;
                    } else {
                        $linea[] = '';
                    }
                }
                $data[] = $linea;
            }

            // Fila de totales (base + reporte en blanco + verificación).
            $data[] = $this->lineaTotal(
                ($t['etiquetaTotal'] ?? 'TOTAL') . ' (' . count($sub) . ' docs)',
                $claves, $totales, count($repIdx) + count($pagoIdx), $verifTot
            );
            $estilos[count($data) + 1] = 'total';

            foreach ($granNum as $c => $_) $granNum[$c] += $totales[$c] ?? 0.0;
            foreach ($verifTot as $i => $v) $granVerif[$i] += $v;
            $ultimo = ['claves' => $claves, 'blancos' => count($repIdx) + count($pagoIdx)];
        }

        // Total general de todas las tablas, alineado con las columnas de la última.
        if (count($tablas) > 1 && isset($cfg['granTotal'])) {
            $data[] = [''];
            $data[] = $this->lineaTotal($cfg['granTotal']['etiqueta'], $ultimo['claves'], $granNum, $ultimo['blancos'], $granVerif);
            $estilos[count($data) + 1] = 'granTotal';
        }

        // El título de la segunda tabla se combina sobre sus columnas base (así no
        // ensancha la columna A con ShouldAutoSize, que ignora celdas combinadas).
        $anchoTitulo = isset($cfg['segunda']) ? count($cfg['segunda']['headings']) : 1;

        return new class($cfg['titulo'], $cfg['color'], $headings, $data, $estilos, $anchoTitulo) implements FromArray, WithTitle, WithHeadings, ShouldAutoSize, WithStyles {
            public function __construct(
                private string $t,
                private string $c,
                private array  $h,
                private array  $d,
                private array  $estilos,
                private int    $anchoTitulo
            ) {}
            public function title(): string   { return substr($this->t, 0, 31); }
            public function headings(): array { return $this->h; }
            public function array(): array    { return $this->d; }
            public function styles(Worksheet $sheet): array {
                $encabezado = [
                    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $this->c]],
                ];
                $out = [1 => $encabezado];
                foreach ($this->estilos as $fila => $tipo) {
                    $out[$fila] = match ($tipo) {
                        'encabezado' => $encabezado,
                        'titulo'     => ['font' => ['bold' => true, 'size' => 12, 'color' => ['argb' => $this->c]]],
                        'granTotal'  => [
                            'font' => ['bold' => true],
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE2E3E5']],
                        ],
                        default      => ['font' => ['bold' => true]],
                    };
                    if ($tipo === 'titulo' && $this->anchoTitulo > 1) {
                        $sheet->mergeCells('A' . $fila . ':' . Coordinate::stringFromColumnIndex($this->anchoTitulo) . $fila);
                    }
                }
                return $out;
            }
        };
    }

    /**
     * Fila de totales: etiqueta en la primera columna, suma en las columnas
     * numéricas presentes en $totales, celdas en blanco para las columnas del
     * reporte (informativas por fila) y los totales de verificación al final.
     */
    private function lineaTotal(string $etiqueta, array $claves, array $totales, int $blancos, array $verifTot): array
    {
        $linea = [];
        foreach ($claves as $i => $c) {
            if (array_key_exists($c, $totales)) $linea[] = round($totales[$c], 2);
            elseif ($i === 0)                   $linea[] = $etiqueta;
            else                                $linea[] = '';
        }
        for ($i = 0; $i < $blancos; $i++) $linea[] = '';
        foreach ($verifTot as $t) $linea[] = round($t, 2);
        return $linea;
    }
}

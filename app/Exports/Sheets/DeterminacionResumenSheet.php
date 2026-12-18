<?php

namespace App\Exports\Sheets;

use App\Services\DeterminacionImpuestosService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Hoja "Resumen" que replica en una sola hoja el layout del PDF del dashboard:
 * las 5 cédulas (Ingresos ISR, Cancelaciones, Flujo IVA, Deducciones,
 * Retenciones) con sus tablas y leyendas. Se usa como salida del botón "Excel"
 * y como primera hoja del reporte a detalle.
 */
class DeterminacionResumenSheet implements FromArray, WithTitle, WithStyles, WithColumnWidths
{
    private const MONEY = '"$"#,##0.00';
    private const ULTIMA_COL = 'M';

    // Colores de los encabezados, iguales a las clases contextuales del dashboard
    // (AdminLTE/Bootstrap): bg-dark, bg-primary, bg-info, bg-danger, bg-secondary.
    private const C_DARK      = 'FF343A40';
    private const C_PRIMARY   = 'FF007BFF';
    private const C_INFO      = 'FF17A2B8';
    private const C_DANGER    = 'FFDC3545';
    private const C_SECONDARY = 'FF6C757D';
    private const C_SUCCESS_BG = 'FFC3E6CB'; // fondo verde de las filas table-success

    private array $rows = [];
    private array $titulos = [];   // rn => argb
    private array $subtitulos = []; // rn => argb (subtítulo combinado, fondo blanco)
    private array $headers = [];   // rn => [[c0, c1, argb], ...] segmentos de color
    private array $totales = [];    // rn => [ultimaCol, fillArgb]
    private array $rojos = [];      // rn => ultimaCol (texto en rojo)
    private array $celdasRojas = []; // celdas con fondo rojo (["D56", ...])
    private array $leyendas = [];   // rn
    private array $moneyRanges = []; // ["C4:G9", ...]
    private array $merges = [];     // ["B5:G5", ...]
    private string $lastCol = self::ULTIMA_COL; // última columna con datos de la sección actual

    /**
     * @param array $encabezado Datos de la tabla de encabezado (los mismos del PDF),
     *                          ver encabezado(): empresa, generado_por, fecha_calculo, generado_en.
     */
    public function __construct(private array $datos, private string $nombreMes, private array $encabezado = [])
    {
        $this->construir();
    }

    /**
     * Arma los datos de la tabla de encabezado igual que el PDF: empresa, quién
     * genera el archivo, cuándo se calculó (y por quién) y cuándo se generó.
     */
    public static function encabezado(?string $razonSocial, $usuario, $calculo, $generadoEn): array
    {
        // Nombre + primer apellido (paterno), como en el PDF.
        $nombre = fn($u) => $u ? (trim(($u->name ?? '') . ' ' . ($u->apellido_paterno ?? '')) ?: 'N/D') : 'N/D';

        $fechaCalculo = optional($calculo?->calculado_at ?? $calculo?->created_at)->format('d/m/Y H:i') ?: 'N/D';
        if ($calculo?->user) {
            $fechaCalculo .= ' (por ' . $nombre($calculo->user) . ')';
        }

        return [
            'empresa'       => $razonSocial ?: 'N/D',
            'generado_por'  => $nombre($usuario) . (!empty($usuario?->email) ? ' <' . $usuario->email . '>' : ''),
            'fecha_calculo' => $fechaCalculo,
            'generado_en'   => $generadoEn->format('d/m/Y H:i:s'),
        ];
    }

    public function title(): string { return 'Resumen'; }

    public function array(): array { return $this->rows; }

    public function columnWidths(): array
    {
        return ['A' => 46, 'B' => 15, 'C' => 15, 'D' => 15, 'E' => 15, 'F' => 15,
                'G' => 15, 'H' => 15, 'I' => 15, 'J' => 15, 'K' => 15, 'L' => 15, 'M' => 15];
    }

    public function styles(Worksheet $sheet): array
    {
        $map = [];
        foreach ($this->titulos as $rn => $argb) {
            $map["A{$rn}"] = ['font' => ['bold' => true, 'size' => 14, 'color' => ['argb' => $argb]]];
        }
        foreach ($this->subtitulos as $rn => $argb) {
            $map["A{$rn}"] = [
                'font' => ['bold' => true, 'size' => 13, 'color' => ['argb' => $argb]],
                'alignment' => ['horizontal' => 'center', 'vertical' => 'center'],
            ];
        }
        foreach ($this->headers as $rn => $segmentos) {
            foreach ($segmentos as [$c0, $c1, $argb]) {
                $map["{$c0}{$rn}:{$c1}{$rn}"] = [
                    'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $argb]],
                    'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrapText' => true],
                ];
            }
        }
        foreach ($this->totales as $rn => [$last, $fill]) {
            $map["A{$rn}:{$last}{$rn}"] = [
                'font' => ['bold' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $fill]],
            ];
        }
        foreach ($this->rojos as $rn => $last) {
            $map["A{$rn}:{$last}{$rn}"] = ['font' => ['color' => ['argb' => self::C_DANGER]]];
        }
        foreach ($this->celdasRojas as $cell) {
            $map[$cell] = [
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::C_DANGER]],
            ];
        }
        foreach ($this->merges as $range) {
            $sheet->mergeCells($range);
        }
        foreach ($this->leyendas as $rn) {
            $map["A{$rn}"] = ['font' => ['italic' => true, 'size' => 8, 'color' => ['argb' => 'FF6C757D']]];
        }
        foreach ($this->moneyRanges as $range) {
            $map[$range] = ['numberFormat' => ['formatCode' => self::MONEY]];
        }
        // Tabla de encabezado (filas 2-3): etiquetas con fondo gris, bordes y texto ajustado.
        $map['A2:M3'] = [
            'alignment' => ['vertical' => 'center', 'wrapText' => true],
            'borders'   => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['argb' => 'FFADB5BD']]],
        ];
        foreach (['A2', 'A3', 'F2', 'F3', 'J2', 'J3'] as $cell) {
            $map[$cell] = [
                'font' => ['bold' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF1F3F5']],
            ];
        }
        // Título principal del documento.
        $map['A1'] = ['font' => ['bold' => true, 'size' => 16, 'color' => ['argb' => 'FF0D3B8E']]];
        return $map;
    }

    // ── Helpers de construcción ───────────────────────────────────────────
    private function rn(): int { return count($this->rows); }
    // Fila separadora. Lleva un espacio (no un arreglo vacío) porque el escritor
    // descarta las filas totalmente vacías, lo que descuadraría los rangos de estilo.
    private function push(array $c = [' ']): int { $this->rows[] = $c; return $this->rn(); }
    private function titulo(string $t, string $argb): void { $this->titulos[$this->push([$t])] = $argb; }
    /** Subtítulo de una tabla: fila combinada A..lastCol, centrada, fondo blanco, texto grande. */
    private function subtitulo(string $t, string $argb): void
    {
        $rn = $this->push([$t]);
        $this->subtitulos[$rn] = $argb;
        $this->merge("A{$rn}:{$this->lastCol}{$rn}");
    }
    /**
     * @param string|array $color Un color (string ARGB) para toda la fila A..lastCol,
     *                            o una lista de segmentos [[c0, c1, argb], ...].
     */
    private function header(array $c, $color): int
    {
        $rn = $this->push($c);
        $this->headers[$rn] = is_string($color) ? [['A', $this->lastCol, $color]] : $color;
        return $rn;
    }
    private function total(array $c, string $fill = 'FFE9ECEF'): void { $this->totales[$this->push($c)] = [$this->lastCol, $fill]; }
    private function rojo(array $c): void { $this->rojos[$this->push($c)] = $this->lastCol; }
    private function leyenda(string $t): void { $this->leyendas[] = $this->push([$t]); }
    private function merge(string $range): void { $this->merges[] = $range; }
    private function money(array $cols, int $ini, int $fin): void
    {
        foreach ($cols as $col) $this->moneyRanges[] = "{$col}{$ini}:{$col}{$fin}";
    }

    private function construir(): void
    {
        $ej = $this->datos['ejercicio'] ?? '';
        $this->push(['Determinación de Impuestos']);
        $this->tablaEncabezado($ej);
        $this->push();

        $this->seccionIsr($ej);
        $this->push();
        $this->seccionCancelaciones($ej);
        $this->push();
        $this->seccionFlujoIva($ej);
        $this->push();
        $this->seccionDeducciones($ej);
        $this->push();
        $this->seccionRetenciones($ej);
    }

    /**
     * Tabla de encabezado (filas 2-3), mismo contenido que la del PDF:
     *   Empresa | RFC | Periodo
     *   Generado por | Fecha de cálculo | Fecha de generación
     * Cada etiqueta/valor ocupa A | B:E, F:G | H:I, J:K | L:M.
     */
    private function tablaEncabezado($ej): void
    {
        $e = $this->encabezado;
        $filas = [
            ['Empresa', $e['empresa'] ?? 'N/D', 'RFC', $this->datos['rfc'] ?? 'N/D', 'Periodo', trim($this->nombreMes . ' ' . $ej)],
            ['Generado por', $e['generado_por'] ?? 'N/D', 'Fecha de cálculo', $e['fecha_calculo'] ?? 'N/D', 'Fecha de generación', $e['generado_en'] ?? 'N/D'],
        ];
        foreach ($filas as [$l1, $v1, $l2, $v2, $l3, $v3]) {
            $rn = $this->push([$l1, $v1, '', '', '', $l2, '', $v2, '', $l3, '', $v3, '']);
            foreach (['B%d:E%d', 'F%d:G%d', 'H%d:I%d', 'J%d:K%d', 'L%d:M%d'] as $r) {
                $this->merge(sprintf($r, $rn, $rn));
            }
        }
    }

    // ── 1. Ingresos para ISR ──────────────────────────────────────────────
    private function seccionIsr($ej): void
    {
        $isr  = $this->datos['ingresos_isr'];
        $mes  = $isr['mes'];
        $acum = $isr['acumulado'];

        $this->lastCol = 'M';
        $seg = [['A', 'A', self::C_DARK], ['B', 'G', self::C_PRIMARY], ['H', 'M', self::C_INFO]];
        $this->titulo('1. Ingresos para ISR', 'FF0D3B8E');
        $g = $this->header(['Categoría', 'Vigentes del mes (' . $this->nombreMes . ')', '', '', '', '', '',
                       'Acumulado (Enero → ' . $this->nombreMes . ')'], $seg);
        $this->merge("B{$g}:G{$g}");
        $this->merge("H{$g}:M{$g}");
        $sub = $this->header(['', '#', 'Subtotal sin ISAN', 'ISAN', 'Subtotal + ISAN', 'IVA', 'Total',
                       '#', 'Subtotal sin ISAN', 'ISAN', 'Subtotal + ISAN', 'IVA', 'Total'], $seg);
        $this->merge("A{$g}:A{$sub}");

        $ini = $this->rn() + 1;
        foreach (DeterminacionImpuestosService::CATEGORIAS_ISR as $cat) {
            if (in_array($cat, ['Aplicacion de Anticipo', 'Notas de Credito'], true)) continue;
            $m = $mes['categorias'][$cat];
            $a = $acum['categorias'][$cat];
            $this->push([$cat, $m['num'], $m['subtotal'], $m['isan'], $m['subtotal_isan'], $m['iva'], $m['total'],
                               $a['num'], $a['subtotal'], $a['isan'], $a['subtotal_isan'], $a['iva'], $a['total']]);
        }
        $this->total($this->par('(=) Total Ingresos del periodo', $mes['total_ingresos'], $acum['total_ingresos']));
        $this->push($this->par('(-) Aplicación de Anticipo', $mes['aplic_anticipo'], $acum['aplic_anticipo']));
        $this->push(['(-) ISAN', '', '', $mes['isan_total'], '', '', '', '', '', $acum['isan_total'], '', '', '']);
        $this->total($this->par('(=) Total ingresos acumulables', $mes['acumulable'], $acum['acumulable'], false), self::C_SUCCESS_BG);
        $this->rojo($this->par('Notas de Crédito', $mes['notas_credito'], $acum['notas_credito']));
        $fin = $this->rn();

        // Money en C:G (mes) e I:M (acumulado); B y H son conteos.
        $this->money(['C', 'D', 'E', 'F', 'G', 'I', 'J', 'K', 'L', 'M'], $ini, $fin);
    }

    private function par(string $label, array $m, array $a, bool $conNum = true): array
    {
        return [$label,
            $conNum ? ($m['num'] ?? '') : '', $m['subtotal'] ?? '', $m['isan'] ?? '', $m['subtotal_isan'] ?? '', $m['iva'] ?? '', $m['total'] ?? '',
            $conNum ? ($a['num'] ?? '') : '', $a['subtotal'] ?? '', $a['isan'] ?? '', $a['subtotal_isan'] ?? '', $a['iva'] ?? '', $a['total'] ?? ''];
    }

    // ── 2. Cancelaciones ──────────────────────────────────────────────────
    private function seccionCancelaciones($ej): void
    {
        $this->lastCol = 'J';
        $seg = [['A', 'A', self::C_DARK], ['B', 'F', self::C_DANGER], ['G', 'J', self::C_SECONDARY]];
        $this->titulo('2. Cancelaciones', 'FF842029');
        $g = $this->header(['Categoría', 'Emitidas en ejercicios / periodos anteriores', '', '', '', '',
                       'Mismo periodo de emisión'], $seg);
        $this->merge("B{$g}:F{$g}");
        $this->merge("G{$g}:J{$g}");
        $sub = $this->header(['', 'Ejerc. ant.', 'Periodos ant.', 'Subtotal', 'IVA', 'Total',
                       '#', 'Subtotal', 'IVA', 'Total'], $seg);
        $this->merge("A{$g}:A{$sub}");
        $ini = $this->rn() + 1;
        foreach ($this->datos['cancelaciones'] as $cat => $d) {
            $this->push([$cat, $d['ej_ant_num'], $d['per_ant_num'], $d['ant_subtotal'], $d['ant_iva'], $d['ant_total'],
                               $d['mismo_num'], $d['mismo_subtotal'], $d['mismo_iva'], $d['mismo_total']]);
        }
        $fin = $this->rn();
        $this->money(['D', 'E', 'F', 'H', 'I', 'J'], $ini, $fin);
        $this->leyenda('CFDI cancelados durante ' . $this->nombreMes . ' ' . $ej . ', según su fecha de emisión.');
    }

    // ── 3. Flujo para IVA ─────────────────────────────────────────────────
    private function seccionFlujoIva($ej): void
    {
        $this->lastCol = 'F';
        $this->titulo('3. Flujo para IVA', 'FF155724');
        $t = $this->datos['flujo_iva']['trasladado'];
        $a = $this->datos['flujo_iva']['acreditable'];

        foreach ([['IVA Trasladado', $t, false], ['IVA Acreditable', $a, true]] as [$titulo, $c, $esAcred]) {
            $colorTabla = $esAcred ? self::C_INFO : self::C_PRIMARY;
            $this->subtitulo($titulo, $colorTabla);
            $this->header(['Concepto', 'Costo de seminuevos', 'Base de IVA', 'IVA', 'Retención de ISR', 'Total'], $colorTabla);
            $ini = $this->rn() + 1;
            $fila = fn(string $l, array $x) => [$l, '—', $x['base'] ?? '', $x['iva'] ?? '', $x['ret_isr'] ?? '', $x['total'] ?? ''];
            $this->push($fila('Factura PUE', $c['factura_pue']));
            $this->push($fila('(+) Anticipos PUE', $c['anticipos_pue']));
            $this->push($fila('(+) Complemento de Pagos', $c['comp_pagos']));
            $this->total(['(=) Subtotal', '', $c['subtotal_base'], $c['subtotal_iva'], $c['subtotal_retisr'], $c['subtotal_total']]);
            $this->rojo($fila('(-) Notas de crédito (contra Fact. PUE)', $c['notas_credito']));
            $this->rojo($fila('(-) Aplic. Anticipo (contra Fact. PUE)', $c['aplic_pue']));
            $this->total([$esAcred ? '(=) Total IVA Acreditable' : '(=) Total IVA Trasladado del periodo', '',
                          $c['total_base'], $c['total_iva'], $c['total_retisr'], $c['total_total']]);
            $this->push($fila('Notas de crédito (contra Fact. PPD) — informativo', $c['notas_credito_ppd']));
            $this->push($fila('Aplic. Anticipo (contra Fact. PPD) — informativo', $c['aplic_ppd']));
            if ($esAcred) {
                $this->rojo(['(-) IVA Retenido del periodo pagado', '', '', $a['iva_ret_periodo'], $a['isr_ret_periodo'], '']);
                $this->push(['(+) IVA Retenido pagado de periodos anteriores', '', '', $a['iva_ret_ant'], $a['isr_ret_ant'], '']);
                $this->total(['(=) Total IVA Acreditable del periodo', '', $a['total_periodo_base'], $a['total_periodo_iva'], $a['total_periodo_retisr'], ''], self::C_SUCCESS_BG);
            }
            $fin = $this->rn();
            $this->money(['C', 'D', 'E', 'F'], $ini, $fin);
        }

        $dif   = ($t['total_iva'] ?? 0) - ($a['total_periodo_iva'] ?? 0);
        $this->total(['IVA A CARGO', '', '', max($dif, 0)]);
        $this->celdasRojas[] = 'D' . $this->rn();
        $this->total(['IVA A FAVOR', '', '', max(-$dif, 0)]);
        $this->money(['D'], $this->rn() - 1, $this->rn());
    }

    // ── 4. Deducciones ────────────────────────────────────────────────────
    private function seccionDeducciones($ej): void
    {
        $this->lastCol = 'I';
        $this->titulo('4. Deducciones', 'FF0C5460');
        $this->header(['Uso CFDI', '# Fact.', 'Tasa 0%', 'Exentos', 'Base 16%', 'IVA 16%', 'Ret. ISR', 'Ret. IVA', 'Total'], self::C_PRIMARY);
        $ini = $this->rn() + 1;
        foreach ($this->datos['deducciones'] as $uso => $d) {
            $this->push([$uso . ' — ' . DeterminacionImpuestosService::nombreUsoCfdi((string) $uso),
                         $d['num'], $d['tasa0'], $d['exento'], $d['base16'], $d['iva16'], $d['ret_isr'], $d['ret_iva'], $d['total']]);
        }
        if (empty($this->datos['deducciones'])) $this->push(['Sin facturas recibidas en el periodo.']);
        $fin = $this->rn();
        $this->money(['C', 'D', 'E', 'F', 'G', 'H', 'I'], $ini, $fin);
    }

    // ── 5. Retenciones ────────────────────────────────────────────────────
    private function seccionRetenciones($ej): void
    {
        $suma = function (array $filas, array $campos) {
            $t = array_fill_keys($campos, 0.0);
            foreach ($filas as $f) foreach ($campos as $k) $t[$k] += $f[$k] ?? 0;
            return $t;
        };

        $this->lastCol = 'G';
        $this->titulo('5. Retenciones por flujo', 'FF533F03');

        $this->subtitulo('Retenciones de ISR', self::C_PRIMARY);
        $g = $this->header(['Régimen', 'Base', '', '', 'ISR Retenido'], self::C_PRIMARY);
        $this->merge("B{$g}:D{$g}");
        $this->merge("E{$g}:G{$g}");
        $sub = $this->header(['', 'Facturas PUE', 'Complemento de Pagos', 'Total', 'Facturas PUE', 'Complemento de Pagos', 'Total'], self::C_PRIMARY);
        $this->merge("A{$g}:A{$sub}");
        $ini = $this->rn() + 1;
        foreach ($this->datos['retenciones']['isr'] as $clave => $d) {
            $this->push([$clave . ' — ' . $d['nombre'], $d['base_pue'], $d['base_comp'], $d['base_pue'] + $d['base_comp'],
                         $d['isr_pue'], $d['isr_comp'], $d['isr_pue'] + $d['isr_comp']]);
        }
        $ti = $suma($this->datos['retenciones']['isr'], ['base_pue', 'base_comp', 'isr_pue', 'isr_comp']);
        $this->total(['Total', $ti['base_pue'], $ti['base_comp'], $ti['base_pue'] + $ti['base_comp'],
                      $ti['isr_pue'], $ti['isr_comp'], $ti['isr_pue'] + $ti['isr_comp']]);
        $this->money(['B', 'C', 'D', 'E', 'F', 'G'], $ini, $this->rn());

        $this->push();
        $this->subtitulo('Retenciones de IVA', self::C_INFO);
        $g = $this->header(['Concepto', 'Base', '', '', 'IVA Retenido'], self::C_INFO);
        $this->merge("B{$g}:D{$g}");
        $this->merge("E{$g}:G{$g}");
        $sub = $this->header(['', 'Facturas PUE', 'Complemento de Pagos', 'Total', 'Facturas PUE', 'Complemento de Pagos', 'Total'], self::C_INFO);
        $this->merge("A{$g}:A{$sub}");
        $ini = $this->rn() + 1;
        foreach ($this->datos['retenciones']['iva'] as $concepto => $d) {
            $this->push([$concepto, $d['base_pue'], $d['base_comp'], $d['base_pue'] + $d['base_comp'],
                         $d['iva_pue'], $d['iva_comp'], $d['iva_pue'] + $d['iva_comp']]);
        }
        $tv = $suma($this->datos['retenciones']['iva'], ['base_pue', 'base_comp', 'iva_pue', 'iva_comp']);
        $this->total(['Total', $tv['base_pue'], $tv['base_comp'], $tv['base_pue'] + $tv['base_comp'],
                      $tv['iva_pue'], $tv['iva_comp'], $tv['iva_pue'] + $tv['iva_comp']]);
        $this->money(['B', 'C', 'D', 'E', 'F', 'G'], $ini, $this->rn());

        $this->leyenda('Facturas PUE por fecha de emisión. Complemento de Pagos por fecha de pago; la Base es la base gravada del pago.');
    }
}

<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

// ---------------------------------------------------------------------------
// Export principal (contenedor multi-hoja)
// ---------------------------------------------------------------------------

class RetencionesConsolidadoExport implements WithMultipleSheets
{
    public function __construct(
        private array  $lineas,
        private array  $contraparte,
        private string $rfc,
        private string $fi,
        private string $ff,
        private string $nombreEmpresa
    ) {}

    public function sheets(): array
    {
        return [
            new RetencionesDetalleSheet($this->lineas, $this->rfc, $this->fi, $this->ff),
            new RetencionesContraparteSheet($this->contraparte),
            new RetencionesResumenSheet($this->lineas, $this->nombreEmpresa, $this->rfc, $this->fi, $this->ff),
        ];
    }
}

// ---------------------------------------------------------------------------
// Hoja 1 — Detalle de todas las líneas de retención
// ---------------------------------------------------------------------------

class RetencionesDetalleSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles, WithColumnFormatting
{
    public function __construct(
        private array  $lineas,
        private string $rfc,
        private string $fi,
        private string $ff
    ) {}

    public function title(): string { return 'Detalle Retenciones'; }

    public function headings(): array
    {
        return [
            'UUID',
            'Tipo CFDI',
            'Fuente',
            'Método Pago',
            'Fecha Emisión',
            'Fecha Materialización',
            'Serie-Folio',
            'RFC Emisor',
            'Nombre Emisor',
            'RFC Receptor',
            'Nombre Receptor',
            'RFC Contraparte',
            'Nombre Contraparte',
            'PF/PM',
            'Base Gravable',
            'ISR Retenido',
            'IVA Retenido',
            'Total Retenciones',
            'Moneda',
            'Estado SAT',
            'UUID Factura PPD',
            'Parcialidad',
        ];
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->lineas as $l) {
            $rows[] = [
                strtoupper($l['uuid']),
                $l['tipoCFDI'],
                $l['fuente'],
                $l['metodoPago'],
                $l['fechaEmision'],
                $l['fechaMaterializacion'],
                $l['serie'] ?? '',
                $l['rfcEmisor'],
                $l['nombreEmisor'],
                $l['rfcReceptor'],
                $l['nombreReceptor'],
                $l['rfcContraparte'],
                $l['nombreContraparte'],
                ($l['esPF'] ?? false) ? 'PF' : 'PM',
                (float)$l['baseGravable'],
                (float)$l['isrRet'],
                (float)$l['ivaRet'],
                round((float)$l['isrRet'] + (float)$l['ivaRet'], 2),
                $l['moneda'] ?? 'MXN',
                $l['estadoSat'],
                strtoupper($l['uuidFacturaPPD'] ?? ''),
                $l['parcialidad'] ?? '',
            ];
        }
        return $rows;
    }

    public function columnFormats(): array
    {
        return [
            'O' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'P' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'Q' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'R' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $lastRow = $sheet->getHighestRow();

        // Encabezado
        $sheet->getStyle('A1:V1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'color' => ['rgb' => '1F3864']],
        ]);

        // Colorear por estado SAT (columna T = índice 20, base 1 = col T)
        for ($row = 2; $row <= $lastRow; $row++) {
            $estado = $sheet->getCell('T' . $row)->getValue();
            if (stripos($estado ?? '', 'cancel') !== false) {
                $sheet->getStyle('A' . $row . ':V' . $row)->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'color' => ['rgb' => 'FCE4D6']],
                ]);
            }
        }

        // Colorear por fuente (columna C)
        for ($row = 2; $row <= $lastRow; $row++) {
            $fuente = $sheet->getCell('C' . $row)->getValue();
            if ($fuente === 'PUE') {
                $sheet->getStyle('C' . $row)->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'color' => ['rgb' => 'E2EFDA']],
                ]);
            } elseif ($fuente === 'Complemento de Pago') {
                $sheet->getStyle('C' . $row)->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'color' => ['rgb' => 'DDEBF7']],
                ]);
            }
        }

        // Fila de totales
        if ($lastRow > 1) {
            $totRow = $lastRow + 1;
            $sheet->setCellValue('N' . $totRow, 'TOTALES');
            $sheet->setCellValue('O' . $totRow, "=SUM(O2:O{$lastRow})");
            $sheet->setCellValue('P' . $totRow, "=SUM(P2:P{$lastRow})");
            $sheet->setCellValue('Q' . $totRow, "=SUM(Q2:Q{$lastRow})");
            $sheet->setCellValue('R' . $totRow, "=SUM(R2:R{$lastRow})");
            $sheet->getStyle("N{$totRow}:R{$totRow}")->applyFromArray([
                'font' => ['bold' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'color' => ['rgb' => 'FFF2CC']],
            ]);
        }

        return [];
    }
}

// ---------------------------------------------------------------------------
// Hoja 2 — Agrupado por contraparte
// ---------------------------------------------------------------------------

class RetencionesContraparteSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles, WithColumnFormatting
{
    public function __construct(private array $contraparte) {}

    public function title(): string { return 'Por Contraparte'; }

    public function headings(): array
    {
        return [
            'RFC Contraparte',
            'Nombre',
            'PF/PM',
            'Operaciones',
            'PUE',
            'PPD (Complementos)',
            'Base Gravable',
            'ISR Retenido',
            'IVA Retenido',
            'Total Retenciones',
        ];
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->contraparte as $g) {
            $rows[] = [
                $g['rfc'],
                $g['nombre'],
                ($g['esPF'] ?? false) ? 'PF' : 'PM',
                $g['conteo'],
                $g['conteoPUE'],
                $g['conteoPPD'],
                round($g['baseGravable'], 2),
                round($g['isrRet'],      2),
                round($g['ivaRet'],      2),
                round($g['isrRet'] + $g['ivaRet'], 2),
            ];
        }
        return $rows;
    }

    public function columnFormats(): array
    {
        return [
            'G' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'H' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'I' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'J' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('A1:J1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'color' => ['rgb' => '375623']],
        ]);

        $lastRow = $sheet->getHighestRow();
        if ($lastRow > 1) {
            $totRow = $lastRow + 1;
            $sheet->setCellValue('F' . $totRow, 'TOTALES');
            $sheet->setCellValue('G' . $totRow, "=SUM(G2:G{$lastRow})");
            $sheet->setCellValue('H' . $totRow, "=SUM(H2:H{$lastRow})");
            $sheet->setCellValue('I' . $totRow, "=SUM(I2:I{$lastRow})");
            $sheet->setCellValue('J' . $totRow, "=SUM(J2:J{$lastRow})");
            $sheet->getStyle("F{$totRow}:J{$totRow}")->applyFromArray([
                'font' => ['bold' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'color' => ['rgb' => 'FFF2CC']],
            ]);
        }
        return [];
    }
}

// ---------------------------------------------------------------------------
// Hoja 3 — Resumen ejecutivo
// ---------------------------------------------------------------------------

class RetencionesResumenSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles
{
    public function __construct(
        private array  $lineas,
        private string $nombreEmpresa,
        private string $rfc,
        private string $fi,
        private string $ff
    ) {}

    public function title(): string { return 'Resumen Ejecutivo'; }

    public function headings(): array
    {
        return ['Concepto', 'PUE', 'PPD (Comp. Pago)', 'Total'];
    }

    public function array(): array
    {
        $vigentes  = array_filter($this->lineas, fn($l) => strtolower($l['estadoSat']) !== 'cancelado');
        $pueLines  = array_filter($vigentes, fn($l) => $l['fuente'] === 'PUE');
        $ppdLines  = array_filter($vigentes, fn($l) => $l['fuente'] === 'Complemento de Pago');

        $isrPUE    = round(array_sum(array_column(array_values($pueLines), 'isrRet')), 2);
        $ivaPUE    = round(array_sum(array_column(array_values($pueLines), 'ivaRet')), 2);
        $isrPPD    = round(array_sum(array_column(array_values($ppdLines), 'isrRet')), 2);
        $ivaPPD    = round(array_sum(array_column(array_values($ppdLines), 'ivaRet')), 2);
        $basePUE   = round(array_sum(array_column(array_values($pueLines), 'baseGravable')), 2);
        $basePPD   = round(array_sum(array_column(array_values($ppdLines), 'baseGravable')), 2);

        return [
            ['Empresa',                    $this->nombreEmpresa,   '',                             ''],
            ['RFC',                        $this->rfc,             '',                             ''],
            ['Periodo',                    $this->fi . ' al ' . $this->ff, '',                    ''],
            ['',                           '',                     '',                             ''],
            ['Base Gravable',              $basePUE,               $basePPD,                       round($basePUE + $basePPD, 2)],
            ['ISR Retenido',               $isrPUE,                $isrPPD,                        round($isrPUE + $isrPPD, 2)],
            ['IVA Retenido',               $ivaPUE,                $ivaPPD,                        round($ivaPUE + $ivaPPD, 2)],
            ['Total Retenciones',          round($isrPUE + $ivaPUE, 2), round($isrPPD + $ivaPPD, 2), round($isrPUE + $ivaPUE + $isrPPD + $ivaPPD, 2)],
            ['',                           '',                     '',                             ''],
            ['Líneas con retención PUE',   count($pueLines),       '',                             ''],
            ['Líneas con retención PPD',   '',                     count($ppdLines),               ''],
            ['Total líneas vigentes',      '',                     '',                             count($vigentes)],
            ['Total líneas canceladas',    '',                     '', count(array_filter($this->lineas, fn($l) => strtolower($l['estadoSat']) === 'cancelado'))],
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('A1:D1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'color' => ['rgb' => '7F3F98']],
        ]);
        // Negritas en fila de totales retenciones (fila 8)
        $sheet->getStyle('A8:D8')->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'color' => ['rgb' => 'FFF2CC']],
        ]);
        return [];
    }
}

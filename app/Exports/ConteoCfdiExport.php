<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Conteo de CFDIs por mes: matriz Empresa/RFC × meses + total, con fila de
 * totales. Recibe $meses (YYYY-MM) y $filas (['rfc','razonsocial','meses','total']).
 */
class ConteoCfdiExport implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles
{
    public function __construct(
        private array $meses,
        private array $filas,
        private string $tipo,
        private string $fi,
        private string $ff
    ) {}

    public function title(): string
    {
        return 'CFDIs ' . ucfirst($this->tipo);
    }

    public function headings(): array
    {
        return array_merge(['Empresa', 'RFC'], $this->meses, ['Total', 'Promedio mensual']);
    }

    public function array(): array
    {
        $data = [];
        $totales = array_fill_keys($this->meses, 0);
        $granTotal = 0;
        $n = max(1, count($this->meses));

        foreach ($this->filas as $f) {
            $row = [$f['razonsocial'], $f['rfc']];
            foreach ($this->meses as $m) {
                $row[] = $f['meses'][$m] ?? 0;
                $totales[$m] += $f['meses'][$m] ?? 0;
            }
            $row[] = $f['total'];
            $row[] = round($f['total'] / $n, 1);
            $granTotal += $f['total'];
            $data[] = $row;
        }

        $totalRow = ['TOTAL', ''];
        foreach ($this->meses as $m) {
            $totalRow[] = $totales[$m];
        }
        $totalRow[] = $granTotal;
        $totalRow[] = round($granTotal / $n, 1);
        $data[] = $totalRow;

        return $data;
    }

    public function styles(Worksheet $sheet): array
    {
        $ultima = count($this->array()) + 1; // +1 por el encabezado
        $sheet->getStyle(1)->getFont()->setBold(true);
        $sheet->getStyle($ultima)->getFont()->setBold(true);
        return [];
    }
}

<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;

class AnalisisCategoriaCfdiExport implements FromArray, WithTitle, WithHeadings, ShouldAutoSize
{
    public function __construct(
        private string $categoria,
        private string $rfc,
        private string $fi,
        private string $ff,
        private array  $rows
    ) {}

    public function title(): string
    {
        return mb_substr($this->categoria, 0, 31);
    }

    public function headings(): array
    {
        return [
            'UUID',
            'Fecha',
            'Tipo CFDI',
            'RFC Receptor',
            'Nombre Receptor',
            'Subtotal',
            'IVA',
            'Total',
            'Método de Pago',
            'Forma de Pago',
            'Estado SAT',
        ];
    }

    public function array(): array
    {
        return $this->rows;
    }
}

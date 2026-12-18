<?php

namespace App\Exports;

use App\Helpers\IngresoMapper;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;

class IngresosDetalleSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle
{
    private string $title;
    private array  $rows = [];

    public function __construct($facturas, string $title)
    {
        $this->title = $title;
        $num = 0;
        foreach ($facturas as $doc) {
            $this->rows[] = IngresoMapper::toRow($doc, ++$num);
        }
    }

    public function title(): string
    {
        // Excel sheet names max 31 chars
        return substr($this->title, 0, 31);
    }

    public function headings(): array
    {
        return IngresoMapper::headings();
    }

    public function array(): array
    {
        return $this->rows;
    }
}

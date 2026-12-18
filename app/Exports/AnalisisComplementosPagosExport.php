<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;

class AnalisisComplementosPagosExport implements FromArray, WithTitle, WithHeadings, ShouldAutoSize
{
    public function __construct(
        private string $rfc,
        private string $fi,
        private string $ff,
        private array  $rows
    ) {}

    public function title(): string
    {
        return 'Complementos de Pagos';
    }

    /**
     * Orden canónico de columnas: encabezado => clave de la fila.
     * Es la única fuente de verdad; tanto headings() como array() lo usan,
     * de modo que el orden de los encabezados y el de los datos nunca difieran
     * (las filas son arreglos asociativos y FromArray no respeta el orden de headings).
     */
    private function columnas(): array
    {
        return \App\Helpers\ComplementoPagoMapper::columnas();
    }

    public function headings(): array
    {
        return array_keys($this->columnas());
    }

    public function array(): array
    {
        $claves = array_values($this->columnas());

        return array_map(function (array $row) use ($claves) {
            return array_map(fn($clave) => $row[$clave] ?? '', $claves);
        }, $this->rows);
    }
}

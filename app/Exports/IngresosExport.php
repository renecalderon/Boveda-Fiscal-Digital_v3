<?php

namespace App\Exports;

use App\Helpers\IngresoMapper;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class IngresosExport implements WithMultipleSheets
{
    public function __construct(
        private $facturas,
        private $canceladas,
        private array $totales,
        private array $totalesCanceladas,
        private string $rfc,
        private string $fechaInicial,
        private string $fechaFinal
    ) {}

    public function sheets(): array
    {
        return [
            new IngresosDetalleSheet($this->facturas,  "Periodo {$this->fechaInicial} al {$this->fechaFinal}"),
            new IngresosDetalleSheet($this->canceladas, 'Canceladas en Periodo'),
            new IngresosResumenSheet($this->totales,   $this->totalesCanceladas),
        ];
    }
}

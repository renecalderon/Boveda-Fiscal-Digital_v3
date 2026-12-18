<?php

namespace App\Exports;

use App\Exports\Sheets\DeterminacionResumenSheet;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Exporta el módulo "Determinación de Impuestos" a un Excel de una sola hoja
 * ("Resumen") que replica el layout del PDF del dashboard: las cinco cédulas
 * con sus tablas y leyendas.
 */
class DeterminacionImpuestosExport implements WithMultipleSheets
{
    /** @param array $encabezado Ver DeterminacionResumenSheet::encabezado(). */
    public function __construct(private array $datos, private string $nombreMes, private array $encabezado = []) {}

    public function sheets(): array
    {
        return [new DeterminacionResumenSheet($this->datos, $this->nombreMes, $this->encabezado)];
    }
}

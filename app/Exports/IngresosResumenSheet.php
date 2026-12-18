<?php

namespace App\Exports;

use App\Helpers\IngresoMapper;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;

class IngresosResumenSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle
{
    public function __construct(
        private array $totales,
        private array $totalesCanceladas
    ) {}

    public function title(): string
    {
        return 'Resumen';
    }

    public function headings(): array
    {
        return IngresoMapper::headingsTotales();
    }

    public function array(): array
    {
        $rows = [];
        $rows[] = ['=== TOTALES DEL PERIODO ==='];

        foreach ($this->buildRows($this->totales) as $r) {
            $rows[] = $r;
        }

        $rows[] = [];
        $rows[] = ['=== CANCELADAS EN EL PERIODO (emitidas antes) ==='];

        foreach ($this->buildRows($this->totalesCanceladas) as $r) {
            $rows[] = $r;
        }

        return $rows;
    }

    private function buildRows(array $t): array
    {
        return [
            IngresoMapper::totalesRow('ANTICIPOS',                 0, 0, 0, 0, $t['anticipo']['subtotal'],   $t['anticipo']['iva'],     0,                         $t['anticipo']['descuento'],   $t['anticipo']['total']),
            IngresoMapper::totalesRow('FACTURAS',                   0, 0, 0, 0, $t['factura']['subtotal'],    $t['factura']['iva'],      0,                         $t['factura']['descuento'],    $t['factura']['total']),
            IngresoMapper::totalesRow('INGRESOS NO IDENTIFICADOS',  0, 0, 0, 0, $t['ingreso_no_id']['subtotal'], $t['ingreso_no_id']['iva'], 0,                     $t['ingreso_no_id']['descuento'], $t['ingreso_no_id']['total']),
            IngresoMapper::totalesRow('APLICACION DE ANTICIPO',     0, 0, 0, 0, $t['aplicacion']['subtotal'], $t['aplicacion']['iva'],   0,                         $t['aplicacion']['descuento'], $t['aplicacion']['total']),
            IngresoMapper::totalesRow('COMPLEMENTO DE PAGO',        0, 0, 0, 0, 0,                             0,                         0,                         0,                             $t['pago']['total']),
            IngresoMapper::totalesRow('NOTAS DE CREDITO',           0, 0, 0, 0, $t['nota_credito']['subtotal'], $t['nota_credito']['iva'], 0,                       $t['nota_credito']['descuento'], $t['nota_credito']['total']),
            IngresoMapper::totalesRow('EGRESOS NO IDENTIFICADOS',   0, 0, 0, 0, $t['egreso_no_id']['subtotal'], $t['egreso_no_id']['iva'], 0,                       $t['egreso_no_id']['descuento'], $t['egreso_no_id']['total']),
            IngresoMapper::totalesRow('SUELDOS',                    $t['sueldos']['imss'],      $t['sueldos']['infonavit'],      $t['sueldos']['caja'],      $t['sueldos']['prestamo'],      0, 0, $t['sueldos']['ispt'],      0, 0),
            IngresoMapper::totalesRow('ASIMILADOS',                 $t['asimilados']['imss'],   $t['asimilados']['infonavit'],   $t['asimilados']['caja'],   $t['asimilados']['prestamo'],   0, 0, $t['asimilados']['ispt'],   0, 0),
        ];
    }
}

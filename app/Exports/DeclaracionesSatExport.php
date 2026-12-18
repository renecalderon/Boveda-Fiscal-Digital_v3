<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class DeclaracionesSatExport implements FromArray, WithHeadings, ShouldAutoSize
{
    public function __construct(private Collection $declaraciones, private Collection $empresas)
    {
    }

    public function headings(): array
    {
        return ['Empresa', 'RFC', 'Ejercicio', 'Periodo', 'Tipo de declaración', 'Presentación', 'Fecha de presentación', 'Número de operación', 'Impuestos', 'Importe a cargo', 'Cantidad a pagar', 'Estado de pago', 'Estado de extracción', 'Estado de revisión'];
    }

    public function array(): array
    {
        return $this->declaraciones->map(fn ($declaracion) => [
            $this->empresas[$declaracion->empresa_id]->razonsocial ?? '',
            $declaracion->rfc,
            $declaracion->ejercicio,
            $declaracion->periodo,
            config("declaraciones.tipos_declaracion.{$declaracion->tipo_declaracion}", $declaracion->tipo_declaracion),
            $declaracion->tipo_presentacion,
            $declaracion->fecha_presentacion?->format('Y-m-d H:i:s'),
            $declaracion->numero_operacion,
            collect($declaracion->impuestos ?? [])->pluck('nombre')->implode(', '),
            $declaracion->totales['total_cargo'] ?? null,
            $declaracion->totales['total_pagar'] ?? null,
            $declaracion->estado_pago,
            $declaracion->estado_extraccion,
            $declaracion->estado,
        ])->all();
    }
}

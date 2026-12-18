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
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

// ===========================================================================
// Export principal (contenedor multi-hoja)
// ===========================================================================

class PpdPendientesEmitidasExport implements WithMultipleSheets
{
    public function __construct(
        private array  $facturas,
        private array  $porCliente,
        private array  $porEmpresa,
        private array  $resumenGlobal,
        private string $fi,
        private string $ff,
        private int    $umbralDias
    ) {}

    public function sheets(): array
    {
        return [
            new PpdEmitidasResumenGlobalSheet($this->resumenGlobal, $this->fi, $this->ff, $this->umbralDias),
            new PpdEmitidasRankingClientesSheet($this->porCliente),
            new PpdEmitidasPorEmpresaSheet($this->porEmpresa),
            new PpdEmitidasDetalleFacturasSheet($this->facturas),
        ];
    }
}

// ===========================================================================
// Hoja 1 — Resumen Global
// ===========================================================================

class PpdEmitidasResumenGlobalSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles
{
    public function __construct(
        private array  $resumen,
        private string $fi,
        private string $ff,
        private int    $umbral
    ) {}

    public function title(): string { return 'Resumen Global'; }

    public function headings(): array
    {
        return ['Concepto', 'Valor'];
    }

    public function array(): array
    {
        $r = $this->resumen;
        return [
            ['Periodo Analizado',         $this->fi . ' al ' . $this->ff],
            ['Umbral de Antigüedad (días)', $this->umbral],
            [''],
            ['─── UNIVERSO ───', ''],
            ['Total de Facturas PPD',     $r['total_facturas']],
            ['Empresas Analizadas',        $r['num_empresas']],
            ['Clientes Únicos',            $r['num_clientes']],
            [''],
            ['─── MONTOS ───', ''],
            ['Total Facturado (MXN)',      $r['total_facturado']],
            ['Total Cobrado (MXN)',        $r['total_pagado']],
            ['Total Pendiente (MXN)',      $r['total_pendiente']],
            [''],
            ['─── ESTATUS ───', ''],
            ['Liquidadas',                 $r['liquidados']],
            ['Parcialmente Cobradas',       $r['parciales']],
            ['Pendientes de REP',           $r['pendientes']],
            ['Inconsistentes',             $r['inconsistentes']],
            [''],
            ['─── ALERTAS ───', ''],
            ['Facturas Críticas (>' . $this->umbral . ' días)', $r['criticas']],
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                  'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1B3A5C']]],
        ];
    }
}

// ===========================================================================
// Hoja 2 — Ranking de Clientes
// ===========================================================================

class PpdEmitidasRankingClientesSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles, WithColumnFormatting
{
    public function __construct(private array $clientes) {}

    public function title(): string { return 'Ranking Clientes'; }

    public function headings(): array
    {
        return [
            '#',
            'RFC Cliente',
            'Nombre Cliente',
            'Total Facturas',
            'Pendientes',
            'Parciales',
            'Liquidadas',
            'Monto Facturado',
            'Monto Pendiente',
            'Antigüedad Promedio (días)',
            '0-30 días',
            '31-60 días',
            '61-90 días',
            '+90 días',
            'Empresas que le facturan',
        ];
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->clientes as $i => $c) {
            $rows[] = [
                $i + 1,
                $c['rfc_cliente'],
                $c['nombre_cliente'],
                $c['total_facturas'],
                $c['facturas_pendientes'],
                $c['facturas_parciales'],
                $c['facturas_liquidadas'],
                round($c['monto_facturado'], 2),
                round($c['monto_pendiente'], 2),
                $c['antiguedad_promedio'],
                $c['bucket_0_30'],
                $c['bucket_31_60'],
                $c['bucket_61_90'],
                $c['bucket_90_mas'],
                $c['num_empresas'],
            ];
        }
        return $rows;
    }

    public function columnFormats(): array
    {
        return [
            'H' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'I' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                  'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF6C3483']]],
        ];
    }
}

// ===========================================================================
// Hoja 3 — Por Empresa
// ===========================================================================

class PpdEmitidasPorEmpresaSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles, WithColumnFormatting
{
    public function __construct(private array $empresas) {}

    public function title(): string { return 'Por Empresa'; }

    public function headings(): array
    {
        return [
            'RFC Empresa',
            'Razón Social',
            'Total Facturas',
            'Pendientes',
            'Parciales',
            'Liquidadas',
            'Monto Facturado',
            'Monto Pendiente',
            'Clientes con Pendientes',
        ];
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->empresas as $e) {
            $rows[] = [
                $e['empresa_rfc'],
                $e['empresa_nombre'],
                $e['total_facturas'],
                $e['facturas_pendientes'],
                $e['facturas_parciales'],
                $e['facturas_liquidadas'],
                round($e['monto_facturado'], 2),
                round($e['monto_pendiente'], 2),
                $e['num_clientes'],
            ];
        }
        return $rows;
    }

    public function columnFormats(): array
    {
        return [
            'G' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'H' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                  'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1B5E20']]],
        ];
    }
}

// ===========================================================================
// Hoja 4 — Detalle de Facturas
// ===========================================================================

class PpdEmitidasDetalleFacturasSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles, WithColumnFormatting
{
    public function __construct(private array $facturas) {}

    public function title(): string { return 'Detalle Facturas'; }

    public function headings(): array
    {
        return [
            'UUID',
            'Empresa RFC',
            'Empresa',
            'RFC Cliente',
            'Cliente',
            'Fecha Emisión',
            'Serie-Folio',
            'Moneda',
            'Total',
            'Total Cobrado',
            'Saldo Pendiente',
            'Estatus',
            'Estado SAT',
            'Días sin REP',
            'Antigüedad',
            'Complementos',
        ];
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->facturas as $f) {
            $rows[] = [
                $f['uuid'],
                $f['empresa_rfc'],
                $f['empresa_nombre'],
                $f['rfc_cliente'],
                $f['nombre_cliente'],
                $f['fecha_emision'],
                $f['serie_folio'],
                $f['moneda'],
                round($f['total'], 2),
                round($f['total_pagado'], 2),
                round($f['saldo_pendiente'], 2),
                $f['estatus'],
                $f['estado_sat'],
                $f['dias_sin_rep'],
                $f['bucket'],
                $f['num_complementos'],
            ];
        }
        return $rows;
    }

    public function columnFormats(): array
    {
        return [
            'I' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'J' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'K' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                  'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1B3A5C']]],
        ];
    }
}

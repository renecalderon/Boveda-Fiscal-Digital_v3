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

class AnalisisRetencionesExport implements WithMultipleSheets
{
    public function __construct(
        private array  $vigentes,
        private array  $proveedores,
        private array  $alertas,
        private array  $diot,
        private array  $resumen,
        private string $rfc,
        private string $fi,
        private string $ff,
        private string $nombreEmpresa,
        private array  $conRetencion = []
    ) {}

    public function sheets(): array
    {
        return [
            new AnalisisRetencionesDetalleSheet($this->vigentes, $this->rfc, $this->fi, $this->ff),
            new AnalisisRetencionesConRetencionSheet($this->conRetencion),
            new AnalisisRetencionesProveedoresSheet($this->proveedores),
            new AnalisisRetencionesAlertasSheet($this->alertas),
            new AnalisisRetencionesDiotSheet($this->diot),
            new AnalisisRetencionesResumenSheet($this->resumen, $this->nombreEmpresa, $this->rfc, $this->fi, $this->ff),
        ];
    }
}

// ---------------------------------------------------------------------------
// Hoja 1 — Detalle de CFDIs
// ---------------------------------------------------------------------------

class AnalisisRetencionesDetalleSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles, WithColumnFormatting
{
    public function __construct(
        private array  $vigentes,
        private string $rfc,
        private string $fi,
        private string $ff
    ) {}

    public function title(): string { return 'Detalle CFDIs'; }

    public function headings(): array
    {
        return [
            'UUID', 'Fecha', 'Serie', 'Folio',
            'RFC Emisor', 'Nombre Emisor', 'Régimen Emisor', 'RFC Receptor', 'Nombre Receptor', 'PF/PM',
            'Uso CFDI', 'Método Pago', 'Forma Pago',
            'Descripción',
            'Subtotal', 'Descuento', 'Base Gravable',
            'IVA 16%', 'IVA 0%', 'ISR Retenido', 'IVA Retenido',
            'Total', 'Estado SAT',
        ];
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->vigentes as $d) {
            $rows[] = [
                strtoupper($d['uuid']),
                $d['fecha'],
                $d['serie']  ?? '',
                $d['folio']  ?? '',
                $d['rfcEmisor'],
                $d['nombreEmisor'],
                $d['regimenEmisor'] ?? '',
                $d['rfcReceptor'] ?? '',
                $d['nombreReceptor'] ?? '',
                $d['esPF'] ? 'PF' : 'PM',
                $d['usoCFDI']   ?? '',
                $d['metodoPago'] ?? '',
                $d['formaPago']  ?? '',
                $d['descripcion'] ?? '',
                round($d['subtotal'],  2),
                round($d['descuento'], 2),
                round($d['base'],      2),
                round($d['iva16'],     2),
                round($d['iva0'],      2),
                round($d['isrRet'],    2),
                round($d['ivaRet'],    2),
                round($d['total'],     2),
                $d['status'] ?? '',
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
            'S' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'T' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'U' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'V' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['argb' => Color::COLOR_WHITE]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1F4E79']],
            ],
        ];
    }
}

// ---------------------------------------------------------------------------
// Hoja — Solo CFDIs con retención (ISR y/o IVA retenido)
// ---------------------------------------------------------------------------

class AnalisisRetencionesConRetencionSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles, WithColumnFormatting
{
    public function __construct(
        private array $conRetencion
    ) {}

    public function title(): string { return 'Con Retención'; }

    public function headings(): array
    {
        return [
            'UUID', 'Fecha', 'Serie', 'Folio',
            'RFC Emisor', 'Nombre Emisor', 'Régimen Emisor', 'RFC Receptor', 'Nombre Receptor', 'PF/PM',
            'Uso CFDI', 'Método Pago', 'Forma Pago',
            'Descripción',
            'Subtotal', 'Descuento', 'Base Gravable',
            'IVA 16%', 'IVA 0%', 'ISR Retenido', 'IVA Retenido',
            'Total',
            // Columnas PPD: pagos cuya fecha de transferencia cae en el periodo.
            'Fecha Pago (PPD)', 'Monto Pagado (PPD)', 'Pago Periodo Anterior',
            'Estado SAT',
        ];
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->conRetencion as $d) {
            $fechasPago = implode(', ', array_column($d['pagosPPD'] ?? [], 'fechaPago'));

            $rows[] = [
                strtoupper($d['uuid']),
                $d['fecha'],
                $d['serie']  ?? '',
                $d['folio']  ?? '',
                $d['rfcEmisor'],
                $d['nombreEmisor'],
                $d['regimenEmisor'] ?? '',
                $d['rfcReceptor'] ?? '',
                $d['nombreReceptor'] ?? '',
                $d['esPF'] ? 'PF' : 'PM',
                $d['usoCFDI']   ?? '',
                $d['metodoPago'] ?? '',
                $d['formaPago']  ?? '',
                $d['descripcion'] ?? '',
                round($d['subtotal'],  2),
                round($d['descuento'], 2),
                round($d['base'],      2),
                round($d['iva16'],     2),
                round($d['iva0'],      2),
                round($d['isrRet'],    2),
                round($d['ivaRet'],    2),
                round($d['total'],     2),
                $fechasPago,
                round($d['montoPagadoPeriodo'] ?? 0, 2),
                ($d['pagoPeriodoAnterior'] ?? false) ? 'Sí' : '',
                $d['status'] ?? '',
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
            'S' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'T' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'U' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'V' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'X' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['argb' => Color::COLOR_WHITE]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1F4E79']],
            ],
        ];
    }
}

// ---------------------------------------------------------------------------
// Hoja 2 — Análisis por Proveedor
// ---------------------------------------------------------------------------

class AnalisisRetencionesProveedoresSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles, WithColumnFormatting
{
    public function __construct(private array $proveedores) {}

    public function title(): string { return 'Por Proveedor'; }

    public function headings(): array
    {
        return [
            'RFC', 'Nombre', 'Régimen', 'PF/PM',
            'Total CFDIs', 'Con Retención', 'Sin Retención',
            'Subtotal', 'IVA 16%', 'IVA 0%',
            'ISR Retenido', 'IVA Retenido', 'Total Retenciones', 'Total Pagado',
        ];
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->proveedores as $p) {
            $rows[] = [
                $p['rfc'],
                $p['nombre'],
                $p['regimen']    ?? '',
                $p['esPF'] ? 'PF' : 'PM',
                $p['cfdiCount'],
                $p['cfdiConRet'],
                $p['cfdiSinRet'],
                round($p['subtotal'], 2),
                round($p['iva16'],    2),
                round($p['iva0'],     2),
                round($p['isrRet'],   2),
                round($p['ivaRet'],   2),
                round($p['isrRet'] + $p['ivaRet'], 2),
                round($p['total'],    2),
            ];
        }
        return $rows;
    }

    public function columnFormats(): array
    {
        return [
            'H' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'I' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'J' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'K' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'L' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'M' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'N' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['argb' => Color::COLOR_WHITE]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1F4E79']],
            ],
        ];
    }
}

// ---------------------------------------------------------------------------
// Hoja 3 — Alertas Detectadas
// ---------------------------------------------------------------------------

class AnalisisRetencionesAlertasSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles
{
    public function __construct(private array $alertas) {}

    public function title(): string { return 'Alertas'; }

    public function headings(): array
    {
        return ['Nivel', 'Tipo de Alerta', 'UUID', 'RFC Proveedor', 'Nombre Proveedor', 'Fecha', 'Detalle', 'Acción Recomendada'];
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->alertas as $a) {
            $rows[] = [
                strtoupper($a['nivel']    ?? ''),
                $a['tipo']      ?? '',
                strtoupper($a['uuid']     ?? ''),
                $a['rfc']       ?? '',
                $a['proveedor'] ?? '',
                $a['fecha']     ?? '',
                $a['detalle']   ?? '',
                $a['accion']    ?? '',
            ];
        }
        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        $lastRow = count($this->alertas) + 1;

        $styles = [
            1 => [
                'font' => ['bold' => true, 'color' => ['argb' => Color::COLOR_WHITE]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFBF2600']],
            ],
        ];

        // Colorear filas según nivel
        foreach ($this->alertas as $i => $a) {
            $row  = $i + 2;
            $nivel = strtolower($a['nivel'] ?? '');
            $color = match ($nivel) {
                'alto'  => 'FFFFD7D7',
                'medio' => 'FFFFF3CD',
                default => 'FFE8F5E9',
            };
            $styles[$row] = [
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $color]],
            ];
        }

        return $styles;
    }
}

// ---------------------------------------------------------------------------
// Hoja 4 — Datos para DIOT
// ---------------------------------------------------------------------------

class AnalisisRetencionesDiotSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles, WithColumnFormatting
{
    public function __construct(private array $diot) {}

    public function title(): string { return 'DIOT'; }

    public function headings(): array
    {
        return [
            'RFC', 'Nombre', 'Tipo Proveedor',
            'Base Gravada 16%', 'Base Gravada 0%',
            'IVA 16%', 'IVA 0%',
            'IVA Retenido', 'ISR Retenido', 'Total Pagado',
        ];
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->diot as $d) {
            $rows[] = [
                $d['rfc'],
                $d['nombre'],
                $d['tipo']        ?? '',
                round($d['baseGrav16'],  2),
                round($d['baseGrav0'],   2),
                round($d['iva16'],       2),
                round($d['iva0'],        2),
                round($d['ivaRet'],      2),
                round($d['isrRet'],      2),
                round($d['totalPagado'], 2),
            ];
        }
        return $rows;
    }

    public function columnFormats(): array
    {
        return [
            'D' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'E' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'F' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'G' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'H' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'I' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
            'J' => NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED2,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['argb' => Color::COLOR_WHITE]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1F4E79']],
            ],
        ];
    }
}

// ---------------------------------------------------------------------------
// Hoja 5 — Resumen General
// ---------------------------------------------------------------------------

class AnalisisRetencionesResumenSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles
{
    public function __construct(
        private array  $resumen,
        private string $nombreEmpresa,
        private string $rfc,
        private string $fi,
        private string $ff
    ) {}

    public function title(): string { return 'Resumen'; }

    public function headings(): array
    {
        return ['Concepto', 'Valor'];
    }

    public function array(): array
    {
        $r = $this->resumen;
        return [
            ['Empresa',                     $this->nombreEmpresa],
            ['RFC',                         $this->rfc],
            ['Período',                     $this->fi . ' al ' . $this->ff],
            ['', ''],
            ['Total CFDIs Vigentes',         $r['totalCFDI']          ?? 0],
            ['Total CFDIs Cancelados',       $r['totalCancelados']     ?? 0],
            ['Proveedores Únicos',           $r['proveedoresUnicos']   ?? 0],
            ['CFDIs con Retención',          $r['cfdiConRet']          ?? 0],
            ['CFDIs sin Retención',          $r['cfdiSinRet']          ?? 0],
            ['', ''],
            ['Total Operaciones (Subtotal)', round($r['totalOps']      ?? 0, 2)],
            ['IVA 16% Acreditable',         round($r['totalIva16']    ?? 0, 2)],
            ['IVA 0% Acreditable',          round($r['totalIva0']     ?? 0, 2)],
            ['ISR Retenido Total',           round($r['totalIsrRet']   ?? 0, 2)],
            ['IVA Retenido Total',           round($r['totalIvaRet']   ?? 0, 2)],
            ['Total Retenciones',            round($r['totalRet']      ?? 0, 2)],
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1  => [
                'font' => ['bold' => true, 'color' => ['argb' => Color::COLOR_WHITE]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF1F4E79']],
            ],
            4  => ['font' => ['bold' => true]],
            10 => ['font' => ['bold' => true]],
        ];
    }
}

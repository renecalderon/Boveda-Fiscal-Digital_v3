<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class AnalisisPpdExport implements WithMultipleSheets
{
    private array $facturas;
    private array $resumen;
    private array $alertas;
    private string $rfc;
    private string $fi;
    private string $ff;
    private string $tipoAnalisis;
    private string $nombreEmpresa;

    public function __construct(
        array $facturas,
        array $resumen,
        array $alertas,
        string $rfc,
        string $fi,
        string $ff,
        string $tipoAnalisis,
        string $nombreEmpresa
    ) {
        $this->facturas      = $facturas;
        $this->resumen       = $resumen;
        $this->alertas       = $alertas;
        $this->rfc           = $rfc;
        $this->fi            = $fi;
        $this->ff            = $ff;
        $this->tipoAnalisis  = $tipoAnalisis;
        $this->nombreEmpresa = $nombreEmpresa;
    }

    public function sheets(): array
    {
        return [
            new AnalisisPpdResumenSheet($this->resumen, $this->alertas, $this->rfc, $this->fi, $this->ff, $this->tipoAnalisis, $this->nombreEmpresa),
            new AnalisisPpdFacturasSheet($this->facturas, $this->tipoAnalisis),
            new AnalisisPpdPagosSheet($this->facturas),
            new AnalisisPpdNCSheet($this->facturas),
        ];
    }
}

// ============================================================================
// HOJA 1: Resumen
// ============================================================================

class AnalisisPpdResumenSheet implements
    \Maatwebsite\Excel\Concerns\FromArray,
    \Maatwebsite\Excel\Concerns\WithTitle,
    \Maatwebsite\Excel\Concerns\WithStyles,
    \Maatwebsite\Excel\Concerns\WithColumnWidths
{
    private array $resumen;
    private array $alertas;
    private string $rfc;
    private string $fi;
    private string $ff;
    private string $tipoAnalisis;
    private string $nombreEmpresa;

    public function __construct(array $resumen, array $alertas, string $rfc, string $fi, string $ff, string $tipoAnalisis, string $nombreEmpresa)
    {
        $this->resumen       = $resumen;
        $this->alertas       = $alertas;
        $this->rfc           = $rfc;
        $this->fi            = $fi;
        $this->ff            = $ff;
        $this->tipoAnalisis  = $tipoAnalisis;
        $this->nombreEmpresa = $nombreEmpresa;
    }

    public function title(): string { return 'Resumen'; }

    public function array(): array
    {
        $tipo = $this->tipoAnalisis === 'emitidas' ? 'Emitidas (Clientes / CxC)' : 'Recibidas (Proveedores / CxP)';
        $pct  = $this->resumen['totalFacturado'] > 0
            ? round($this->resumen['totalPagado'] / $this->resumen['totalFacturado'] * 100, 1)
            : 0;

        $rows = [
            ['ANÁLISIS PPD', '', '', ''],
            ['Empresa',       $this->nombreEmpresa, '', ''],
            ['RFC',           $this->rfc,           '', ''],
            ['Tipo',          $tipo,                '', ''],
            ['Periodo',       $this->fi . ' a ' . $this->ff, '', ''],
            ['', '', '', ''],
            ['RESUMEN EJECUTIVO', '', '', ''],
            ['Total CFDIs PPD',    $this->resumen['totalFacturas'],             '', ''],
            ['Total Facturado',    $this->resumen['totalFacturado'],            '', ''],
            ['Total Pagado',       $this->resumen['totalPagado'],               '', ''],
            ['Saldo Pendiente',    $this->resumen['totalPendiente'],            '', ''],
            ['% Liquidado',        $pct . '%',                                  '', ''],
            ['', '', '', ''],
            ['DISTRIBUCIÓN POR ESTATUS', '', '', ''],
            ['Estatus',        'Cantidad', '', ''],
            ['Liquidados',     $this->resumen['liquidados'],     '', ''],
            ['Parcialmente Pagados', $this->resumen['parciales'],    '', ''],
            ['Pendientes',     $this->resumen['pendientes'],    '', ''],
            ['Inconsistentes', $this->resumen['inconsistentes'],'', ''],
        ];

        if (!empty($this->alertas)) {
            $rows[] = ['', '', '', ''];
            $rows[] = ['ALERTAS FISCALES', '', '', ''];
            $rows[] = ['Nivel', 'Código', 'UUID', 'Mensaje'];
            foreach ($this->alertas as $a) {
                $rows[] = [
                    strtoupper($a['nivel']),
                    $a['codigo'],
                    strtoupper($a['uuid']),
                    $a['mensaje'],
                ];
            }
        }

        return $rows;
    }

    public function columnWidths(): array
    {
        return ['A' => 28, 'B' => 40, 'C' => 40, 'D' => 60];
    }

    public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet)
    {
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A7')->getFont()->setBold(true);
        $sheet->getStyle('A14')->getFont()->setBold(true);
        return [];
    }
}

// ============================================================================
// HOJA 2: Facturas PPD
// ============================================================================

class AnalisisPpdFacturasSheet implements
    \Maatwebsite\Excel\Concerns\FromArray,
    \Maatwebsite\Excel\Concerns\WithTitle,
    \Maatwebsite\Excel\Concerns\WithHeadings,
    \Maatwebsite\Excel\Concerns\WithStyles,
    \Maatwebsite\Excel\Concerns\WithColumnWidths
{
    private array $facturas;
    private string $tipoAnalisis;

    public function __construct(array $facturas, string $tipoAnalisis)
    {
        $this->facturas      = $facturas;
        $this->tipoAnalisis  = $tipoAnalisis;
    }

    public function title(): string { return 'Facturas PPD'; }

    public function headings(): array
    {
        return [
            '#', 'Estatus', 'Estado SAT', 'Fecha Emisión', 'Serie-Folio', 'UUID',
            'RFC Emisor', 'Nombre Emisor', 'RFC Receptor', 'Nombre Receptor',
            'Moneda', 'Tipo Cambio', 'Subtotal', 'Descuento', 'Total',
            'Total Pagado', 'Total NC', 'Saldo Pendiente', 'Último Pago',
            '# Pagos', '# NC', 'Método Pago', 'Forma Pago', 'Uso CFDI',
        ];
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->facturas as $i => $f) {
            $rows[] = [
                $i + 1,
                $f['estatus'],
                $f['estadoSat'],
                $f['fecha'],
                $f['serie'],
                strtoupper($f['uuid']),
                $f['rfcEmisor'],
                $f['nombreEmisor'],
                $f['rfcReceptor'],
                $f['nombreReceptor'],
                $f['moneda'],
                $f['tipoCambio'],
                $f['subtotal'],
                $f['descuento'],
                $f['total'],
                $f['totalPagado'],
                $f['totalNC'],
                $f['saldoPendiente'],
                $f['ultimoPago'] ?? '',
                count($f['pagos']),
                count($f['notasCredito']),
                $f['metodoPago'],
                $f['formaPago'],
                $f['usoCfdi'],
            ];
        }
        return $rows;
    }

    public function columnWidths(): array
    {
        return [
            'A' => 5,  'B' => 20, 'C' => 12, 'D' => 14, 'E' => 14, 'F' => 38,
            'G' => 16, 'H' => 30, 'I' => 16, 'J' => 30, 'K' => 8,  'L' => 10,
            'M' => 14, 'N' => 10, 'O' => 14, 'P' => 14, 'Q' => 10, 'R' => 14,
            'S' => 14, 'T' => 8,  'U' => 5,  'V' => 12, 'W' => 10, 'X' => 10,
        ];
    }

    public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet)
    {
        $sheet->getStyle('1:1')->applyFromArray([
            'font' => [
                'bold'  => true,
                'color' => ['argb' => 'FFFFFFFF'],
            ],
            'fill' => [
                'fillType'   => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FF343A40'],
            ],
        ]);
        return [];
    }
}

// ============================================================================
// HOJA 3: Complementos de Pago
// ============================================================================

class AnalisisPpdPagosSheet implements
    \Maatwebsite\Excel\Concerns\FromArray,
    \Maatwebsite\Excel\Concerns\WithTitle,
    \Maatwebsite\Excel\Concerns\WithHeadings,
    \Maatwebsite\Excel\Concerns\WithStyles,
    \Maatwebsite\Excel\Concerns\WithColumnWidths
{
    private array $facturas;

    public function __construct(array $facturas)
    {
        $this->facturas = $facturas;
    }

    public function title(): string { return 'Complementos de Pago'; }

    public function headings(): array
    {
        return [
            'UUID Factura', 'UUID Complemento', 'Fecha Complemento', 'Fecha Pago',
            'Forma de Pago', 'Saldo Anterior', 'Imp. Pagado', 'Saldo Insoluto', 'Estado SAT',
        ];
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->facturas as $f) {
            foreach ($f['pagos'] as $p) {
                $rows[] = [
                    strtoupper($f['uuid']),
                    strtoupper($p['uuidComplemento']),
                    $p['fechaComplemento'],
                    $p['fechaPago'],
                    $p['formaDePagoP'],
                    $p['saldoAnt'],
                    $p['impPagado'],
                    $p['saldoInsol'],
                    $p['estadoSat'],
                ];
            }
        }
        return $rows;
    }

    public function columnWidths(): array
    {
        return [
            'A' => 38, 'B' => 38, 'C' => 18, 'D' => 18,
            'E' => 14, 'F' => 16, 'G' => 16, 'H' => 16, 'I' => 12,
        ];
    }

    public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet)
    {
        $sheet->getStyle('1:1')->applyFromArray([
            'font' => [
                'bold'  => true,
                'color' => ['argb' => 'FFFFFFFF'],
            ],
            'fill' => [
                'fillType'   => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FF155724'],
            ],
        ]);
        return [];
    }
}

// ============================================================================
// HOJA 4: Notas de Crédito
// ============================================================================

class AnalisisPpdNCSheet implements
    \Maatwebsite\Excel\Concerns\FromArray,
    \Maatwebsite\Excel\Concerns\WithTitle,
    \Maatwebsite\Excel\Concerns\WithHeadings,
    \Maatwebsite\Excel\Concerns\WithStyles,
    \Maatwebsite\Excel\Concerns\WithColumnWidths
{
    private array $facturas;

    public function __construct(array $facturas)
    {
        $this->facturas = $facturas;
    }

    public function title(): string { return 'Notas de Crédito'; }

    public function headings(): array
    {
        return ['UUID Factura', 'UUID Nota de Crédito', 'Fecha NC', 'Tipo Relación', 'Total NC', 'Estado SAT'];
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->facturas as $f) {
            foreach ($f['notasCredito'] as $nc) {
                $rows[] = [
                    strtoupper($f['uuid']),
                    strtoupper($nc['uuid']),
                    $nc['fecha'],
                    $nc['tipoRelacion'],
                    $nc['total'],
                    $nc['estadoSat'],
                ];
            }
        }
        return $rows;
    }

    public function columnWidths(): array
    {
        return ['A' => 38, 'B' => 38, 'C' => 14, 'D' => 14, 'E' => 14, 'F' => 12];
    }

    public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet)
    {
        $sheet->getStyle('1:1')->applyFromArray([
            'font' => [
                'bold'  => true,
                'color' => ['argb' => 'FFFFFFFF'],
            ],
            'fill' => [
                'fillType'   => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FF0C5460'],
            ],
        ]);
        return [];
    }
}

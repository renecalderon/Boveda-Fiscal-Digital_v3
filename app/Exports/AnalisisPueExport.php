<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class AnalisisPueExport implements WithMultipleSheets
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
            new AnalisisPueResumenSheet($this->resumen, $this->alertas, $this->rfc, $this->fi, $this->ff, $this->tipoAnalisis, $this->nombreEmpresa),
            new AnalisisPueFacturasSheet($this->facturas),
            new AnalisisPueAnticiposSheet($this->facturas),
            new AnalisisPueAlertasSheet($this->alertas),
        ];
    }
}

// ============================================================================
// HOJA 1: Resumen
// ============================================================================

class AnalisisPueResumenSheet implements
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
        $tipo = $this->tipoAnalisis === 'emitidas' ? 'Emitidas (Clientes)' : 'Recibidas (Proveedores)';

        $rows = [
            ['ANÁLISIS PUE ' . mb_strtoupper($tipo), '', '', ''],
            ['Empresa', $this->nombreEmpresa, '', ''],
            ['RFC',     $this->rfc,           '', ''],
            ['Periodo', $this->fi . ' a ' . $this->ff, '', ''],
            ['', '', '', ''],
            ['RESUMEN EJECUTIVO', '', '', ''],
            ['Total CFDIs PUE',          $this->resumen['totalCfdis'],        '', ''],
            ['Ingreso PUE (percibido)',  $this->resumen['totalIngresoPue'],   '', ''],
            ['ISR retenido (total)',     $this->resumen['isrRetTotal'],       '', ''],
            ['IVA retenido (total)',     $this->resumen['ivaRetTotal'],       '', ''],
            ['Ingreso en riesgo',        $this->resumen['montoEnRiesgo'],     '', ''],
            ['', '', '', ''],
            ['INDICADORES DE VIGILANCIA', '', '', ''],
            ['CFDIs con Forma "99 Por definir"',         $this->resumen['conForma99'],            '', ''],
            ['Honorarios/RESICO con retención observada', $this->resumen['honorariosResico'],     '', ''],
            ['  Monto',                                   $this->resumen['honorariosResicoMonto'], '', ''],
            ['Anticipos (total)',                        $this->resumen['anticipos'],             '', ''],
            ['Anticipos sin aplicar',                    $this->resumen['anticiposAbiertos'],     '', ''],
            ['  Monto sin aplicar',                      $this->resumen['anticiposAbiertosMonto'],'', ''],
            ['', '', '', ''],
            ['CONSISTENCIA FISCAL', '', '', ''],
            ['Estatus',     'Cantidad', '', ''],
            ['Correctos',   $this->resumen['correctos'],  '', ''],
            ['Observados',  $this->resumen['observados'], '', ''],
            ['En Riesgo',   $this->resumen['riesgo'],     '', ''],
            ['Cancelados',  $this->resumen['cancelados'], '', ''],
        ];

        if (!empty($this->alertas)) {
            $rows[] = ['', '', '', ''];
            $rows[] = ['ALERTAS FISCALES', '', '', ''];
            $rows[] = ['Nivel', 'Código', 'UUID', 'Mensaje'];
            foreach ($this->alertas as $a) {
                $rows[] = [strtoupper($a['nivel']), $a['codigo'], strtoupper($a['uuid']), $a['mensaje']];
            }
        }

        return $rows;
    }

    public function columnWidths(): array
    {
        return ['A' => 36, 'B' => 40, 'C' => 16, 'D' => 70];
    }

    public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet)
    {
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A6')->getFont()->setBold(true);
        $sheet->getStyle('A13')->getFont()->setBold(true);
        $sheet->getStyle('A21')->getFont()->setBold(true);
        return [];
    }
}

// ============================================================================
// HOJA 2: CFDIs PUE
// ============================================================================

class AnalisisPueFacturasSheet implements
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

    public function title(): string { return 'CFDIs PUE'; }

    public function headings(): array
    {
        return [
            '#', 'Estatus', 'Estado SAT', 'Fecha', 'Serie-Folio', 'UUID',
            'RFC Emisor', 'Rég. Emisor', 'RFC Receptor', 'Nombre Receptor', 'Rég. Receptor', 'Uso CFDI',
            'Forma Pago', 'Tipo', 'Moneda', 'Tipo Cambio',
            'Subtotal', 'Descuento', 'IVA 16%', 'IVA 0%', 'ISR Ret.', 'IVA Ret.', 'Total',
            'Concepto', 'Códigos Alerta',
        ];
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->facturas as $i => $f) {
            $tipo = [];
            if ($f['esAnticipo'])  $tipo[] = 'Anticipo';
            if ($f['esResico'])    $tipo[] = 'RESICO';
            if ($f['esHonorario'] && !$f['esResico']) $tipo[] = 'Honorario';
            if ($f['esGlobal'])    $tipo[] = 'Global';

            $codigos = implode(', ', array_map(fn($a) => $a['codigo'], $f['alertas']));

            $rows[] = [
                $i + 1,
                $f['estatus'],
                $f['estadoSat'],
                $f['fecha'],
                $f['serie'],
                strtoupper($f['uuid']),
                $f['rfcEmisor'],
                $f['regimenEmisor'],
                $f['rfcReceptor'],
                $f['nombreReceptor'],
                $f['regimenReceptor'],
                $f['usoCfdi'],
                $f['formaPago'],
                implode('/', $tipo),
                $f['moneda'],
                $f['tipoCambio'],
                $f['subtotal'],
                $f['descuento'],
                $f['iva16'],
                $f['iva0'],
                $f['isrRet'],
                $f['ivaRet'],
                $f['total'],
                $f['concepto'],
                $codigos,
            ];
        }
        return $rows;
    }

    public function columnWidths(): array
    {
        return [
            'A' => 5,  'B' => 12, 'C' => 11, 'D' => 12, 'E' => 12, 'F' => 38,
            'G' => 15, 'H' => 10, 'I' => 15, 'J' => 30, 'K' => 11, 'L' => 9,
            'M' => 10, 'N' => 18, 'O' => 8,  'P' => 11,
            'Q' => 13, 'R' => 11, 'S' => 12, 'T' => 11, 'U' => 12, 'V' => 12, 'W' => 14,
            'X' => 40, 'Y' => 18,
        ];
    }

    public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet)
    {
        $sheet->getStyle('1:1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF343A40']],
        ]);
        return [];
    }
}

// ============================================================================
// HOJA 3: Anticipos
// ============================================================================

class AnalisisPueAnticiposSheet implements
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

    public function title(): string { return 'Anticipos'; }

    public function headings(): array
    {
        return [
            'UUID Anticipo', 'Fecha', 'RFC Receptor', 'Total', 'Forma Pago',
            '# Aplicaciones', 'UUID Aplicación', 'Fecha Aplicación', 'Tipo Relación', 'Estatus',
        ];
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->facturas as $f) {
            if (!$f['esAnticipo']) continue;

            if (empty($f['aplicaciones'])) {
                $rows[] = [
                    strtoupper($f['uuid']), $f['fecha'], $f['rfcReceptor'], $f['total'], $f['formaPago'],
                    0, '', '', '', 'Abierto',
                ];
            } else {
                foreach ($f['aplicaciones'] as $ap) {
                    $estatus = ($ap['fecha'] && $ap['fecha'] < $f['fecha']) ? 'Aplicado (fecha inconsistente)' : 'Aplicado';
                    $rows[] = [
                        strtoupper($f['uuid']), $f['fecha'], $f['rfcReceptor'], $f['total'], $f['formaPago'],
                        count($f['aplicaciones']), strtoupper($ap['uuid']), $ap['fecha'], $ap['tipoRelacion'], $estatus,
                    ];
                }
            }
        }
        return $rows;
    }

    public function columnWidths(): array
    {
        return ['A' => 38, 'B' => 12, 'C' => 15, 'D' => 14, 'E' => 10, 'F' => 14, 'G' => 38, 'H' => 16, 'I' => 13, 'J' => 28];
    }

    public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet)
    {
        $sheet->getStyle('1:1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF0C5460']],
        ]);
        return [];
    }
}

// ============================================================================
// HOJA 4: Alertas
// ============================================================================

class AnalisisPueAlertasSheet implements
    \Maatwebsite\Excel\Concerns\FromArray,
    \Maatwebsite\Excel\Concerns\WithTitle,
    \Maatwebsite\Excel\Concerns\WithHeadings,
    \Maatwebsite\Excel\Concerns\WithStyles,
    \Maatwebsite\Excel\Concerns\WithColumnWidths
{
    private array $alertas;

    public function __construct(array $alertas)
    {
        $this->alertas = $alertas;
    }

    public function title(): string { return 'Alertas'; }

    public function headings(): array
    {
        return ['Nivel', 'Código', 'UUID', 'RFC', 'Monto', 'Mensaje'];
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->alertas as $a) {
            $rows[] = [strtoupper($a['nivel']), $a['codigo'], strtoupper($a['uuid']), $a['rfc'], $a['monto'], $a['mensaje']];
        }
        return $rows;
    }

    public function columnWidths(): array
    {
        return ['A' => 10, 'B' => 10, 'C' => 38, 'D' => 16, 'E' => 14, 'F' => 90];
    }

    public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet)
    {
        $sheet->getStyle('1:1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF721C24']],
        ]);
        return [];
    }
}

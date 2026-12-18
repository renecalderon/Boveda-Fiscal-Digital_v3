<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Color;

// ---------------------------------------------------------------------------
// Hoja de Resumen de todas las alertas
// ---------------------------------------------------------------------------

class AlertasResumenSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles
{
    public function __construct(private array $alertas) {}

    public function title(): string
    {
        return 'Resumen';
    }

    public function headings(): array
    {
        return ['Código', 'Nivel', 'Categoría', 'Descripción', 'Monto en Riesgo', 'Impacto', 'Recomendación', 'Docs'];
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->alertas as $a) {
            $rows[] = [
                $a['codigo'],
                strtoupper($a['nivel']),
                $a['categoria'],
                $a['descripcion'],
                (float)($a['montoRiesgo'] ?? 0),
                $a['impacto'],
                $a['recomendacion'],
                count($a['documentos'] ?? []),
            ];
        }
        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                  'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF343A40']]],
        ];
    }
}

// ---------------------------------------------------------------------------
// Hoja de documentos por alerta
// ---------------------------------------------------------------------------

class AlertaDocumentosSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles
{
    private array $NIVEL_COLOR = [
        'alto'  => 'FFFFC7CE', // rojo suave
        'medio' => 'FFFFFFCC', // amarillo suave
        'bajo'  => 'FFCCFFCC', // verde suave
    ];

    public function __construct(private array $alerta) {}

    public function title(): string
    {
        return substr($this->alerta['codigo'] . ' ' . $this->alerta['categoria'], 0, 31);
    }

    public function headings(): array
    {
        return [
            '#', 'UUID', 'Fecha', 'Serie', 'Folio', 'Tipo', 'RFC Emisor', 'Nombre Emisor',
            'RFC Receptor', 'Nombre Receptor', 'Subtotal', 'Total',
            'IVA 16%', 'ISR Ret.', 'IVA Ret.', 'Método Pago', 'Forma Pago',
            'Uso CFDI', 'Status',
        ];
    }

    public function array(): array
    {
        $rows = [];
        $i    = 0;
        foreach ($this->alerta['documentos'] as $d) {
            $rows[] = [
                ++$i,
                strtoupper($d['uuid'] ?? ''),
                $d['fecha_hora']      ?? $d['fecha'] ?? '',
                $d['serie']           ?? '',
                $d['folio']           ?? '',
                $d['tipo']            ?? '',
                $d['rfcEmisor']       ?? '',
                $d['nombreEmisor']    ?? '',
                $d['rfcReceptor']     ?? '',
                $d['nombreReceptor']  ?? '',
                (float)($d['subtotal'] ?? 0),
                (float)($d['total']    ?? 0),
                (float)($d['iva16']    ?? 0),
                (float)($d['isrRet']   ?? 0),
                (float)($d['ivaRet']   ?? 0),
                $d['metodoPago']      ?? '',
                $d['formaPago']       ?? '',
                $d['usoCFDI']         ?? '',
                $d['status']          ?? '',
            ];
        }
        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        $color = $this->NIVEL_COLOR[$this->alerta['nivel']] ?? 'FFE2E3E5';
        return [
            1 => ['font' => ['bold' => true, 'color' => ['argb' => 'FF212529']],
                  'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $color]]],
        ];
    }
}

// ---------------------------------------------------------------------------
// Export principal
// ---------------------------------------------------------------------------

class AlertasFiscalesExport implements WithMultipleSheets
{
    public function __construct(
        private array  $alertas,
        private string $rfc,
        private string $fi,
        private string $ff
    ) {}

    public function sheets(): array
    {
        $sheets = [new AlertasResumenSheet($this->alertas)];

        foreach ($this->alertas as $alerta) {
            if (!empty($alerta['documentos'])) {
                $sheets[] = new AlertaDocumentosSheet($alerta);
            }
        }

        return $sheets;
    }
}

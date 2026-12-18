<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class RefacturacionesEmitidasExport implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles
{
    public function __construct(
        private array  $refacturaciones,
        private string $rfc,
        private string $fi,
        private string $ff
    ) {}

    public function title(): string
    {
        return 'Refacturaciones';
    }

    public function headings(): array
    {
        return [
            '#',
            'Sust. Serie-Folio', 'Sust. UUID', 'Sust. Fecha', 'Sust. Total', 'Sust. Estado SAT',
            'RFC Receptor', 'Nombre Receptor',
            'Previo Serie-Folio', 'Previo UUID', 'Previo Fecha', 'Previo Total', 'Previo Estado SAT', 'Previo Fecha Cancelación',
            'Resultado',
        ];
    }

    public function array(): array
    {
        $rows = [];
        $i = 1;
        foreach (($this->refacturaciones['docs'] ?? []) as $d) {
            $resultado = !($d['encontrada'] ?? false)
                ? 'SIN VERIFICAR (no encontrada)'
                : (($d['error'] ?? false) ? 'ERROR (sustituido vigente)' : 'CORRECTO (sustituido cancelado)');
            $rows[] = [
                $i++,
                $d['s_serie_folio']            ?? '',
                strtoupper($d['s_uuid']        ?? ''),
                substr($d['s_fecha']   ?? '', 0, 10),
                round((float)($d['s_total'] ?? 0), 2),
                $d['s_estado']                 ?? '',
                $d['rfc_receptor']             ?? '',
                $d['nombre']                   ?? '',
                $d['o_serie_folio']            ?? '',
                strtoupper($d['o_uuid']        ?? ''),
                substr($d['o_fecha']   ?? '', 0, 10),
                ($d['encontrada'] ?? false) ? round((float)($d['o_total'] ?? 0), 2) : '',
                $d['o_estado']                 ?? '',
                substr($d['o_fecha_can'] ?? '', 0, 10),
                $resultado,
            ];
        }
        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF842029']],
            ],
        ];
    }
}

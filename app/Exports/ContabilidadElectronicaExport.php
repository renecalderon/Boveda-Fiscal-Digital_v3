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

// =============================================================================
// Hoja 1 – Resumen ejecutivo
// =============================================================================

class ContabilidadResumenSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles
{
    public function __construct(
        private array  $resumen,
        private array  $bal,
        private array  $cat,
        private string $periodoLabel
    ) {}

    public function title(): string { return 'Resumen'; }

    public function headings(): array
    {
        return ['Concepto', 'Valor'];
    }

    public function array(): array
    {
        $difBalance = abs($this->bal['sumaDebe'] - $this->bal['sumaHaber']);

        return [
            ['RFC',                        $this->bal['rfc']],
            ['Periodo',                    $this->periodoLabel],
            ['Versión XML',                $this->bal['version'] ?: 'No especificada'],
            ['TipoEnvio',                  $this->bal['tipoEnvio'] ?: 'N/A'],
            [''],
            ['--- CATÁLOGO ---',           ''],
            ['Cuentas en catálogo',        $this->resumen['totalCatalogo']],
            ['Cuentas en balanza',         $this->resumen['totalBalanza']],
            [''],
            ['--- BALANZA ---',            ''],
            ['Suma Debe',                  $this->bal['sumaDebe']],
            ['Suma Haber',                 $this->bal['sumaHaber']],
            ['Diferencia (Debe − Haber)', $difBalance],
            ['Cuadre de partida doble',    $difBalance <= 0.05 ? 'OK' : 'DIFERENCIA DETECTADA'],
            [''],
            ['--- HALLAZGOS ---',          ''],
            ['Incidencias Críticas',       $this->resumen['criticos']],
            ['Incidencias Medias',         $this->resumen['medios']],
            ['Incidencias Informativas',   $this->resumen['informativos']],
            ['Total hallazgos',            $this->resumen['total']],
            ['Estatus general',            $this->resumen['criticos'] > 0
                ? 'CON ERRORES'
                : ($this->resumen['medios'] > 0 ? 'CON OBSERVACIONES' : 'CORRECTO')],
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                  'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF008080']]],
        ];
    }
}

// =============================================================================
// Hoja 2 – Hallazgos detallados
// =============================================================================

class ContabilidadHallazgosSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles
{
    public function __construct(private array $hallazgos) {}

    public function title(): string { return 'Hallazgos'; }

    public function headings(): array
    {
        return ['Código', 'Nivel', 'Tipo', 'Cuenta', 'Descripción', 'Recomendación'];
    }

    public function array(): array
    {
        return array_map(fn($h) => [
            $h['codigo'],
            strtoupper($h['nivel']),
            $h['tipo'],
            $h['cuenta'],
            $h['descripcion'],
            $h['recomendacion'],
        ], $this->hallazgos);
    }

    public function styles(Worksheet $sheet): array
    {
        $styles = [
            1 => ['font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                  'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF343A40']]],
        ];

        $row = 2;
        foreach ($this->hallazgos as $h) {
            $color = match($h['nivel']) {
                'critico' => 'FFFCE4E4',
                'medio'   => 'FFFFF3CD',
                default   => 'FFD1ECF1',
            };
            $styles[$row] = ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $color]]];
            $row++;
        }

        return $styles;
    }
}

// =============================================================================
// Hoja 3 – Balanza de comprobación
// =============================================================================

class ContabilidadBalanzaSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles
{
    public function __construct(
        private array $tablaBalanza,
        private bool  $hayAnterior
    ) {}

    public function title(): string { return 'Balanza'; }

    public function headings(): array
    {
        $cols = [
            'Num. Cta', 'Descripción', 'Nivel', 'Natur', 'CodAgrup',
            'Saldo Inicial', 'Debe', 'Haber', 'Saldo Final', 'Var. % (periodo)',
        ];
        if ($this->hayAnterior) {
            $cols[] = 'Saldo Final Anterior';
            $cols[] = 'Var. % (inter-periodo)';
        }
        $cols[] = 'En Catálogo';
        return $cols;
    }

    public function array(): array
    {
        return array_map(function ($f) {
            $row = [
                $f['numCta'],
                $f['desc'],
                $f['nivel'],
                $f['natur'],
                $f['codAgrup'],
                $f['saldoIni'],
                $f['debe'],
                $f['haber'],
                $f['saldoFin'],
                $f['varInterna'],
            ];
            if ($this->hayAnterior) {
                $row[] = $f['saldoFinAnt'];
                $row[] = $f['varPeriodo'];
            }
            $row[] = $f['enCatalogo'] ? 'Sí' : 'No';
            return $row;
        }, $this->tablaBalanza);
    }

    public function styles(Worksheet $sheet): array
    {
        $styles = [
            1 => ['font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                  'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF343A40']]],
        ];

        $row = 2;
        foreach ($this->tablaBalanza as $f) {
            if (!$f['enCatalogo']) {
                $styles[$row] = ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFCE4E4']]];
            }
            $row++;
        }

        return $styles;
    }
}

// =============================================================================
// Hoja 4 – Resumen por tipo de cuenta
// =============================================================================

class ContabilidadTiposSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles
{
    public function __construct(private array $resumenTipos) {}

    public function title(): string { return 'Por Tipo de Cuenta'; }

    public function headings(): array
    {
        return ['Tipo de Cuenta', 'Prefijo CodAgrup', 'Núm. Cuentas', 'Saldo Final'];
    }

    public function array(): array
    {
        return array_map(fn($prefijo, $grupo) => [
            $grupo['label'],
            $prefijo . 'xx',
            $grupo['cuentas'],
            $grupo['saldoFin'],
        ], array_keys($this->resumenTipos), $this->resumenTipos);
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                  'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF008080']]],
        ];
    }
}

// =============================================================================
// Hoja 5 – Recomendaciones agrupadas por tipo
// =============================================================================

class ContabilidadRecomendacionesSheet implements FromArray, WithHeadings, ShouldAutoSize, WithTitle, WithStyles
{
    public function __construct(private array $hallazgosPorTipo) {}

    public function title(): string { return 'Recomendaciones'; }

    public function headings(): array
    {
        return ['Área', 'Código', 'Nivel', 'Cuenta', 'Recomendación'];
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->hallazgosPorTipo as $tipo => $items) {
            foreach ($items as $h) {
                $rows[] = [
                    $tipo,
                    $h['codigo'],
                    strtoupper($h['nivel']),
                    $h['cuenta'],
                    $h['recomendacion'],
                ];
            }
        }
        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                  'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF0D3349']]],
        ];
    }
}

// =============================================================================
// Export principal: agrupa las hojas anteriores
// =============================================================================

class ContabilidadElectronicaExport implements WithMultipleSheets
{
    public function __construct(
        private array  $resultado,
        private array  $tablaBalanza,
        private array  $resumenTipos,
        private array  $hallazgosPorTipo,
        private string $periodoLabel
    ) {}

    public function sheets(): array
    {
        $bal = $this->resultado['balanza'];
        $cat = $this->resultado['catalogo'];

        return [
            new ContabilidadResumenSheet(
                $this->resultado['resumen'],
                $bal,
                $cat,
                $this->periodoLabel
            ),
            new ContabilidadHallazgosSheet($this->resultado['hallazgos']),
            new ContabilidadBalanzaSheet(
                $this->tablaBalanza,
                $this->resultado['balanzaAnterior'] !== null
            ),
            new ContabilidadTiposSheet($this->resumenTipos),
            new ContabilidadRecomendacionesSheet($this->hallazgosPorTipo),
        ];
    }
}

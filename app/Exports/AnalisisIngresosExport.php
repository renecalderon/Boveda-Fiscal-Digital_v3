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

class AnalisisIngresosExport implements WithMultipleSheets
{
    /** Color ARGB del encabezado por categoría */
    private const CAT_COLOR = [
        'Factura PUE'            => 'FF0D3B8E',
        'Factura PPD'            => 'FF0D3B8E',
        'Anticipo'               => 'FF0D3B8E',
        'Aplicacion de Anticipo' => 'FF0D3B8E',
        'Notas de Credito'       => 'FF842029',
        'Complemento de Pagos'   => 'FF155724',
        'Sueldos'                => 'FF3D0C8C',
        'Asimilados'             => 'FF3D0C8C',
        'No identificado'        => 'FF495057',
    ];

    /** Estructura reducida: sólo para las categorías sin detalle completo (nómina). */
    private const DETALLE_HEADINGS = [
        '#', 'UUID', 'Fecha', 'Serie', 'Folio', 'Tipo',
        'RFC Emisor', 'Nombre Emisor', 'RFC Receptor', 'Nombre Receptor',
        'Subtotal', 'IVA', 'Total', 'Método Pago', 'Forma Pago', 'Status',
    ];

    /**
     * @param array $detallePorCategoria [categoria => ['headings' => [...], 'rows' => [...]]]
     *        Detalle con la estructura completa (la misma que se ve en el dashboard).
     *        Las categorías que no vengan aquí caen a DETALLE_HEADINGS.
     */
    public function __construct(
        private array  $analisis,
        private string $rfc,
        private string $fi,
        private string $ff,
        private array  $canceladosPeriodo = [],
        private bool   $puedeNomina = false,
        private array  $refacturaciones = [],
        private array  $detallePorCategoria = [],
        private array  $canceladosPosteriores = []
    ) {}

    /** Documentos procesados; alimenta la columna "Comprobantes" de Mis Reportes. */
    public function totalDocs(): int
    {
        return (int) ($this->analisis['resumen']['total_docs'] ?? 0);
    }

    public function sheets(): array
    {
        $sheets = [
            $this->makeSheet('Resumen',             'FF343A40',
                ['Categoría', 'Vig.Docs', 'Subtotal', 'IVA', 'Total Vigente', 'Can.Docs', 'Total Cancelado', 'ISR Ret', 'IVA Ret'],
                $this->rowsCategoria()),

            $this->makeSheet('Impuestos',           'FF343A40',
                ['Concepto', 'Importe'],
                $this->rowsImpuestos()),

            $this->makeSheet('Evolucion Mensual',   'FF155724',
                ['Mes', 'Facturas (#)', 'Total Ingresos', 'NC/Egresos (#)', 'Total NC', 'Cobrado (Comp.Pago)', 'Neto (I-E)'],
                $this->rowsMensual()),

            $this->makeSheet('PUE-PPD y Forma Pago','FF0C5460',
                ['Concepto', 'Documentos', 'Total'],
                $this->rowsMetodo()),

            $this->makeSheet('Top 15 Receptores',   'FF533F03',
                ['#', 'RFC', 'Nombre', 'Facturas', 'Subtotal', 'IVA', 'Total', '% del Total'],
                $this->rowsReceptores()),
        ];

        $headingsCancelados = ['#', 'UUID', 'Fecha Emisión', 'Fecha Cancelación', 'Serie-Folio', 'Categoría', 'Tipo', 'RFC Receptor', 'Nombre Receptor', 'Subtotal', 'IVA', 'Total'];

        // ── Cancelados del periodo (emitidos antes) ─────────────────────────
        if (!empty($this->canceladosPeriodo['docs'])) {
            $sheets[] = $this->makeSheet('Cancelados del Periodo', 'FF842029',
                $headingsCancelados,
                $this->rowsCancelados($this->canceladosPeriodo));
        }

        // ── Emitidos en el periodo, cancelados después ──────────────────────
        if (!empty($this->canceladosPosteriores['docs'])) {
            $sheets[] = $this->makeSheet('Cancelados Posteriores', 'FF842029',
                $headingsCancelados,
                $this->rowsCancelados($this->canceladosPosteriores));
        }

        // ── Refacturaciones (sustitución tipoRelación 04) ──────────────────
        if (!empty($this->refacturaciones['docs'])) {
            $sheets[] = $this->makeSheet('Refacturaciones', 'FF842029',
                ['#',
                 'Sust. Serie-Folio', 'Sust. UUID', 'Sust. Fecha', 'Sust. Total', 'Sust. Estado SAT',
                 'RFC Receptor', 'Nombre Receptor',
                 'Previo Serie-Folio', 'Previo UUID', 'Previo Fecha', 'Previo Total', 'Previo Estado SAT', 'Previo Fecha Cancelación',
                 'Resultado'],
                $this->rowsRefacturaciones());
        }

        // ── Una hoja de detalle por categoría ──────────────────────────────
        $nominaCats = ['Sueldos', 'Asimilados'];
        foreach ($this->analisis['docsPorCategoria'] ?? [] as $cat => $docs) {
            if (empty($docs)) continue;
            if (in_array($cat, $nominaCats) && !$this->puedeNomina) continue;

            $titulo = substr($cat, 0, 31);
            $color  = self::CAT_COLOR[$cat] ?? 'FF343A40';

            $sheets[] = isset($this->detallePorCategoria[$cat])
                ? $this->makeSheet($titulo, $color,
                    $this->detallePorCategoria[$cat]['headings'],
                    $this->detallePorCategoria[$cat]['rows'])
                : $this->makeSheet($titulo, $color, self::DETALLE_HEADINGS, $this->rowsDetalleCat($docs));
        }

        return $sheets;
    }

    // ── Constructores de hojas ──────────────────────────────────────────────

    private function makeSheet(string $title, string $headerColor, array $headings, array $data): object
    {
        return new class($title, $headerColor, $headings, $data) implements FromArray, WithTitle, WithHeadings, ShouldAutoSize, WithStyles {
            public function __construct(
                private string $t,
                private string $c,
                private array  $h,
                private array  $d
            ) {}
            public function title(): string   { return $this->t; }
            public function headings(): array { return $this->h; }
            public function array(): array    { return $this->d; }
            public function styles(Worksheet $sheet): array {
                return [
                    1 => [
                        'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $this->c]],
                    ],
                ];
            }
        };
    }

    // ── Datos por hoja ──────────────────────────────────────────────────────

    private function rowsCategoria(): array
    {
        $rows = [];
        foreach ($this->analisis['porCategoria'] as $cat => $d) {
            $rows[] = [
                $cat,
                $d['vig_count'],
                round($d['vig_subtotal'], 2),
                round($d['vig_iva'],      2),
                round($d['vig_total'],    2),
                $d['can_count'],
                round($d['can_total'],    2),
                round($d['isr_ret'],      2),
                round($d['iva_ret'],      2),
            ];
        }
        return $rows;
    }

    private function rowsImpuestos(): array
    {
        $r = $this->analisis['resumen'];
        return [
            ['IVA Trasladado al 16%',              round($r['iva_16'],    2)],
            ['IVA Trasladado al 0%',               round($r['iva_0'],     2)],
            ['Total IVA Trasladado',               round($r['iva_16'] + $r['iva_0'], 2)],
            ['ISR Retenido (te retuvieron)',        round($r['isr_ret'],   2)],
            ['IVA Retenido (te retuvieron)',        round($r['iva_ret'],   2)],
            ['IVA Neto a Enterar (16% - IVA Ret)', round($r['iva_16'] - $r['iva_ret'], 2)],
        ];
    }

    private function rowsMensual(): array
    {
        $rows = [];
        foreach ($this->analisis['porMes'] as $mes => $d) {
            $rows[] = [
                $mes,
                $d['count_i'],
                round($d['ingreso'],  2),
                $d['count_e'],
                round($d['egreso'],   2),
                round($d['cobrado'],  2),
                round($d['ingreso'] - $d['egreso'], 2),
            ];
        }
        return $rows;
    }

    private function rowsMetodo(): array
    {
        $rows = [['-- MÉTODO DE PAGO (Facturas vigentes tipo I) --']];
        foreach ($this->analisis['porMetodoPago'] as $met => $d) {
            $label = match($met) {
                'PUE' => 'PUE – Pago en una sola exhibición',
                'PPD' => 'PPD – Pago en parcialidades o diferido',
                default => $met,
            };
            $rows[] = [$label, $d['count'], round($d['total'], 2)];
        }

        $rows[] = [];
        $rows[] = ['-- FORMA DE PAGO (solo Facturas PUE vigentes) --'];
        foreach ($this->analisis['porFormaPago'] as $fp => $d) {
            $rows[] = [$d['nombre'] . " ($fp)", $d['count'], round($d['total'], 2)];
        }

        $rows[] = [];
        $rows[] = ['-- FORMA DE PAGO CONSOLIDADA (Anticipos + Facturas PUE + Comp. de Pago vigentes) --'];
        foreach ($this->analisis['porFormaPagoConsolidado'] as $fp => $d) {
            $rows[] = [$d['nombre'] . " ($fp)", $d['count'], round($d['total'], 2)];
        }

        return $rows;
    }

    private function rowsReceptores(): array
    {
        $factTotal = $this->analisis['resumen']['fact_total'];
        $rows = [];
        $i = 1;
        foreach ($this->analisis['topReceptores'] as $clave => $d) {
            $pct = $factTotal > 0 ? round($d['total'] / $factTotal * 100, 2) : 0;
            $rows[] = [
                $i++,
                $d['rfc'],
                $d['nombre'],
                $d['count'],
                round($d['subtotal'], 2),
                round($d['iva'],      2),
                round($d['total'],    2),
                $pct,
            ];
        }
        return $rows;
    }

    private function rowsCancelados(array $bloque): array
    {
        $rows = [];
        $i = 1;
        foreach ($bloque['docs'] as $d) {
            $rows[] = [
                $i++,
                strtoupper($d['uuid']         ?? ''),
                substr($d['fecha']    ?? '', 0, 10),
                substr($d['fecha_can']?? '', 0, 10),
                $d['serie_folio']  ?? '',
                $d['categoria']    ?? '',
                $d['tipo']         ?? '',
                $d['rfc_receptor'] ?? '',
                $d['nombre']       ?? '',
                round((float)($d['subtotal'] ?? 0), 2),
                round((float)($d['iva']      ?? 0), 2),
                round((float)($d['total']    ?? 0), 2),
            ];
        }
        return $rows;
    }

    private function rowsRefacturaciones(): array
    {
        $rows = [];
        $i = 1;
        foreach ($this->refacturaciones['docs'] as $d) {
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

    private function rowsDetalleCat(array $docs): array
    {
        $rows = [];
        $i = 1;
        foreach ($docs as $d) {
            $rows[] = [
                $i++,
                strtoupper($d['uuid']          ?? ''),
                $d['fecha']                    ?? '',
                $d['serie']                    ?? '',
                $d['folio']                    ?? '',
                $d['tipo']                     ?? '',
                $d['rfcEmisor']                ?? '',
                $d['nombreEmisor']             ?? '',
                $d['rfcReceptor']              ?? '',
                $d['nombreReceptor']           ?? '',
                round((float)($d['subtotal']   ?? 0), 2),
                round((float)($d['iva']        ?? 0), 2),
                round((float)($d['total']      ?? 0), 2),
                $d['metodoPago']               ?? '',
                $d['formaPago']                ?? '',
                $d['status']                   ?? '',
            ];
        }
        return $rows;
    }
}

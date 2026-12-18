<?php

namespace App\Jobs;

use App\Models\ReportExport;
use App\Services\AnalisisIngresosReporteService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Genera en segundo plano el Excel del módulo "Análisis de Ingresos" para periodos
 * amplios y lo deja listo en "Mis Reportes".
 *
 * El archivo lleva una hoja por categoría con la estructura completa (~80 columnas),
 * lo que implica varios recorridos de la colección y mucha memoria en PhpSpreadsheet.
 * En el worker eso no tumba la petición web con un HTTP 500 ni choca contra el
 * max_execution_time de PHP-FPM.
 */
class GenerarAnalisisIngresosJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Un solo intento: si revienta, se marca failed (no reintentar trabajo pesado). */
    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public int $reportId) {}

    public function handle(): void
    {
        elevarMemoria('2G');

        $report = ReportExport::find($this->reportId);
        if (!$report || $report->status === 'completed') {
            return;
        }

        $report->update(['status' => 'processing']);

        $fi = $report->fecha_inicial->toDateString();
        $ff = $report->fecha_final->toDateString();

        // El permiso se evaluó al encolar: el job no tiene usuario autenticado.
        $puedeNomina = (bool) ($report->filtros['puede_nomina'] ?? false);

        $export = app(AnalisisIngresosReporteService::class)
            ->construirExport($report->rfc, $fi, $ff, $puedeNomina);

        $internalPath = 'reportes/analisis_ingresos_' . $report->rfc . '_' . $report->id . '.xlsx';

        Excel::store($export, $internalPath, 'local');

        $report->update([
            'status'       => 'completed',
            'file_path'    => $internalPath,
            'file_name'    => 'Analisis de Ingresos - ' . $report->rfc . ' (' . $fi . ' al ' . $ff . ').xlsx',
            'rows'         => $export->totalDocs(),
            'completed_at' => now(),
            'error'        => null,
        ]);
    }

    public function failed(\Throwable $e): void
    {
        $report = ReportExport::find($this->reportId);
        if ($report) {
            $report->update([
                'status' => 'failed',
                'error'  => mb_substr($e->getMessage(), 0, 1000),
            ]);
        }
    }
}

<?php

namespace App\Jobs;

use App\Models\ReportExport;
use App\Services\EmitidasReporteService;
use App\Services\RecibidasReporteService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Genera el reporte de Facturas Emitidas/Recibidas para periodos grandes, en
 * segundo plano, y deja el archivo listo para descargar.
 *
 * Escribe un CSV en streaming (fila por fila con fputcsv): a diferencia de
 * PhpSpreadsheet/.xlsx —que materializa todas las celdas en memoria y agota la
 * RAM en periodos grandes— el writer aquí usa memoria O(1). El CSV se abre
 * nativamente en Excel. Los reportes chicos siguen exportándose como .xlsx
 * desde el controlador.
 *
 * Corre en el worker (aislado de PHP-FPM), por lo que puede usar más memoria
 * sin tirar la petición web con un HTTP 500.
 */
class GenerarReporteExcelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Un solo intento: si revienta, se marca failed (no reintentar trabajo pesado). */
    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public int $reportId)
    {
    }

    public function handle(): void
    {
        elevarMemoria('2G');

        $report = ReportExport::find($this->reportId);
        if (!$report || $report->status === 'completed') {
            return;
        }

        $report->update(['status' => 'processing']);

        $servicio = $report->tipo === 'emitidas'
            ? app(EmitidasReporteService::class)
            : app(RecibidasReporteService::class);

        $filtros = $report->filtros ?? [];

        $internalPath = 'reportes/' . $report->tipo . '_' . $report->rfc . '_' . $report->id . '.csv';
        $fullPath     = storage_path('app/' . $internalPath);
        @mkdir(dirname($fullPath), 0775, true);

        $handle = fopen($fullPath, 'w');
        if ($handle === false) {
            throw new \RuntimeException('No se pudo crear el archivo del reporte: ' . $fullPath);
        }

        // Generación por lotes: memoria acotada al tamaño del lote, no al total.
        $num = $servicio->generarCsv($filtros, $handle);

        fclose($handle);

        $report->update([
            'status'       => 'completed',
            'file_path'    => $internalPath,
            'file_name'    => $this->nombreDescarga($report),
            'rows'         => $num,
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

    private function nombreDescarga(ReportExport $report): string
    {
        $fi = optional($report->fecha_inicial)->toDateString();
        $ff = optional($report->fecha_final)->toDateString();

        return 'Facturas ' . $report->tipo_label . ' - ' . $report->rfc . ' (' . $fi . ' al ' . $ff . ').csv';
    }
}

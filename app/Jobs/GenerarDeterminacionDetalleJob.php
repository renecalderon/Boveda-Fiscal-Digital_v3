<?php

namespace App\Jobs;

use App\Exports\DeterminacionDetalleExport;
use App\Exports\Sheets\DeterminacionResumenSheet;
use App\Models\ReportExport;
use App\Services\DeterminacionImpuestosService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Genera, en segundo plano, el Excel de detalle del módulo "Determinación de
 * Impuestos": una hoja por tab con los documentos que lo alimentan, para
 * auditar que se consideró el 100% de la información. Queda listo en
 * "Mis Reportes" para descargar.
 */
class GenerarDeterminacionDetalleJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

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

        $filtros   = $report->filtros ?? [];
        $ejercicio = (int) ($filtros['ejercicio'] ?? 0);
        $mes       = (int) ($filtros['mes'] ?? 0);

        $detalle = app(DeterminacionImpuestosService::class)->detalle($report->rfc, $ejercicio, $mes);

        // Cálculo agregado guardado, para la hoja "Resumen" (mismas tablas que el
        // dashboard/PDF). Si no existe, el export omite esa hoja sin error.
        $calculo = \App\Models\DeterminacionImpuestoCalculo::ultimoCompletado($report->rfc, $ejercicio, $mes);
        $resumen = $calculo?->datos();

        // Tabla de encabezado de la hoja Resumen (igual que el PDF); quien lo generó
        // es quien solicitó el reporte.
        $encabezado = DeterminacionResumenSheet::encabezado($report->razon_social, $report->user, $calculo, now());

        $internalPath = 'reportes/determinacion_' . $report->rfc . '_' . $report->id . '.xlsx';

        Excel::store(
            new DeterminacionDetalleExport($detalle, $this->etiqueta($ejercicio, $mes), $resumen, $this->nombreMesCorto($mes), $encabezado),
            $internalPath,
            'local'
        );

        $rows = array_sum(array_map('count', $detalle));

        $report->update([
            'status'       => 'completed',
            'file_path'    => $internalPath,
            'file_name'    => 'Determinacion de Impuestos (detalle) - ' . $report->rfc . ' - ' . $this->etiqueta($ejercicio, $mes) . '.xlsx',
            'rows'         => $rows,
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

    private function etiqueta(int $ejercicio, int $mes): string
    {
        return $this->nombreMesCorto($mes) . ' ' . $ejercicio;
    }

    private function nombreMesCorto(int $mes): string
    {
        $meses = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
                  'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
        return (string) ($meses[$mes] ?? $mes);
    }
}

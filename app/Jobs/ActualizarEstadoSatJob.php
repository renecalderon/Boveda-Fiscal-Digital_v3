<?php

namespace App\Jobs;

use App\Models\SatEstadoEjecucion;
use App\Services\Sat\EstadoCfdiActualizador;
use App\Services\Sat\SatScraperService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Ejecuta en segundo plano la actualización de estado de una ejecución:
 *   1. Consulta al SAT (scraping del portal con FIEL) los CFDIs cancelados del
 *      rango; el scraper devuelve estado y fecha de cancelación juntos.
 *   2. Marca esos CFDIs como "Cancelado" (+ @fechadecancelacion) en Mongo y
 *      reporta el resultado de inmediato (status "normalizando").
 *   3. Encola NormalizarVigentesJob para la normalización a "Vigente", que en
 *      rangos grandes es lenta y no debe retener el reporte de cancelados.
 */
class ActualizarEstadoSatJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Sin reintentos automáticos: el scraping con FIEL no es idempotente barato. */
    public int $tries = 1;

    public int $timeout;

    public function __construct(public int $ejecucionId)
    {
        $this->timeout = (int) config('sat.job_timeout', 1800);
        // Cola dedicada del SAT: el scraping con FIEL es lento y no debe
        // retrasar las determinaciones que corren en la cola `default`.
        $this->onQueue(config('sat.queue', 'sat'));
    }

    public function handle(EstadoCfdiActualizador $actualizador, SatScraperService $scraper): void
    {
        $ejecucion = SatEstadoEjecucion::find($this->ejecucionId);
        if (!$ejecucion || $ejecucion->status === 'completed') {
            return;
        }

        $ejecucion->update(['status' => 'processing']);

        $fi = $ejecucion->fecha_inicial->toDateString();
        $ff = $ejecucion->fecha_final->toDateString();

        // 1. Consultar al SAT (scraper) los cancelados; trae estado y fecha.
        $cancelados = $scraper->listarCancelados($ejecucion->rfc, $ejecucion->tipo, $fi, $ff);

        // 1.b Cota de cordura antes de escribir nada.
        $this->verificarProporcion($actualizador, $ejecucion, count($cancelados), $fi, $ff);

        // 2. Aplicar la cancelación (estado + @fechadecancelacion) en Mongo.
        $marcados = $actualizador->marcarCancelados($ejecucion->rfc, $ejecucion->tipo, $cancelados);

        // Se reporta cancelados de inmediato y se pasa a "normalizando": el badge
        // sigue girando pero el usuario ya ve el resultado de cancelados.
        $ejecucion->update([
            'status'     => 'normalizando',
            'cancelados' => $marcados,
            'mensaje'    => sprintf(
                'Cancelados actualizados: %d (de %d reportados por el SAT).',
                $marcados,
                count($cancelados)
            ),
        ]);

        // 3. Normalización a "Vigente" en su propio job (lenta en rangos grandes).
        NormalizarVigentesJob::dispatch($ejecucion->id);
    }

    /**
     * Aborta la ejecución si el SAT reporta como cancelada una porción
     * desproporcionada del rango. Es la red de seguridad ante un portal que
     * devuelve listados sin filtrar: el 2026-08-26 la ejecución #117 marcó 457
     * de 1192 emitidas (38%) cuando las canceladas reales del mes eran 4.
     * Se lanza ANTES de tocar Mongo, así que fallar aquí no deja nada a medias.
     */
    private function verificarProporcion(
        EstadoCfdiActualizador $actualizador,
        SatEstadoEjecucion $ejecucion,
        int $reportados,
        string $fi,
        string $ff
    ): void {
        $maximo = (float) config('sat.max_cancelados_ratio', 0.30);

        // Cota desactivada, o un volumen tan bajo que la proporción no dice nada.
        if ($maximo <= 0 || $reportados < 20) {
            return;
        }

        $coleccion = $ejecucion->tipo === 'Emitidas' ? 'EmitidasSAT' : 'RecibidasSAT';
        $total     = $actualizador->contarEnRango($ejecucion->rfc, $coleccion, $fi, $ff);
        if ($total <= 0) {
            return;
        }

        $proporcion = $reportados / $total;
        if ($proporcion <= $maximo) {
            return;
        }

        throw new \RuntimeException(sprintf(
            'El SAT reportó %d de %d CFDIs del rango como cancelados (%.1f%%), por encima del máximo ' .
            'permitido (%.1f%%). No se modificó nada: el portal probablemente devolvió el listado sin ' .
            'filtrar. Vuelve a intentarlo; si el porcentaje es legítimo, ajusta SAT_MAX_CANCELADOS_RATIO.',
            $reportados,
            $total,
            $proporcion * 100,
            $maximo * 100
        ));
    }

    public function failed(\Throwable $e): void
    {
        $ejecucion = SatEstadoEjecucion::find($this->ejecucionId);
        if ($ejecucion) {
            $ejecucion->update([
                'status'  => 'failed',
                'mensaje' => mb_substr($this->formatearError($e), 0, 1000),
            ]);
        }
    }

    /** Encadena el mensaje de la excepción con sus causas (getPrevious) para
     *  exponer el motivo real (DNS, timeout, TLS) que suele venir anidado. */
    private function formatearError(\Throwable $e): string
    {
        $partes = [];
        $actual = $e;
        $limite = 0;
        while ($actual !== null && $limite < 5) {
            $partes[] = trim(class_basename($actual) . ': ' . $actual->getMessage());
            $actual = $actual->getPrevious();
            $limite++;
        }
        return implode(' ⇐ ', array_unique($partes));
    }
}

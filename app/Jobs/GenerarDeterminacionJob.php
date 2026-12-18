<?php

namespace App\Jobs;

use App\Models\DeterminacionImpuestoCalculo;
use App\Services\DeterminacionImpuestosService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Calcula en segundo plano una corrida de la determinación y guarda el
 * resultado serializado en el histórico (determinacion_impuestos_calculos).
 * Corre aparte del request web para no agotar el timeout con RFC de muchos CFDIs.
 */
class GenerarDeterminacionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout;

    public function __construct(public int $calculoId, public bool $forzar = false)
    {
        $this->timeout = (int) config('determinacion.job_timeout', 1800);
    }

    public function handle(DeterminacionImpuestosService $servicio): void
    {
        $calculo = DeterminacionImpuestoCalculo::find($this->calculoId);
        if (!$calculo || $calculo->status === 'completed') {
            return;
        }

        elevarMemoria('1G');
        set_time_limit($this->timeout);

        $calculo->update(['status' => 'processing']);

        $datos = $servicio->generar($calculo->rfc, $calculo->ejercicio, $calculo->mes, $this->forzar);

        $calculo->update([
            'status'       => 'completed',
            'payload'      => serialize($datos),
            'mensaje'      => null,
            'calculado_at' => now(),
        ]);
    }

    public function failed(\Throwable $e): void
    {
        $calculo = DeterminacionImpuestoCalculo::find($this->calculoId);
        if ($calculo) {
            $calculo->update([
                'status'  => 'failed',
                'mensaje' => mb_substr(class_basename($e) . ': ' . $e->getMessage(), 0, 1000),
            ]);
        }
    }
}

<?php

namespace App\Jobs;

use App\Models\SatEstadoEjecucion;
use App\Services\Sat\ConsultaEstadoCfdiService;
use App\Services\Sat\EstadoCfdiActualizador;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Segunda fase (desacoplada) del módulo "Actualizar estado": resuelve el
 * @estadosat de los documentos del rango que aún no tienen un valor válido
 * ("Vigente"/"Cancelado"). En lugar de asumir "Vigente" por descarte, consulta
 * el estado actual de cada uno en el web service del SAT (por UUID, sin FIEL) y
 * fija el estado real que reporte; los que el SAT no encuentra o que fallan la
 * consulta se dejan sin tocar. Corre en su propio job para NO retener el
 * reporte de cancelados —que ya se resolvió en ActualizarEstadoSatJob—, pues
 * consultar documento por documento puede tardar. Al terminar deja la ejecución
 * en "completed" y compone el mensaje final.
 */
class NormalizarVigentesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Sin reintentos automáticos: es una escritura masiva no idempotente barata. */
    public int $tries = 1;

    public int $timeout;

    public function __construct(public int $ejecucionId)
    {
        $this->timeout = (int) config('sat.job_timeout', 1800);
        // Misma cola dedicada del SAT que ActualizarEstadoSatJob (fase 2, también lenta).
        $this->onQueue(config('sat.queue', 'sat'));
    }

    public function handle(EstadoCfdiActualizador $actualizador, ConsultaEstadoCfdiService $consultaEstado): void
    {
        $ejecucion = SatEstadoEjecucion::find($this->ejecucionId);
        if (!$ejecucion) {
            return;
        }

        $coleccion = $ejecucion->tipo === 'Emitidas' ? 'EmitidasSAT' : 'RecibidasSAT';
        $fi = $ejecucion->fecha_inicial->toDateString();
        $ff = $ejecucion->fecha_final->toDateString();

        // Documentos del rango cuyo @estadosat aún no es Vigente ni Cancelado.
        $candidatos = $actualizador->candidatosNormalizacion($ejecucion->rfc, $coleccion, $fi, $ff);

        // Se consulta el estado real de cada uno en el SAT (no se asume Vigente).
        $vigentes   = [];
        $cancelados = [];
        foreach ($candidatos as $c) {
            $estado = $consultaEstado->consultarEstado($c['comprobante'], $c['uuid']);
            if ($estado === 'Vigente') {
                $vigentes[] = $c['uuid'];
            } elseif ($estado === 'Cancelado') {
                $cancelados[] = ['uuid' => $c['uuid']];
            }
            // null: el SAT no lo encontró o falló la consulta → se deja sin tocar.
        }

        $normalizados = $actualizador->marcarVigentes($ejecucion->rfc, $coleccion, $vigentes);
        if ($cancelados !== []) {
            $actualizador->marcarCancelados($ejecucion->rfc, $ejecucion->tipo, $cancelados);
        }

        // Antepone su parte al mensaje de cancelados que ya dejó el job principal.
        $ejecucion->update([
            'status'       => 'completed',
            'normalizados' => $normalizados,
            'mensaje'      => sprintf(
                'Verificados en el SAT: %d · Vigentes: %d · Cancelados detectados: %d · %s',
                count($candidatos),
                $normalizados,
                count($cancelados),
                $ejecucion->mensaje
            ),
            'completed_at' => now(),
        ]);
    }

    /** Si falla la normalización, los cancelados YA se aplicaron: se marca la
     *  ejecución como completada dejando constancia del error de normalización. */
    public function failed(\Throwable $e): void
    {
        $ejecucion = SatEstadoEjecucion::find($this->ejecucionId);
        if ($ejecucion) {
            $ejecucion->update([
                'status'       => 'completed',
                'mensaje'      => mb_substr(
                    sprintf('No se pudo normalizar a Vigente (%s). %s', class_basename($e), $ejecucion->mensaje),
                    0,
                    1000
                ),
                'completed_at' => now(),
            ]);
        }
    }
}

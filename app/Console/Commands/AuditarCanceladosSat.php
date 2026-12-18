<?php

namespace App\Console\Commands;

use App\Models\Empresa;
use App\Models\SatEstadoEjecucion;
use App\Services\Sat\EstadoCfdiActualizador;
use Illuminate\Console\Command;

/**
 * Busca en todos los RFCs la huella de una marcación masiva errónea de
 * cancelaciones: documentos con @estadosat = "Cancelado" pero SIN
 * @fechadecancelacion (una cancelación real siempre trae su fecha del SAT).
 *
 * Complementa el conteo con las ejecuciones de "Actualizar estado" que
 * escribieron un volumen sospechoso, para poder ubicar cuándo ocurrió.
 * Sólo lee: no modifica nada. La corrección va con sat:reparar-estado.
 *
 *   php artisan sat:auditar-cancelados
 *   php artisan sat:auditar-cancelados --desde=2026-08-01 --hasta=2026-08-31
 *   php artisan sat:auditar-cancelados --rfc=ACA090512JI4 --umbral=5
 */
class AuditarCanceladosSat extends Command
{
    protected $signature = 'sat:auditar-cancelados
                            {--rfc=* : Limita la auditoría a estos RFCs (por defecto, todas las empresas)}
                            {--desde= : Fecha inicial de emisión (Y-m-d); sin ella se audita el histórico}
                            {--hasta= : Fecha final de emisión (Y-m-d)}
                            {--umbral=10 : A partir de cuántos "Cancelado sin fecha" se marca un RFC como sospechoso}';

    protected $description = 'Audita todos los RFCs en busca de CFDIs marcados como Cancelado sin fecha de cancelación (marcación masiva errónea)';

    public function handle(EstadoCfdiActualizador $actualizador): int
    {
        $rfcs = $this->resolverRfcs();
        if ($rfcs === []) {
            $this->error('No hay RFCs que auditar.');
            return self::FAILURE;
        }

        $fi = $this->option('desde');
        $ff = $this->option('hasta');
        if (($fi === null) !== ($ff === null)) {
            $this->error('--desde y --hasta se usan juntos (o ninguno, para el histórico completo).');
            return self::FAILURE;
        }

        $umbral = (int) $this->option('umbral');
        $this->info('Auditando ' . count($rfcs) . ' RFC(s) · ' . ($fi === null ? 'todo el histórico' : "{$fi} → {$ff}"));

        $filas        = [];
        $sospechosos  = [];
        $totalSinFecha = 0;

        $barra = $this->output->createProgressBar(count($rfcs));
        $barra->start();

        foreach ($rfcs as $rfc) {
            foreach (['EmitidasSAT', 'RecibidasSAT'] as $coleccion) {
                try {
                    $r = $actualizador->resumenCancelados($rfc, $coleccion, $fi, $ff);
                } catch (\Throwable $e) {
                    // BD o colección inexistente para ese RFC: no es un hallazgo.
                    continue;
                }

                if ($r['cancelados'] === 0) {
                    continue;
                }

                $totalSinFecha += $r['sin_fecha'];
                $sospechoso = $r['sin_fecha'] >= $umbral;
                if ($sospechoso) {
                    $sospechosos[] = $rfc;
                }

                $filas[] = [
                    $sospechoso ? "<fg=red>{$rfc}</>" : $rfc,
                    $coleccion,
                    $r['total'],
                    $r['cancelados'],
                    $r['sin_fecha'],
                    $r['total'] > 0 ? sprintf('%.1f%%', $r['sin_fecha'] / $r['total'] * 100) : '-',
                ];
            }

            $barra->advance();
        }

        $barra->finish();
        $this->newLine(2);

        if ($filas === []) {
            $this->info('Sin cancelaciones registradas en el periodo. Nada que auditar.');
            return self::SUCCESS;
        }

        $this->table(
            ['RFC', 'Colección', 'Docs en rango', 'Cancelados', 'Sin fecha cancelación', '% del rango'],
            $filas
        );

        $sospechosos = array_values(array_unique($sospechosos));
        $this->newLine();
        $this->line("Total de 'Cancelado sin fecha': <fg=yellow>{$totalSinFecha}</>");

        if ($sospechosos === []) {
            $this->info("Ningún RFC supera el umbral de {$umbral}.");
            return self::SUCCESS;
        }

        $this->warn('RFCs sospechosos (≥ ' . $umbral . ' sin fecha): ' . implode(', ', $sospechosos));
        $this->mostrarEjecucionesSospechosas($sospechosos, $umbral);

        $this->newLine();
        $this->line('Para reparar, en seco primero:');
        foreach ($sospechosos as $rfc) {
            $acota = $fi === null ? '' : " --desde={$fi} --hasta={$ff}";
            $this->line("  php artisan sat:reparar-estado {$rfc}{$acota} --dry-run");
        }

        return self::SUCCESS;
    }

    /**
     * Ejecuciones del módulo con un volumen de cancelaciones ≥ umbral, para
     * ubicar cuándo se produjo la marcación masiva de cada RFC sospechoso.
     */
    private function mostrarEjecucionesSospechosas(array $rfcs, int $umbral): void
    {
        $ejecuciones = SatEstadoEjecucion::whereIn('rfc', $rfcs)
            ->where('cancelados', '>=', $umbral)
            ->orderByDesc('cancelados')
            ->limit(30)
            ->get();

        if ($ejecuciones->isEmpty()) {
            return;
        }

        $this->newLine();
        $this->line('Ejecuciones de "Actualizar estado" con ≥ ' . $umbral . ' cancelados (mayor volumen primero):');
        $this->table(
            ['#', 'RFC', 'Tipo', 'Desde', 'Hasta', 'Cancelados', 'Estado', 'Ejecutada'],
            $ejecuciones->map(fn ($e) => [
                $e->id,
                $e->rfc,
                $e->tipo,
                $e->fecha_inicial->toDateString(),
                $e->fecha_final->toDateString(),
                $e->cancelados,
                $e->status,
                $e->created_at->toDateTimeString(),
            ])->all()
        );
    }

    /** @return array<int,string> */
    private function resolverRfcs(): array
    {
        $rfcs = (array) $this->option('rfc');

        if ($rfcs === []) {
            $rfcs = Empresa::whereNotNull('rfc')->pluck('rfc')->all();
        }

        return collect($rfcs)
            ->map(fn ($r) => strtoupper(trim((string) $r)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}

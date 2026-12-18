<?php

namespace App\Console\Commands;

use App\Jobs\GenerarDeterminacionJob;
use App\Models\DeterminacionImpuestoCalculo;
use App\Models\Empresa;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Precalcula la determinación de impuestos de las empresas, mes a mes, desde
 * 2021 a la fecha, para llenar la caché/histórico (determinacion_impuestos_calculos)
 * y que el dashboard cargue al instante. Reutiliza GenerarDeterminacionJob.
 */
class CalcularDeterminacion extends Command
{
    protected $signature = 'determinacion:calcular
        {--rfc= : Limitar a un RFC (por defecto: todas las empresas)}
        {--desde=2021-01 : Mes inicial YYYY-MM}
        {--hasta= : Mes final YYYY-MM (por defecto: mes actual)}
        {--forzar : Recalcular aunque ya exista un cálculo completado}
        {--sync : Calcular en este proceso en vez de encolar (solo para rangos chicos)}
        {--cola= : Nombre de la cola donde encolar (para aislar del uso interactivo)}';

    protected $description = 'Precalcula la determinación de impuestos de todas las empresas, mes a mes, desde 2021 a la fecha.';

    public function handle(): int
    {
        $rfcs = $this->option('rfc')
            ? [strtoupper(trim($this->option('rfc')))]
            : Empresa::pluck('rfc')->filter()->map(fn ($r) => strtoupper(trim($r)))->unique()->values()->all();

        if (empty($rfcs)) {
            $this->error('No hay RFCs para procesar.');
            return self::FAILURE;
        }

        [$aiIni, $mIni] = $this->parseMes($this->option('desde') ?: '2021-01');
        [$aiFin, $mFin] = $this->parseMes($this->option('hasta') ?: Carbon::now()->format('Y-m'));

        $meses  = $this->rangoMeses($aiIni, $mIni, $aiFin, $mFin);
        $forzar = (bool) $this->option('forzar');
        $sync   = (bool) $this->option('sync');
        $cola   = $this->option('cola') ?: null;

        if (empty($meses)) {
            $this->error('El rango de meses es vacío (revisa --desde / --hasta).');
            return self::FAILURE;
        }

        $total = count($rfcs) * count($meses);
        $this->info(sprintf(
            '%d RFC × %d meses = %d combinaciones. Modo: %s%s.',
            count($rfcs), count($meses), $total,
            $sync ? 'síncrono (en este proceso)' : 'en cola',
            $cola ? " (cola: {$cola})" : ''
        ));

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $procesados = 0; $omitidos = 0; $errores = 0;

        foreach ($rfcs as $rfc) {
            foreach ($meses as [$ejercicio, $mes]) {
                try {
                    // Omitir si ya hay un cálculo completado o en proceso (salvo --forzar).
                    $ultimo = DeterminacionImpuestoCalculo::ultimo($rfc, $ejercicio, $mes);
                    if (!$forzar && $ultimo && ($ultimo->estaListo() || $ultimo->enProceso())) {
                        $omitidos++;
                        $bar->advance();
                        continue;
                    }

                    $calculo = DeterminacionImpuestoCalculo::create([
                        'rfc'       => $rfc,
                        'ejercicio' => $ejercicio,
                        'mes'       => $mes,
                        'status'    => 'pending',
                        'user_id'   => null, // corrida del sistema (backfill)
                    ]);

                    if ($sync) {
                        GenerarDeterminacionJob::dispatchSync($calculo->id, $forzar);
                    } else {
                        $job = GenerarDeterminacionJob::dispatch($calculo->id, $forzar);
                        if ($cola) {
                            $job->onQueue($cola);
                        }
                    }
                    $procesados++;
                } catch (\Throwable $e) {
                    $errores++;
                    $this->newLine();
                    $this->warn(sprintf('  ✗ %s %04d-%02d: %s', $rfc, $ejercicio, $mes, $e->getMessage()));
                }
                $bar->advance();
            }
        }

        $bar->finish();
        $this->newLine(2);
        $this->info(sprintf(
            'Listo. %s: %d · omitidos (ya calculados/en proceso): %d · errores: %d.',
            $sync ? 'Calculados' : 'Encolados', $procesados, $omitidos, $errores
        ));

        if (!$sync && $procesados > 0) {
            $this->line('Se procesarán en segundo plano; asegúrate de tener un worker corriendo (php artisan queue:work'
                . ($cola ? " --queue={$cola}" : '') . ').');
        }

        return self::SUCCESS;
    }

    /** 'YYYY-MM' → [año, mes]. */
    private function parseMes(string $ym): array
    {
        $partes = explode('-', trim($ym));
        $anio   = (int) ($partes[0] ?? 0);
        $mes    = (int) ($partes[1] ?? 1);
        return [$anio, max(1, min(12, $mes))];
    }

    /** Lista [[año, mes], …] desde (ai,mi) hasta (af,mf) inclusive, sin pasar del mes actual. */
    private function rangoMeses(int $ai, int $mi, int $af, int $mf): array
    {
        $cursor = Carbon::create($ai, $mi, 1)->startOfMonth();
        $fin    = Carbon::create($af, $mf, 1)->startOfMonth();
        $hoy    = Carbon::now()->startOfMonth();
        if ($fin->gt($hoy)) {
            $fin = $hoy; // no calcular meses futuros
        }

        $out = [];
        while ($cursor->lte($fin)) {
            $out[] = [(int) $cursor->year, (int) $cursor->month];
            $cursor->addMonthNoOverflow();
        }
        return $out;
    }
}

<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use App\Models\Empresa;
use App\Models\Emitida;
use Carbon\Carbon;

class ContarEmitidasMes extends Command
{
    protected $signature = 'emitidas:contar-mes
                            {--mes= : Mes a contar en formato YYYY-MM (por defecto, el mes pasado)}';

    protected $description = 'Cuenta los CFDI emitidos (EmitidasSAT) por empresa en un mes';

    public function handle(): int
    {
        // Rango del mes: el indicado con --mes o, por defecto, el mes pasado.
        $base = $this->option('mes')
            ? Carbon::createFromFormat('Y-m', $this->option('mes'))->startOfMonth()
            : Carbon::now()->subMonthNoOverflow()->startOfMonth();

        $desde = $base->copy()->startOfMonth()->format('Y-m-d\T00:00:00');
        $hasta = $base->copy()->endOfMonth()->format('Y-m-d\T23:59:59');

        $this->info("CFDI emitidos del {$desde} al {$hasta}");
        $this->line(str_repeat('─', 72));

        $filas = [];
        $total = 0;

        foreach (Empresa::orderBy('razonsocial')->get() as $empresa) {
            $rfc = strtoupper($empresa->rfc);

            // Cambiar la base de Mongo a la del RFC de la empresa.
            Config::set('database.connections.mongodb.database', $rfc);
            app('db')->purge('mongodb');

            try {
                $count = Emitida::where([
                    'comprobante.cfdi:emisor.@rfc' => $rfc,
                    'comprobante.@fecha'           => ['$gte' => $desde, '$lte' => $hasta],
                ])->count();
            } catch (\Throwable $e) {
                $this->warn("  ! {$rfc} ({$empresa->razonsocial}): {$e->getMessage()}");
                continue;
            }

            $total  += $count;
            $filas[] = [$rfc, mb_substr($empresa->razonsocial, 0, 45), $count];
        }

        $this->table(['RFC', 'Razón social', 'Emitidos'], $filas);
        $this->info("TOTAL emitidos: {$total}");

        return self::SUCCESS;
    }
}

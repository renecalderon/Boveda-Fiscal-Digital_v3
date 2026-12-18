<?php

namespace App\Console\Commands;

use App\Services\Sat\SatScraperService;
use Illuminate\Console\Command;

/**
 * Prueba SÍNCRONA del scraper del SAT (sin pasar por la cola). Sirve para
 * aislar si un resultado de 0 cancelados viene del servicio/scraper o del
 * contexto del worker.
 *
 *   php artisan sat:probar-cancelados ACA090512JI4 2026-05-01 2026-05-31 Emitidas
 */
class ProbarCanceladosSat extends Command
{
    protected $signature = 'sat:probar-cancelados {rfc} {fecha_inicial} {fecha_final} {tipo=Emitidas} {--estado=cancelados : cancelados|vigentes|todos}';

    protected $description = 'Consulta al SAT (síncrono) los CFDIs por estado y los lista, sin tocar Mongo';

    public function handle(SatScraperService $scraper): int
    {
        $rfc    = strtoupper($this->argument('rfc'));
        $tipo   = $this->argument('tipo');
        $fi     = $this->argument('fecha_inicial');
        $ff     = $this->argument('fecha_final');
        $estado = $this->option('estado');

        $this->info("Consultando SAT: RFC={$rfc} tipo={$tipo} estado={$estado} {$fi} → {$ff}");

        try {
            $cancelados = $scraper->listarPorEstado($rfc, $tipo, $fi, $ff, $estado);
        } catch (\Throwable $e) {
            $this->error(get_class($e) . ': ' . $e->getMessage());
            for ($p = $e->getPrevious(); $p; $p = $p->getPrevious()) {
                $this->error('  ⇐ ' . get_class($p) . ': ' . $p->getMessage());
            }
            return self::FAILURE;
        }

        $this->info('CFDIs reportados por el SAT: ' . count($cancelados));
        foreach ($cancelados as $c) {
            $this->line($c['uuid'] . ' | ' . $c['estado'] . ' | ' . $c['fechaCancelacion']);
        }

        return self::SUCCESS;
    }
}

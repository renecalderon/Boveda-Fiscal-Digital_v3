<?php

namespace App\Console\Commands;

use App\Models\Empresa;
use App\Services\Sat\ConsultaEstadoCfdiService;
use App\Services\Sat\EstadoCfdiActualizador;
use Illuminate\Console\Command;

/**
 * Repara los CFDIs marcados como "Cancelado" por error.
 *
 * Origen del problema: el portal del SAT puede perder el filtro de estado y
 * devolver el listado completo del día; el módulo "Actualizar estado" marcaba
 * todo lo devuelto como cancelado sin verificar el estado de cada renglón (ver
 * SatScraperService::coincideEstado, que ya lo impide). Los afectados quedaron
 * con @estadosat = "Cancelado" y SIN @fechadecancelacion.
 *
 * Ese "sin fecha" es sólo el criterio para *seleccionar* candidatos: la
 * corrección no se basa en él, sino en reconsultar cada UUID en el web service
 * público del SAT (ConsultaCFDIService, sin FIEL) y fijar el estado que reporte.
 * Los que el SAT confirme cancelados o no pueda resolver se dejan intactos.
 *
 * Relanzar el módulo NO repara nada: candidatosNormalizacion() excluye lo que ya
 * está en "Cancelado".
 *
 *   php artisan sat:reparar-estado ACA090512JI4 --desde=2026-08-01 --hasta=2026-08-26 --dry-run
 *   php artisan sat:reparar-estado ACA090512JI4 --desde=2026-08-01 --hasta=2026-08-26
 *   php artisan sat:reparar-estado --todos --desde=2026-08-01 --hasta=2026-08-31 --dry-run
 */
class RepararEstadoSat extends Command
{
    protected $signature = 'sat:reparar-estado
                            {rfc? : RFC a reparar (omitir si se usa --todos)}
                            {--todos : Recorre todas las empresas registradas}
                            {--desde= : Fecha inicial de emisión (Y-m-d); sin ella no se acota el periodo}
                            {--hasta= : Fecha final de emisión (Y-m-d)}
                            {--tipo=ambas : Emitidas | Recibidas | ambas}
                            {--limite=0 : Máximo de UUIDs a verificar por colección (0 = sin límite)}
                            {--dry-run : Sólo reporta lo que haría, sin escribir en Mongo}';

    protected $description = 'Reverifica en el SAT los CFDIs marcados como Cancelado sin fecha de cancelación y corrige los que sigan vigentes';

    public function handle(EstadoCfdiActualizador $actualizador, ConsultaEstadoCfdiService $consulta): int
    {
        $rfcs = $this->resolverRfcs();
        if ($rfcs === []) {
            $this->error('Indica un RFC o usa --todos.');
            return self::FAILURE;
        }

        [$fi, $ff] = $this->resolverRango();
        if ($fi === false) {
            return self::FAILURE;
        }

        $tipos = $this->resolverTipos();
        if ($tipos === []) {
            $this->error('--tipo debe ser Emitidas, Recibidas o ambas.');
            return self::FAILURE;
        }

        $seco   = (bool) $this->option('dry-run');
        $limite = (int) $this->option('limite');
        $rango  = $fi === null ? 'todo el histórico' : "{$fi} → {$ff}";

        $this->info(($seco ? '[DRY-RUN] ' : '') . 'Reparando ' . count($rfcs) . " RFC(s) · {$rango} · " . implode(', ', $tipos));

        $resumen = [];
        foreach ($rfcs as $rfc) {
            foreach ($tipos as $tipo) {
                $resumen[] = $this->repararTipo($actualizador, $consulta, $rfc, $tipo, $fi, $ff, $limite, $seco);
            }
        }

        $this->newLine();
        $this->table(
            ['RFC', 'Tipo', 'Candidatos', 'Vigentes (corregidos)', 'Siguen cancelados', 'Sin respuesta'],
            $resumen
        );

        if ($seco) {
            $this->warn('DRY-RUN: no se modificó ningún documento. Repite sin --dry-run para aplicar.');
        }

        return self::SUCCESS;
    }

    /**
     * Reverifica una colección y corrige a "Vigente" lo que el SAT confirme.
     *
     * @return array{0:string,1:string,2:int,3:int,4:int,5:int}
     */
    private function repararTipo(
        EstadoCfdiActualizador $actualizador,
        ConsultaEstadoCfdiService $consulta,
        string $rfc,
        string $tipo,
        ?string $fi,
        ?string $ff,
        int $limite,
        bool $seco
    ): array {
        // Se buscan en la colección de metadatos y se corrige en todas las que
        // el módulo escribe para ese tipo (mismo criterio que marcarCancelados).
        $fuente   = $tipo === 'Emitidas' ? 'EmitidasSAT' : 'RecibidasSAT';
        $destinos = $tipo === 'Emitidas' ? ['EmitidasSAT', 'Emitidas'] : ['RecibidasSAT'];

        $candidatos = $actualizador->canceladosSinFecha($rfc, $fuente, $fi, $ff);
        if ($limite > 0) {
            $candidatos = array_slice($candidatos, 0, $limite);
        }

        $this->newLine();
        $this->line("<info>{$rfc}</info> · {$tipo} · candidatos (Cancelado sin fecha): " . count($candidatos));
        if ($candidatos === []) {
            return [$rfc, $tipo, 0, 0, 0, 0];
        }

        $barra = $this->output->createProgressBar(count($candidatos));
        $barra->start();

        $vigentes     = [];
        $cancelados   = 0;
        $sinRespuesta = 0;

        foreach ($candidatos as $c) {
            $estado = $consulta->consultarEstado($c['comprobante'], $c['uuid']);

            if ($estado === 'Vigente') {
                $vigentes[] = $c['uuid'];
            } elseif ($estado === 'Cancelado') {
                $cancelados++;
            } else {
                // El SAT no lo encontró o falló la consulta: no se toca.
                $sinRespuesta++;
            }

            $barra->advance();
        }

        $barra->finish();
        $this->newLine();

        $corregidos = 0;
        if (!$seco && $vigentes !== []) {
            foreach ($destinos as $destino) {
                $corregidos = max($corregidos, $actualizador->marcarVigentes($rfc, $destino, $vigentes));
            }
        }

        $this->line(sprintf(
            '  vigentes según el SAT: %d%s · siguen cancelados: %d · sin respuesta: %d',
            count($vigentes),
            $seco ? ' (no aplicados)' : " (corregidos: {$corregidos})",
            $cancelados,
            $sinRespuesta
        ));

        return [$rfc, $tipo, count($candidatos), $seco ? count($vigentes) : $corregidos, $cancelados, $sinRespuesta];
    }

    /** @return array<int,string> */
    private function resolverRfcs(): array
    {
        if ($this->option('todos')) {
            return Empresa::whereNotNull('rfc')
                ->pluck('rfc')
                ->map(fn ($r) => strtoupper(trim($r)))
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        $rfc = $this->argument('rfc');

        return $rfc ? [strtoupper(trim($rfc))] : [];
    }

    /** @return array{0:string|null|false,1:string|null} */
    private function resolverRango(): array
    {
        $fi = $this->option('desde');
        $ff = $this->option('hasta');

        if ($fi === null && $ff === null) {
            return [null, null];
        }

        if ($fi === null || $ff === null) {
            $this->error('--desde y --hasta se usan juntos (o ninguno, para el histórico completo).');
            return [false, null];
        }

        return [$fi, $ff];
    }

    /** @return array<int,string> */
    private function resolverTipos(): array
    {
        return match (strtolower((string) $this->option('tipo'))) {
            'emitidas'  => ['Emitidas'],
            'recibidas' => ['Recibidas'],
            'ambas'     => ['Emitidas', 'Recibidas'],
            default     => [],
        };
    }
}

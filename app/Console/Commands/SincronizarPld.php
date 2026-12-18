<?php

namespace App\Console\Commands;

use App\Enums\EstadoSincronizacionPld;
use App\Jobs\SincronizarPldJob;
use App\Models\Empresa;
use App\Models\PldSincronizacion;
use App\Services\Pld\PldSincronizacionService;
use Illuminate\Console\Command;

/**
 * Sincroniza el buzón PLD (SPPLD) de una empresa, o de todas las habilitadas
 * con PLD habilitado en Empresas con --todas.
 *
 * OJO: cada ejecución consulta el módulo Notificaciones del SPPLD, lo que
 * según el propio portal da por efectuadas las notificaciones ese día.
 *
 *   php artisan pld:sincronizar ACA090512JI4          (en primer plano)
 *   php artisan pld:sincronizar ACA090512JI4 --cola   (encola en la cola del SAT)
 *   php artisan pld:sincronizar --todas --programada  (lo que usará el Scheduler)
 */
class SincronizarPld extends Command
{
    protected $signature = 'pld:sincronizar
                            {rfc? : RFC de la empresa (debe estar habilitado)}
                            {--todas : Todas las empresas con PLD habilitado en Empresas}
                            {--cola : Encolar en lugar de ejecutar en primer plano}
                            {--programada : Registrar el origen como "programada"}';

    protected $description = 'Consulta el buzón de Notificaciones del SPPLD y lo guarda en MySQL (no abre notificaciones)';

    public function handle(PldSincronizacionService $servicio): int
    {
        $rfcs = $this->option('todas')
            ? Empresa::pldHabilitadas()->orderBy('rfc')->pluck('rfc')->map(fn ($r) => strtoupper($r))->all()
            : array_filter([strtoupper(trim((string) $this->argument('rfc')))]);

        if (!$rfcs) {
            $this->error('Indica un RFC o usa --todas.');

            return self::FAILURE;
        }

        $origen = $this->option('programada') ? PldSincronizacion::ORIGEN_PROGRAMADA : PldSincronizacion::ORIGEN_MANUAL;
        $fallas = 0;

        foreach ($rfcs as $rfc) {
            if (!PldSincronizacionService::rfcHabilitado($rfc)) {
                $this->error("{$rfc}: no tiene habilitada la consulta PLD (Empresas).");
                $fallas++;
                continue;
            }
            $empresa = Empresa::where('rfc', $rfc)->first();
            if (!$empresa) {
                $this->error("{$rfc}: no existe la empresa.");
                $fallas++;
                continue;
            }

            // Con --cola (Scheduler): si ya hay una pendiente o en proceso (p. ej. el
            // worker estuvo caído), no apilar otra consulta formal al SAT.
            if ($this->option('cola') && PldSincronizacion::where('empresa_id', $empresa->id)
                ->whereIn('estado', [EstadoSincronizacionPld::Pendiente->value, EstadoSincronizacionPld::EnProceso->value])
                ->exists()) {
                $this->warn("{$rfc}: ya tiene una sincronización pendiente o en proceso; se omite.");
                continue;
            }

            $sinc = $servicio->registrar($empresa, null, $origen);

            if ($this->option('cola')) {
                SincronizarPldJob::dispatch($sinc->id);
                $this->info("{$rfc}: encolada (sincronización #{$sinc->id}).");
                continue;
            }

            $this->line("{$rfc}: sincronización #{$sinc->id}");
            $sinc = $servicio->ejecutar($sinc, fn (string $msg) => $this->line('  ' . $msg));

            $this->line(sprintf('  Estado: %s | consulta SAT: %s | aviso pendientes: %s | comunicados: %d | oficios: %d | nuevas: %d | adjuntos descargados: %d',
                $sinc->estado->etiqueta(),
                $sinc->consulta_sat_at?->format('Y-m-d H:i:s') ?? '—',
                $sinc->aviso_pendientes === null ? '—' : ($sinc->aviso_pendientes ? 'sí' : 'no'),
                $sinc->comunicados_encontrados, $sinc->oficios_encontrados,
                $sinc->notificaciones_nuevas, $sinc->adjuntos_descargados));
            if ($sinc->mensaje_error) {
                $this->warn('  ' . $sinc->mensaje_error);
            }
            if ($sinc->estado->value === 'fallida') {
                $fallas++;
            }
        }

        return $fallas ? self::FAILURE : self::SUCCESS;
    }
}

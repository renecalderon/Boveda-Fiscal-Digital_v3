<?php

namespace App\Console\Commands;

use App\Jobs\SincronizarCancelacionesRecibidasJob;
use App\Models\Empresa;
use App\Services\Cancelaciones\CancelacionesPacClient;
use Illuminate\Console\Command;

class SincronizarCancelacionesRecibidas extends Command
{
    protected $signature = 'cancelaciones:sincronizar
                            {--rfc= : Limitar a un RFC específico}
                            {--limite=20 : Máximo de empresas encoladas por ejecución}';

    protected $description = 'Encola la consulta PAC de solicitudes de cancelación recibidas por empresa';

    public function handle(CancelacionesPacClient $pac): int
    {
        $limite = max(1, (int) $this->option('limite'));
        $rfc = $this->option('rfc') ? strtoupper(trim($this->option('rfc'))) : null;
        $rfcs = $rfc
            ? [$rfc]
            : Empresa::orderBy('razonsocial')->pluck('rfc')->all();

        if (empty($rfcs)) {
            $this->warn('No hay empresas para sincronizar.');
            return self::SUCCESS;
        }

        $rfcs = array_values(array_filter(
            $rfcs,
            fn (string $empresaRfc) => $pac->puedeRevisar($empresaRfc),
        ));

        if (empty($rfcs)) {
            $this->warn('No hay empresas con credenciales PAC de consulta configuradas.');
            return $rfc ? self::FAILURE : self::SUCCESS;
        }

        $seleccionados = array_slice($rfcs, 0, $limite);
        foreach ($seleccionados as $empresaRfc) {
            SincronizarCancelacionesRecibidasJob::dispatch($empresaRfc);
        }

        $cantidad = count($seleccionados);
        $this->info("Sincronizaciones recibidas encoladas: {$cantidad}.");

        if (count($rfcs) > $cantidad) {
            $this->line('El resto quedará para una ejecución posterior.');
        }

        return self::SUCCESS;
    }
}

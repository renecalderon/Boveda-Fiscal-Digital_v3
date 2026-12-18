<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Movimiento; // Modelo de pagos_proveedores_servialden
use App\Models\Recibida;   // Modelo de MongoDB
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;


class SincronizarPagosConcluidos extends Command
{
    protected $signature = 'pagos:sincronizar-concluidos';
    protected $description = 'Sincroniza pagos concluidos de MySQL a MongoDB';

    public function handle()
    {
        // Obtén los movimientos que cambiaron a CONCLUIDO y tienen foliofiscal
        $movimientos = Movimiento::where('estatus', 'CONCLUIDO')
            ->whereNotNull('foliofiscal')
            #->whereDate('fechaemision', '>=', Carbon::now()->subDays(90))
            ->select('foliocxp', 'foliofiscal', 'rfcempresa')
            ->get();

        foreach ($movimientos as $mov) {
            // Si necesitas cambiar de base de datos Mongo según empresa, hazlo aquí
            Config::set('database.connections.mongodb.database', $mov->rfcempresa);
            app('db')->purge('mongodb');

            // Actualiza el documento en MongoDB
            $uuid = $mov->foliofiscal;
            Recibida::raw(function($collection) use ($uuid) {
                return $collection->updateOne(
                    ['_id' => $uuid],
                    ['$set' => ['gestion.@estatus' => 'CONCLUIDO', 'gestion.@fechaconcluido' => now()->toDateTimeString()]]
                );
            });
        }

        $this->info('Sincronización completada.');
    }
}

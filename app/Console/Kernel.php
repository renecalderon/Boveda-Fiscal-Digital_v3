<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // $schedule->command('inspire')->hourly();
        #$schedule->command('pagos:sincronizar-concluidos')->everyFiveMinutes();

        // Actualizar listas negras del SAT cada lunes a las 9:00 AM
        $schedule->command('sat:actualizar-listas')
            ->weeklyOn(1, '09:00')      // 1 = lunes
            ->timezone('America/Mexico_City')
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/sat-listas.log'));

        if (config('declaraciones.importacion.enabled', false)) {
            $schedule->command('declaraciones:importar')
                ->cron(config('declaraciones.importacion.schedule', '*/15 * * * *'))
                ->timezone('America/Mexico_City')
                ->withoutOverlapping()
                ->appendOutputTo(storage_path('logs/declaraciones-importacion.log'));
        }

        if (config('cancelaciones.consulta.enabled', false)) {
            $schedule->command('cancelaciones:consultar-pendientes', [
                '--limite' => (int) config('cancelaciones.consulta.limite', 50),
            ])
                ->cron(config('cancelaciones.consulta.schedule', '*/10 * * * *'))
                ->timezone('America/Mexico_City')
                ->withoutOverlapping()
                ->appendOutputTo(storage_path('logs/cancelaciones-consulta.log'));
        }

        if (config('cancelaciones.consulta.alerta_enabled', false)) {
            $schedule->command('cancelaciones:detectar-desactualizadas', [
                '--limite' => (int) config('cancelaciones.consulta.alerta_limite', 100),
            ])
                ->cron(config('cancelaciones.consulta.alerta_schedule', '17 * * * *'))
                ->timezone('America/Mexico_City')
                ->withoutOverlapping()
                ->appendOutputTo(storage_path('logs/cancelaciones-seguimiento.log'));
        }

        // Buzón PLD (SPPLD): consulta diaria de las empresas con PLD habilitado.
        // Encola un Job por empresa en la cola del SAT (--cola).
        if (config('pld.sincronizacion.enabled', false)) {
            $schedule->command('pld:sincronizar', ['--todas', '--programada', '--cola'])
                ->cron(config('pld.sincronizacion.schedule', '0 7 * * *'))
                ->timezone('America/Mexico_City')
                ->withoutOverlapping()
                ->appendOutputTo(storage_path('logs/pld-sincronizacion.log'));
        }

        if (config('cancelaciones.recibidas.enabled', false)) {
            $schedule->command('cancelaciones:sincronizar', [
                '--limite' => (int) config('cancelaciones.recibidas.limite', 20),
            ])
                ->cron(config('cancelaciones.recibidas.schedule', '*/15 * * * *'))
                ->timezone('America/Mexico_City')
                ->withoutOverlapping()
                ->appendOutputTo(storage_path('logs/cancelaciones-recibidas.log'));
        }
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}

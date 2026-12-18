<?php

namespace Tests\Feature;

use App\Jobs\ConsultarSolicitudCancelacionJob;
use App\Models\SolicitudCancelacion;
use App\Services\Cancelaciones\SincronizarSolicitudCancelacionService;
use App\Services\Cancelaciones\SolicitudCancelacionRepository;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class ConsultarCancelacionesPendientesTest extends TestCase
{
    public function test_comando_encola_solo_el_lote_recuperado(): void
    {
        Queue::fake();
        $solicitudes = Mockery::mock(SolicitudCancelacionRepository::class);
        $solicitudes->shouldReceive('pendientes')->once()->with(25, 'EKU9003173C9')->andReturn(collect([
            $this->solicitud('solicitud-1'),
            $this->solicitud('solicitud-2'),
        ]));
        $this->app->instance(SolicitudCancelacionRepository::class, $solicitudes);

        $this->artisan('cancelaciones:consultar-pendientes', [
            '--limite' => 25,
            '--rfc' => 'eku9003173c9',
        ])->assertSuccessful();

        Queue::assertPushed(ConsultarSolicitudCancelacionJob::class, 2);
        Queue::assertPushed(fn (ConsultarSolicitudCancelacionJob $job) => $job->solicitudId === 'solicitud-1');
    }

    public function test_job_recupera_la_solicitud_antes_de_consultar(): void
    {
        $solicitud = $this->solicitud('solicitud-1');
        $solicitudes = Mockery::mock(SolicitudCancelacionRepository::class);
        $solicitudes->shouldReceive('buscarPorId')->once()->with('solicitud-1')->andReturn($solicitud);
        $sincronizacion = Mockery::mock(SincronizarSolicitudCancelacionService::class);
        $sincronizacion->shouldReceive('sincronizar')->once()->with($solicitud)->andReturn(['resultado' => 'actualizada']);

        $job = new ConsultarSolicitudCancelacionJob('solicitud-1');
        $job->handle($solicitudes, $sincronizacion);

        $this->assertSame(1, $job->tries);
        $this->assertSame('sat', $job->queue);
    }

    public function test_comando_detecta_desactualizadas_sin_consultar_el_sat(): void
    {
        $solicitud = $this->solicitud('stale-1');
        $solicitud->forceFill([
            'rfc' => 'AAA010101AA1',
            'uuid' => '11111111-1111-1111-1111-111111111111',
            'estado_solicitud' => SolicitudCancelacion::EN_PROCESO,
            'solicitado_at' => now()->subDays(2),
        ]);
        $solicitudes = Mockery::mock(SolicitudCancelacionRepository::class);
        $solicitudes->shouldReceive('desactualizadas')->once()->with(100, 'AAA010101AA1')->andReturn(collect([$solicitud]));
        $this->app->instance(SolicitudCancelacionRepository::class, $solicitudes);

        $this->artisan('cancelaciones:detectar-desactualizadas', ['--rfc' => 'aaa010101aa1'])
            ->expectsOutputToContain('Se detectaron 1 solicitudes')
            ->assertSuccessful();

        $this->assertSame(SolicitudCancelacion::EN_PROCESO, $solicitud->estado_solicitud);
    }

    public function test_scheduler_registra_deteccion_de_desactualizadas_cuando_esta_activada(): void
    {
        config([
            'cancelaciones.consulta.alerta_enabled' => true,
            'cancelaciones.consulta.alerta_schedule' => '23 * * * *',
            'cancelaciones.consulta.alerta_limite' => 75,
        ]);
        $schedule = new \Illuminate\Console\Scheduling\Schedule();
        $kernel = new class($this->app, $this->app['events']) extends \App\Console\Kernel {
            public function definir(\Illuminate\Console\Scheduling\Schedule $schedule): void
            {
                $this->schedule($schedule);
            }
        };

        $kernel->definir($schedule);
        $evento = collect($schedule->events())->first(
            fn ($event) => str_contains($event->command, 'cancelaciones:detectar-desactualizadas'),
        );

        $this->assertNotNull($evento);
        $this->assertSame('23 * * * *', $evento->expression);
        $this->assertStringContainsString('75', $evento->command);
    }

    private function solicitud(string $id): SolicitudCancelacion
    {
        $solicitud = new class extends SolicitudCancelacion {
            protected $casts = [];
        };
        $solicitud->setAttribute('_id', $id);

        return $solicitud;
    }
}

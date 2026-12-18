<?php

namespace Tests\Feature;

use App\Console\Kernel;
use App\Jobs\SincronizarCancelacionesRecibidasJob;
use App\Models\Empresa;
use App\Services\Cancelaciones\CancelacionesPacClient;
use App\Services\Sw\SwCancelacionesService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class SincronizarCancelacionesRecibidasTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'sat.queue' => 'sat',
        ]);
        DB::purge('sqlite');
        Schema::create('empresas', function (Blueprint $table) {
            $table->id();
            $table->string('rfc')->unique();
            $table->string('razonsocial');
            $table->timestamps();
        });
    }

    public function test_comando_encola_solo_empresas_configuradas_hasta_el_limite(): void
    {
        Queue::fake();
        $this->empresa('AAA010101AA1', 'Empresa A');
        $this->empresa('BBB010101BB2', 'Empresa B');
        $this->empresa('CCC010101CC3', 'Empresa C');
        $pac = Mockery::mock(CancelacionesPacClient::class);
        $pac->shouldReceive('puedeRevisar')
            ->times(3)
            ->andReturnUsing(fn (string $rfc) => $rfc !== 'CCC010101CC3');
        $this->instance(CancelacionesPacClient::class, $pac);

        $this->artisan('cancelaciones:sincronizar', ['--limite' => 1])
            ->assertSuccessful();

        Queue::assertPushed(SincronizarCancelacionesRecibidasJob::class, 1);
        Queue::assertPushed(fn (SincronizarCancelacionesRecibidasJob $job) => $job->rfc === 'AAA010101AA1');
    }

    public function test_comando_normaliza_un_rfc_explicito(): void
    {
        Queue::fake();
        $pac = Mockery::mock(CancelacionesPacClient::class);
        $pac->shouldReceive('puedeRevisar')->once()->with('AAA010101AA1')->andReturnTrue();
        $this->instance(CancelacionesPacClient::class, $pac);

        $this->artisan('cancelaciones:sincronizar', ['--rfc' => 'aaa010101aa1'])
            ->assertSuccessful();

        Queue::assertPushed(fn (SincronizarCancelacionesRecibidasJob $job) => $job->rfc === 'AAA010101AA1');
    }

    public function test_comando_falla_si_el_rfc_explicito_no_tiene_credenciales_de_consulta(): void
    {
        Queue::fake();
        $pac = Mockery::mock(CancelacionesPacClient::class);
        $pac->shouldReceive('puedeRevisar')->once()->andReturnFalse();
        $this->instance(CancelacionesPacClient::class, $pac);

        $this->artisan('cancelaciones:sincronizar', ['--rfc' => 'AAA010101AA1'])
            ->assertFailed();

        Queue::assertNothingPushed();
    }

    public function test_job_consulta_el_rfc_en_la_cola_configurada(): void
    {
        config([
            'cancelaciones.recibidas.tries' => 4,
            'cancelaciones.recibidas.backoff' => 45,
            'cancelaciones.recibidas.job_timeout' => 100,
        ]);
        $servicio = Mockery::mock(SwCancelacionesService::class);
        $servicio->shouldReceive('sincronizar')
            ->once()
            ->with('AAA010101AA1')
            ->andReturn(collect());

        $job = new SincronizarCancelacionesRecibidasJob('aaa010101aa1');
        $job->handle($servicio);

        $this->assertSame('sat', $job->queue);
        $this->assertSame(4, $job->tries);
        $this->assertSame(45, $job->backoff);
        $this->assertSame(100, $job->timeout);
        $this->assertCount(1, $job->middleware());
    }

    public function test_job_conserva_el_error_para_que_la_cola_reintente(): void
    {
        $servicio = Mockery::mock(SwCancelacionesService::class);
        $servicio->shouldReceive('sincronizar')
            ->once()
            ->andThrow(new RuntimeException('PAC no disponible'));
        $job = new SincronizarCancelacionesRecibidasJob('AAA010101AA1');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PAC no disponible');
        $job->handle($servicio);
    }

    public function test_scheduler_registra_la_sincronizacion_cuando_esta_activada(): void
    {
        config([
            'cancelaciones.recibidas.enabled' => true,
            'cancelaciones.recibidas.schedule' => '*/17 * * * *',
            'cancelaciones.recibidas.limite' => 12,
        ]);
        $schedule = new Schedule();
        $kernel = new class($this->app, $this->app['events']) extends Kernel {
            public function definir(Schedule $schedule): void
            {
                $this->schedule($schedule);
            }
        };

        $kernel->definir($schedule);
        $evento = collect($schedule->events())->first(
            fn ($event) => str_contains($event->command, 'cancelaciones:sincronizar'),
        );

        $this->assertNotNull($evento);
        $this->assertSame('*/17 * * * *', $evento->expression);
        $this->assertStringContainsString('--limite', $evento->command);
        $this->assertStringContainsString('12', $evento->command);
    }

    private function empresa(string $rfc, string $nombre): void
    {
        Empresa::create(['rfc' => $rfc, 'razonsocial' => $nombre]);
    }
}

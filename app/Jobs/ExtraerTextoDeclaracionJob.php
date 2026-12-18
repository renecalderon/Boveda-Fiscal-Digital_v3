<?php

namespace App\Jobs;

use App\Services\Declaraciones\DeclaracionesProcessingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ExtraerTextoDeclaracionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;
    public $timeout;

    public function __construct(public string $documentoId)
    {
        $this->onConnection(config('declaraciones.queue_connection', 'database'));
        $this->onQueue(config('declaraciones.queue', 'declaraciones'));
        $this->timeout = (int) config('declaraciones.ocr.timeout', 300) + (int) config('declaraciones.extraccion.timeout', 120);
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('declaracion-texto-' . $this->documentoId))->expireAfter($this->timeout)->dontRelease()];
    }

    public function handle(DeclaracionesProcessingService $procesamiento): void
    {
        $procesamiento->extraerTexto($this->documentoId);
        ExtraerDatosDeclaracionJob::dispatch($this->documentoId);
    }

    public function failed(?Throwable $exception): void
    {
        if ($exception) {
            app(DeclaracionesProcessingService::class)->registrarError($this->documentoId, $exception);
        }
    }
}

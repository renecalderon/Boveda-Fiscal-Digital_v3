<?php

namespace App\Services\Sat;

use DateTimeImmutable;
use Illuminate\Support\Facades\Log;
use PhpCfdi\CfdiSatScraper\Contracts\MetadataMessageHandler;

/**
 * Registra en el log de Laravel el avance del scraper del SAT (conteos por día
 * y por sub-rango). Útil para diagnosticar por qué una consulta devuelve 0.
 */
class LoggingMetadataMessageHandler implements MetadataMessageHandler
{
    public function __construct(private string $contexto = 'sat')
    {
    }

    public function resolved(DateTimeImmutable $since, DateTimeImmutable $until, int $count): void
    {
        Log::debug("[{$this->contexto}] resolved {$since->format('Y-m-d H:i:s')} → {$until->format('Y-m-d H:i:s')}: {$count}");
    }

    public function date(DateTimeImmutable $since, DateTimeImmutable $until, int $count): void
    {
        Log::info("[{$this->contexto}] día {$since->format('Y-m-d')}: {$count} CFDI(s)");
    }

    public function divide(DateTimeImmutable $since, DateTimeImmutable $until): void
    {
        Log::debug("[{$this->contexto}] dividiendo rango {$since->format('Y-m-d H:i:s')} → {$until->format('Y-m-d H:i:s')} (≥500)");
    }

    public function maximum(DateTimeImmutable $moment): void
    {
        Log::warning("[{$this->contexto}] 500 registros en un solo segundo {$moment->format('Y-m-d H:i:s')}");
    }
}

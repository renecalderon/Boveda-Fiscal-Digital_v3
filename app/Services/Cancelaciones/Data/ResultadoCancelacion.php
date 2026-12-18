<?php

namespace App\Services\Cancelaciones\Data;

class ResultadoCancelacion
{
    public function __construct(
        public readonly string $uuid,
        public readonly bool $solicitudAceptada,
        public readonly bool $canceladoConfirmado,
        public readonly ?string $codigo,
        public readonly ?string $mensaje,
        public readonly ?string $estatusCancelacion,
        public readonly ?string $acuse,
        public readonly array $raw,
    ) {
    }
}

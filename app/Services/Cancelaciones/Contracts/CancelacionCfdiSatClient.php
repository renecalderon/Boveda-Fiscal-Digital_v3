<?php

namespace App\Services\Cancelaciones\Contracts;

use App\Services\Cancelaciones\Data\ResultadoCancelacion;
use App\Services\Cancelaciones\Data\SolicitudCancelacionData;
use PhpCfdi\Credentials\Credential;

interface CancelacionCfdiSatClient
{
    public function solicitarCancelacion(
        SolicitudCancelacionData $solicitud,
        Credential $credencial,
    ): ResultadoCancelacion;
}

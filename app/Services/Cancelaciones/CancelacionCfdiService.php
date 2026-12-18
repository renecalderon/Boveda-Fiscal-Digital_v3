<?php

namespace App\Services\Cancelaciones;

use App\Exceptions\CertificadoEmpresaException;
use App\Models\Empresa;
use App\Models\SatCredential;
use App\Models\User;
use App\Services\Cancelaciones\Contracts\CancelacionCfdiSatClient;
use App\Services\Cancelaciones\Data\ResultadoCancelacion;
use App\Services\Cancelaciones\Data\SolicitudCancelacionData;
use PhpCfdi\Credentials\Credential;

class CancelacionCfdiService
{
    public function __construct(
        private CancelacionCfdiSatClient $cancelaciones,
        private CompanyCertificateService $certificados,
    ) {
    }

    public function solicitar(
        User $usuario,
        int $empresaId,
        SolicitudCancelacionData $solicitud,
    ): ResultadoCancelacion {
        return $this->certificados->usarParaCancelacion(
            $usuario,
            $empresaId,
            function (Credential $credencial, Empresa $empresa, SatCredential $registro) use ($solicitud) {
                if (strtoupper(trim($empresa->rfc)) !== strtoupper(trim($solicitud->rfcEmisor))) {
                    throw new CertificadoEmpresaException('El RFC emisor no corresponde a la empresa autorizada.');
                }

                return $this->cancelaciones->solicitarCancelacion($solicitud, $credencial);
            },
        );
    }
}

<?php

namespace App\Services\Sat;

use App\Services\Cancelaciones\Data\SolicitudCancelacionData;
use DateTimeImmutable;
use PhpCfdi\Credentials\Credential;
use PhpCfdi\XmlCancelacion\Capsules\Cancellation;
use PhpCfdi\XmlCancelacion\Credentials;
use PhpCfdi\XmlCancelacion\Models\CancelDocument;
use PhpCfdi\XmlCancelacion\Models\CancelDocuments;
use PhpCfdi\XmlCancelacion\Signers\DOMSigner;
use Throwable;

class FirmadorCancelacionSat
{
    public function firmar(
        SolicitudCancelacionData $solicitud,
        Credential $credencial,
        ?DateTimeImmutable $fecha = null,
    ): string {
        if (strcasecmp(trim($credencial->rfc()), $solicitud->rfcEmisor) !== 0) {
            throw new SatCancelacionException('El certificado no corresponde al RFC emisor de la solicitud.');
        }

        if (!$credencial->isCsd()) {
            throw new SatCancelacionException('La cancelación directa ante el SAT requiere un CSD.');
        }

        $documento = match ($solicitud->motivo) {
            '01' => CancelDocument::newWithErrorsRelated($solicitud->uuid, $solicitud->uuidSustituto),
            '02' => CancelDocument::newWithErrorsUnrelated($solicitud->uuid),
            '03' => CancelDocument::newNotExecuted($solicitud->uuid),
            '04' => CancelDocument::newNormativeToGlobal($solicitud->uuid),
        };

        $capsula = new Cancellation(
            $solicitud->rfcEmisor,
            new CancelDocuments($documento),
            $fecha ?? DateTimeImmutable::createFromInterface(now()),
        );

        try {
            return (new DOMSigner())->signCapsule(
                $capsula,
                Credentials::createWithPhpCfdiCredential($credencial),
            );
        } catch (Throwable $e) {
            throw new SatCancelacionException('No se pudo firmar la solicitud de cancelación.', 0, $e);
        }
    }
}

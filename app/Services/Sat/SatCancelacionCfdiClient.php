<?php

namespace App\Services\Sat;

use App\Services\Cancelaciones\Contracts\CancelacionCfdiSatClient;
use App\Services\Cancelaciones\Data\ResultadoCancelacion;
use App\Services\Cancelaciones\Data\SolicitudCancelacionData;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use PhpCfdi\Credentials\Credential;

class SatCancelacionCfdiClient implements CancelacionCfdiSatClient
{
    private const NAMESPACE = 'http://cancelacfd.sat.gob.mx';
    private const ACTION = 'http://cancelacfd.sat.gob.mx/ICancelaCFDService/CancelaCFD';

    private const CODIGOS = [
        '201' => 'Solicitud de cancelación recibida.',
        '202' => 'UUID previamente cancelado.',
        '203' => 'UUID no encontrado o no corresponde al emisor.',
        '204' => 'UUID no aplicable para cancelación.',
        '205' => 'UUID no existe.',
        '206' => 'UUID no corresponde a un CFDI del Sector Primario.',
        '301' => 'XML mal formado.',
        '302' => 'Sello mal formado o inválido.',
        '303' => 'Sello no corresponde al emisor.',
        '304' => 'Certificado revocado o caduco.',
        '305' => 'Certificado inválido.',
        '310' => 'Uso de certificado de e.firma inválido.',
        '311' => 'Clave de motivo de cancelación no válida.',
        '312' => 'UUID no relacionado de acuerdo a la clave de motivo de cancelación.',
    ];

    public function __construct(private FirmadorCancelacionSat $firmador)
    {
    }

    public function solicitarCancelacion(
        SolicitudCancelacionData $solicitud,
        Credential $credencial,
    ): ResultadoCancelacion {
        $xmlFirmado = $this->firmador->firmar($solicitud, $credencial);
        $respuesta = $this->enviar($xmlFirmado);

        return $this->normalizarRespuesta($respuesta->body(), $solicitud->uuid);
    }

    protected function enviar(string $xmlFirmado): Response
    {
        $endpoint = (string) config('sat.cancelacion_url');
        if ($endpoint === '') {
            throw new SatCancelacionException('No está configurado el servicio de cancelación del SAT.');
        }

        $peticion = Http::timeout((int) config('sat.cancelacion_timeout', 30))
            ->withHeaders(['SOAPAction' => '"' . self::ACTION . '"'])
            ->withBody($this->envolturaSoap($xmlFirmado), 'text/xml; charset=utf-8');

        if (config('sat.ca_bundle')) {
            $peticion = $peticion->withOptions(['verify' => config('sat.ca_bundle')]);
        }

        $respuesta = $peticion->post($endpoint);

        if (!$respuesta->successful()) {
            throw new SatCancelacionException(
                "El SAT rechazó la comunicación de cancelación con HTTP {$respuesta->status()}."
            );
        }

        return $respuesta;
    }

    protected function envolturaSoap(string $xmlFirmado): string
    {
        $xmlFirmado = preg_replace('/^<\?xml[^>]+>\s*/', '', trim($xmlFirmado));

        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/">'
            . '<soapenv:Header/><soapenv:Body>'
            . '<CancelaCFD xmlns="' . self::NAMESPACE . '">'
            . $xmlFirmado
            . '</CancelaCFD></soapenv:Body></soapenv:Envelope>';
    }

    protected function normalizarRespuesta(string $body, string $uuid): ResultadoCancelacion
    {
        $dom = new DOMDocument();
        $anterior = libxml_use_internal_errors(true);

        try {
            $cargado = $dom->loadXML($body, LIBXML_NONET);
            libxml_clear_errors();
        } finally {
            libxml_use_internal_errors($anterior);
        }

        if (!$cargado) {
            throw new SatCancelacionException('El SAT devolvió una respuesta XML inválida.');
        }

        $xpath = new DOMXPath($dom);
        $falla = $xpath->query('//*[local-name()="faultstring" or local-name()="Reason"]')->item(0);
        if ($falla) {
            throw new SatCancelacionException('El SAT devolvió una falla SOAP: ' . trim($falla->textContent));
        }

        $resultado = $xpath->query('//*[local-name()="CancelaCFDResult"]')->item(0);
        if (!$resultado instanceof DOMElement) {
            throw new SatCancelacionException('La respuesta del SAT no contiene CancelaCFDResult.');
        }

        $folios = [];
        foreach ($xpath->query('.//*[local-name()="Folios"]', $resultado) ?: [] as $folio) {
            $uuidFolio = trim((string) $xpath->evaluate('string(.//*[local-name()="UUID"][1])', $folio));
            $estatus = trim((string) $xpath->evaluate('string(.//*[local-name()="EstatusUUID"][1])', $folio));
            if ($uuidFolio !== '' || $estatus !== '') {
                $folios[] = ['uuid' => strtoupper($uuidFolio), 'estatus' => $estatus];
            }
        }

        $estatusPeticion = trim($resultado->getAttribute('EstatusPeticion'));
        $folio = null;
        foreach ($folios as $candidato) {
            if (strcasecmp($candidato['uuid'], $uuid) === 0) {
                $folio = $candidato;
                break;
            }
        }

        $codigo = $folio['estatus'] ?? ($estatusPeticion !== '' ? $estatusPeticion : null);
        $raw = [
            'fecha' => $resultado->getAttribute('Fecha') ?: null,
            'rfc_emisor' => $resultado->getAttribute('RfcEmisor') ?: null,
            'estatus_peticion' => $estatusPeticion !== '' ? $estatusPeticion : null,
            'folios' => $folios,
        ];

        return new ResultadoCancelacion(
            strtoupper($uuid),
            in_array($codigo, ['201', '202'], true),
            $codigo === '202',
            $codigo,
            $codigo !== null ? (self::CODIGOS[$codigo] ?? null) : null,
            null,
            $dom->saveXML($resultado) ?: null,
            $raw,
        );
    }
}

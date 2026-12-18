<?php

namespace App\Services\Sat;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Illuminate\Support\Facades\Log;
use PhpCfdi\SatEstadoCfdi\Clients\Http\HttpConsumerClient;
use PhpCfdi\SatEstadoCfdi\Clients\Http\HttpConsumerFactory;
use PhpCfdi\SatEstadoCfdi\Consumer;

/**
 * Consulta en vivo el estado de un CFDI en el web service público del SAT
 * (ConsultaCFDIService, el mismo que respalda el QR de verificación).
 *
 * A diferencia del scraper (SatScraperService) NO requiere FIEL: el comprobante
 * se identifica por su "expresión impresa" (re/rr/tt/id[/fe]) y el SAT devuelve
 * únicamente el estado (Vigente/Cancelado), sin fecha de cancelación. Se
 * consulta un UUID a la vez, por lo que está pensado para conjuntos pequeños
 * (p. ej. la red de documentos de un CFDI), no para rangos amplios.
 */
class ConsultaEstadoCfdiService
{
    /**
     * Devuelve true sólo cuando el SAT reporta el CFDI como Cancelado. Ante
     * cualquier problema (red, SAT no disponible, datos insuficientes o que el
     * SAT no lo encuentre) devuelve false para no interrumpir al llamador; en
     * el peor caso se conserva el estado ya almacenado.
     */
    public function estaCancelado(array $comprobante, string $uuid): bool
    {
        return $this->consultarEstado($comprobante, $uuid) === 'Cancelado';
    }

    /**
     * Consulta el estado actual del CFDI en el SAT y lo devuelve normalizado a
     * 'Vigente' o 'Cancelado'. Devuelve null cuando el SAT no lo encuentra,
     * ante error de red/servicio o si faltan datos para armar la expresión; el
     * null permite al llamador conservar el estado que ya tuviera almacenado.
     */
    public function consultarEstado(array $comprobante, string $uuid): ?string
    {
        return $this->consultar($comprobante, $uuid)['estado'] ?? null;
    }

    /**
     * Consulta el CFDI en el SAT y devuelve, además del estado, el estatus del
     * proceso de cancelación (p. ej. "En proceso" cuando hay una solicitud
     * pendiente de que el receptor la acepte, aunque el CFDI siga Vigente).
     *
     * Devuelve null ante error de red/servicio o si faltan datos para armar la
     * expresión. Si el SAT respondió pero no encontró el CFDI, devuelve el
     * arreglo con 'estado' = null.
     *
     * @return array{estado:?string, estatus_cancelacion:string}|null
     */
    public function consultar(array $comprobante, string $uuid): ?array
    {
        $expresion = $this->construirExpresion($comprobante, $uuid);
        if ($expresion === null) {
            return null;
        }

        try {
            $respuesta = $this->consumer()->execute($expresion);
        } catch (\Throwable $e) {
            Log::warning('[sat] consulta estado CFDI falló', [
                'uuid'  => strtoupper($uuid),
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        $estado = match (true) {
            $respuesta->document->isActive()    => 'Vigente',
            $respuesta->document->isCancelled() => 'Cancelado',
            default                             => null, // el SAT no lo encontró
        };

        // Etiquetas con la redacción que usa el SAT en EstatusCancelacion.
        $c = $respuesta->cancellation;
        $estatusCancelacion = match (true) {
            $c->isPending()               => 'En proceso',
            $c->isDisapproved()           => 'Solicitud rechazada',
            $c->isCancelledByApproval()   => 'Cancelado con aceptación',
            $c->isCancelledByExpiration() => 'Plazo vencido',
            $c->isCancelledByDirectCall() => 'Cancelado sin aceptación',
            default                       => '',
        };

        return ['estado' => $estado, 'estatus_cancelacion' => $estatusCancelacion];
    }

    /** Consumer del web service del SAT sobre un cliente Guzzle (PSR-18/17). */
    private function consumer(): Consumer
    {
        $timeout = (int) config('sat.consulta_timeout', 15);
        $factory = new HttpFactory();

        $clientFactory = new HttpConsumerFactory(
            new Client(['timeout' => $timeout]),
            $factory,
            $factory,
        );

        return new Consumer(new HttpConsumerClient($clientFactory));
    }

    /**
     * Arma la expresión impresa (query string) a partir del comprobante
     * almacenado, con el mismo formato del QR de verificación (ver
     * CfdiPdfRenderer): CFDI 4.0 usa id/re/rr/tt/fe y 3.3 usa re/rr/tt/id.
     * Devuelve null si faltan datos mínimos para identificar el comprobante.
     */
    private function construirExpresion(array $comp, string $uuid): ?string
    {
        $re = strtoupper(trim($comp['cfdi:emisor']['@rfc']   ?? ''));
        $rr = strtoupper(trim($comp['cfdi:receptor']['@rfc'] ?? ''));
        $id = strtoupper(trim($uuid));

        if ($re === '' || $rr === '' || $id === '') {
            return null;
        }

        $version = (string) ($comp['@version'] ?? '4.0');
        if (str_starts_with($version, '3')) {
            // CFDI 3.3: importe total a 10 enteros y 6 decimales (Anexo 20).
            $tt = sprintf('%017.6f', (float) ($comp['@total'] ?? 0));

            return "?re={$re}&rr={$rr}&tt={$tt}&id={$id}";
        }

        // CFDI 4.0: total sin relleno y fe = últimos 8 caracteres del sello.
        $tt = number_format((float) ($comp['@total'] ?? 0), 6, '.', '');
        $fe = substr((string) ($comp['@sello'] ?? ''), -8);

        return "?id={$id}&re={$re}&rr={$rr}&tt={$tt}&fe={$fe}";
    }
}

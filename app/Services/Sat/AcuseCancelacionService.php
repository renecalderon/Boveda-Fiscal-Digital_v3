<?php

namespace App\Services\Sat;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PhpCfdi\CfdiSatScraper\Contracts\ResourceDownloadHandlerInterface;
use PhpCfdi\CfdiSatScraper\Exceptions\ResourceDownloadError;
use PhpCfdi\CfdiSatScraper\Filters\DownloadType;
use PhpCfdi\CfdiSatScraper\ResourceType;
use Psr\Http\Message\ResponseInterface;

/**
 * Obtiene del portal del SAT (con la FIEL del RFC) los acuses de cancelación
 * de un CFDI y los guarda localmente:
 *
 *  - 'solicitud'   → Acuse de solicitud de cancelación (ResourceType::cancelRequest)
 *  - 'cancelacion' → Acuse de cancelación, con el estatus final (ResourceType::cancelVoucher)
 *
 * Ojo: las páginas del SAT tienen los nombres cruzados (el de solicitud se
 * sirve desde AcuseCancelacion.aspx y viceversa); por eso se identifica cada
 * acuse por el ResourceType de la librería, nunca por la URL.
 *
 * Los acuses sólo se guardan cuando el CFDI ya está Cancelado: en ese punto
 * son inmutables. Mientras la cancelación está "En proceso" el portal no
 * ofrece ningún acuse (ni el de solicitud), aunque la solicitud ya exista.
 */
class AcuseCancelacionService
{
    public const TIPOS = ['solicitud', 'cancelacion'];

    private const DISCO = 'local';

    public function __construct(private SatScraperService $scraperService)
    {
    }

    /**
     * Devuelve los bytes del PDF del acuse pedido.
     *
     * @param  string  $tipo       'solicitud' | 'cancelacion'
     * @param  string  $coleccion  'emitidos' | 'recibidos'
     *
     * @throws AcuseNoDisponibleException con un mensaje apto para el usuario.
     */
    public function obtener(string $rfc, string $uuid, string $tipo, string $coleccion = 'emitidos'): string
    {
        $rfc  = strtoupper(trim($rfc));
        $uuid = strtoupper(trim($uuid));

        $disco = Storage::disk(self::DISCO);
        $ruta  = $this->ruta($rfc, $uuid, $tipo);
        if ($disco->exists($ruta)) {
            return $disco->get($ruta);
        }

        $acuses = $this->descargarDelSat($rfc, $uuid, $coleccion);

        if (!isset($acuses['pdfs'][$tipo])) {
            $nombre = $tipo === 'solicitud' ? 'de solicitud de cancelación' : 'de cancelación';
            // El portal no ofrece acuses mientras la cancelación no concluye.
            if (!$acuses['cancelado'] && $acuses['proceso'] !== '') {
                // Sin acuse, al menos se muestra cuándo se solicitó y cómo.
                $detalles = array_values(array_filter([
                    ['etiqueta' => 'Estatus de cancelación', 'valor' => $acuses['estatus']],
                    ['etiqueta' => 'Fecha de Solicitud de la Cancelación', 'valor' => $acuses['fecha_solicitud']],
                ], fn ($d) => $d['valor'] !== ''));
                throw new AcuseNoDisponibleException(
                    "El CFDI {$uuid} sigue Vigente con la cancelación \"{$acuses['proceso']}\". "
                    . 'El SAT entrega los acuses hasta que la cancelación concluye.',
                    detalles: $detalles
                );
            }
            throw new AcuseNoDisponibleException("El SAT no tiene disponible el acuse {$nombre} para el CFDI {$uuid}.");
        }

        if ($acuses['cancelado']) {
            // Se guardan ambos: el SAT ya se consultó y los dos son definitivos.
            foreach ($acuses['pdfs'] as $t => $pdf) {
                $disco->put($this->ruta($rfc, $uuid, $t), $pdf);
            }
        }

        return $acuses['pdfs'][$tipo];
    }

    /** Ruta local del acuse: acuses/{RFC}/{UUID}/{tipo}.pdf */
    public function ruta(string $rfc, string $uuid, string $tipo): string
    {
        return 'acuses/' . strtoupper($rfc) . '/' . strtoupper($uuid) . '/' . $tipo . '.pdf';
    }

    /**
     * Datos del CFDI tal como los muestra el portal del SAT (Folio Fiscal,
     * emisor, receptor, estatus de cancelación, fecha de solicitud, …). Sirve
     * para ver el detalle de una cancelación en proceso, cuando el SAT aún no
     * publica ningún acuse.
     *
     * @param  string  $coleccion  'emitidos' | 'recibidos'
     * @return array<string, string> campo de Metadata => valor
     *
     * @throws AcuseNoDisponibleException con un mensaje apto para el usuario.
     */
    public function infoSat(string $rfc, string $uuid, string $coleccion = 'emitidos'): array
    {
        [, , $metadata] = $this->consultarPortal(strtoupper(trim($rfc)), strtoupper(trim($uuid)), $coleccion);

        $campos = [];
        foreach ($metadata->getIterator() as $campo => $valor) {
            $campos[$campo] = trim((string) $valor);
        }

        return $campos;
    }

    /**
     * Inicia sesión en el portal con la FIEL del RFC y busca el UUID.
     *
     * @return array{0:\PhpCfdi\CfdiSatScraper\SatScraper, 1:\PhpCfdi\CfdiSatScraper\MetadataList, 2:\PhpCfdi\CfdiSatScraper\Metadata}
     */
    private function consultarPortal(string $rfc, string $uuid, string $coleccion): array
    {
        try {
            $scraper = $this->scraperService->crearScraper($rfc);
        } catch (\RuntimeException $e) {
            throw new AcuseNoDisponibleException($e->getMessage(), 0, $e);
        }

        $downloadType = $coleccion === 'recibidos' ? DownloadType::recibidos() : DownloadType::emitidos();

        try {
            $lista = $scraper->listByUuids([$uuid], $downloadType);
        } catch (\Throwable $e) {
            Log::warning('[sat] acuses: falló la consulta del UUID en el portal', [
                'rfc' => $rfc, 'uuid' => $uuid, 'error' => $e->getMessage(),
            ]);
            throw new AcuseNoDisponibleException('No fue posible consultar el portal del SAT. Intente de nuevo en unos minutos.', 0, $e);
        }

        $metadata = $lista->find($uuid);
        if ($metadata === null) {
            throw new AcuseNoDisponibleException("El SAT no encontró el CFDI {$uuid} en los comprobantes {$coleccion} de {$rfc}.");
        }

        return [$scraper, $lista, $metadata];
    }

    /**
     * Consulta el UUID en el portal y descarga en la misma sesión los acuses
     * que el SAT tenga disponibles.
     *
     * @return array{cancelado:bool, proceso:string, estatus:string, fecha_solicitud:string, pdfs:array<string,string>}
     */
    private function descargarDelSat(string $rfc, string $uuid, string $coleccion): array
    {
        [$scraper, $lista, $metadata] = $this->consultarPortal($rfc, $uuid, $coleccion);

        $estado    = mb_strtolower(trim((string) $metadata->get('estadoComprobante')));
        $cancelado = str_starts_with($estado, 'cancelado');

        $pdfs = [];
        $recursos = ['solicitud' => ResourceType::cancelRequest(), 'cancelacion' => ResourceType::cancelVoucher()];
        foreach ($recursos as $tipo => $resourceType) {
            $handler = $this->handlerEnMemoria();
            try {
                $scraper->resourceDownloader($resourceType, $lista, 1)->download($handler);
            } catch (\Throwable $e) {
                Log::warning('[sat] acuses: error al descargar', [
                    'rfc' => $rfc, 'uuid' => $uuid, 'tipo' => $tipo, 'error' => $e->getMessage(),
                ]);
                continue;
            }
            if ($handler->contenido !== null) {
                $pdfs[$tipo] = $handler->contenido;
            } elseif ($handler->error !== null) {
                Log::warning('[sat] acuses: el SAT rechazó la descarga', [
                    'rfc' => $rfc, 'uuid' => $uuid, 'tipo' => $tipo, 'error' => $handler->error,
                ]);
            }
        }

        Log::info('[sat] acuses descargados', [
            'rfc' => $rfc, 'uuid' => $uuid, 'estado' => $estado, 'tipos' => array_keys($pdfs),
        ]);

        return [
            'cancelado' => $cancelado,
            'proceso'   => trim((string) $metadata->get('estatusProcesoCancelacion')),
            'estatus'   => trim((string) $metadata->get('estatusCancelacion')),
            // El portal la entrega como 2026-11-10T16:43:25(.mmm).
            'fecha_solicitud' => $this->formatearFecha((string) $metadata->get('fechaSolicitudCancelacion')),
            'pdfs'      => $pdfs,
        ];
    }

    /** "2026-11-10T16:43:25.123" → "2026-11-10 16:43:25"; si no se reconoce, se deja tal cual. */
    private function formatearFecha(string $fecha): string
    {
        $fecha = trim($fecha);
        if (preg_match('/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}:\d{2})/', $fecha, $m)) {
            return $m[1] . ' ' . $m[2];
        }

        return $fecha;
    }

    /** Handler que conserva en memoria el PDF descargado (un solo UUID). */
    private function handlerEnMemoria(): ResourceDownloadHandlerInterface
    {
        return new class () implements ResourceDownloadHandlerInterface {
            public ?string $contenido = null;
            public ?string $error = null;

            public function onSuccess(string $uuid, string $content, ResponseInterface $response): void
            {
                $this->contenido = $content;
            }

            public function onError(ResourceDownloadError $error): void
            {
                $this->error = $error->getMessage();
            }
        };
    }
}

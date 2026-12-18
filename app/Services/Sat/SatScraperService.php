<?php

namespace App\Services\Sat;

use App\Models\SatCredential;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;
use PhpCfdi\CfdiSatScraper\Filters\DownloadType;
use PhpCfdi\CfdiSatScraper\Filters\Options\StatesVoucherOption;
use PhpCfdi\CfdiSatScraper\QueryByFilters;
use PhpCfdi\CfdiSatScraper\SatHttpGateway;
use PhpCfdi\CfdiSatScraper\SatScraper;
use PhpCfdi\CfdiSatScraper\Sessions\Fiel\FielSessionManager;
use PhpCfdi\Credentials\Credential;

/**
 * Consulta al portal del SAT (scraping con FIEL) la lista de CFDIs con un
 * estado dado. Portado de descargarFacturas.php (phpcfdi/cfdi-sat-scraper ^4.0)
 * al proyecto, resolviendo la credencial desde SatCredential (contraseña
 * cifrada) en lugar de leerla de un .env en texto plano.
 */
class SatScraperService
{
    /**
     * Lista los CFDIs CANCELADOS del RFC en el rango [fi, ff].
     *
     * @param  string  $tipo  'Emitidas' | 'Recibidas'
     * @return array<int,array{uuid:string,estado:string,fechaCancelacion:string}>
     *
     * @throws \RuntimeException cuando falta la credencial o la FIEL no es válida.
     */
    public function listarCancelados(string $rfc, string $tipo, string $fi, string $ff): array
    {
        return $this->listarPorEstado($rfc, $tipo, $fi, $ff, 'cancelados');
    }

    /**
     * Lista los CFDIs del RFC en [fi, ff] filtrando por estado. Los renglones
     * cuyo estado reportado no coincida con el solicitado se descartan: el
     * filtro del portal no es confiable (ver coincideEstado).
     *
     * @param  string  $estado  'cancelados' | 'vigentes' | 'todos'
     * @return array<int,array{uuid:string,estado:string,fechaCancelacion:string}>
     */
    public function listarPorEstado(string $rfc, string $tipo, string $fi, string $ff, string $estado = 'cancelados'): array
    {
        $rfc     = strtoupper(trim($rfc));
        $scraper = $this->crearScraper($rfc);

        $stateVoucher = match ($estado) {
            'vigentes' => StatesVoucherOption::vigentes(),
            'todos'    => StatesVoucherOption::todos(),
            default    => StatesVoucherOption::cancelados(),
        };

        $query = new QueryByFilters(
            new \DateTimeImmutable($fi . ' 00:00:00'),
            new \DateTimeImmutable($ff . ' 23:59:59')
        );
        $query->setDownloadType($tipo === 'Emitidas' ? DownloadType::emitidos() : DownloadType::recibidos());
        $query->setStateVoucher($stateVoucher);

        Log::info("[sat] consulta {$estado} RFC={$rfc} tipo={$tipo} {$fi} → {$ff}");

        $lista = $scraper->listByPeriod($query);

        $resultado   = [];
        $descartados = 0;
        foreach ($lista as $cfdi) {
            $estadoComprobante = trim((string) $cfdi->get('estadoComprobante'));

            // No se confía en que el portal haya aplicado el filtro de estado:
            // se verifica renglón por renglón. El 2026-08-26 una sesión
            // degradada devolvió el listado COMPLETO de varios días pese a
            // pedir sólo cancelados, y se marcaron 457 CFDIs vigentes como
            // cancelados. Descartar de más es inocuo (la siguiente corrida lo
            // recupera); marcar de más corrompe datos fiscales.
            if (!$this->coincideEstado($estadoComprobante, $estado)) {
                $descartados++;
                continue;
            }

            $resultado[] = [
                'uuid'             => strtoupper($cfdi->uuid()),
                'estado'           => $estadoComprobante,
                'fechaCancelacion' => (string) $cfdi->get('fechaDeCancelacion'),
            ];
        }

        if ($descartados > 0) {
            Log::warning(
                "[sat] el portal devolvió {$descartados} CFDI(s) que NO son '{$estado}' pese al filtro " .
                "(RFC={$rfc} tipo={$tipo} {$fi} -> {$ff}); se descartaron sin tocar Mongo"
            );
        }

        Log::info("[sat] {$estado} encontrados RFC={$rfc} tipo={$tipo}: " . count($resultado) . " (descartados: {$descartados})");

        return $resultado;
    }

    /**
     * Verifica que el estado reportado por el portal para un renglón coincida
     * con el estado solicitado. 'todos' acepta cualquiera; un estado vacío o
     * desconocido NO coincide nunca: si el portal deja de reportar la columna
     * se prefiere no devolver nada antes que marcar cancelaciones inventadas.
     */
    private function coincideEstado(string $estadoComprobante, string $solicitado): bool
    {
        if ($solicitado === 'todos') {
            return true;
        }

        $normalizado = mb_strtolower($estadoComprobante);

        return $solicitado === 'vigentes'
            ? str_starts_with($normalizado, 'vigente')
            : str_starts_with($normalizado, 'cancelado');
    }

    /**
     * Construye el SatScraper autenticado con la FIEL del RFC. Público para
     * que otros servicios (p. ej. AcuseCancelacionService) reutilicen la
     * misma validación de credencial y el ajuste TLS.
     *
     * @throws \RuntimeException cuando falta la credencial o la FIEL no es válida.
     */
    public function crearScraper(string $rfc): SatScraper
    {
        $cred = SatCredential::where('rfc', $rfc)
            ->where('tipo', SatCredential::TIPO_FIEL)
            ->where('activo', true)
            ->first();
        if (!$cred) {
            throw new \RuntimeException("No hay una credencial FIEL configurada para el RFC {$rfc}.");
        }

        $cerPath = $cred->cerPath();
        $keyPath = $cred->keyPath();
        if (!is_file($cerPath) || !is_file($keyPath)) {
            throw new \RuntimeException("No se encontraron el certificado y/o la llave del RFC {$rfc}.");
        }

        $credential = Credential::openFiles($cerPath, $keyPath, (string) $cred->password);
        if (!$credential->isFiel()) {
            throw new \RuntimeException("El certificado del RFC {$rfc} no corresponde a una FIEL.");
        }
        if (!$credential->certificate()->validOn()) {
            throw new \RuntimeException("La FIEL del RFC {$rfc} no es válida en este momento (vencida o aún no vigente).");
        }

        return $this->scraperConCredencial($credential, 'sat:' . $rfc);
    }

    /**
     * Construye un SatScraper a partir de una credencial ya abierta. Público
     * para que la validación de una FIEL recién cargada (ValidadorFiel) pruebe
     * la conexión al portal reutilizando el ajuste TLS y el CA bundle, sin
     * tener que estar dada de alta todavía en sat_credentials.
     */
    public function scraperConCredencial(Credential $credential, string $contexto = 'sat'): SatScraper
    {
        return new SatScraper(
            FielSessionManager::create($credential),
            new SatHttpGateway($this->httpClient()),
            new LoggingMetadataMessageHandler($contexto)
        );
    }

    /**
     * Cliente HTTP con el ajuste de cifrado TLS que exige el portal del SAT
     * (SECLEVEL=1) y, opcionalmente, un CA bundle propio.
     */
    private function httpClient(): Client
    {
        $options = ['curl' => [CURLOPT_SSL_CIPHER_LIST => 'DEFAULT@SECLEVEL=1']];

        $caBundle = config('sat.ca_bundle');
        if (!empty($caBundle)) {
            $options['verify'] = $caBundle;
        }

        return new Client($options);
    }
}

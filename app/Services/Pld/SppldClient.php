<?php

namespace App\Services\Pld;

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\Psr7\Utils;
use GuzzleHttp\RedirectMiddleware;
use PhpCfdi\CfdiSatScraper\Sessions\Fiel\ChallengeResolver;
use PhpCfdi\CfdiSatScraper\Sessions\Fiel\FielSessionData;
use PhpCfdi\Credentials\Credential;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Cliente del Sistema del Portal de Prevención de Lavado de Dinero (SPPLD).
 *
 * Protocolo observado (2026-12-09, sin documentación oficial): el SPPLD está
 * detrás de NetIQ Access Manager con SSO Liberty ID-FF. El IdP es
 * loginsppld.sat.gob.mx con el contrato "eFirmaSA", cuyo reto de e.firma es el
 * mismo del portal de CFDI: firmar RSA-SHA1 "tokenuuid|RFC|serie" y enviar
 * token = b64(b64(cadena) # b64(b64(firma))). Por eso se reutiliza el
 * ChallengeResolver de phpcfdi/cfdi-sat-scraper.
 *
 * Seguridad: este cliente nunca registra cookies, tokens, firmas ni HTML.
 * Sólo navega el login; no sigue enlaces del portal por sí mismo.
 */
class SppldClient
{
    public const URL_ENTRADA = 'https://sppld.sat.gob.mx/sppld/';
    public const HOST_SP = 'sppld.sat.gob.mx';
    public const HOST_IDP = 'loginsppld.sat.gob.mx';

    private const MAX_SALTOS = 10;

    private Client $http;
    private CookieJar $cookies;

    /** @var list<array{metodo:string, url:string, status:int}> Bitácora sin query strings. */
    private array $saltos = [];

    private string $urlActual = '';
    private string $html = '';
    private bool $pasoFingerprint = false;

    public function __construct()
    {
        $this->cookies = new CookieJar();

        $options = [
            'cookies'         => $this->cookies,
            'timeout'         => 60,
            'connect_timeout' => 20,
            'http_errors'     => false,
            'allow_redirects' => [
                'max'             => 10,
                'track_redirects' => true,
                'referer'         => true,
            ],
            'headers' => [
                'User-Agent'      => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
                'Accept'          => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'es-MX,es;q=0.9',
            ],
            // Mismo ajuste TLS y CA bundle que el scraper del portal CFDI.
            'curl' => [CURLOPT_SSL_CIPHER_LIST => 'DEFAULT@SECLEVEL=1'],
        ];

        $caBundle = config('sat.ca_bundle');
        if (!empty($caBundle)) {
            $options['verify'] = $caBundle;
        }

        $this->http = new Client($options);
    }

    /**
     * Inicia sesión con la e.firma. Devuelve el resultado sin datos sensibles.
     *
     * @return array{ok:bool, motivo:string, url_final:string, saltos:list<array>, error_portal:?string}
     */
    public function login(Credential $fiel): array
    {
        if (!$fiel->isFiel()) {
            throw new \RuntimeException('El certificado no corresponde a una e.firma.');
        }

        // 1. Entrada al SP: redirige al IdP y devuelve un formulario auto-enviado.
        $this->pedir('GET', self::URL_ENTRADA);
        $this->seguirAutomaticos(fn () => $this->tieneCertform());

        if (!$this->tieneCertform()) {
            return $this->resultado(false, 'No se encontró el formulario de e.firma (#certform) en el IdP.');
        }

        // 2. Resolver el reto con la e.firma y enviarlo a la misma URL (el form no tiene action).
        $campos = ChallengeResolver::createFromHtml($this->html, new FielSessionData($fiel))->obtainFormFields();
        $this->pedir('POST', $this->urlActual, $campos);

        // 3. Cadena SSO de regreso: Liberty ID-FF (IdP → /nesp) y después
        // SAML2 de la aplicación /sppld/ (→ /nidp/saml2/sso → ACS). En medio,
        // NetIQ Risk-Based Auth puede pedir huella del dispositivo (JS que
        // firma y cifra atributos del navegador) tanto en el IdP como en el SP.
        // NO se fabrica una huella: se envía el formulario tal cual lo entrega
        // el servidor (atributos vacíos) y el motor de riesgo decide.
        for ($i = 0; $i < 4; $i++) {
            $this->seguirAutomaticos(fn () => $this->enSp() || $this->tieneFingerprint());
            if (!$this->tieneFingerprint()) {
                break;
            }
            $this->pasoFingerprint = true;
            $form = $this->formulario('#deviceRecon');
            $this->pedir($form['metodo'], $form['action'], $form['campos']);
        }

        if (str_contains($this->html, 'máxima de sesiones')) {
            return $this->resultado(false, 'El IdP rechazó por límite de sesiones simultáneas del RFC. Esperar a que expiren; no reintentar en ciclo.');
        }
        if ($this->tieneCertform()) {
            return $this->resultado(false, 'El IdP volvió a mostrar el formulario de e.firma (login rechazado).', $this->errorDelPortal());
        }
        if (!$this->enSp()) {
            return $this->resultado(false, 'La navegación no regresó al SPPLD tras enviar la e.firma.', $this->errorDelPortal());
        }

        // Prueba real de autenticación: la aplicación muestra "RFC: {rfc}".
        $rfc = $fiel->certificate()->rfc();
        if (!preg_match('/RFC:\s*(<[^>]+>\s*)*' . preg_quote($rfc, '/') . '/', $this->html)) {
            return $this->resultado(false, 'Se llegó al SPPLD pero la página no muestra el RFC autenticado.');
        }

        return $this->resultado(true, 'Sesión establecida en el SPPLD: la aplicación muestra el RFC autenticado.');
    }

    /**
     * Cierra la sesión en el IdP para no consumir el cupo de sesiones
     * simultáneas del RFC (el IdP rechaza con "Se ha alcanzado la cantidad
     * máxima de sesiones permitidas"). Ruta estándar de NetIQ Access Manager.
     * No toca la página actual del cliente.
     *
     * @return array{status:int, url:string, texto:string}|null null si no había sesión.
     */
    public function logout(): ?array
    {
        if (count($this->cookies) === 0) {
            return null;
        }

        // Primero la aplicación (enlace "Salir" del portal), luego el IdP.
        $this->http->request('GET', 'https://' . self::HOST_SP . '/sppld/logout');
        $r = $this->http->request('GET', 'https://' . self::HOST_IDP . '/nidp/app/logout');
        $historial = $r->getHeader(RedirectMiddleware::HISTORY_HEADER);
        $html = (string) $r->getBody();
        $texto = trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('#<(script|style)[^>]*>.*?</\1>#si', '', $html))));

        return [
            'status' => $r->getStatusCode(),
            'url'    => self::sinQuery($historial ? end($historial) : 'https://' . self::HOST_IDP . '/nidp/app/logout'),
            'texto'  => mb_substr($texto, 0, 200),
        ];
    }

    public const RUTA_INICIO = '/sppld/faces/Bienvenido.xhtml';
    public const RUTA_NOTIFICACIONES = '/sppld/faces/Publicaciones/Notificaciones.xhtml';

    /**
     * GET de una página de solo lectura del SPPLD ya autenticado. Lista
     * cerrada a propósito: este cliente no navega a rutas arbitrarias del
     * portal (ni detalles de notificación ni descargas).
     */
    public function verPagina(string $ruta): string
    {
        if (!in_array($ruta, [self::RUTA_INICIO, self::RUTA_NOTIFICACIONES], true)) {
            throw new \InvalidArgumentException("Ruta no permitida: {$ruta}");
        }

        $this->pedir('GET', 'https://' . self::HOST_SP . $ruta);

        return $this->html;
    }

    /**
     * Descarga un adjunto de comunicado (o de oficio) por su nombre de
     * archivo, tal como lo enlaza el listado. NO usa "Abrir"
     * (showNotificacion + llamadaSetID/llamadaGuardar, que marcan visto).
     * No modifica la página actual del cliente.
     *
     * @return array{status:int, tipo:string, disposicion:string, contenido:string}
     */
    public function descargarAdjunto(string $nombre, int $tipo = 1, bool $latin1 = false): array
    {
        if (!in_array($tipo, [1, 2], true) || $nombre === '' || str_contains($nombre, '/')) {
            throw new \InvalidArgumentException('Adjunto no válido.');
        }

        // El nombre va en claro en la query. Por defecto UTF-8; con $latin1 se
        // codifica en ISO-8859-1 (hipótesis para nombres con Ñ/acentos que el
        // servidor devuelve vacíos en UTF-8: folio 4985 "ANEXO Ñ").
        $valor = $latin1 ? mb_convert_encoding($nombre, 'ISO-8859-1', 'UTF-8') : $nombre;
        $query = 'type=' . $tipo . '&name=' . rawurlencode($valor);

        $r = $this->http->request('GET', 'https://' . self::HOST_SP . '/sppld/downloadAdjuntos?' . $query, [
            'headers' => ['Referer' => 'https://' . self::HOST_SP . self::RUTA_NOTIFICACIONES],
        ]);
        $historial = $r->getHeader(RedirectMiddleware::HISTORY_HEADER);
        $this->saltos[] = [
            'metodo'        => 'GET',
            'url'           => 'https://' . self::HOST_SP . '/sppld/downloadAdjuntos',
            'redirecciones' => array_map(self::sinQuery(...), $historial),
            'status'        => $r->getStatusCode(),
        ];

        return [
            'status'      => $r->getStatusCode(),
            'tipo'        => $r->getHeaderLine('Content-Type'),
            'disposicion' => $r->getHeaderLine('Content-Disposition'),
            'contenido'   => (string) $r->getBody(),
        ];
    }

    /** ¿La página actual muestra el aviso de notificaciones pendientes? */
    public function avisoPendientes(): bool
    {
        return str_contains($this->html, 'Tiene notificaciones pendientes');
    }

    public function html(): string
    {
        return $this->html;
    }

    public function urlActual(): string
    {
        return $this->urlActual;
    }

    /** Nombres de cookies vigentes (nunca sus valores). */
    public function nombresCookies(): array
    {
        return array_values(array_unique(array_map(
            fn ($c) => $c->getName() . ' @' . $c->getDomain(),
            iterator_to_array($this->cookies)
        )));
    }

    /** ¿La página actual ya es del SP (no del IdP ni del gateway /nesp)? */
    public function enSp(): bool
    {
        $partes = parse_url($this->urlActual);

        return ($partes['host'] ?? '') === self::HOST_SP
            && !str_starts_with($partes['path'] ?? '', '/nesp/')
            && !$this->esPasoSaml()
            && !$this->tieneFingerprint()
            && $this->clicAutomaticoJsf() === null;
    }

    /** Formulario SAML2 (SAMLRequest/SAMLResponse) que un navegador enviaría. */
    private function esPasoSaml(): bool
    {
        return (bool) preg_match('/name\s*=\s*["\']?SAML(Request|Response)\b/i', $this->html);
    }

    private function tieneCertform(): bool
    {
        return str_contains($this->html, 'id="certform"');
    }

    /**
     * Sigue formularios auto-enviados (document.forms[0].submit()) y meta
     * refresh, que es como se encadenan los pasos del SSO. Se detiene al
     * cumplirse $alto o al agotar los saltos.
     */
    private function seguirAutomaticos(callable $alto): void
    {
        for ($i = 0; $i < self::MAX_SALTOS && !$alto(); $i++) {
            if ($form = $this->formularioAutoenviado()) {
                $this->pedir($form['metodo'], $form['action'], $form['campos']);
                continue;
            }
            if ($form = $this->clicAutomaticoJsf()) {
                $this->pedir($form['metodo'], $form['action'], $form['campos']);
                continue;
            }
            if ($destino = $this->metaRefresh()) {
                $this->pedir('GET', $destino);
                continue;
            }
            return;
        }
    }

    /** @return array{metodo:string, action:string, campos:array}|null */
    private function formularioAutoenviado(): ?array
    {
        if (!$this->esPasoSaml()
            && !preg_match('/document\.forms\[0\]\.submit\(\)|\.submit\(\)\s*;?\s*<\/script>|onload\s*=\s*["\'][^"\']*submit/i', $this->html)) {
            return null;
        }

        return $this->formulario('form');
    }

    private function tieneFingerprint(): bool
    {
        return str_contains($this->html, 'id="deviceRecon"');
    }

    /** @return array{metodo:string, action:string, campos:array}|null */
    private function formulario(string $selector): ?array
    {
        $crawler = new Crawler($this->html, $this->urlActual);
        $form = $crawler->filter($selector)->first();
        if ($form->count() === 0) {
            return null;
        }

        $campos = [];
        $form->filter('input[name]')->each(function (Crawler $input) use (&$campos) {
            $campos[$input->attr('name')] = (string) $input->attr('value');
        });

        $action = (string) $form->attr('action');

        return [
            'metodo' => strtoupper($form->attr('method') ?: 'GET'),
            'action' => $this->resolver($action !== '' ? $action : $this->urlActual),
            'campos' => $campos,
        ];
    }

    /**
     * Páginas JSF puente (p. ej. Bienvenido.xhtml) que al cargar hacen
     * document.getElementById("f1:b1").click(): se envía el formulario que
     * contiene ese botón, incluyendo el par nombre=valor del botón como haría
     * el navegador.
     *
     * @return array{metodo:string, action:string, campos:array}|null
     */
    private function clicAutomaticoJsf(): ?array
    {
        if (!preg_match('/getElementById\(\s*["\']([^"\']+)["\']\s*\)\s*;\s*\w+\.click\(\)/', $this->html, $m)) {
            return null;
        }

        $crawler = new Crawler($this->html, $this->urlActual);
        $boton = $crawler->filterXPath(sprintf('//*[@id="%s"]', addslashes($m[1])));
        if ($boton->count() === 0) {
            return null;
        }
        $form = $boton->closest('form');
        if ($form === null || $form->count() === 0) {
            return null;
        }

        $campos = [];
        $form->filter('input[name]')->each(function (Crawler $input) use (&$campos) {
            $tipo = strtolower((string) $input->attr('type'));
            if (!in_array($tipo, ['submit', 'button', 'image'], true)) {
                $campos[$input->attr('name')] = (string) $input->attr('value');
            }
        });
        if ($boton->attr('name')) {
            $campos[$boton->attr('name')] = (string) $boton->attr('value');
        }

        $action = (string) $form->attr('action');

        return [
            'metodo' => strtoupper($form->attr('method') ?: 'GET'),
            'action' => $this->resolver($action !== '' ? $action : $this->urlActual),
            'campos' => $campos,
        ];
    }

    private function metaRefresh(): ?string
    {
        if (preg_match('/<meta[^>]+http-equiv=["\']?refresh["\']?[^>]+content=["\']?\d+\s*;\s*url=([^"\'>]+)/i', $this->html, $m)) {
            return $this->resolver(html_entity_decode(trim($m[1])));
        }
        // Redirección por JS en páginas cortas del SSO: top.location.href='...'
        if (strlen($this->html) < 4096
            && preg_match('/(?:top|window|self|document)?\.?location(?:\.href)?\s*=\s*[\'"]([^\'"]+)[\'"]/i', $this->html, $m)) {
            return $this->resolver(html_entity_decode(trim($m[1])));
        }

        return null;
    }

    /** Mensaje de error que el IdP inyecta en `var error = '...'`, si lo hay. */
    private function errorDelPortal(): ?string
    {
        if (preg_match("/var error = '([^']+)'/", $this->html, $m)) {
            return $m[1];
        }
        if (preg_match('/id="divError"[^>]*>([^<]+)</', $this->html, $m) && trim($m[1]) !== '') {
            return trim($m[1]);
        }

        return null;
    }

    private function pedir(string $metodo, string $url, array $campos = []): ResponseInterface
    {
        $opciones = [];
        if ($metodo === 'POST') {
            $opciones['form_params'] = $campos;
            if ($this->urlActual !== '') {
                $opciones['headers'] = ['Referer' => $this->urlActual];
            }
        } elseif ($campos) {
            $opciones['query'] = $campos;
        }

        $respuesta = $this->http->request($metodo, $url, $opciones);

        $historial = $respuesta->getHeader(RedirectMiddleware::HISTORY_HEADER);
        $this->urlActual = $historial ? end($historial) : $url;
        $this->html = (string) $respuesta->getBody();

        $this->saltos[] = [
            'metodo'       => $metodo,
            'url'          => self::sinQuery($url),
            'redirecciones' => array_map(self::sinQuery(...), $historial),
            'status'       => $respuesta->getStatusCode(),
        ];

        return $respuesta;
    }

    private function resolver(string $url): string
    {
        return (string) UriResolver::resolve(Utils::uriFor($this->urlActual), Utils::uriFor($url));
    }

    /** URL sin query ni ;jsessionid, para bitácoras (los parámetros pueden ser artefactos SSO). */
    public static function sinQuery(string $url): string
    {
        $url = preg_replace('/;jsessionid=[^?#]*/i', '', $url);

        return strtok($url, '?#') ?: $url;
    }

    private function resultado(bool $ok, string $motivo, ?string $errorPortal = null): array
    {
        return [
            'ok'           => $ok,
            'motivo'       => $motivo,
            'url_final'    => self::sinQuery($this->urlActual),
            'saltos'       => $this->saltos,
            'error_portal' => $errorPortal,
            'fingerprint'  => $this->pasoFingerprint,
        ];
    }
}

<?php
/**
 * REPRO temporal (BORRAR después / no commitear).
 *
 * Replica EXACTAMENTE lo que hace descargarFacturas.php (misma librería, mismo
 * cliente HTTP, misma construcción de la consulta), pero de forma autónoma —
 * sin Laravel, sin base de datos, sin sat_credentials. Sirve para determinar si
 * el "0 resultados" viene de la RED/IP del servidor o de algo del módulo.
 *
 * Ejecutar EN EL SERVIDOR LARAVEL (usa su vendor):
 *   php repro_sat.php --cer=/ruta/archivo.cer --key=/ruta/archivo.key \
 *       --pass='LA_CONTRASEÑA' --tipo=Emitidas --fi=2026-05-05 --ff=2026-05-08 --estado=todos
 *
 * Compara el total con lo que da descargarFacturas.php en el server XML2MongoDB.
 */

require __DIR__ . '/vendor/autoload.php';

use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use PhpCfdi\CfdiSatScraper\Filters\DownloadType;
use PhpCfdi\CfdiSatScraper\Filters\Options\StatesVoucherOption;
use PhpCfdi\CfdiSatScraper\QueryByFilters;
use PhpCfdi\CfdiSatScraper\SatHttpGateway;
use PhpCfdi\CfdiSatScraper\SatScraper;
use PhpCfdi\CfdiSatScraper\Sessions\Fiel\FielSessionManager;
use PhpCfdi\Credentials\Credential;

$o = getopt('', ['cer:', 'key:', 'pass:', 'tipo::', 'fi:', 'ff:', 'estado::', 'ipv4', 'ipv6', 'http1', 'http-log', 'dump-html']);
foreach (['cer', 'key', 'pass', 'fi', 'ff'] as $req) {
    if (empty($o[$req])) {
        fwrite(STDERR, "Falta --$req\n");
        exit(1);
    }
}
$tipo   = $o['tipo']   ?? 'Emitidas';
$estado = $o['estado'] ?? 'todos';

// --- Igual que descargarFacturas.php: rawurlencode del password ---
$pass = rawurlencode($o['pass']);

$credential = Credential::openFiles($o['cer'], $o['key'], $pass);
echo 'Cert subject/RFC: ' . $credential->certificate()->rfc() . "\n";
echo 'esFiel: ' . ($credential->isFiel() ? 'sí' : 'NO') . ' | vigente: ' . ($credential->certificate()->validOn() ? 'sí' : 'NO') . "\n";

// --- Igual que satBuildHttpClientOptions(): SECLEVEL=1 + CA bundle del sistema ---
$options = ['curl' => [CURLOPT_SSL_CIPHER_LIST => 'DEFAULT@SECLEVEL=1']];
foreach ([
    '/etc/pki/tls/certs/ca-bundle.crt',
    '/etc/pki/ca-trust/extracted/pem/tls-ca-bundle.pem',
    '/etc/ssl/certs/ca-certificates.crt',
    '/etc/ssl/cert.pem',
] as $ca) {
    if (is_readable($ca)) { $options['verify'] = $ca; echo "CA bundle: $ca\n"; break; }
}

// --- DIAGNÓSTICO opcional: forzar familia IP de salida ---
// --ipv4 fuerza salir por IPv4; --ipv6 por IPv6. Sirve para ver si el 0 viene
// de que el server sale al SAT por una dirección (p.ej. IPv6) bloqueada.
if (isset($o['ipv4'])) { $options['curl'][CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4; echo "Forzando IPv4\n"; }
if (isset($o['ipv6'])) { $options['curl'][CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V6; echo "Forzando IPv6\n"; }

// --- DIAGNÓSTICO opcional: forzar HTTP/1.1 ---
// El portal del SAT (ASP.NET) puede devolver la tabla vacía sobre HTTP/2. Un
// stack nuevo (curl/OpenSSL recientes) tiende a negociar HTTP/2; forzar 1.1
// replica el comportamiento del server viejo que sí trae CFDIs.
if (isset($o['http1'])) { $options['curl'][CURLOPT_HTTP_VERSION] = CURL_HTTP_VERSION_1_1; echo "Forzando HTTP/1.1\n"; }

// --- DIAGNÓSTICO opcional: log de cada petición HTTP (método, URL, status, tamaño) ---
// Deja ver QUÉ responde el SAT: si la consulta devuelve 200 con cuerpo chico
// (tabla vacía) vs cuerpo grande (con filas), o si hay redirecciones raras.
$httpLog = [];
if (isset($o['http-log'])) {
    $stack = HandlerStack::create();
    $stack->push(Middleware::history($httpLog));
    $options['handler'] = $stack;
    echo "HTTP log: activado\n";
}

$sessionManager = FielSessionManager::create($credential);
$scraper = new SatScraper($sessionManager, new SatHttpGateway(new Client($options)));

// --- DIAGNÓSTICO: forzar y verificar el login en el portal del SAT ---
// Si el login falla, aquí lanza LoginException (no llega a la consulta). Si el
// login "pasa" pero la sesión no es válida, confirmSessionIsAlive lo delata.
echo "Sesión RFC: " . $sessionManager->getRfc() . "\n";
try {
    $scraper->confirmSessionIsAlive();
    echo "Login SAT: OK (sesión viva)\n";
} catch (\Throwable $e) {
    echo "Login SAT: FALLÓ -> " . get_class($e) . ': ' . $e->getMessage() . "\n";
    for ($p = $e->getPrevious(); $p; $p = $p->getPrevious()) {
        echo "  causado por: " . get_class($p) . ': ' . $p->getMessage() . "\n";
    }
    exit(2);
}

$downloadType = $tipo === 'Emitidas' ? DownloadType::emitidos() : DownloadType::recibidos();
$stateVoucher = match ($estado) {
    'cancelados' => StatesVoucherOption::cancelados(),
    'vigentes'   => StatesVoucherOption::vigentes(),
    default      => StatesVoucherOption::todos(),
};

// --- DIAGNÓSTICO: consultar DÍA POR DÍA para ver dónde caen los 0 ---
// listByPeriod internamente parte por día; aquí lo hacemos explícito para
// imprimir el conteo de cada día y detectar si algún día devuelve resultados.
echo "Consultando {$tipo} estado={$estado} {$o['fi']} → {$o['ff']} (día por día) ...\n";

$inicio = new DateTimeImmutable($o['fi'] . ' 00:00:00');
$fin    = new DateTimeImmutable($o['ff'] . ' 00:00:00');
$total  = 0;

for ($dia = $inicio; $dia <= $fin; $dia = $dia->modify('+1 day')) {
    $qDia = new QueryByFilters($dia->setTime(0, 0, 0), $dia->setTime(23, 59, 59));
    $qDia->setDownloadType($downloadType);
    $qDia->setStateVoucher($stateVoucher);

    try {
        $list = $scraper->listByPeriod($qDia);
    } catch (\Throwable $e) {
        echo $dia->format('Y-m-d') . " | ERROR: " . get_class($e) . ': ' . $e->getMessage() . "\n";
        continue;
    }

    $n = 0;
    foreach ($list as $cfdi) {
        $n++;
        $total++;
        echo $dia->format('Y-m-d') . ' | ' . $cfdi->uuid() . ' | ' . $cfdi->get('estadoComprobante') . ' | ' . $cfdi->get('fechaDeCancelacion') . "\n";
    }
    echo $dia->format('Y-m-d') . " -> {$n} CFDIs\n";
}
echo "TOTAL: {$total}\n";

// --- Volcado del log HTTP (si se activó --http-log) ---
if (isset($o['http-log'])) {
    echo "\n=== HTTP LOG (" . count($httpLog) . " peticiones) ===\n";
    foreach ($httpLog as $i => $tx) {
        /** @var \Psr\Http\Message\RequestInterface $req */
        $req = $tx['request'];
        $method = $req->getMethod();
        $uri    = (string) $req->getUri();
        if ($tx['response'] ?? null) {
            /** @var \Psr\Http\Message\ResponseInterface $res */
            $res    = $tx['response'];
            $status = $res->getStatusCode();
            $ver    = $res->getProtocolVersion();
            $len    = $res->getBody()->getSize();
            $clen   = $res->getHeaderLine('Content-Length');
            printf("#%02d %-4s HTTP/%s %d | size=%s clen=%s | %s\n",
                $i, $method, $ver, $status, $len ?? '?', $clen !== '' ? $clen : '-', $uri);

            // Analiza el HTML de la consulta: ¿trae filas (UUIDs) o está vacío?
            if (str_contains($uri, 'ConsultaReceptor.aspx') || str_contains($uri, 'ConsultaEmisor.aspx')) {
                $body = $res->getBody();
                if ($body->isSeekable()) { $body->rewind(); }
                $html = (string) $body;

                $uuids = preg_match_all('/[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}/', $html);
                $filasGrid = substr_count($html, 'ctl00_MainContent_tblResult') + substr_count($html, 'BtnDescarga');
                $marcadores = [];
                foreach (['No existen registros', 'no se encontraron', 'No se encontr', 'agotado el volumen', 'error', 'captcha'] as $m) {
                    if (stripos($html, $m) !== false) { $marcadores[] = $m; }
                }
                printf("      -> UUIDs en HTML: %d | filas/descargas: %d | marcadores: %s\n",
                    $uuids, $filasGrid, $marcadores ? implode(', ', $marcadores) : '(ninguno)');

                if (isset($o['dump-html'])) {
                    $f = sprintf('dump_%02d_%s.html', $i, $method);
                    file_put_contents($f, $html);
                    echo "      -> volcado: $f\n";
                }
            }
        } else {
            printf("#%02d %-4s ERROR: %s | %s\n", $i, $method,
                isset($tx['error']) ? $tx['error']->getMessage() : 'sin respuesta', $uri);
        }
    }
}

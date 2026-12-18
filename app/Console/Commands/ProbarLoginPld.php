<?php

namespace App\Console\Commands;

use App\Models\SatCredential;
use App\Services\Pld\SppldClient;
use Illuminate\Console\Command;
use PhpCfdi\Credentials\Credential;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Prueba aislada de inicio de sesión en el SPPLD (Buzón PLD) con la e.firma
 * almacenada en sat_credentials. Se detiene en la página de inicio: NO entra
 * al buzón ni sigue ningún enlace del portal. Con --listado hace un único GET
 * al listado de Notificaciones (sin clics en renglones), compara el aviso de
 * pendientes antes/después y guarda el HTML en storage/app/pld-diagnostico
 * (ignorado por git) para analizarlo sin repetir logins.
 *
 * Salida: bitácora de saltos (sin query strings), nombres de cookies (sin
 * valores) y la estructura de la página de inicio (título, enlaces, formularios
 * con nombres de campos, scripts) para mapear los siguientes pasos.
 *
 *   php artisan pld:probar-login ACA090512JI4
 */
class ProbarLoginPld extends Command
{
    /** Etapa de pruebas: sólo esta empresa está autorizada. */
    private const RFCS_AUTORIZADOS = ['ACA090512JI4'];

    protected $signature = 'pld:probar-login
                            {rfc : RFC autorizado para la prueba}
                            {--listado : Tras el login entra (solo GET) al listado de Notificaciones; no abre ninguna}
                            {--descargar= : Nombre exacto de un adjunto de comunicado a descargar (sin pulsar Abrir)}
                            {--latin1 : Con --descargar, codifica el nombre en ISO-8859-1}
                            {--con-listado : Con --descargar, entra antes al listado (solo si la descarga directa falla)}';

    protected $description = 'Prueba el inicio de sesión con e.firma en el SPPLD sin entrar al buzón';

    public function handle(): int
    {
        $rfc = strtoupper(trim($this->argument('rfc')));
        if (!in_array($rfc, self::RFCS_AUTORIZADOS, true)) {
            $this->error("RFC no autorizado para esta prueba: {$rfc}");

            return self::FAILURE;
        }

        $cred = SatCredential::fiel()->where('rfc', $rfc)->where('activo', true)->first();
        if (!$cred) {
            $this->error("No hay e.firma activa para {$rfc}.");

            return self::FAILURE;
        }

        try {
            $fiel = Credential::openFiles($cred->cerPath(), $cred->keyPath(), (string) $cred->password);
        } catch (\Throwable $e) {
            $this->error('No se pudo abrir la e.firma: ' . get_class($e));

            return self::FAILURE;
        }
        if ($fiel->certificate()->rfc() !== $rfc || !$fiel->certificate()->validOn()) {
            $this->error('La e.firma no corresponde al RFC o no está vigente.');

            return self::FAILURE;
        }

        $cliente = new SppldClient();
        $inicio = microtime(true);

        try {
            return $this->probar($cliente, $fiel, $rfc, $inicio);
        } catch (\Throwable $e) {
            $this->error('Error técnico: ' . get_class($e) . ' — ' . SppldClient::sinQuery($e->getMessage()));

            return self::FAILURE;
        } finally {
            // Siempre cerrar sesión: el IdP limita las sesiones simultáneas por RFC.
            try {
                $salida = $cliente->logout();
                $this->newLine();
                $this->line($salida === null
                    ? 'Logout: no había sesión que cerrar.'
                    : sprintf('Logout: %s → %d «%s»', $salida['url'], $salida['status'], $salida['texto']));
            } catch (\Throwable $e) {
                $this->warn('Logout falló: ' . get_class($e));
            }
        }
    }

    private function probar(SppldClient $cliente, Credential $fiel, string $rfc, float $inicio): int
    {
        $r = $cliente->login($fiel);

        $this->line(sprintf('Tiempo: %.1f s', microtime(true) - $inicio));
        $this->newLine();
        $this->info('Saltos HTTP:');
        foreach ($r['saltos'] as $i => $s) {
            $this->line(sprintf('  %d. %s %s → %d', $i + 1, $s['metodo'], $s['url'], $s['status']));
            foreach ($s['redirecciones'] as $red) {
                $this->line("       ↳ {$red}");
            }
        }
        $this->newLine();
        $this->line('Cookies (solo nombres): ' . implode(', ', $cliente->nombresCookies()));
        $this->line('URL final: ' . $r['url_final']);
        $this->line('Paso de huella de dispositivo (NetIQ): ' . ($r['fingerprint'] ? 'sí, enviado sin atributos' : 'no apareció'));
        if ($r['error_portal']) {
            $this->warn('Mensaje del portal: ' . $r['error_portal']);
        }

        $this->newLine();
        $this->{$r['ok'] ? 'info' : 'error'}(($r['ok'] ? 'OK: ' : 'FALLA: ') . $r['motivo']);

        if ($r['ok'] && $this->option('descargar')) {
            return $this->probarDescarga($cliente, $rfc, (string) $this->option('descargar'));
        }

        if (!$r['ok'] || !$this->option('listado')) {
            $this->describirPagina($cliente, $rfc);

            return $r['ok'] ? self::SUCCESS : self::FAILURE;
        }

        return $this->probarListado($cliente, $rfc);
    }

    private function probarListado(SppldClient $cliente, string $rfc): int
    {
        $antes = $cliente->avisoPendientes();
        $this->line('Aviso "Tiene notificaciones pendientes" ANTES: ' . ($antes ? 'sí' : 'no'));

        $html = $cliente->verPagina(SppldClient::RUTA_NOTIFICACIONES);
        $dir = storage_path('app/pld-diagnostico');
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $archivo = $dir . '/notificaciones-' . $rfc . '-' . now()->format('Ymd-His') . '.html';
        file_put_contents($archivo, $html);
        chmod($archivo, 0600);
        $this->line('HTML del listado guardado en: ' . str_replace(base_path() . '/', '', $archivo));

        $this->describirPagina($cliente, $rfc);
        $this->describirTablas($cliente);

        $cliente->verPagina(SppldClient::RUTA_INICIO);
        $despues = $cliente->avisoPendientes();
        $this->newLine();
        $this->line('Aviso "Tiene notificaciones pendientes" DESPUÉS: ' . ($despues ? 'sí' : 'no')
            . ($antes !== $despues ? '  ⚠ CAMBIÓ al entrar al listado' : '  (sin cambio)'));

        return self::SUCCESS;
    }

    private function probarDescarga(SppldClient $cliente, string $rfc, string $nombre): int
    {
        $antes = $cliente->avisoPendientes();
        $this->line('Aviso "Tiene notificaciones pendientes" ANTES: ' . ($antes ? 'sí' : 'no'));

        if ($this->option('con-listado')) {
            $cliente->verPagina(SppldClient::RUTA_NOTIFICACIONES);
            $this->line('Se consultó el listado antes de descargar.');
        }

        $d = $cliente->descargarAdjunto($nombre, 1, (bool) $this->option('latin1'));
        $bytes = strlen($d['contenido']);
        $firma = bin2hex(substr($d['contenido'], 0, 4));
        $esHtml = stripos(substr($d['contenido'], 0, 512), '<html') !== false;

        $this->newLine();
        $this->info('Descarga:');
        $this->line("  HTTP {$d['status']}  Content-Type: {$d['tipo']}");
        $this->line('  Content-Disposition: ' . ($d['disposicion'] ?: '(ninguno)'));
        $this->line("  Bytes: {$bytes}  Primeros bytes: {$firma}" . ($firma === '504b0304' ? ' (ZIP/Office)' : ($firma === '25504446' ? ' (PDF)' : '')));

        $valido = $d['status'] === 200 && $bytes > 0 && !$esHtml;
        if ($valido) {
            $dir = storage_path('app/pld-diagnostico');
            if (!is_dir($dir)) {
                mkdir($dir, 0700, true);
            }
            $archivo = $dir . '/' . $rfc . '-' . preg_replace('/[^A-Za-z0-9._() -]/', '_', $nombre);
            file_put_contents($archivo, $d['contenido']);
            chmod($archivo, 0600);
            $this->line('  SHA-256: ' . hash('sha256', $d['contenido']));
            $this->line('  Guardado en: ' . str_replace(base_path() . '/', '', $archivo));
        } else {
            $this->error('  La respuesta no es el archivo' . ($esHtml ? ' (llegó HTML).' : '.'));
            if ($esHtml) {
                $this->line('  Texto: ' . mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('#<(script|style)[^>]*>.*?</\1>#si', '', $d['contenido'])))), 0, 300));
            }
        }

        $cliente->verPagina(SppldClient::RUTA_INICIO);
        $despues = $cliente->avisoPendientes();
        $this->newLine();
        $this->line('Aviso "Tiene notificaciones pendientes" DESPUÉS: ' . ($despues ? 'sí' : 'no')
            . ($antes !== $despues ? '  ⚠ CAMBIÓ tras la descarga' : '  (sin cambio)'));

        return $valido ? self::SUCCESS : self::FAILURE;
    }

    /** Encabezados, renglones y acciones por renglón de cada tabla de la página. */
    private function describirTablas(SppldClient $cliente): void
    {
        $crawler = new Crawler($cliente->html(), $cliente->urlActual());
        $limpiar = fn (string $t) => trim(preg_replace('/\s+/', ' ', $t));

        $this->newLine();
        $this->info('Tablas:');
        $crawler->filter('table')->each(function (Crawler $tabla, int $n) use ($limpiar) {
            $filas = $tabla->filter('tr');
            if ($filas->count() < 2) {
                return;
            }
            $this->line(sprintf('  Tabla #%d id=%s class=%s filas=%d', $n,
                $tabla->attr('id') ?? '-', $tabla->attr('class') ?? '-', $filas->count()));
            $enc = $tabla->filter('th')->each(fn (Crawler $th) => $limpiar($th->text('')));
            $this->line('    Encabezados: [' . implode(' | ', $enc) . ']');
            $filas->slice(0, 15)->each(function (Crawler $tr, int $i) use ($limpiar) {
                $celdas = $tr->filter('td')->each(fn (Crawler $td) => mb_substr($limpiar($td->text('')), 0, 90));
                if (!$celdas) {
                    return;
                }
                $acciones = $tr->filter('a, input, button')->each(function (Crawler $e) {
                    $partes = array_filter([
                        $e->nodeName(),
                        $e->attr('id') ? 'id=' . $e->attr('id') : null,
                        $e->attr('name') ? 'name=' . $e->attr('name') : null,
                        $e->attr('type') ? 'type=' . $e->attr('type') : null,
                        $e->attr('href') ? 'href=' . $this->enmascarar($e->attr('href')) : null,
                        $e->attr('onclick') ? 'onclick=' . mb_substr($this->enmascarar($e->attr('onclick')), 0, 160) : null,
                    ]);

                    return implode(' ', $partes);
                });
                $this->line(sprintf('    %2d: [%s]', $i, implode(' | ', $celdas)));
                foreach ($acciones as $a) {
                    $this->line('        ↳ ' . $a);
                }
            });
        });

        // Señales de paginación / carga diferida.
        $html = $cliente->html();
        foreach (['ui-paginator', 'paginator', 'Siguiente', 'Página', 'primefaces', 'PrimeFaces', 'richfaces', 'jsf.ajax', 'mojarra'] as $senal) {
            if (stripos($html, $senal) !== false) {
                $this->line('  Señal encontrada: ' . $senal);
            }
        }
    }

    /** Estructura de la página actual, sin valores de campos ni parámetros largos. */
    private function describirPagina(SppldClient $cliente, string $rfc): void
    {
        $html = $cliente->html();
        $crawler = new Crawler($html, $cliente->urlActual());

        $this->newLine();
        $this->info('Página actual:');
        $this->line('  Bytes: ' . strlen($html));
        $titulo = $crawler->filter('title');
        $this->line('  Título: ' . ($titulo->count() ? trim($titulo->text()) : '(sin título)'));
        $this->line('  ¿Contiene el RFC autenticado?: ' . (str_contains($html, $rfc) ? 'sí' : 'no'));

        $texto = preg_replace('/\s+/', ' ', $crawler->filter('body')->count() ? $crawler->filter('body')->text('') : '');
        if (preg_match_all('/.{0,60}' . preg_quote($rfc, '/') . '.{0,60}/u', $texto, $m)) {
            foreach (array_slice(array_unique($m[0]), 0, 3) as $frag) {
                $this->line('    «' . trim($frag) . '»');
            }
        }

        $this->line('  Texto: ' . mb_substr(trim($texto), 0, 600));
        $this->line('  Enlaces:');
        $crawler->filter('a')->each(function (Crawler $a) {
            $href = (string) $a->attr('href');
            $txt = trim(preg_replace('/\s+/', ' ', $a->text('')));
            if ($href === '' && $txt === '') {
                return;
            }
            $this->line('    - ' . ($txt !== '' ? $txt : '(sin texto)') . ' → ' . $this->enmascarar($href)
                . ($a->attr('onclick') ? '  [onclick: ' . mb_substr($this->enmascarar($a->attr('onclick')), 0, 120) . ']' : ''));
        });

        $this->line('  Formularios:');
        $crawler->filter('form')->each(function (Crawler $f) {
            $campos = $f->filter('input[name],select[name],textarea[name]')->each(fn (Crawler $i) => $i->attr('name'));
            $this->line(sprintf('    - %s %s campos=[%s]',
                strtoupper($f->attr('method') ?: 'GET'),
                $this->enmascarar((string) $f->attr('action')),
                implode(', ', $campos)));
        });

        $this->line('  Scripts / iframes:');
        $crawler->filter('script[src], iframe[src], frame[src]')->each(function (Crawler $s) {
            $this->line('    - <' . $s->nodeName() . '> ' . $this->enmascarar((string) $s->attr('src')));
        });

        // Rutas que aparecen en JS inline (posibles endpoints), sin parámetros.
        if (preg_match_all('#["\'](/[A-Za-z0-9_\-./]+\.(?:do|jsp|jsf|xhtml|action|aspx|json)|/sppld/[A-Za-z0-9_\-./]+)["\']#', $html, $m)) {
            $this->line('  Rutas en JS inline: ' . implode(', ', array_unique($m[1])));
        }
    }

    /** Oculta valores de parámetros largos (posibles tokens) y jsessionid. */
    private function enmascarar(string $url): string
    {
        $url = preg_replace('/;jsessionid=[^?#\'"]*/i', ';jsessionid=…', $url);

        return preg_replace_callback('/([?&][^=&#\'"]+=)([^&#\'"]{20,})/', fn ($m) => $m[1] . '…', $url);
    }
}

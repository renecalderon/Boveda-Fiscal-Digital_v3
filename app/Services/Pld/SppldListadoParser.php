<?php

namespace App\Services\Pld;

use Carbon\CarbonImmutable;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Interpreta el HTML de /sppld/faces/Publicaciones/Notificaciones.xhtml.
 *
 * Estructura observada (2026-12-10): dos tablas, `#tablaComunicados` (#,
 * Autoridad emisora, Asunto, Fecha emisión, PDF, Archivos adjuntos) y
 * `#tablaOficios` (#, Fecha, Unidad Administrativa, Asunto, PDF, Archivos
 * adjuntos). Todos los renglones vienen en el HTML (la paginación es del
 * navegador). Las columnas se ubican por su encabezado, no por posición.
 *
 * Si la página no tiene la forma esperada lanza SppldFormatoException: es
 * preferible fallar la sincronización a guardar datos mal interpretados.
 */
class SppldListadoParser
{
    public const SECCIONES = [
        'comunicado' => 'tablaComunicados',
        'oficio'     => 'tablaOficios',
    ];

    /** Encabezado normalizado → campo. */
    private const COLUMNAS = [
        '#'                     => 'folio',
        'autoridad emisora'     => 'remitente',
        'unidad administrativa' => 'remitente',
        'asunto'                => 'asunto',
        'fecha emision'         => 'fecha',
        'fecha'                 => 'fecha',
        'archivos adjuntos'     => 'adjuntos',
    ];

    private const REQUERIDAS = ['folio', 'remitente', 'asunto', 'fecha', 'adjuntos'];

    /**
     * @return array{comunicado: list<array>, oficio: list<array>}
     *   Cada renglón: folio, remitente, asunto, fecha (Y-m-d|null), fecha_texto,
     *   adjuntos: list<array{nombre:string, tipo:int}>
     */
    public function parse(string $html): array
    {
        if (!str_contains($html, 'id="tablaComunicados"') || !str_contains($html, 'id="tablaOficios"')) {
            throw new SppldFormatoException('La página no es el listado de Notificaciones del SPPLD (¿sesión expirada o cambió el portal?).');
        }

        $crawler = new Crawler($html, 'https://' . SppldClient::HOST_SP . SppldClient::RUTA_NOTIFICACIONES);
        $resultado = [];

        foreach (self::SECCIONES as $seccion => $tbodyId) {
            $resultado[$seccion] = $this->parseTabla($crawler, $tbodyId, $seccion);
        }

        return $resultado;
    }

    private function parseTabla(Crawler $crawler, string $tbodyId, string $seccion): array
    {
        $tbody = $crawler->filter('tbody#' . $tbodyId);
        $tabla = $tbody->closest('table');
        if ($tabla === null || $tabla->count() === 0) {
            throw new SppldFormatoException("No se encontró la tabla de {$seccion}.");
        }

        $indices = $this->indicesColumnas($tabla, $seccion);
        $renglones = [];

        $tbody->filter('tr')->each(function (Crawler $tr) use ($indices, $seccion, &$renglones) {
            $celdas = $tr->filter('td');
            if ($celdas->count() === 0) {
                return;
            }
            if ($celdas->count() <= max($indices)) {
                throw new SppldFormatoException("Renglón de {$seccion} con menos columnas que encabezados.");
            }

            $folio = $this->texto($celdas->eq($indices['folio']));
            if (!preg_match('/^\d{1,30}$/', $folio)) {
                throw new SppldFormatoException("Folio no numérico en {$seccion}: «" . mb_substr($folio, 0, 40) . '».');
            }

            $fechaTexto = $this->texto($celdas->eq($indices['fecha']));

            $renglones[] = [
                'folio'       => $folio,
                'remitente'   => $this->texto($celdas->eq($indices['remitente'])) ?: null,
                'asunto'      => $this->texto($celdas->eq($indices['asunto'])) ?: null,
                'fecha'       => $this->fecha($fechaTexto),
                'fecha_texto' => $fechaTexto,
                'adjuntos'    => $this->adjuntos($celdas->eq($indices['adjuntos'])),
            ];
        });

        return $renglones;
    }

    /** @return array<string,int> campo → índice de columna */
    private function indicesColumnas(Crawler $tabla, string $seccion): array
    {
        $indices = [];
        $tabla->filter('thead th')->each(function (Crawler $th, int $i) use (&$indices) {
            $campo = self::COLUMNAS[$this->normalizar($th->text(''))] ?? null;
            if ($campo !== null && !isset($indices[$campo])) {
                $indices[$campo] = $i;
            }
        });

        $faltan = array_diff(self::REQUERIDAS, array_keys($indices));
        if ($faltan) {
            throw new SppldFormatoException("Encabezados no reconocidos en {$seccion}; faltan: " . implode(', ', $faltan) . '.');
        }

        return $indices;
    }

    /** @return list<array{nombre:string, tipo:int}> */
    private function adjuntos(Crawler $celda): array
    {
        $adjuntos = [];
        $celda->filter('a[href*="downloadAdjuntos"]')->each(function (Crawler $a) use (&$adjuntos) {
            $query = (string) parse_url(html_entity_decode((string) $a->attr('href')), PHP_URL_QUERY);
            parse_str($query, $params);
            $nombre = trim((string) ($params['name'] ?? ''));
            if ($nombre === '') {
                return;
            }
            $adjuntos[] = ['nombre' => $nombre, 'tipo' => (int) ($params['type'] ?? 1)];
        });

        return $adjuntos;
    }

    private function fecha(string $texto): ?string
    {
        if (!preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $texto, $m) || !checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return null;
        }

        return CarbonImmutable::create((int) $m[3], (int) $m[2], (int) $m[1])->format('Y-m-d');
    }

    private function texto(Crawler $nodo): string
    {
        return trim(preg_replace('/\s+/u', ' ', $nodo->text('')));
    }

    private function normalizar(string $texto): string
    {
        $texto = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $texto)));

        return strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
    }
}

<?php

namespace App\Services;

use Smalot\PdfParser\Parser;
use Illuminate\Support\Facades\Log;

/**
 * Extrae los valores de la tarifa del ISAN desde el PDF de la circular anual de
 * la AMDA.
 *
 * En las circulares de la AMDA la TABLA de la tarifa (5 tramos) y la nota del 7%
 * vienen como IMAGEN, no como texto. Por eso:
 *   - Del TEXTO se obtienen el año y las cantidades del Art. 8º fr. II (exención
 *     total y rango del 50%).
 *   - De la IMAGEN, vía OCR (`pdfimages` extrae las imágenes embebidas y
 *     Tesseract las lee), se reconstruyen los 5 tramos por posición de columnas
 *     y se lee el límite del 7%. El OCR es best-effort: las celdas que no se
 *     reconozcan quedan vacías y se marcan en `no_detectados` para revisión.
 *
 * Si `pdfimages` (poppler-utils) o Tesseract no están disponibles, el OCR se
 * omite silenciosamente (degradación): se devuelven solo los valores del texto
 * y `tramos` vacío.
 */
class IsanTarifaParser
{

    public function parse(string $rutaAbsoluta): array
    {
        $texto = '';
        try {
            $texto = (new Parser())->parseFile($rutaAbsoluta)->getText();
        } catch (\Throwable $e) {
            Log::warning('IsanTarifaParser: no se pudo leer el PDF: ' . $e->getMessage());
        }

        $out = [
            'anio'              => null,
            'exencion_total'    => null,
            'reduccion50_desde' => null,
            'reduccion50_hasta' => null,
            'limite_reduccion7' => null,
            'tasa_reduccion7'   => null,
            'tramos'            => [],
        ];

        // ── Del texto ────────────────────────────────────────────────────────
        if (preg_match('/para\s+(?:el\s+)?(?:a[ñn]o\s+)?(20\d{2})/iu', $texto, $m)) {
            $out['anio'] = (int) $m[1];
        }
        if (preg_match('/primer\s+p[áa]rrafo:\s*\$?\s*([\d,]+\.\d{2})/iu', $texto, $m)) {
            $out['exencion_total'] = $this->num($m[1]);
        }
        if (preg_match('/segundo\s+p[áa]rrafo:\s*\$?\s*([\d,]+\.\d{2})\s*y\s*hasta\s*\$?\s*([\d,]+\.\d{2})/iu', $texto, $m)) {
            $out['reduccion50_desde'] = $this->num($m[1]);
            $out['reduccion50_hasta'] = $this->num($m[2]);
        }
        // Por si la nota del 7% viniera como texto (normalmente es imagen → OCR).
        if (preg_match('/superior\s+a\s*\$?\s*([\d,]+\.\d{2}).*?7\s*%/isu', $texto, $m)) {
            $out['limite_reduccion7'] = $this->num($m[1]);
            $out['tasa_reduccion7']   = 0.07;
        }

        // ── De la imagen (OCR) ───────────────────────────────────────────────
        $ocr = $this->ocr($rutaAbsoluta);
        if ($ocr !== null) {
            if (!empty($ocr['tramos'])) {
                $out['tramos'] = $ocr['tramos'];
            }
            if ($out['limite_reduccion7'] === null && ($ocr['limite_reduccion7'] ?? null) !== null) {
                $out['limite_reduccion7'] = $ocr['limite_reduccion7'];
                $out['tasa_reduccion7']   = 0.07;
            }
        }

        $out['no_detectados'] = $this->faltantes($out);
        return $out;
    }

    // ── OCR ──────────────────────────────────────────────────────────────────

    /**
     * OCR de la tarifa. Devuelve ['tramos'=>[], 'limite_reduccion7'=>?float] o
     * null si el OCR no está disponible / falla.
     */
    private function ocr(string $pdfPath): ?array
    {
        if (!$this->binDisponible($this->pdfimagesBin()) || !$this->tesseractDisponible()) {
            return null;
        }

        $dir = $this->dirTemporal();
        try {
            $imagenes = $this->extraerImagenes($pdfPath, $dir);

            $tramos = [];
            $textoOcr = '';
            foreach ($imagenes as $png) {
                $tokens = $this->tesseractTsv($png);
                $textoOcr .= ' ' . implode(' ', array_column($tokens, 'text'));
                $t = $this->tramosDesdeTokens($tokens);
                if (count($t) >= count($tramos)) {
                    $tramos = $t; // la imagen que aportó más tramos es la de la tabla
                }
            }

            $limite7 = null;
            if (preg_match('/superior\s+a\s*\$?\s*([\d,]+\.\d{2})/iu', $textoOcr, $m)) {
                $limite7 = $this->num($m[1]);
            }

            return ['tramos' => $tramos, 'limite_reduccion7' => $limite7];
        } catch (\Throwable $e) {
            Log::warning('IsanTarifaParser OCR: ' . $e->getMessage());
            return null;
        } finally {
            $this->borrarDir($dir);
        }
    }

    /** Extrae las imágenes embebidas del PDF con `pdfimages`. @return string[] rutas PNG */
    private function extraerImagenes(string $pdfPath, string $dir): array
    {
        $prefijo = $dir . '/img';
        $cmd = escapeshellcmd($this->pdfimagesBin()) . ' -png '
            . escapeshellarg($pdfPath) . ' ' . escapeshellarg($prefijo) . ' 2>/dev/null';
        exec($cmd, $o, $code);

        $rutas = glob($prefijo . '*.png') ?: [];
        sort($rutas);
        return $rutas;
    }

    /**
     * Corre Tesseract en modo TSV (con coordenadas) sobre un PNG.
     * @return array<int,array{text:string,left:int,top:int,width:int,height:int}>
     */
    private function tesseractTsv(string $png): array
    {
        $base = tempnam(sys_get_temp_dir(), 'isantsv_');
        $bin  = $this->tesseractBin();
        $cmd  = escapeshellcmd($bin) . ' ' . escapeshellarg($png) . ' ' . escapeshellarg($base) . ' --psm 11 tsv 2>/dev/null';
        exec($cmd, $o, $code);
        $tsv = $base . '.tsv';

        $tokens = [];
        if (is_file($tsv)) {
            foreach (file($tsv, FILE_IGNORE_NEW_LINES) as $i => $linea) {
                if ($i === 0) continue; // encabezado
                $c = explode("\t", $linea);
                if (count($c) < 12) continue;
                $text = trim($c[11]);
                if ($text === '' || (float) $c[10] < 0) continue; // conf < 0 = sin texto
                $tokens[] = [
                    'text'   => $text,
                    'left'   => (int) $c[6],
                    'top'    => (int) $c[7],
                    'width'  => (int) $c[8],
                    'height' => (int) $c[9],
                ];
            }
            @unlink($tsv);
        }
        @unlink($base);
        return $tokens;
    }

    /**
     * Reconstruye los tramos a partir de los tokens de una página:
     *  - Cada tramo es una fila con una tasa (float de 1 decimal, p.ej. 2.0) a la
     *    derecha; las columnas de montos (2 decimales) se asignan por posición.
     *  - "En adelante" (texto) → límite superior nulo (último tramo).
     *  - Celdas que el OCR no leyó quedan vacías (se revisan en el formulario).
     */
    private function tramosDesdeTokens(array $tokens): array
    {
        // Clasificar tokens numéricos.
        $montos = [];  // 2 decimales
        $tasas  = [];  // 1 decimal, <= 100
        foreach ($tokens as $t) {
            $limpio = str_replace([',', '$'], '', $t['text']);
            if (preg_match('/^\d+\.\d{2}$/', $limpio)) {
                $t['valor'] = (float) $limpio;
                $montos[] = $t;
            } elseif (preg_match('/^\d{1,2}\.\d$/', $limpio) && (float) $limpio <= 100) {
                $t['valor'] = (float) $limpio;
                $tasas[] = $t;
            }
        }
        if (count($tasas) < 2) {
            return []; // esta página no tiene la tabla de la tarifa
        }

        $tolFila = $this->tolFila($tokens);

        // Centros de las 3 columnas de montos (límite inf, límite sup, cuota fija).
        $centros = $this->centrosColumnas(array_column($montos, 'left'), 3);

        // Una fila por cada tasa (renglón de la tarifa), ordenadas de arriba a abajo.
        usort($tasas, fn($a, $b) => $a['top'] <=> $b['top']);

        $tramos = [];
        $orden = 0;
        foreach ($tasas as $tasaTok) {
            $orden++;
            $fila = ['limite_inferior' => '', 'limite_superior' => '', 'cuota_fija' => ''];
            foreach ($montos as $mTok) {
                if (abs($mTok['top'] - $tasaTok['top']) > $tolFila) continue;
                $col = $this->columnaMasCercana($mTok['left'], $centros); // 0,1,2
                $llave = ['limite_inferior', 'limite_superior', 'cuota_fija'][$col];
                if ($fila[$llave] === '') {
                    $fila[$llave] = $mTok['valor'];
                }
            }
            $tramos[] = [
                'orden'           => $orden,
                'limite_inferior' => $fila['limite_inferior'],
                'limite_superior' => $fila['limite_superior'] === '' ? null : $fila['limite_superior'],
                'cuota_fija'      => $fila['cuota_fija'],
                'tasa'            => round($tasaTok['valor'] / 100, 4),
            ];
        }
        return $tramos;
    }

    /** Tolerancia vertical para agrupar tokens de una misma fila (½ altura mediana). */
    private function tolFila(array $tokens): float
    {
        $alturas = array_filter(array_column($tokens, 'height'));
        if (empty($alturas)) return 8.0;
        sort($alturas);
        return max(6.0, $alturas[intdiv(count($alturas), 2)] * 0.7);
    }

    /** Centros de $k columnas a partir de las posiciones `left`, partiendo por los huecos mayores. */
    private function centrosColumnas(array $lefts, int $k): array
    {
        sort($lefts);
        if (count($lefts) <= $k) {
            return $lefts;
        }
        // Huecos entre posiciones consecutivas; los $k-1 mayores separan columnas.
        $gaps = [];
        for ($i = 1; $i < count($lefts); $i++) {
            $gaps[$i] = $lefts[$i] - $lefts[$i - 1];
        }
        arsort($gaps);
        $cortes = array_slice(array_keys($gaps), 0, $k - 1);
        sort($cortes);

        $centros = [];
        $ini = 0;
        foreach (array_merge($cortes, [count($lefts)]) as $corte) {
            $grupo = array_slice($lefts, $ini, $corte - $ini);
            $centros[] = array_sum($grupo) / count($grupo);
            $ini = $corte;
        }
        return $centros;
    }

    private function columnaMasCercana(int $left, array $centros): int
    {
        $mejor = 0;
        $dist = PHP_INT_MAX;
        foreach ($centros as $i => $c) {
            if (abs($left - $c) < $dist) {
                $dist = abs($left - $c);
                $mejor = $i;
            }
        }
        return $mejor;
    }

    private function tesseractDisponible(): bool
    {
        return $this->binDisponible($this->tesseractBin());
    }

    /** ¿El binario está en el PATH del runtime? */
    private function binDisponible(string $bin): bool
    {
        // Si viene con ruta absoluta, basta con que sea ejecutable.
        if (str_contains($bin, '/')) {
            return is_executable($bin);
        }
        exec('command -v ' . escapeshellarg($bin) . ' 2>/dev/null', $o, $code);
        return $code === 0 && !empty($o);
    }

    private function tesseractBin(): string
    {
        return (string) (config('services.tesseract.bin') ?: env('TESSERACT_BIN', 'tesseract'));
    }

    private function pdfimagesBin(): string
    {
        return (string) (config('services.pdfimages.bin') ?: env('PDFIMAGES_BIN', 'pdfimages'));
    }

    private function dirTemporal(): string
    {
        $dir = sys_get_temp_dir() . '/isanocr_' . bin2hex(random_bytes(6));
        @mkdir($dir, 0700, true);
        return $dir;
    }

    private function borrarDir(string $dir): void
    {
        foreach (glob($dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }

    private function faltantes(array $out): array
    {
        $faltan = [];
        foreach (['anio', 'exencion_total', 'reduccion50_desde', 'reduccion50_hasta', 'limite_reduccion7'] as $k) {
            if ($out[$k] === null) {
                $faltan[] = $k;
            }
        }
        // Tramos: faltan si no hay, o si alguna celda quedó vacía (OCR incompleto).
        if (empty($out['tramos'])) {
            $faltan[] = 'tramos';
        } else {
            foreach ($out['tramos'] as $i => $t) {
                foreach (['limite_inferior', 'cuota_fija', 'tasa'] as $campo) {
                    if ($t[$campo] === '' || $t[$campo] === null) {
                        $faltan[] = "tramo " . ($i + 1) . " ($campo)";
                    }
                }
                // El límite superior nulo es válido solo en el último tramo (“En adelante”).
                if (($t['limite_superior'] ?? null) === null && $i !== count($out['tramos']) - 1) {
                    $faltan[] = "tramo " . ($i + 1) . " (limite_superior)";
                }
            }
        }
        return array_values(array_unique($faltan));
    }

    private function num(string $s): float
    {
        return (float) str_replace([',', '$'], '', $s);
    }
}

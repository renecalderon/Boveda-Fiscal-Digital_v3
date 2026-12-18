<?php

namespace App\Services\Declaraciones;

use RuntimeException;
use Smalot\PdfParser\Parser;
use Symfony\Component\Process\Process;
use Throwable;

class DeclaracionesPdfExtractorService
{
    public function __construct(private DeclaracionesOcrService $ocr)
    {
    }

    public function extraer(string $rutaPdf): array
    {
        if (!is_file($rutaPdf) || !is_readable($rutaPdf)) {
            throw new RuntimeException('El PDF no existe o no se puede leer.');
        }

        $advertencias = [];
        $nativo = $this->extraerNativo($rutaPdf, $advertencias);

        if ($this->textoSuficiente($nativo['texto'])) {
            return [
                'motor' => $nativo['motor'],
                'paginas' => $nativo['paginas'],
                'texto' => $nativo['texto'],
                'confianza' => null,
                'advertencias' => $advertencias,
            ];
        }

        if (!config('declaraciones.ocr.enabled', true)) {
            $advertencias[] = 'El PDF tiene poco texto nativo y OCR está deshabilitado; requiere revisión.';

            return [
                'motor' => $nativo['motor'],
                'paginas' => $nativo['paginas'],
                'texto' => $nativo['texto'],
                'confianza' => null,
                'advertencias' => $advertencias,
            ];
        }

        try {
            $ocr = $this->ocr->extraer($rutaPdf);
            foreach (['motor', 'paginas', 'texto', 'confianza'] as $campo) {
                if (!array_key_exists($campo, $ocr)) {
                    throw new RuntimeException("El resultado OCR no contiene '{$campo}'.");
                }
            }
            $ocr['advertencias'] = array_merge($advertencias, $ocr['advertencias'] ?? []);

            return $ocr;
        } catch (Throwable $e) {
            throw new RuntimeException('No fue posible extraer texto suficiente del PDF mediante OCR: ' . $e->getMessage(), 0, $e);
        }
    }

    public function extraerNativo(string $rutaPdf, array &$advertencias = []): array
    {
        $proceso = new Process([
            config('declaraciones.extraccion.pdftotext_binary', 'pdftotext'),
            '-layout',
            '-enc',
            'UTF-8',
            $rutaPdf,
            '-',
        ]);
        $proceso->setTimeout((int) config('declaraciones.extraccion.timeout', 120));
        $proceso->run();

        if ($proceso->isSuccessful()) {
            $texto = $proceso->getOutput();

            return [
                'motor' => 'pdftotext',
                'texto' => $texto,
                'paginas' => $this->paginasDesdeTexto($texto),
            ];
        }

        $error = trim($proceso->getErrorOutput()) ?: 'Error desconocido de pdftotext.';
        $advertencias[] = 'Falló la extracción con Poppler; se utilizó Smalot PDF Parser. ' . $error;

        try {
            $documento = (new Parser())->parseFile($rutaPdf);
            $paginas = [];
            foreach ($documento->getPages() as $indice => $pagina) {
                $paginas[] = [
                    'pagina' => $indice + 1,
                    'texto' => $pagina->getText(),
                    'confianza' => null,
                ];
            }

            return [
                'motor' => 'smalot',
                'texto' => implode("\f", array_column($paginas, 'texto')),
                'paginas' => $paginas,
            ];
        } catch (Throwable $e) {
            throw new RuntimeException('No se pudo extraer texto nativo del PDF: ' . $e->getMessage(), 0, $e);
        }
    }

    private function paginasDesdeTexto(string $texto): array
    {
        $paginas = explode("\f", $texto);
        if (count($paginas) > 1 && trim((string) end($paginas)) === '') {
            array_pop($paginas);
        }

        return array_map(fn (string $contenido, int $indice) => [
            'pagina' => $indice + 1,
            'texto' => $contenido,
            'confianza' => null,
        ], $paginas, array_keys($paginas));
    }

    private function textoSuficiente(string $texto): bool
    {
        $caracteres = preg_replace('/\s+/u', '', $texto) ?? '';

        return mb_strlen($caracteres) >= (int) config('declaraciones.extraccion.minimo_caracteres', 80);
    }
}

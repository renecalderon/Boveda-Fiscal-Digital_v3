<?php

namespace App\Services\Declaraciones;

use RuntimeException;
use Symfony\Component\Process\Process;

class DeclaracionesOcrService
{
    public function extraer(string $rutaPdf): array
    {
        $this->validarArchivo($rutaPdf);
        $this->validarIdioma();

        $directorio = $this->crearDirectorioTemporal();

        try {
            $prefijo = $directorio . DIRECTORY_SEPARATOR . 'pagina';
            $this->ejecutar([
                config('declaraciones.ocr.pdftoppm_binary', 'pdftoppm'),
                '-r',
                (string) config('declaraciones.ocr.dpi', 300),
                '-png',
                $rutaPdf,
                $prefijo,
            ], 'No se pudieron generar las imágenes del PDF.');

            $imagenes = glob($prefijo . '-*.png') ?: [];
            natsort($imagenes);
            $imagenes = array_values($imagenes);

            if ($imagenes === []) {
                throw new RuntimeException('El PDF no generó páginas para OCR.');
            }

            $paginas = [];
            foreach ($imagenes as $indice => $imagen) {
                $paginas[] = $this->reconocerPagina($imagen, $indice + 1);
            }

            return [
                'motor' => 'tesseract',
                'paginas' => $paginas,
                'texto' => implode("\f", array_column($paginas, 'texto')),
                'confianza' => $this->confianzaPromedio($paginas),
                'advertencias' => [],
            ];
        } finally {
            $this->limpiarDirectorio($directorio);
        }
    }

    private function reconocerPagina(string $imagen, int $numero): array
    {
        $salida = $this->ejecutar([
            config('declaraciones.ocr.tesseract_binary', 'tesseract'),
            $imagen,
            'stdout',
            '-l',
            config('declaraciones.ocr.language', 'spa'),
            'tsv',
        ], "No se pudo ejecutar OCR en la página {$numero}.");

        $lineas = [];
        $confianzas = [];
        $filas = preg_split('/\R/', $salida) ?: [];

        foreach (array_slice($filas, 1) as $fila) {
            $columnas = explode("\t", $fila);
            if (count($columnas) < 12 || $columnas[0] !== '5') {
                continue;
            }

            $texto = trim(implode("\t", array_slice($columnas, 11)));
            if ($texto === '') {
                continue;
            }

            $clave = $columnas[1] . '-' . $columnas[2] . '-' . $columnas[4];
            $lineas[$clave][] = $texto;
            if (is_numeric($columnas[10]) && (float) $columnas[10] >= 0) {
                $confianzas[] = (float) $columnas[10];
            }
        }

        return [
            'pagina' => $numero,
            'texto' => implode("\n", array_map(fn (array $palabras) => implode(' ', $palabras), $lineas)),
            'confianza' => $confianzas === [] ? null : round(array_sum($confianzas) / count($confianzas), 2),
        ];
    }

    private function validarIdioma(): void
    {
        $idioma = config('declaraciones.ocr.language', 'spa');
        $proceso = new Process([
            config('declaraciones.ocr.tesseract_binary', 'tesseract'),
            '--list-langs',
        ]);
        $proceso->setTimeout((int) config('declaraciones.ocr.timeout', 300));
        $proceso->run();

        if (!$proceso->isSuccessful()) {
            throw new RuntimeException('No se pudo consultar Tesseract: ' . trim($proceso->getErrorOutput()));
        }

        $disponibles = preg_split('/\R/', $proceso->getOutput()) ?: [];
        if (!in_array($idioma, array_map('trim', $disponibles), true)) {
            throw new RuntimeException("Tesseract no tiene instalado el idioma '{$idioma}'. Instale ese paquete o configure DECLARACIONES_OCR_LANGUAGE.");
        }
    }

    private function ejecutar(array $comando, string $mensaje): string
    {
        $proceso = new Process($comando);
        $proceso->setTimeout((int) config('declaraciones.ocr.timeout', 300));
        $proceso->run();

        if (!$proceso->isSuccessful()) {
            $error = trim($proceso->getErrorOutput()) ?: trim($proceso->getOutput());
            throw new RuntimeException($mensaje . ($error !== '' ? ' ' . $error : ''));
        }

        return $proceso->getOutput();
    }

    private function validarArchivo(string $rutaPdf): void
    {
        if (!is_file($rutaPdf) || !is_readable($rutaPdf)) {
            throw new RuntimeException('El PDF no existe o no se puede leer.');
        }
    }

    private function crearDirectorioTemporal(): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'declaraciones-ocr-');
        if ($ruta === false || (!unlink($ruta) && file_exists($ruta)) || !mkdir($ruta, 0700)) {
            throw new RuntimeException('No se pudo crear el directorio temporal para OCR.');
        }

        return $ruta;
    }

    private function limpiarDirectorio(string $directorio): void
    {
        foreach (glob($directorio . DIRECTORY_SEPARATOR . '*') ?: [] as $archivo) {
            if (is_file($archivo)) {
                unlink($archivo);
            }
        }

        if (is_dir($directorio)) {
            rmdir($directorio);
        }
    }

    private function confianzaPromedio(array $paginas): ?float
    {
        $confianzas = array_filter(array_column($paginas, 'confianza'), fn ($valor) => $valor !== null);

        return $confianzas === [] ? null : round(array_sum($confianzas) / count($confianzas), 2);
    }
}

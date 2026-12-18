<?php

namespace App\Services\Declaraciones;

use App\Jobs\ExtraerTextoDeclaracionJob;
use App\Models\Declaracion;
use App\Models\DeclaracionDocumento;
use App\Models\DeclaracionHistorial;
use App\Models\DeclaracionImportacion;
use App\Models\Empresa;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

class DeclaracionesImportService
{
    public function __construct(
        private DeclaracionPdfValidator $validator,
        private DeclaracionesPdfExtractorService $pdfExtractor,
        private DeclaracionesClassifierService $classifier,
        private DeclaracionesStorage $storage
    ) {
    }

    public function importar(?string $soloOrigen = null): array
    {
        $importaciones = [];
        $origenes = config('declaraciones.importacion.origenes', []);

        foreach ($origenes as $indice => $origen) {
            $nombre = (string) ($origen['nombre'] ?? "origen_{$indice}");
            if (($soloOrigen !== null && $soloOrigen !== $nombre) || !($origen['habilitado'] ?? true)) {
                continue;
            }

            $importaciones[] = $this->importarOrigen($origen, $nombre);
        }

        return $importaciones;
    }

    public function archivosPdf(string $directorio): array
    {
        if (!is_dir($directorio) || !is_readable($directorio)) {
            throw new RuntimeException("El directorio no existe o no se puede leer: {$directorio}");
        }

        $archivos = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directorio, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $archivo) {
            if ($archivo->isFile() && strtolower($archivo->getExtension()) === 'pdf') {
                $archivos[] = $archivo->getPathname();
            }
        }
        sort($archivos, SORT_NATURAL | SORT_FLAG_CASE);

        return $archivos;
    }

    private function importarOrigen(array $origen, string $nombre): DeclaracionImportacion
    {
        $inicio = now();
        $inicioReal = microtime(true);
        $directorio = (string) ($origen['directorio'] ?? '');
        $estadisticas = [
            'archivos_encontrados' => 0,
            'archivos_importados' => 0,
            'archivos_duplicados' => 0,
            'archivos_rechazados' => 0,
            'errores' => 0,
            'duracion_segundos' => null,
        ];
        $errores = [];
        $documentoIds = [];
        $importacion = DeclaracionImportacion::create([
            'empresa_id' => $origen['empresa_id'] ?? null,
            'origen' => $nombre,
            'directorio' => $directorio,
            'fecha_inicio' => $inicio,
            'estadisticas' => $estadisticas,
            'documento_ids' => [],
            'errores' => [],
            'estado' => DeclaracionImportacion::ESTADO_EN_PROCESO,
        ]);

        try {
            $archivos = $this->archivosPdf($directorio);
            $estadisticas['archivos_encontrados'] = count($archivos);

            foreach ($archivos as $ruta) {
                try {
                    $validacion = $this->validator->validarRuta($ruta);
                    if (DeclaracionDocumento::where('sha256', $validacion['sha256'])->exists()) {
                        $estadisticas['archivos_duplicados']++;
                        continue;
                    }

                    $documento = $this->registrar($ruta, $origen, $nombre, $validacion);
                    $documentoIds[] = $documento->id;
                    $estadisticas['archivos_importados']++;
                    ExtraerTextoDeclaracionJob::dispatch($documento->id);

                    if ($origen['mover_procesados'] ?? false) {
                        $this->mover($ruta, (string) ($origen['procesados'] ?? ''), $validacion['sha256']);
                    }
                } catch (Throwable $e) {
                    $estadisticas['archivos_rechazados']++;
                    $estadisticas['errores']++;
                    $errores[] = ['archivo' => $ruta, 'error' => $e->getMessage()];

                    try {
                        if ($origen['mover_errores'] ?? false) {
                            $this->mover($ruta, (string) ($origen['errores'] ?? ''), hash_file('sha256', $ruta) ?: null);
                        }
                    } catch (Throwable $errorMovimiento) {
                        $errores[] = ['archivo' => $ruta, 'error' => $errorMovimiento->getMessage()];
                    }
                }
            }
        } catch (Throwable $e) {
            $estadisticas['errores']++;
            $errores[] = ['archivo' => null, 'error' => $e->getMessage()];
        }

        $estadisticas['duracion_segundos'] = round(microtime(true) - $inicioReal, 3);
        $importacion->fill([
            'fecha_fin' => now(),
            'estadisticas' => $estadisticas,
            'documento_ids' => $documentoIds,
            'errores' => $errores,
            'estado' => $errores === []
                ? DeclaracionImportacion::ESTADO_COMPLETADA
                : DeclaracionImportacion::ESTADO_COMPLETADA_CON_ERRORES,
        ]);
        $importacion->save();

        return $importacion;
    }

    private function registrar(string $ruta, array $origen, string $nombreOrigen, array $validacion): DeclaracionDocumento
    {
        $advertencias = [];
        $nativo = $this->pdfExtractor->extraerNativo($ruta, $advertencias);
        $identificacion = $this->classifier->extraerMetadatos($nativo['paginas']);
        $metadatos = $identificacion['metadatos'];
        $rfcRuta = $this->rfcDesdeRuta($ruta);
        $rfcDetectado = $metadatos['rfc'] ?? $rfcRuta;
        $empresa = $this->resolverEmpresa($origen, $rfcDetectado);

        $ejercicio = $metadatos['ejercicio'] ?? $origen['ejercicio'] ?? $this->ejercicioDesdeRuta($ruta);
        $periodo = $metadatos['periodo'] ?? $origen['periodo'] ?? $this->periodoDesdeRuta($ruta);
        if ($ejercicio === null || $periodo === null) {
            throw new RuntimeException('No se pudo identificar ejercicio y periodo por contenido, ruta o configuración.');
        }

        $rfc = strtoupper($empresa->rfc);
        if ($rfcDetectado !== null && strtoupper($rfcDetectado) !== $rfc) {
            throw new RuntimeException("El RFC del documento no coincide con la empresa configurada: {$rfc}.");
        }

        $tipoDocumento = $this->classifier->clasificar($nativo['texto']);
        $tipoDeclaracion = $metadatos['tipo_declaracion'];
        $tipoPresentacion = $metadatos['tipo_presentacion'];
        $declaracion = $this->buscarDeclaracion($empresa, $ejercicio, $periodo, $tipoDeclaracion, $tipoPresentacion, $metadatos['numero_operacion']);
        $nueva = $declaracion === null;
        $declaracion ??= Declaracion::create([
            'empresa_id' => $empresa->id,
            'rfc' => $rfc,
            'ejercicio' => $ejercicio,
            'periodo' => $periodo,
            'tipo_declaracion' => $tipoDeclaracion,
            'tipo_presentacion' => $tipoPresentacion,
            'numero_operacion' => $metadatos['numero_operacion'],
            'fecha_presentacion' => $metadatos['fecha_presentacion'],
            'fecha_vencimiento' => $metadatos['fecha_vencimiento'],
        ]);

        $contenido = file_get_contents($ruta);
        if (!is_string($contenido)) {
            throw new RuntimeException('No se pudo leer el PDF de entrada.');
        }
        $almacenado = $this->storage->guardarOriginal($contenido, $rfc, $ejercicio, $periodo);

        try {
            $documento = DeclaracionDocumento::create([
                'declaracion_id' => $declaracion->id,
                'empresa_id' => $empresa->id,
                'rfc' => $rfc,
                'tipo_documento' => $tipoDocumento,
                'nombre_original' => basename($ruta),
                'storage_disk' => $almacenado['storage_disk'],
                'storage_path' => $almacenado['storage_path'],
                'mime_type' => 'application/pdf',
                'size' => $almacenado['size'],
                'sha256' => $almacenado['sha256'],
                'metadata' => [
                    'importacion' => ['origen' => $nombreOrigen, 'ruta' => $ruta],
                    'extraccion' => $metadatos,
                    'evidencias' => $identificacion['evidencias'],
                    'advertencias' => $advertencias,
                ],
                'procesamiento' => ['motor' => null, 'confianza' => null, 'campos_pendientes' => [], 'errores' => []],
                'origen' => 'directorio',
                'origen_referencia' => $ruta,
            ]);
        } catch (Throwable $e) {
            $this->storage->eliminarCargaIncompleta($almacenado['storage_disk'], $almacenado['storage_path']);
            throw $e;
        }

        DeclaracionHistorial::create([
            'declaracion_id' => $declaracion->id,
            'documento_id' => $documento->id,
            'empresa_id' => $empresa->id,
            'usuario_id' => null,
            'accion' => $nueva ? 'importacion_directorio' : 'documento_importado_asociado',
            'datos_anteriores' => null,
            'datos_nuevos' => ['origen' => $nombreOrigen, 'ruta' => $ruta, 'sha256' => $validacion['sha256']],
            'fecha' => now(),
        ]);

        return $documento;
    }

    private function resolverEmpresa(array $origen, ?string $rfc): Empresa
    {
        $empresa = null;
        if (!empty($origen['empresa_id'])) {
            $empresa = Empresa::find((int) $origen['empresa_id']);
        } elseif (!empty($origen['rfc'])) {
            $empresa = Empresa::where('rfc', strtoupper((string) $origen['rfc']))->first();
        } elseif ($rfc !== null) {
            $empresa = Empresa::where('rfc', strtoupper($rfc))->first();
        }

        if (!$empresa) {
            throw new RuntimeException('No se pudo asociar el documento a una empresa registrada.');
        }

        if (!empty($origen['rfc']) && strtoupper((string) $origen['rfc']) !== strtoupper($empresa->rfc)) {
            throw new RuntimeException('La empresa configurada no coincide con el RFC del origen.');
        }

        return $empresa;
    }

    private function buscarDeclaracion(Empresa $empresa, int $ejercicio, int $periodo, string $tipo, string $presentacion, ?string $operacion): ?Declaracion
    {
        $consulta = Declaracion::where([
            'empresa_id' => $empresa->id,
            'ejercicio' => $ejercicio,
            'periodo' => $periodo,
            'tipo_declaracion' => $tipo,
            'tipo_presentacion' => $presentacion,
        ]);

        if ($operacion !== null) {
            return (clone $consulta)->where('numero_operacion', $operacion)->latest('created_at')->first();
        }

        return $consulta->latest('created_at')->first();
    }

    private function rfcDesdeRuta(string $ruta): ?string
    {
        preg_match('/[A-Z&Ñ]{3,4}\d{6}[A-Z0-9]{3}/i', $ruta, $coincidencias);

        return isset($coincidencias[0]) ? strtoupper($coincidencias[0]) : null;
    }

    private function ejercicioDesdeRuta(string $ruta): ?int
    {
        preg_match('#/(20\d{2})(?:/|-)#', $ruta, $coincidencias);

        return isset($coincidencias[1]) ? (int) $coincidencias[1] : null;
    }

    private function periodoDesdeRuta(string $ruta): ?int
    {
        if (preg_match('#/20\d{2}/(0[1-9]|1[0-2])(?:/|$)#', $ruta, $coincidencias)
            || preg_match('#/20\d{2}-(0[1-9]|1[0-2])/#', $ruta, $coincidencias)) {
            return (int) $coincidencias[1];
        }

        return null;
    }

    private function mover(string $ruta, string $destino, ?string $sha256): void
    {
        if ($destino === '') {
            throw new RuntimeException('El movimiento está habilitado pero no se configuró el directorio de destino.');
        }
        if (!is_dir($destino) && !mkdir($destino, 0750, true) && !is_dir($destino)) {
            throw new RuntimeException("No se pudo crear el directorio de destino: {$destino}");
        }

        $archivoDestino = $destino . DIRECTORY_SEPARATOR . basename($ruta);
        if (file_exists($archivoDestino)) {
            $sufijo = substr($sha256 ?: hash('sha256', (string) microtime(true)), 0, 12);
            $archivoDestino = $destino . DIRECTORY_SEPARATOR . pathinfo($ruta, PATHINFO_FILENAME) . '-' . $sufijo . '.pdf';
        }
        if (file_exists($archivoDestino) || !rename($ruta, $archivoDestino)) {
            throw new RuntimeException('No se pudo mover el archivo sin sobrescribir destinos existentes.');
        }
    }
}

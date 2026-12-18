<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * Acceso de SOLO LECTURA al código fuente del proyecto para el asistente de IA.
 *
 * Permite responder "¿cómo se calcula este valor?" leyendo la implementación real
 * (servicios, controladores, mappers, vistas y documentación) en lugar de suponer.
 *
 * Reglas de contención:
 *   - Solo se puede leer bajo las carpetas de RAICES_PERMITIDAS y con las
 *     extensiones de EXTENSIONES_PERMITIDAS. Todo lo demás (.env, storage,
 *     vendor, config con credenciales, llaves, node_modules) queda fuera.
 *   - Las rutas se resuelven con realpath y se verifica que sigan dentro de una
 *     raíz permitida: eso corta el "../" y los symlinks que apunten afuera.
 *   - Nunca se escribe ni se ejecuta nada: solo listar, buscar y leer.
 */
class AsistenteCodigoService
{
    /** Carpetas (relativas a base_path) que el asistente puede inspeccionar. */
    private const RAICES_PERMITIDAS = [
        'app',
        'resources/views',
        'routes',
        'database/migrations',
        'docs',
    ];

    /** Extensiones legibles. Deja fuera binarios, llaves y archivos de datos. */
    private const EXTENSIONES_PERMITIDAS = ['php', 'md', 'js', 'css', 'txt'];

    /** Carpetas que nunca se recorren aunque cuelguen de una raíz permitida. */
    private const CARPETAS_EXCLUIDAS = ['vendor', 'node_modules', '.git', 'storage', 'cache'];

    /** Tope de tamaño de archivo a inspeccionar (bytes). */
    private const MAX_BYTES_ARCHIVO = 1048576; // 1 MB

    /** Topes de la búsqueda. */
    private const MAX_COINCIDENCIAS = 100;
    private const MAX_ARCHIVOS_ESCANEADOS = 4000;

    /** Topes de la lectura. */
    private const MAX_LINEAS_LECTURA = 1200;
    private const MAX_CHARS_LECTURA  = 80000;

    /**
     * Mapa módulo → archivos donde vive su cálculo. Se inyecta en el system prompt
     * para que el asistente sepa dónde buscar sin adivinar rutas.
     */
    private const MAPA_MODULOS = [
        'Reporte Emitidas / Recibidas' => [
            'app/Services/ReporteCfdiService.php (consulta base, filtros y regla de pagado/pendiente)',
            'app/Services/EmitidasReporteService.php', 'app/Services/RecibidasReporteService.php',
            'app/Helpers/EmitidaMapper.php', 'app/Helpers/RecibidaMapper.php (columna por columna del Excel)',
        ],
        'Determinación de Impuestos' => [
            'app/Services/DeterminacionImpuestosService.php',
            'app/Services/IsanTarifaService.php', 'app/Services/IsanRepository.php', 'app/Helpers/isan.php',
            'app/Http/Controllers/DeterminacionImpuestosController.php',
        ],
        'Análisis de Ingresos' => [
            'app/Services/AnalisisIngresosReporteService.php', 'app/Helpers/IngresoMapper.php',
            'app/Http/Controllers/AnalisisIngresosController.php',
        ],
        'Auditoría Preventiva (Análisis Fiscal)' => [
            'app/Services/MotorRiesgoFiscal.php', 'app/Http/Controllers/AnalisisFiscalController.php',
            'docs/modulo-auditoria-preventiva-fiscal.md',
        ],
        'Análisis PPD / PUE / PPD Pendientes' => [
            'app/Http/Controllers/AnalisisPPDController.php', 'app/Http/Controllers/AnalisisPUEController.php',
            'app/Http/Controllers/PpdPendientesController.php', 'app/Http/Controllers/PpdPendientesEmitidasController.php',
        ],
        'Retenciones' => [
            'app/Services/RetencionesConsolidadoService.php', 'app/Http/Controllers/AnalisisRetencionesController.php',
        ],
        'Nómina / Refacturaciones' => [
            'app/Helpers/NominaHelper.php', 'app/Helpers/RefacturacionHelper.php',
        ],
        'Contabilidad Electrónica' => ['app/Services/ContabilidadElectronicaService.php'],
        'Conciliación SAT / Actualizar estado' => [
            'app/Http/Controllers/ConciliacionSatController.php', 'app/Services/Sat/',
        ],
        'Cancelaciones' => [
            'app/Services/Cancelaciones/', 'app/Http/Controllers/CancelacionesRecibidasController.php',
            'docs/modulo-cancelaciones-recibidas.md',
        ],
        'Novedades del sistema' => [
            'app/Models/Novedad.php (vigencia y segmentación)', 'app/Services/NovedadesUsuario.php',
            'app/Http/Controllers/NovedadController.php', 'app/Http/Livewire/NovedadesPopup.php',
        ],
        'Columnas de los Excel' => ['app/Exports/ (una clase por reporte)'],
        'Asistente de IA (este chat)' => [
            'docs/modulo-asistente-ia.md (cómo funciona, sus límites y su configuración)',
            'app/Services/AsistenteCfdiService.php', 'app/Services/AsistenteConsultaService.php',
        ],
    ];

    // -------------------------------------------------------------------------
    // Mapa de módulos (para el system prompt)
    // -------------------------------------------------------------------------

    public static function mapaModulos(): string
    {
        $lineas = [];
        foreach (self::MAPA_MODULOS as $modulo => $archivos) {
            $lineas[] = '- ' . $modulo . ': ' . implode('; ', $archivos);
        }

        return implode("\n", $lineas);
    }

    // -------------------------------------------------------------------------
    // Búsqueda
    // -------------------------------------------------------------------------

    /**
     * Busca texto dentro de los archivos (tipo=contenido) o archivos cuyo nombre
     * o ruta contenga el texto (tipo=nombre). Con tipo=nombre y texto vacío lista
     * el contenido de la ruta indicada.
     *
     * @param  array  $args  texto, ruta?, tipo?, limite?
     */
    public function buscar(array $args): array
    {
        $texto  = trim((string) ($args['texto'] ?? ''));
        $tipo   = strtolower(trim($args['tipo'] ?? 'contenido'));
        $ruta   = trim((string) ($args['ruta'] ?? ''));
        $limite = (int) ($args['limite'] ?? 30);
        $limite = max(1, min($limite, self::MAX_COINCIDENCIAS));

        if (!in_array($tipo, ['contenido', 'nombre'], true)) {
            return ['error' => "tipo debe ser 'contenido' o 'nombre'."];
        }
        if ($tipo === 'contenido' && $texto === '') {
            return ['error' => 'Se requiere el texto a buscar.'];
        }

        $raices = $this->resolverAmbito($ruta);
        if (isset($raices['error'])) {
            return $raices;
        }

        $coincidencias = [];
        $archivos      = 0;
        $truncado      = false;

        foreach ($raices as $raiz) {
            foreach ($this->recorrer($raiz) as $absoluto) {
                if (++$archivos > self::MAX_ARCHIVOS_ESCANEADOS) {
                    $truncado = true;
                    break 2;
                }

                $relativo = $this->rutaRelativa($absoluto);

                if ($tipo === 'nombre') {
                    if ($texto === '' || stripos($relativo, $texto) !== false) {
                        $coincidencias[] = ['ruta' => $relativo, 'lineas' => $this->contarLineas($absoluto)];
                    }
                } else {
                    foreach ($this->coincidenciasEnArchivo($absoluto, $texto) as $c) {
                        $coincidencias[] = ['ruta' => $relativo] + $c;
                        if (count($coincidencias) >= $limite) {
                            $truncado = true;
                            break 3;
                        }
                    }
                }

                if (count($coincidencias) >= $limite) {
                    $truncado = true;
                    break 2;
                }
            }
        }

        $resultado = [
            'busqueda'      => $texto !== '' ? $texto : '(listado)',
            'tipo'          => $tipo,
            'ambito'        => $ruta !== '' ? $ruta : 'todo el proyecto (carpetas permitidas)',
            'coincidencias' => array_slice($coincidencias, 0, $limite),
            'total'         => count($coincidencias),
        ];

        if (empty($coincidencias)) {
            $resultado['mensaje'] = 'Sin coincidencias. Prueba con otro término, o acota/amplía la ruta. '
                . 'Carpetas disponibles: ' . implode(', ', self::RAICES_PERMITIDAS) . '.';
        }
        if ($truncado) {
            $resultado['aviso'] = 'Resultados recortados por el límite; afina la búsqueda si necesitas más.';
        }

        return $resultado;
    }

    // -------------------------------------------------------------------------
    // Lectura
    // -------------------------------------------------------------------------

    /**
     * Lee un archivo del proyecto numerando las líneas (para poder citarlas).
     *
     * @param  array  $args  ruta, desde?, lineas?
     */
    public function leer(array $args): array
    {
        $ruta   = trim((string) ($args['ruta'] ?? ''));
        $desde  = max(1, (int) ($args['desde'] ?? 1));
        $cuenta = (int) ($args['lineas'] ?? 400);
        $cuenta = max(1, min($cuenta, self::MAX_LINEAS_LECTURA));

        if ($ruta === '') {
            return ['error' => 'Se requiere la ruta del archivo.'];
        }

        $absoluto = $this->resolverArchivo($ruta);
        if (is_array($absoluto)) {
            return $absoluto; // error
        }

        if (filesize($absoluto) > self::MAX_BYTES_ARCHIVO) {
            return ['error' => 'El archivo excede 1 MB; no se puede leer desde el asistente.'];
        }

        $contenido = @file($absoluto, FILE_IGNORE_NEW_LINES);
        if ($contenido === false) {
            return ['error' => 'No se pudo leer el archivo.'];
        }

        $totalLineas = count($contenido);
        $trozo       = array_slice($contenido, $desde - 1, $cuenta);

        $lineas   = [];
        $chars    = 0;
        $cortado  = false;
        foreach ($trozo as $i => $linea) {
            $chars += mb_strlen($linea) + 1;
            if ($chars > self::MAX_CHARS_LECTURA) {
                $cortado = true;
                break;
            }
            $lineas[] = ($desde + $i) . ': ' . $linea;
        }

        $hasta = $desde + count($lineas) - 1;

        $resultado = [
            'ruta'          => $this->rutaRelativa($absoluto),
            'total_lineas'  => $totalLineas,
            'rango'         => "{$desde}-{$hasta}",
            'contenido'     => implode("\n", $lineas),
        ];

        if ($cortado || $hasta < $totalLineas) {
            $resultado['aviso'] = 'El archivo continúa; vuelve a llamar con desde=' . ($hasta + 1) . ' para seguir leyendo.';
        }

        return $resultado;
    }

    // -------------------------------------------------------------------------
    // Resolución y contención de rutas
    // -------------------------------------------------------------------------

    /**
     * Determina sobre qué carpetas se buscará: la ruta pedida (si es válida y
     * permitida) o todas las raíces permitidas.
     *
     * @return array  Lista de rutas absolutas, o ['error' => ...]
     */
    private function resolverAmbito(string $ruta): array
    {
        if ($ruta === '') {
            $raices = [];
            foreach (self::RAICES_PERMITIDAS as $r) {
                $absoluto = realpath(base_path($r));
                if ($absoluto !== false) {
                    $raices[] = $absoluto;
                }
            }
            return $raices;
        }

        $absoluto = realpath(base_path(ltrim($ruta, '/')));
        if ($absoluto === false) {
            return ['error' => "La ruta \"{$ruta}\" no existe en el proyecto."];
        }
        if (!$this->dentroDePermitidas($absoluto)) {
            return ['error' => "La ruta \"{$ruta}\" está fuera de las carpetas que el asistente puede leer ("
                . implode(', ', self::RAICES_PERMITIDAS) . ').'];
        }

        return [$absoluto];
    }

    /**
     * Resuelve la ruta de un archivo legible.
     *
     * @return string|array  Ruta absoluta, o ['error' => ...]
     */
    private function resolverArchivo(string $ruta)
    {
        $absoluto = realpath(base_path(ltrim($ruta, '/')));

        if ($absoluto === false || !is_file($absoluto)) {
            return ['error' => "El archivo \"{$ruta}\" no existe. Usa buscar_en_proyecto para localizarlo."];
        }
        if (!$this->dentroDePermitidas($absoluto)) {
            return ['error' => "El archivo \"{$ruta}\" está fuera de las carpetas que el asistente puede leer ("
                . implode(', ', self::RAICES_PERMITIDAS) . ').'];
        }
        if (!$this->extensionPermitida($absoluto)) {
            return ['error' => 'Solo se pueden leer archivos ' . implode(', ', self::EXTENSIONES_PERMITIDAS) . '.'];
        }

        return $absoluto;
    }

    /** ¿La ruta absoluta cuelga de alguna raíz permitida? */
    private function dentroDePermitidas(string $absoluto): bool
    {
        foreach (self::RAICES_PERMITIDAS as $raiz) {
            $base = realpath(base_path($raiz));
            if ($base === false) {
                continue;
            }
            // El separador final evita que "app" haga match con "appliaciones".
            if ($absoluto === $base || str_starts_with($absoluto, $base . DIRECTORY_SEPARATOR)) {
                return true;
            }
        }

        return false;
    }

    private function extensionPermitida(string $absoluto): bool
    {
        $ext = strtolower(pathinfo($absoluto, PATHINFO_EXTENSION));
        return in_array($ext, self::EXTENSIONES_PERMITIDAS, true);
    }

    /** Ruta relativa a la raíz del proyecto (lo que ve el asistente). */
    private function rutaRelativa(string $absoluto): string
    {
        $base = realpath(base_path()) . DIRECTORY_SEPARATOR;

        return str_starts_with($absoluto, $base) ? substr($absoluto, strlen($base)) : $absoluto;
    }

    /**
     * Recorre recursivamente una carpeta (o entrega el archivo suelto) devolviendo
     * solo archivos con extensión permitida y tamaño razonable.
     *
     * @return \Generator<string>
     */
    private function recorrer(string $raiz): \Generator
    {
        if (is_file($raiz)) {
            if ($this->extensionPermitida($raiz)) {
                yield $raiz;
            }
            return;
        }

        $iterador = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($raiz, \FilesystemIterator::SKIP_DOTS),
                function (\SplFileInfo $actual) {
                    if ($actual->isDir()) {
                        return !in_array($actual->getFilename(), self::CARPETAS_EXCLUIDAS, true);
                    }
                    return true;
                }
            ),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterador as $archivo) {
            /** @var \SplFileInfo $archivo */
            if (!$archivo->isFile() || !$this->extensionPermitida($archivo->getPathname())) {
                continue;
            }
            if ($archivo->getSize() > self::MAX_BYTES_ARCHIVO) {
                continue;
            }

            yield $archivo->getPathname();
        }
    }

    /**
     * Líneas de un archivo que contienen el texto (sin distinguir mayúsculas),
     * con un poco de contexto recortado para no inflar la respuesta.
     */
    private function coincidenciasEnArchivo(string $absoluto, string $texto): array
    {
        $handle = @fopen($absoluto, 'r');
        if ($handle === false) {
            Log::warning('Asistente código: no se pudo abrir ' . $absoluto);
            return [];
        }

        $coincidencias = [];
        $n = 0;

        while (($linea = fgets($handle)) !== false) {
            $n++;
            if (stripos($linea, $texto) === false) {
                continue;
            }

            $limpia = trim(preg_replace('/\s+/', ' ', $linea));
            $coincidencias[] = [
                'linea' => $n,
                'texto' => mb_substr($limpia, 0, 200),
            ];

            // Un archivo no debe acaparar la respuesta.
            if (count($coincidencias) >= 10) {
                break;
            }
        }

        fclose($handle);

        return $coincidencias;
    }

    private function contarLineas(string $absoluto): int
    {
        $handle = @fopen($absoluto, 'r');
        if ($handle === false) {
            return 0;
        }

        $n = 0;
        while (fgets($handle) !== false) {
            $n++;
        }
        fclose($handle);

        return $n;
    }
}

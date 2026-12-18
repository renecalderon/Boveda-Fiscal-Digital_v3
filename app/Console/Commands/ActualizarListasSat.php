<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Carbon\Carbon;

class ActualizarListasSat extends Command
{
    protected $signature = 'sat:actualizar-listas
                            {--solo-69b : Actualizar solo la lista del artículo 69-B (EFOS)}
                            {--solo-69  : Actualizar solo la lista del artículo 69}
                            {--force    : Forzar actualización aunque sea reciente}';

    protected $description = 'Descarga y actualiza las listas negras del SAT (Art. 69 y 69-B EFOS)';

    /**
     * URLs de descarga directa de los CSV del SAT.
     * El SAT actualiza estos archivos mensualmente.
     *
     * Art. 69-B → un solo archivo «Listado completo».
     * Art. 69   → múltiples archivos por categoría (el SAT ya no publica un listado único).
     *             La clave del arreglo se usa como valor del campo «supuesto» en la BD.
     */
    protected array $urls = [
        '69b' => 'https://wu1agsprosta001.blob.core.windows.net/agsc-publicaciones/Datos_abiertos/Documents_AGAFF/Listado_completo_69-B.csv',
        '69'  => [
            'Exigibles'             => 'https://wu1agsprosta001.blob.core.windows.net/agsc-publicaciones/Datos_abiertos/Documents_AGR/Exigibles.csv',
            'Firmes'                => 'https://wu1agsprosta001.blob.core.windows.net/agsc-publicaciones/Datos_abiertos/Documents_AGR/Firmes.csv',
            'No localizados'        => 'https://wu1agsprosta001.blob.core.windows.net/agsc-publicaciones/Datos_abiertos/Documents_AGR/No_localizados.csv',
            'Sentencias'            => 'https://wu1agsprosta001.blob.core.windows.net/agsc-publicaciones/Datos_abiertos/Documents_AGR/Sentencias.csv',
            'CSD sin efectos'       => 'https://wu1agsprosta001.blob.core.windows.net/agsc-publicaciones/Datos_abiertos/Documents_AGR/CSDsinefectos.csv',
            'Entes Públicos omisos' => 'https://wu1agsprosta001.blob.core.windows.net/agsc-publicaciones/Datos_abiertos/Documents_AGR/EntespublicosydeGobiernoomisos.csv',
            'Cancelados'            => 'https://wu1agsprosta001.blob.core.windows.net/agsc-publicaciones/Datos_abiertos/Documents_AGR/Cancelados.csv',
        ],
    ];

    public function handle(): int
    {
        $solo69b = $this->option('solo-69b');
        $solo69  = $this->option('solo-69');

        // Si no se especifica ninguna opción, actualizar ambas
        $procesar69b = !$solo69  || $solo69b;
        $procesar69  = !$solo69b || $solo69;

        if ($procesar69b) {
            $this->procesarLista('69b');
        }

        if ($procesar69) {
            $this->procesarLista('69');
        }

        $this->info('');
        $this->info('✓ Proceso finalizado. Consulta sat_listas_log para historial.');

        return self::SUCCESS;
    }

    // -------------------------------------------------------------------------

    private function procesarLista(string $tipo): void
    {
        $urlEntry = $this->urls[$tipo];
        $nombre   = $tipo === '69b' ? 'Art. 69-B (EFOS)' : 'Art. 69 (Incumplidos)';

        $this->info("──────────────────────────────────────────");
        $this->info("Procesando lista: {$nombre}");

        // Art. 69 son múltiples archivos; Art. 69-B es uno solo.
        $archivos = is_array($urlEntry) ? $urlEntry : ['' => $urlEntry];

        $totalProcesados = 0;

        foreach ($archivos as $supuesto => $url) {
            $this->info("URL: {$url}");

            try {
                $label = $supuesto ? " ({$supuesto})" : '';
                $this->info("Descargando CSV{$label}...");

                $response = Http::timeout(120)
                    ->withOptions(['verify' => false]) // El SAT a veces tiene problemas de SSL
                    ->get($url);

                if (!$response->successful()) {
                    $msg = "Error HTTP {$response->status()} al descargar {$url}";
                    $this->error($msg);
                    $this->registrarLog($tipo, $url, 'error', 0, $msg);
                    continue;
                }

                $contenido = $response->body();
                $lineas    = $this->parsearCSV($contenido);
                $total     = count($lineas);

                if ($total === 0) {
                    $msg = "El CSV{$label} no tiene datos válidos.";
                    $this->warn($msg);
                    $this->registrarLog($tipo, $url, 'error', 0, $msg);
                    continue;
                }

                $this->info("Registros encontrados en CSV: {$total}");
                $this->info("Sincronizando en base de datos...");

                $procesados = $tipo === '69b'
                    ? $this->sincronizar69b($lineas)
                    : $this->sincronizar69($lineas, $supuesto ?: null);

                $totalProcesados += $procesados;
                $msg = "Se procesaron {$procesados} registros{$label}";
                $this->info("✓ {$msg}");
                $this->registrarLog($tipo, $url, 'ok', $procesados, $msg);

            } catch (\Throwable $e) {
                $msg = "Excepción{$label}: " . $e->getMessage();
                $this->error($msg);
                $this->registrarLog($tipo, $url, 'error', 0, $msg);
            }
        }

        $this->info("✓ Total procesados: {$totalProcesados} registros.");
    }

    // -------------------------------------------------------------------------
    // PARSEO CSV
    // El SAT publica los CSV con distintas encodings (a veces ISO-8859-1).
    // Se intenta convertir a UTF-8 antes de procesar.
    // -------------------------------------------------------------------------

    private function parsearCSV(string $contenido): array
    {
        // Detectar y convertir encoding
        $encoding = mb_detect_encoding($contenido, ['UTF-8', 'ISO-8859-1', 'Windows-1252'], true);
        if ($encoding && $encoding !== 'UTF-8') {
            $contenido = mb_convert_encoding($contenido, 'UTF-8', $encoding);
        }

        // Eliminar BOM si existe
        $contenido = ltrim($contenido, "\xEF\xBB\xBF");

        $lineas = explode("\n", $contenido);
        $datos  = [];

        foreach ($lineas as $i => $linea) {
            $linea = trim($linea);
            if (empty($linea)) {
                continue;
            }

            // Saltar encabezado (primera línea)
            if ($i === 0) {
                continue;
            }

            // Intentar con coma y luego con punto y coma
            $cols = str_getcsv($linea, ',');
            if (count($cols) < 2) {
                $cols = str_getcsv($linea, ';');
            }

            if (count($cols) >= 1 && !empty(trim($cols[0]))) {
                $datos[] = array_map('trim', $cols);
            }
        }

        return $datos;
    }

    // -------------------------------------------------------------------------
    // SINCRONIZACIÓN 69-B (EFOS)
    // Estructura del CSV del SAT (a partir de 2025):
    //   Col 0: No (número secuencial)
    //   Col 1: RFC
    //   Col 2: Nombre del Contribuyente
    //   Col 3: Situación (Presunto / Definitivo / Desvirtuado / Sentencia Favorable)
    //   Col 4: Número y fecha de oficio presunción SAT
    //   Col 5: Fecha publicación SAT presuntos
    //   Col 6: Número y fecha de oficio presunción DOF
    //   Col 7: Fecha publicación DOF presuntos
    //   ... (más columnas para desvirtuados, definitivos, sentencias)
    // -------------------------------------------------------------------------

    private function sincronizar69b(array $lineas): int
    {
        $procesados = 0;
        $lote       = [];

        foreach ($lineas as $cols) {
            $rfc = strtoupper(trim($cols[1] ?? ''));

            // RFC persona moral: 3 letras + 6 dígitos + 3 alfanuméricos (12 chars)
            // RFC persona física: 4 letras + 6 dígitos + 3 alfanuméricos (13 chars)
            // Este regex también descarta las líneas de encabezado y texto legal.
            if (!preg_match('/^[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}$/', $rfc)) {
                continue;
            }

            $lote[] = [
                'rfc'               => $rfc,
                'nombre'            => mb_substr(Str::upper(trim($cols[2] ?? '')), 0, 295),
                'situacion'         => mb_substr(trim($cols[3] ?? ''), 0, 75),
                // numero_dof es VARCHAR(30); el SAT incluye la fecha completa en el mismo campo.
                // Se extrae solo el número del oficio (antes de " de fecha").
                'fecha_publicacion' => $this->parsearFecha($cols[5] ?? null),
                'numero_dof'        => mb_substr(preg_replace('/\s+de\s+fecha\s+.*/i', '', trim($cols[4] ?? '')), 0, 30),
                'updated_at'        => now(),
                'created_at'        => now(),
            ];

            if (count($lote) >= 500) {
                DB::table('sat_lista_69b')->upsert($lote, ['rfc'], [
                    'nombre', 'situacion', 'fecha_publicacion', 'numero_dof', 'updated_at',
                ]);
                $procesados += count($lote);
                $lote = [];
                $this->output->write('.');
            }
        }

        if (!empty($lote)) {
            DB::table('sat_lista_69b')->upsert($lote, ['rfc'], [
                'nombre', 'situacion', 'fecha_publicacion', 'numero_dof', 'updated_at',
            ]);
            $procesados += count($lote);
        }

        $this->info('');

        return $procesados;
    }

    // -------------------------------------------------------------------------
    // SINCRONIZACIÓN 69 (Incumplidos)
    // Columnas esperadas: RFC, Nombre, Supuesto, Fecha_DOF
    // -------------------------------------------------------------------------

    private function sincronizar69(array $lineas, ?string $supuestoDefault = null): int
    {
        $procesados = 0;
        $lote       = [];

        foreach ($lineas as $cols) {
            $rfc = strtoupper(trim($cols[0] ?? ''));

            // RFC persona moral: 3 letras + 6 dígitos + 3 alfanuméricos (12 chars)
            // RFC persona física: 4 letras + 6 dígitos + 3 alfanuméricos (13 chars)
            if (!preg_match('/^[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}$/', $rfc)) {
                continue;
            }

            // Los archivos separados por categoría no tienen columna «supuesto»:
            //   Col: RFC | Nombre | Fecha_DOF
            // El archivo único legado tenía:
            //   Col: RFC | Nombre | Supuesto | Fecha_DOF
            if ($supuestoDefault !== null) {
                $supuesto = $supuestoDefault;
                $fecha    = $cols[2] ?? null;
            } else {
                $supuesto = trim($cols[2] ?? '');
                $fecha    = $cols[3] ?? null;
            }

            $lote[] = [
                'rfc'               => $rfc,
                'nombre'            => Str::upper(trim($cols[1] ?? '')),
                'supuesto'          => $supuesto,
                'fecha_publicacion' => $this->parsearFecha($fecha),
                'updated_at'        => now(),
                'created_at'        => now(),
            ];

            if (count($lote) >= 500) {
                DB::table('sat_lista_69')->upsert($lote, ['rfc'], [
                    'nombre', 'supuesto', 'fecha_publicacion', 'updated_at',
                ]);
                $procesados += count($lote);
                $lote = [];
                $this->output->write('.');
            }
        }

        if (!empty($lote)) {
            DB::table('sat_lista_69')->upsert($lote, ['rfc'], [
                'nombre', 'supuesto', 'fecha_publicacion', 'updated_at',
            ]);
            $procesados += count($lote);
        }

        $this->info('');

        return $procesados;
    }

    // -------------------------------------------------------------------------

    private function parsearFecha(?string $valor): ?string
    {
        if (empty($valor)) {
            return null;
        }

        // Formatos comunes que usa el SAT: dd/mm/yyyy, yyyy-mm-dd, d/m/yyyy
        try {
            foreach (['d/m/Y', 'Y-m-d', 'd-m-Y', 'm/d/Y'] as $formato) {
                $fecha = \DateTime::createFromFormat($formato, trim($valor));
                if ($fecha) {
                    return $fecha->format('Y-m-d');
                }
            }
        } catch (\Throwable $e) {
            // Ignorar errores de parseo de fecha
        }

        return null;
    }

    private function registrarLog(string $lista, string $url, string $resultado, int $registros, string $mensaje): void
    {
        DB::table('sat_listas_log')->insert([
            'lista'               => $lista,
            'url'                 => $url,
            'resultado'           => $resultado,
            'registros_procesados'=> $registros,
            'mensaje'             => $mensaje,
            'ejecutado_at'        => now(),
        ]);
    }
}

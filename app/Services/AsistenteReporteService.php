<?php

namespace App\Services;

use App\Jobs\GenerarReporteExcelJob;
use App\Models\ReportExport;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Genera archivos para el módulo "Mis Reportes" (modelo ReportExport) a partir
 * de las solicitudes del asistente de IA. Dos caminos:
 *
 *  1) generarReporteDatos  → export de CFDIs (emitidas/recibidas) reutilizando
 *     el pipeline existente (EmitidasReporteService/RecibidasReporteService +
 *     GenerarReporteExcelJob). El asistente solo elige fuente, periodo y filtros
 *     de una WHITELIST; nunca arma consultas crudas contra la base.
 *
 *  2) generarDocumento → archivo a la medida (xlsx por omisión, o csv) cuyo
 *     CONTENIDO lo compone el propio asistente: resúmenes, tablas y comparativos,
 *     típicamente con las cifras que obtuvo de AsistenteConsultaService. Se
 *     escribe en el momento, sin pasar por la cola.
 *
 * Ambos devuelven un arreglo de resultado (lo serializa el llamador como
 * tool_result). Los errores se devuelven como ['error' => ...] para que el
 * asistente pueda recuperarse, no como excepción.
 */
class AsistenteReporteService
{
    /** Tope de filas de un documento compuesto por el asistente. */
    private const MAX_FILAS_DOCUMENTO = 5000;

    /**
     * Claves de filtro permitidas (unión de emitidas y recibidas). Cada servicio
     * de reporte lee solo las que le aplican; las demás se ignoran.
     */
    public const WHITELIST_FILTROS = [
        // Emitidas (receptor)
        'nombre_receptor', 'rfc_receptor',
        // Recibidas (emisor)
        'nombre_emisor', 'rfc_emisor', 'regimenfiscalemisorm',
        // Comunes
        'serie', 'folio', 'tipodecomprobante', 'metodopago', 'formapago',
        'formadepagop', 'regimenfiscalreceptor', 'usocfdi',
        'claveprodserv', 'claveunidad', 'unidad', 'descripcion',
        'noidentificacion', 'objetoimp', 'impuesto_trasladado',
        'impuesto_retenido', 'estadosat', 'vin', 'estado_pago',
    ];

    // -------------------------------------------------------------------------
    // 1) Export de datos CFDI (reutiliza el pipeline de reportes existente)
    // -------------------------------------------------------------------------

    /**
     * @param  array  $args  fuente, rfc, fecha_inicial, fecha_final, filtros (assoc)
     */
    public function generarReporteDatos(int $userId, array $args, ?string $razonSocial): array
    {
        $fuente = strtolower(trim($args['fuente'] ?? ''));
        $rfc    = strtoupper(trim($args['rfc'] ?? ''));
        $fi     = trim($args['fecha_inicial'] ?? '');
        $ff     = trim($args['fecha_final'] ?? '');

        if (!in_array($fuente, ['emitidas', 'recibidas'], true)) {
            return ['error' => "fuente debe ser 'emitidas' o 'recibidas'."];
        }
        if ($rfc === '') {
            return ['error' => 'Se requiere el RFC.'];
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fi) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ff)) {
            return ['error' => 'fecha_inicial y fecha_final deben tener formato YYYY-MM-DD.'];
        }
        if ($fi > $ff) {
            return ['error' => 'fecha_inicial no puede ser posterior a fecha_final.'];
        }

        // Filtros: solo claves de la whitelist con valor no vacío.
        $filtros = ['rfc' => $rfc, 'fecha_inicial' => $fi, 'fecha_final' => $ff];
        $entrantes = (array) ($args['filtros'] ?? []);
        $usados = [];
        foreach (self::WHITELIST_FILTROS as $clave) {
            $valor = trim((string) ($entrantes[$clave] ?? ''));
            if ($valor !== '') {
                $filtros[$clave] = $valor;
                $usados[] = $clave;
            }
        }

        try {
            $report = ReportExport::create([
                'user_id'       => $userId,
                'tipo'          => $fuente,
                'rfc'           => $rfc,
                'razon_social'  => $razonSocial,
                'fecha_inicial' => $fi,
                'fecha_final'   => $ff,
                'filtros'       => $filtros,
                'status'        => 'pending',
            ]);

            GenerarReporteExcelJob::dispatch($report->id);

            Log::info('Asistente: reporte de datos encolado', [
                'user_id' => $userId, 'report_id' => $report->id,
                'tipo' => $fuente, 'rfc' => $rfc, 'periodo' => "{$fi} a {$ff}",
            ]);

            return [
                'encolado'      => true,
                'report_id'     => $report->id,
                'tipo'          => $fuente,
                'periodo'       => "{$fi} al {$ff}",
                'filtros_usados' => $usados,
                'mensaje'       => "Reporte de {$fuente} encolado para {$rfc} ({$fi} al {$ff}). "
                    . 'Se genera en segundo plano y aparecerá en el módulo "Mis Reportes" '
                    . 'con su enlace de descarga al terminar.',
            ];
        } catch (\Throwable $e) {
            Log::error('Asistente generarReporteDatos: ' . $e->getMessage());
            return ['error' => 'No se pudo encolar el reporte: ' . $e->getMessage()];
        }
    }

    // -------------------------------------------------------------------------
    // 2) Documento a la medida (contenido compuesto por el asistente)
    // -------------------------------------------------------------------------

    /**
     * @param  array  $args  titulo, descripcion?, columnas[], filas[][], rfc?, formato?
     */
    public function generarDocumento(int $userId, array $args, ?string $rfc, ?string $razonSocial): array
    {
        $titulo      = trim((string) ($args['titulo'] ?? ''));
        $descripcion = trim((string) ($args['descripcion'] ?? ''));
        $columnas    = $args['columnas'] ?? [];
        $filas       = $args['filas'] ?? [];
        $formato     = strtolower(trim((string) ($args['formato'] ?? 'xlsx')));

        if ($titulo === '') {
            return ['error' => 'Se requiere un título para el documento.'];
        }
        if (!is_array($columnas) || count($columnas) === 0) {
            return ['error' => 'Se requiere al menos una columna (arreglo de encabezados).'];
        }
        if (!is_array($filas) || count($filas) === 0) {
            return ['error' => 'Se requiere al menos una fila de datos.'];
        }
        if (!in_array($formato, ['xlsx', 'csv'], true)) {
            return ['error' => "formato debe ser 'xlsx' o 'csv'."];
        }
        if (count($filas) > self::MAX_FILAS_DOCUMENTO) {
            return ['error' => 'El documento excede ' . self::MAX_FILAS_DOCUMENTO . ' filas. '
                . 'Resume el contenido, o usa generar_reporte_datos si lo que se busca es el listado completo de CFDIs.'];
        }

        $columnas = array_map(fn($c) => (string) $c, array_values($columnas));
        $numCols  = count($columnas);

        // Filas ya normalizadas a exactamente $numCols celdas escalares.
        $cuerpo = array_map(fn($fila) => $this->normalizarFila($fila, $numCols), $filas);

        try {
            $sufijo       = date('YmdHis') . '_' . substr(md5($titulo . microtime()), 0, 6);
            $internalPath = 'reportes/documento_' . $userId . '_' . $sufijo . '.' . $formato;

            $formato === 'xlsx'
                ? $this->escribirXlsx($internalPath, $titulo, $descripcion, $columnas, $cuerpo)
                : $this->escribirCsv($internalPath, $titulo, $descripcion, $columnas, $cuerpo);

            $fileName = $this->nombreArchivo($titulo, $formato);

            $report = ReportExport::create([
                'user_id'       => $userId,
                'tipo'          => 'documento',
                'rfc'           => $rfc ?: null,
                'razon_social'  => $razonSocial,
                'fecha_inicial' => null,
                'fecha_final'   => null,
                'filtros'       => ['titulo' => $titulo, 'descripcion' => $descripcion, 'formato' => $formato],
                'status'        => 'completed',
                'file_path'     => $internalPath,
                'file_name'     => $fileName,
                'rows'          => count($filas),
                'completed_at'  => now(),
            ]);

            Log::info('Asistente: documento generado', [
                'user_id' => $userId, 'report_id' => $report->id, 'titulo' => $titulo,
            ]);

            return [
                'generado'  => true,
                'report_id' => $report->id,
                'titulo'    => $titulo,
                'formato'   => $formato,
                'filas'     => count($filas),
                'file_name' => $fileName,
                'mensaje'   => "Documento \"{$titulo}\" generado y guardado en el módulo "
                    . '"Mis Reportes". Ya está disponible para descargar.',
            ];
        } catch (\Throwable $e) {
            Log::error('Asistente generarDocumento: ' . $e->getMessage());
            return ['error' => 'No se pudo generar el documento: ' . $e->getMessage()];
        }
    }

    // -------------------------------------------------------------------------
    // Escritura del archivo
    // -------------------------------------------------------------------------

    /** Escribe el documento como CSV (título, descripción, encabezados y filas). */
    private function escribirCsv(string $internalPath, string $titulo, string $descripcion, array $columnas, array $filas): void
    {
        $tmp = fopen('php://temp', 'r+');
        fputcsv($tmp, [$titulo]);
        if ($descripcion !== '') {
            fputcsv($tmp, [$descripcion]);
        }
        fputcsv($tmp, []); // línea en blanco separadora
        fputcsv($tmp, $columnas);

        foreach ($filas as $fila) {
            fputcsv($tmp, array_map([$this, 'celdaCsvSegura'], $fila));
        }

        rewind($tmp);
        $csv = stream_get_contents($tmp);
        fclose($tmp);

        // BOM UTF-8 para que Excel respete acentos.
        Storage::disk('local')->put($internalPath, "\xEF\xBB\xBF" . $csv);
    }

    /**
     * Antepone un apóstrofo a las celdas de texto que Excel interpretaría como
     * fórmula al abrir el CSV (inyección de fórmulas). Los números no se tocan.
     */
    private function celdaCsvSegura($celda)
    {
        if (!is_string($celda) || $celda === '') {
            return $celda;
        }

        return in_array($celda[0], ['=', '+', '@'], true) ? "'" . $celda : $celda;
    }

    /**
     * Escribe el documento como .xlsx con el título y la descripción arriba, los
     * encabezados en negritas y las columnas autoajustadas. Los documentos del
     * asistente son chicos (tope MAX_FILAS_DOCUMENTO), así que materializar la
     * hoja en memoria es seguro — a diferencia de los exports masivos de CFDIs,
     * que van en CSV por streaming.
     */
    private function escribirXlsx(string $internalPath, string $titulo, string $descripcion, array $columnas, array $filas): void
    {
        $spreadsheet = new Spreadsheet();
        $hoja = $spreadsheet->getActiveSheet();
        // Excel prohíbe \ / ? * [ ] : en el nombre de la hoja, y la limita a 31 caracteres.
        $nombreHoja = str_replace(['\\', '/', '?', '*', '[', ']', ':'], '', $titulo);
        $hoja->setTitle(mb_substr(trim($nombreHoja) ?: 'Documento', 0, 31));

        $ultimaCol = Coordinate::stringFromColumnIndex(max(1, count($columnas)));
        $fila = 1;

        $hoja->setCellValue('A' . $fila, $titulo);
        $hoja->mergeCells('A' . $fila . ':' . $ultimaCol . $fila);
        $hoja->getStyle('A' . $fila)->getFont()->setBold(true)->setSize(14);
        $fila++;

        if ($descripcion !== '') {
            $hoja->setCellValue('A' . $fila, $descripcion);
            $hoja->mergeCells('A' . $fila . ':' . $ultimaCol . $fila);
            $fila++;
        }

        $fila++; // renglón en blanco separador

        $filaEncabezado = $fila;
        $hoja->fromArray($columnas, null, 'A' . $fila);
        $hoja->getStyle('A' . $filaEncabezado . ':' . $ultimaCol . $filaEncabezado)->getFont()->setBold(true);
        $fila++;

        // Celda por celda: las cadenas se escriben con tipo explícito de texto para
        // que PhpSpreadsheet no convierta en fórmula un valor que empiece con "=".
        foreach ($filas as $datos) {
            $col = 1;
            foreach ($datos as $valor) {
                $celda = Coordinate::stringFromColumnIndex($col++) . $fila;
                if (is_int($valor) || is_float($valor)) {
                    $hoja->setCellValue($celda, $valor);
                } else {
                    $hoja->setCellValueExplicit($celda, (string) $valor, DataType::TYPE_STRING);
                }
            }
            $fila++;
        }

        foreach (range(1, max(1, count($columnas))) as $i) {
            $hoja->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setAutoSize(true);
        }

        // El writer necesita una ruta real; Storage::local puede no serlo en otros discos.
        $tmp = tempnam(sys_get_temp_dir(), 'doc_asistente_');
        (new Xlsx($spreadsheet))->save($tmp);

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        Storage::disk('local')->put($internalPath, file_get_contents($tmp));
        @unlink($tmp);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Normaliza una fila a exactamente $numCols celdas. Los números se conservan
     * como números para que Excel pueda sumarlos; el texto se deja íntegro (cada
     * escritor se encarga de que no se interprete como fórmula).
     */
    private function normalizarFila($fila, int $numCols): array
    {
        $fila = is_array($fila) ? array_values($fila) : [$fila];

        $celdas = [];
        foreach ($fila as $celda) {
            if (is_bool($celda)) {
                $celdas[] = $celda ? 'Sí' : 'No';
            } elseif (is_int($celda) || is_float($celda)) {
                $celdas[] = $celda;
            } elseif (is_scalar($celda) || $celda === null) {
                $celdas[] = (string) $celda;
            } else {
                $celdas[] = json_encode($celda, JSON_UNESCAPED_UNICODE);
            }
        }

        // Ajustar al número de columnas (rellenar o recortar).
        $celdas = array_slice($celdas, 0, $numCols);
        while (count($celdas) < $numCols) {
            $celdas[] = '';
        }

        return $celdas;
    }

    /** Nombre de archivo legible a partir del título. */
    private function nombreArchivo(string $titulo, string $formato = 'csv'): string
    {
        $limpio = preg_replace('/[^\p{L}\p{N} \-_]+/u', '', $titulo);
        $limpio = trim(preg_replace('/\s+/', ' ', $limpio));
        $limpio = mb_substr($limpio ?: 'Documento', 0, 80);

        return $limpio . ' - ' . date('Y-m-d') . '.' . $formato;
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\AsistenteCfdiService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ChatAsistenteController extends Controller
{
    private AsistenteCfdiService $asistente;

    public function __construct(AsistenteCfdiService $asistente)
    {
        $this->middleware(['auth', 'active']);
        $this->middleware('permission:asistente-cfdi');
        $this->asistente = $asistente;
    }

    // -------------------------------------------------------------------------
    // Mostrar la interfaz de chat
    // -------------------------------------------------------------------------

    public function index()
    {
        $rfcsPermitidos  = $this->getRfcsPermitidos();
        $empresasPermitidas = $this->getEmpresasPermitidas();
        $historialVista  = $this->getHistorialVista();

        return view('asistente.chat', compact('rfcsPermitidos', 'empresasPermitidas', 'historialVista'));
    }

    // -------------------------------------------------------------------------
    // Procesar mensaje del usuario (AJAX)
    // -------------------------------------------------------------------------

    public function chat(Request $request)
    {
        $request->validate([
            'mensaje'    => 'nullable|string|max:1000',
            'archivos'   => 'nullable|array|max:5',
            // 5 MB por archivo (5120 KB). Imágenes y PDF los analiza Claude nativamente;
            // CSV/Excel se convierten a texto tabular en el servidor.
            'archivos.*' => 'file|mimes:jpg,jpeg,png,gif,webp,pdf,csv,txt,xls,xlsx|max:5120',
        ]);

        // Un turno puede encadenar varias llamadas a Claude con consultas a Mongo
        // en medio (análisis en vivo). Ampliamos el límite de ejecución para que
        // no lo corte PHP; el nginx/FPM del entorno debe acompañar este margen.
        set_time_limit((int) config('asistente.tiempo_max_respuesta', 300));

        $mensaje  = trim((string) $request->input('mensaje', ''));
        $archivos = $request->file('archivos', []) ?: [];

        if ($mensaje === '' && empty($archivos)) {
            return response()->json(['error' => 'Escribe un mensaje o adjunta un archivo.'], 422);
        }

        $empresasPermitidas = $this->getEmpresasMap();

        if (empty($empresasPermitidas)) {
            return response()->json(['error' => 'No tienes empresas asignadas para usar el asistente.'], 403);
        }

        // Construir el turno de usuario en formato Claude: los adjuntos (imágenes/PDF
        // en base64) van primero y el texto al final. Devuelve también la lista de
        // adjuntos para pintarlos en la vista.
        [$contenidoApi, $adjuntosVista] = $this->construirContenidoUsuario($mensaje, $archivos);

        // Historial de la API (formato Claude) — guardado en sesión
        $historialApi   = session('asistente_historial_api', []);
        $historialApi[] = ['role' => 'user', 'content' => $contenidoApi];

        try {
            $resultado = $this->asistente->procesarMensaje(
                $historialApi,
                $empresasPermitidas,
                auth()->id()
            );

            // Al persistir en sesión, quitamos el base64 de los adjuntos (evita inflarla
            // y no reenvía el archivo en cada turno posterior).
            $mensajes     = $this->stripAdjuntos($resultado['mensajes']);
            $historialApi = array_slice($mensajes, -config('asistente.max_history', 20));
            session(['asistente_historial_api' => $historialApi]);

            // Historial de visualización simplificado (solo user/assistant para el blade)
            $historialVista   = session('asistente_historial_vista', []);
            $historialVista[] = [
                'rol'        => 'user',
                'contenido'  => $mensaje,
                'adjuntos'   => $adjuntosVista,
                'herramientas' => [],
            ];
            $historialVista[] = [
                'rol'        => 'assistant',
                'contenido'  => $resultado['respuesta'],
                'adjuntos'   => [],
                'herramientas' => $resultado['herramientas_usadas'],
            ];
            // Limitar a 40 mensajes en vista (20 pares)
            $historialVista = array_slice($historialVista, -40);
            session(['asistente_historial_vista' => $historialVista]);

            return response()->json([
                'respuesta'   => $resultado['respuesta'],
                'herramientas' => $resultado['herramientas_usadas'],
            ]);

        } catch (\Throwable $e) {
            // \Throwable y no \Exception: un TypeError o un Error de PHP escapaba del
            // catch y llegaba al navegador como un 500 en HTML, donde el chat solo podía
            // mostrar "Error de comunicación con el servidor". Así el usuario ve el
            // motivo real y el log guarda dónde ocurrió.
            Log::error('ChatAsistente error: ' . $e->getMessage(), [
                'user_id'   => auth()->id(),
                'excepcion' => get_class($e),
                'archivo'   => $e->getFile() . ':' . $e->getLine(),
            ]);

            return response()->json([
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Prefijo de los bloques de texto derivados de un archivo (CSV/Excel). Sirve para
     * reconocerlos luego en stripAdjuntos y no reenviar el contenido completo cada turno.
     */
    private const PREFIJO_ADJUNTO_TEXTO = 'Contenido del archivo adjunto';

    /** Tope de caracteres del texto extraído de un CSV/Excel (control de tokens/costo). */
    private const MAX_CHARS_TABULAR = 200000;

    /**
     * Tope de caracteres de UN resultado de herramienta al persistirlo en sesión.
     * Los análisis en vivo pueden devolver tablas grandes; guardarlas enteras
     * infla la sesión y se reenvían a Claude en cada turno. Se conservan íntegras
     * las respuestas normales y solo se recortan las excepcionalmente grandes.
     */
    private const MAX_CHARS_TOOL_RESULT = 20000;

    /**
     * Arma el content (formato Claude) del turno de usuario. Con adjuntos devuelve un
     * arreglo de bloques; sin adjuntos devuelve el texto tal cual (string). El segundo
     * elemento es la lista de adjuntos para la vista.
     *
     * Imágenes y PDF van como bloques nativos (image/document en base64). CSV y Excel se
     * convierten a texto tabular en el servidor y van como bloque de texto, porque el API
     * de Claude solo acepta PDF (no XLSX/CSV) como documento base64.
     *
     * @param  \Illuminate\Http\UploadedFile[]  $archivos
     * @return array{0: string|array, 1: array}
     */
    private function construirContenidoUsuario(string $mensaje, array $archivos): array
    {
        if (empty($archivos)) {
            return [$mensaje, []];
        }

        $bloques       = [];
        $adjuntosVista = [];

        foreach ($archivos as $archivo) {
            $mime = (string) $archivo->getMimeType();
            $ext  = strtolower($archivo->getClientOriginalExtension());

            if ($mime === 'application/pdf' || $ext === 'pdf') {
                // base64_encode no inserta saltos de línea; Claude exige el base64 sin ellos.
                $bloques[] = [
                    'type'   => 'document',
                    'source' => ['type' => 'base64', 'media_type' => 'application/pdf',
                                 'data' => base64_encode(file_get_contents($archivo->getRealPath()))],
                ];
                $tipo = 'pdf';
            } elseif (strpos($mime, 'image/') === 0) {
                $bloques[] = [
                    'type'   => 'image',
                    'source' => ['type' => 'base64', 'media_type' => $mime,
                                 'data' => base64_encode(file_get_contents($archivo->getRealPath()))],
                ];
                $tipo = 'imagen';
            } elseif (in_array($ext, ['xlsx', 'xls'], true)) {
                $bloques[] = ['type' => 'text', 'text' => $this->textoDeArchivoTabular($archivo, 'xlsx')];
                $tipo = 'xlsx';
            } else { // csv / txt
                $bloques[] = ['type' => 'text', 'text' => $this->textoDeArchivoTabular($archivo, 'csv')];
                $tipo = 'csv';
            }

            $adjuntosVista[] = ['nombre' => $archivo->getClientOriginalName(), 'tipo' => $tipo];
        }

        // El texto (la instrucción del usuario) va al final, después de los adjuntos.
        if ($mensaje !== '') {
            $bloques[] = ['type' => 'text', 'text' => $mensaje];
        }

        return [$bloques, $adjuntosVista];
    }

    /**
     * Extrae el contenido de un CSV/Excel como texto tabular (TSV), acotado a un tope de
     * caracteres. El texto se prefija con PREFIJO_ADJUNTO_TEXTO para poder reconocerlo y
     * descartarlo del historial en turnos posteriores.
     */
    private function textoDeArchivoTabular(UploadedFile $archivo, string $tipo): string
    {
        $nombre   = $archivo->getClientOriginalName();
        $etiqueta = $tipo === 'xlsx' ? 'hoja de cálculo Excel' : 'CSV';

        try {
            $cuerpo = $tipo === 'xlsx'
                ? $this->xlsxATexto($archivo->getRealPath())
                : (string) file_get_contents($archivo->getRealPath());
        } catch (\Throwable $e) {
            Log::warning('ChatAsistente: no se pudo leer adjunto tabular: ' . $e->getMessage());
            $cuerpo = '[No se pudo leer el archivo.]';
        }

        $truncado = false;
        if (mb_strlen($cuerpo) > self::MAX_CHARS_TABULAR) {
            $cuerpo   = mb_substr($cuerpo, 0, self::MAX_CHARS_TABULAR);
            $truncado = true;
        }

        $texto = self::PREFIJO_ADJUNTO_TEXTO . " \"{$nombre}\" ({$etiqueta}):\n\n" . $cuerpo;
        if ($truncado) {
            $texto .= "\n\n[Contenido truncado por tamaño; se muestran los primeros "
                . self::MAX_CHARS_TABULAR . " caracteres.]";
        }

        return $texto;
    }

    /**
     * Convierte un Excel a texto tabular (una sección por hoja, filas en formato TSV),
     * deteniéndose al alcanzar el tope de caracteres.
     */
    private function xlsxATexto(string $path): string
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($path);

        $partes = [];
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $lineas = ['# Hoja: ' . $sheet->getTitle()];
            foreach ($sheet->toArray(null, true, false, false) as $fila) {
                $celdas = array_map(function ($v) {
                    // Aplana saltos/tabs para no romper el TSV.
                    return str_replace(["\t", "\r", "\n"], ' ', (string) ($v ?? ''));
                }, $fila);
                $lineas[] = implode("\t", $celdas);

                if (mb_strlen(implode("\n", $lineas)) > self::MAX_CHARS_TABULAR) {
                    break;
                }
            }
            $partes[] = implode("\n", $lineas);

            if (mb_strlen(implode("\n\n", $partes)) > self::MAX_CHARS_TABULAR) {
                break;
            }
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return implode("\n\n", $partes);
    }

    /**
     * Antes de persistir el historial en la sesión, reemplaza por un marcador ligero los
     * bloques pesados: imágenes/PDF en base64, los bloques de texto derivados de un
     * CSV/Excel y los resultados de herramienta desmedidos. Claude conserva el contexto
     * de que hubo un adjunto o una consulta sin reenviar todo el contenido en cada turno.
     * Solo toca mensajes de rol "user" (donde viven los adjuntos y los tool_result).
     */
    private function stripAdjuntos(array $mensajes): array
    {
        foreach ($mensajes as &$m) {
            if (($m['role'] ?? '') !== 'user' || !is_array($m['content'] ?? null)) {
                continue;
            }
            foreach ($m['content'] as &$bloque) {
                $tipo = $bloque['type'] ?? '';

                if ($tipo === 'image' || $tipo === 'document') {
                    $bloque = [
                        'type' => 'text',
                        'text' => '[archivo adjunto ' . ($tipo === 'document' ? 'PDF' : 'imagen') . ' enviado en un turno anterior]',
                    ];
                } elseif ($tipo === 'text' && Str::startsWith($bloque['text'] ?? '', self::PREFIJO_ADJUNTO_TEXTO)) {
                    $bloque = [
                        'type' => 'text',
                        'text' => '[archivo adjunto (CSV/Excel) enviado en un turno anterior]',
                    ];
                } elseif ($tipo === 'tool_result' && is_string($bloque['content'] ?? null)
                          && mb_strlen($bloque['content']) > self::MAX_CHARS_TOOL_RESULT) {
                    $bloque['content'] = mb_substr($bloque['content'], 0, self::MAX_CHARS_TOOL_RESULT)
                        . ' […resultado recortado al guardarlo; vuelve a consultar si necesitas el detalle completo]';
                }
            }
            unset($bloque);
        }
        unset($m);

        return $mensajes;
    }

    // -------------------------------------------------------------------------
    // Limpiar historial del chat
    // -------------------------------------------------------------------------

    public function limpiar()
    {
        session()->forget(['asistente_historial_api', 'asistente_historial_vista']);
        return response()->json(['ok' => true]);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function getRfcsPermitidos(): array
    {
        return $this->getEmpresasPermitidas()
            ->pluck('rfc')
            ->toArray();
    }

    /** Mapa [RFC => razón social] de las empresas autorizadas, para el asistente. */
    private function getEmpresasMap(): array
    {
        return $this->getEmpresasPermitidas()
            ->mapWithKeys(fn($e) => [$e->rfc => $e->razonsocial])
            ->toArray();
    }

    private function getEmpresasPermitidas(): \Illuminate\Support\Collection
    {
        return auth()->user()
            ->sucursales()
            ->with('empresa')
            ->get()
            ->filter(fn($s) => $s->empresa !== null)
            ->map(fn($s) => (object)[
                'rfc'         => strtoupper($s->empresa->rfc),
                'razonsocial' => $s->empresa->razonsocial ?? '',
            ])
            ->unique('rfc')
            ->sortBy(fn($e) => mb_strtolower($e->razonsocial), SORT_NATURAL)
            ->values();
    }

    private function getHistorialVista(): array
    {
        return session('asistente_historial_vista', []);
    }
}

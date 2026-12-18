<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel;
use App\Models\ReportExport;
use App\Jobs\GenerarReporteExcelJob;
use App\Services\RecibidasReporteService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cookie;

class RecibidasController extends Controller
{
    /** A partir de este número de comprobantes, el Excel se genera en background. */
    private const UMBRAL = 15000;

    protected $excel;
    protected RecibidasReporteService $servicio;

    public function __construct(Excel $excel, RecibidasReporteService $servicio)
    {
        $this->excel    = $excel;
        $this->servicio = $servicio;
        $this->middleware('permission:reporte-recibidas');
    }

    // Vista principal para seleccionar RFC, fecha inicial y final
    public function showReport()
    {
        $sucursales = auth()->user()->sucursales()->with('empresa')->get();

        $empresasDisponibles = $sucursales
            ->filter(fn($s) => $s->empresa !== null)
            ->map(fn($s) => $s->empresa)
            ->unique('id')
            ->sortBy('razonsocial')
            ->values();

        return view('recibidas.report', compact('empresasDisponibles'));
    }

    // Generar reporte filtrado (Excel). Periodos grandes → background.
    public function generateReport(Request $request)
    {
        $this->validateFiltros($request);
        $filtros = $this->filtros($request);

        // El conteo con filtros avanzados escanea por lotes; dale headroom.
        ini_set('memory_limit', '3G');
        set_time_limit(600);

        $total = $this->servicio->contar($filtros);

        if ($total > self::UMBRAL) {
            $report = ReportExport::create([
                'user_id'       => auth()->id(),
                'tipo'          => 'recibidas',
                'rfc'           => $request->rfc,
                'razon_social'  => $this->razonSocial($request->rfc),
                'fecha_inicial' => $request->fecha_inicial,
                'fecha_final'   => $request->fecha_final,
                'filtros'       => $filtros,
                'status'        => 'pending',
            ]);

            GenerarReporteExcelJob::dispatch($report->id);

            return redirect()->route('reportes.index')->with('reporte_encolado',
                "El reporte contiene {$total} comprobantes y se está generando en segundo plano. "
                ."Aparecerá en esta lista con su enlace de descarga al terminar.");
        }

        // Periodo manejable: genera y descarga al instante.
        $datos    = $this->servicio->construirDatos($filtros);
        $filename = 'Facturas Recibidas - ' . $request->rfc . ' (' . $request->fecha_inicial . ' al ' . $request->fecha_final . ').xlsx';

        return $this->excel->download($this->servicio->export($datos), $filename);
    }

    // Ver tabla con DataTables (con guard por volumen)
    public function viewTable(Request $request)
    {
        $this->validateFiltros($request);
        $filtros = $this->filtros($request);

        ini_set('memory_limit', '3G');
        set_time_limit(600);

        $total = $this->servicio->contar($filtros);
        if ($total > self::UMBRAL) {
            return back()->withInput()->with('warning',
                "El periodo seleccionado contiene {$total} comprobantes, demasiados para mostrarse en pantalla. "
                ."Acota el rango de fechas o usa “Exportar Excel” para obtener el reporte completo.");
        }

        $datos = $this->servicio->construirDatos($filtros);

        return view('recibidas.tabla', array_merge($datos, [
            'rfc'           => $request->rfc,
            'fecha_inicial' => $request->fecha_inicial,
            'fecha_final'   => $request->fecha_final,
            'filtros'       => $filtros,
        ]));
    }

    /**
     * Descarga en un ZIP todos los XML o PDF de los CFDI del periodo/filtros consultados.
     */
    public function descargarZip(Request $request)
    {
        $tipo = $request->input('tipo', 'xml');
        if (!in_array($tipo, ['xml', 'pdf'], true)) abort(400);

        $this->validateFiltros($request);

        ini_set('memory_limit', '1G');
        set_time_limit(600);

        $rfc      = strtoupper($request->rfc);
        $facturas = $this->servicio->facturas($this->filtros($request));

        $disk    = Storage::disk('s3');
        $tmpPath = sys_get_temp_dir() . '/recibidas_' . $rfc . '_' . uniqid() . '.zip';
        $zip     = new \ZipArchive();
        if ($zip->open($tmpPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            abort(500, 'No se pudo crear el archivo ZIP.');
        }

        $agregados = 0;
        foreach ($facturas as $f) {
            $uuid  = strtoupper((string) ($f->_id ?? ''));
            $fecha = (string) ($f->comprobante['@fecha'] ?? '');
            if ($uuid === '' || $fecha === '') continue;

            $year  = substr($fecha, 0, 4);
            $month = substr($fecha, 5, 2);
            $path  = $rfc . '/RecibidasSAT/' . $year . '/' . $month . '/' . $uuid . '.' . $tipo;

            try {
                if ($disk->exists($path)) {
                    $zip->addFromString($uuid . '.' . $tipo, $disk->get($path));
                    $agregados++;
                }
            } catch (\Throwable $e) {
                \Log::warning('descargarZip recibidas: no se pudo obtener ' . $path, ['error' => $e->getMessage()]);
            }
        }

        $zip->close();

        if ($agregados === 0) {
            @unlink($tmpPath);
            return back()->with('warning', 'No se encontraron archivos ' . strtoupper($tipo) . ' para el periodo consultado.');
        }

        $filename = 'Recibidas_' . $rfc . '_' . $request->fecha_inicial . '_' . $request->fecha_final . '_' . strtoupper($tipo) . '.zip';

        Cookie::queue('cfdi_zip_listo', '1', 5, '/', null, false, false);

        return response()->download($tmpPath, $filename, [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }

    private function validateFiltros(Request $request): void
    {
        $request->validate([
            'rfc'                    => 'required|string',
            'fecha_inicial'          => 'required|date',
            'fecha_final'            => 'required|date|after_or_equal:fecha_inicial',
            'nombre_emisor'          => 'nullable|string|max:200',
            'rfc_emisor'             => 'nullable|string|max:20',
            'regimenfiscalemisorm'   => 'nullable|string|max:10',
            'serie'                  => 'nullable|string|max:25',
            'folio'                  => 'nullable|string|max:40',
            'tipodecomprobante'      => 'nullable|array',
            'tipodecomprobante.*'    => 'string|in:I,E,P,T',
            'metodopago'             => 'nullable|string|in:PUE,PPD',
            'formapago'              => 'nullable|string|max:10',
            'formadepagop'           => 'nullable|string|max:10',
            'regimenfiscalreceptor'  => 'nullable|string|max:10',
            'usocfdi'                => 'nullable|string|max:10',
            'claveprodserv'          => 'nullable|string|max:20',
            'claveunidad'            => 'nullable|string|max:10',
            'unidad'                 => 'nullable|string|max:50',
            'descripcion'            => 'nullable|string|max:300',
            'noidentificacion'       => 'nullable|string|max:100',
            'objetoimp'              => 'nullable|string|max:10',
            'impuesto_trasladado'    => 'nullable|string|max:10',
            'impuesto_retenido'      => 'nullable|string|max:10',
            'estadosat'              => 'nullable|string|in:Vigente,Cancelado',
            'vin'                    => 'nullable|string|max:30',
        ]);
    }

    /** Arreglo de filtros normalizado, reutilizable por el servicio y el Job. */
    private function filtros(Request $request): array
    {
        return $request->only([
            'rfc', 'fecha_inicial', 'fecha_final',
            'nombre_emisor', 'rfc_emisor', 'regimenfiscalemisorm', 'serie', 'folio', 'tipodecomprobante',
            'metodopago', 'formapago', 'formadepagop', 'regimenfiscalreceptor', 'usocfdi',
            'claveprodserv', 'claveunidad', 'unidad', 'descripcion', 'noidentificacion',
            'objetoimp', 'impuesto_trasladado', 'impuesto_retenido', 'estadosat', 'vin',
        ]);
    }

    /** Razón social de la empresa (de las sucursales del usuario), para etiquetar el reporte. */
    private function razonSocial(string $rfc): ?string
    {
        return optional(
            auth()->user()->sucursales()->with('empresa')->get()
                ->pluck('empresa')->filter()->firstWhere('rfc', $rfc)
        )->razonsocial;
    }
}

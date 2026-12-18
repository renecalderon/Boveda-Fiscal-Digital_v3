<?php

namespace App\Http\Controllers;

use App\Exports\AnalisisNominaExport;
use App\Helpers\NominaHelper;
use App\Models\Emitida;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class AnalisisNominaController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'active']);
        $this->middleware('permission:analisis-nomina');
    }

    // -----------------------------------------------------------------------
    // Formulario de parámetros
    // -----------------------------------------------------------------------

    public function showReport()
    {
        $sucursales = auth()->user()->sucursales()->with('empresa')->get();

        $empresasDisponibles = $sucursales
            ->filter(fn($s) => $s->empresa !== null)
            ->map(fn($s) => $s->empresa)
            ->unique('id')
            ->sortBy('razonsocial')
            ->values();

        return view('analisis-nomina.report', compact('empresasDisponibles'));
    }

    // -----------------------------------------------------------------------
    // Vista tabla (DataTables server-side)
    // -----------------------------------------------------------------------

    public function viewTabla(Request $request)
    {
        $filtros       = $this->validarFiltros($request);
        $nombreEmpresa = $this->nombreEmpresaByRfc($filtros['rfc']);
        $periodo       = $this->periodo($filtros);

        return view('analisis-nomina.tabla', compact('filtros', 'nombreEmpresa', 'periodo'));
    }

    // -----------------------------------------------------------------------
    // API para DataTables (AJAX GET, server-side processing)
    // -----------------------------------------------------------------------

    public function apiTabla(Request $request)
    {
        // Validar que el usuario tiene acceso al RFC solicitado
        $rfc = strtoupper(trim($request->input('rfc', '')));
        if (!$this->rfcPermitido($rfc)) {
            return response()->json(['error' => 'RFC no autorizado.'], 403);
        }

        $filtros = $this->validarFiltros($request);

        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        $draw   = (int) $request->input('draw', 1);
        $start  = max(0, (int) $request->input('start', 0));
        $length = min(500, max(10, (int) $request->input('length', 100)));
        $search = trim($request->input('search.value', ''));
        $orderCol = (int) $request->input('order.0.column', 2);
        $orderDir = $request->input('order.0.dir', 'asc') === 'desc' ? 'desc' : 'asc';

        $baseQuery = $this->buildQuery($filtros);

        // Búsqueda global (UUID, RFC o nombre receptor)
        if ($search !== '') {
            $searchUpper = strtoupper($search);
            $baseQuery   = $baseQuery->where(function ($q) use ($search, $searchUpper) {
                $q->where('comprobante.cfdi:receptor.@rfc', strtoupper($search))
                  ->orWhere('comprobante.cfdi:receptor.@nombre', 'like', "%{$search}%")
                  ->orWhere('_id', strtolower($search));
            });
        }

        $total = (clone $baseQuery)->count();

        // Columna de orden
        $orderMap = [
            0 => 'comprobante.@fecha',
            1 => 'comprobante.cfdi:receptor.@rfc',
            2 => 'comprobante.@fecha',
            4 => 'comprobante.cfdi:complemento.nomina12:nomina.@totalpercepciones',
            5 => 'comprobante.cfdi:complemento.nomina12:nomina.@totaldeducciones',
        ];
        $sortField = $orderMap[$orderCol] ?? 'comprobante.@fecha';

        $docs = $baseQuery
            ->orderBy($sortField, $orderDir)
            ->skip($start)
            ->take($length)
            ->get();

        $rows = $docs->map(fn($doc) => NominaHelper::extraer($doc->toArray(), $rfc))->toArray();

        return response()->json([
            'draw'            => $draw,
            'recordsTotal'    => $total,
            'recordsFiltered' => $total,
            'data'            => array_values($rows),
        ]);
    }

    // -----------------------------------------------------------------------
    // Dashboard de análisis
    // -----------------------------------------------------------------------

    public function viewDashboard(Request $request)
    {
        $filtros = $this->validarFiltros($request);
        $rfc     = $filtros['rfc'];

        ini_set('memory_limit', '1G');
        set_time_limit(300);

        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        $docs = $this->buildQuery($filtros)
            ->orderBy('comprobante.@fecha', 'asc')
            ->get();

        $kpis = [
            'total'              => 0,
            'vigentes'           => 0,
            'cancelados'         => 0,
            'total_percepciones' => 0.0,
            'total_deducciones'  => 0.0,
            'total_isr'          => 0.0,
            'total_subsidio'     => 0.0,
            'total_neto'         => 0.0,
            'empleados_unicos'   => [],
            'con_alertas'        => 0,
        ];

        // [YYYY-MM => [percepciones, deducciones, isr, neto, count]]
        $porMes = [];
        // Top 10 empleados por neto
        $topEmpleados = [];
        // Distribución por departamento
        $porDepto = [];

        foreach ($docs as $doc) {
            $row = NominaHelper::extraer($doc->toArray(), $rfc);

            $kpis['total']++;
            if (strtolower($row['estado_sat']) === 'cancelado') {
                $kpis['cancelados']++;
            } else {
                $kpis['vigentes']++;
            }
            $kpis['total_percepciones'] += $row['total_percepciones'];
            $kpis['total_deducciones']  += $row['total_deducciones'];
            $kpis['total_isr']          += $row['isr_retenido'];
            $kpis['total_subsidio']     += $row['subsidio_empleo'];
            $kpis['total_neto']         += $row['sueldo_neto'];
            $kpis['empleados_unicos'][$row['rfc_receptor']] = $row['nombre_receptor'];

            if (!empty(NominaHelper::validar($row))) {
                $kpis['con_alertas']++;
            }

            $mes = substr($row['fecha_pago'] ?: $row['fecha'] ?: '', 0, 7);
            if ($mes) {
                $porMes[$mes]['percepciones'] = ($porMes[$mes]['percepciones'] ?? 0) + $row['total_percepciones'];
                $porMes[$mes]['deducciones']  = ($porMes[$mes]['deducciones']  ?? 0) + $row['total_deducciones'];
                $porMes[$mes]['isr']          = ($porMes[$mes]['isr']          ?? 0) + $row['isr_retenido'];
                $porMes[$mes]['neto']         = ($porMes[$mes]['neto']         ?? 0) + $row['sueldo_neto'];
                $porMes[$mes]['count']        = ($porMes[$mes]['count']        ?? 0) + 1;
            }

            $rfcRec = $row['rfc_receptor'];
            if ($rfcRec) {
                $topEmpleados[$rfcRec]['nombre'] = $row['nombre_receptor'];
                $topEmpleados[$rfcRec]['neto']   = ($topEmpleados[$rfcRec]['neto'] ?? 0) + $row['sueldo_neto'];
                $topEmpleados[$rfcRec]['count']  = ($topEmpleados[$rfcRec]['count'] ?? 0) + 1;
            }

            $depto = $row['departamento'] ?: 'Sin departamento';
            $porDepto[$depto]['count'] = ($porDepto[$depto]['count'] ?? 0) + 1;
            $porDepto[$depto]['neto']  = ($porDepto[$depto]['neto']  ?? 0) + $row['sueldo_neto'];
        }

        $kpis['empleados_unicos'] = count($kpis['empleados_unicos']);
        ksort($porMes);

        // Convertir $porMes a array indexado para JSON
        $porMesArr = [];
        foreach ($porMes as $mes => $vals) {
            $porMesArr[] = ['mes' => $mes] + $vals;
        }

        // Top 10 empleados por neto acumulado → array indexado
        uasort($topEmpleados, fn($a, $b) => $b['neto'] <=> $a['neto']);
        $topEmpleadosArr = [];
        foreach (array_slice($topEmpleados, 0, 10, true) as $rfcRec => $vals) {
            $topEmpleadosArr[] = ['rfc' => $rfcRec] + $vals;
        }

        // Top 8 departamentos por neto → array indexado
        uasort($porDepto, fn($a, $b) => $b['neto'] <=> $a['neto']);
        $porDeptoArr = [];
        foreach (array_slice($porDepto, 0, 8, true) as $dept => $vals) {
            $porDeptoArr[] = ['departamento' => $dept] + $vals;
        }

        $nombreEmpresa = $this->nombreEmpresaByRfc($rfc);

        return view('analisis-nomina.dashboard', [
            'filtros'       => $filtros,
            'periodo'       => $this->periodo($filtros),
            'kpis'          => $kpis,
            'porMes'        => $porMesArr,
            'topEmpleados'  => $topEmpleadosArr,
            'porDepto'      => $porDeptoArr,
            'nombreEmpresa' => $nombreEmpresa,
        ]);
    }

    // -----------------------------------------------------------------------
    // Exportar a Excel
    // -----------------------------------------------------------------------

    public function exportarExcel(Request $request)
    {
        $filtros = $this->validarFiltros($request);
        $rfc     = $filtros['rfc'];

        ini_set('memory_limit', '1G');
        set_time_limit(600);

        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        $docs = $this->buildQuery($filtros)
            ->orderBy('comprobante.@fecha', 'asc')
            ->get();

        $rows = $docs->map(fn($doc) => NominaHelper::extraerCompleto($doc->toArray(), $rfc))->toArray();

        $nombreEmpresa = $this->nombreEmpresaByRfc($rfc);
        $periodo  = $this->periodo($filtros);
        $etiqueta = $this->usaFechaPago($filtros) ? '_FechaPago' : '';
        $filename = 'Nomina_' . $rfc . $etiqueta . '_' . $periodo['inicial'] . '_' . $periodo['final'] . '.xlsx';

        return Excel::download(
            new AnalisisNominaExport($rows, $filtros + ['periodo' => $periodo], $nombreEmpresa),
            $filename
        );
    }

    // -----------------------------------------------------------------------
    // Descargar ZIP con XML o PDF del periodo
    // -----------------------------------------------------------------------

    public function descargarZip(Request $request)
    {
        $tipo = $request->input('tipo', 'xml');
        if (!in_array($tipo, ['xml', 'pdf'], true)) abort(400);

        $filtros = $this->validarFiltros($request);
        $rfc     = $filtros['rfc'];

        ini_set('memory_limit', '1G');
        set_time_limit(600);

        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        // Sólo necesitamos _id + @fecha
        $docs = $this->buildQuery($filtros)
            ->orderBy('comprobante.@fecha', 'asc')
            ->get(['_id', 'comprobante.@fecha']);

        $disk    = Storage::disk('s3');
        $tmpPath = sys_get_temp_dir() . '/nomina_' . $rfc . '_' . uniqid() . '.zip';
        $zip     = new \ZipArchive();
        if ($zip->open($tmpPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            abort(500, 'No se pudo crear el archivo ZIP.');
        }

        $agregados = 0;
        foreach ($docs as $doc) {
            $docArr = $doc->toArray();
            $uuid   = strtoupper((string) ($docArr['_id'] ?? ''));
            $fecha  = (string) ($docArr['comprobante']['@fecha'] ?? '');
            if (empty($uuid) || empty($fecha)) continue;

            $year  = substr($fecha, 0, 4);
            $month = substr($fecha, 5, 2);
            $path  = strtoupper($rfc) . '/EmitidasSAT/' . $year . '/' . $month . '/' . $uuid . '.' . $tipo;

            try {
                if ($disk->exists($path)) {
                    $zip->addFromString($uuid . '.' . $tipo, $disk->get($path));
                    $agregados++;
                }
            } catch (\Throwable $e) {
                \Log::warning('descargarZip: no se pudo obtener ' . $path, ['error' => $e->getMessage()]);
            }
        }

        $zip->close();

        if ($agregados === 0) {
            @unlink($tmpPath);
            return back()->with('warning', 'No se encontraron archivos ' . strtoupper($tipo) . ' para el periodo consultado.');
        }

        $periodo  = $this->periodo($filtros);
        $filename = 'Nomina_' . $rfc . '_' . $periodo['inicial'] . '_' . $periodo['final'] . '_' . strtoupper($tipo) . '.zip';

        Cookie::queue('nomina_zip_listo', '1', 5, '/', null, false, false);

        return response()->download($tmpPath, $filename, [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }

    // -----------------------------------------------------------------------
    // Helpers privados
    // -----------------------------------------------------------------------

    private function validarFiltros(Request $request): array
    {
        return $request->validate([
            'rfc'             => 'required|string|max:20',
            // Las fechas de emisión son obligatorias salvo que se consulte por fecha de pago.
            'fecha_inicial'   => 'nullable|required_without:fecha_pago_inicial|date',
            'fecha_final'     => 'nullable|required_without:fecha_pago_inicial|date|after_or_equal:fecha_inicial',
            // Fecha de pago del recibo (@fechapago): opcional, ambas o ninguna.
            // Si se captura, tiene prioridad y se ignoran las fechas de emisión.
            'fecha_pago_inicial' => 'nullable|date|required_with:fecha_pago_final',
            'fecha_pago_final'   => 'nullable|date|required_with:fecha_pago_inicial|after_or_equal:fecha_pago_inicial',
            'tipo_nomina'     => 'nullable|in:O,E',
            'estado_sat'      => 'nullable|in:Vigente,Cancelado',
            'rfc_receptor'    => 'nullable|string|max:20',
            'nombre_receptor' => 'nullable|string|max:200',
            'departamento'    => 'nullable|string|max:200',
            'puesto'          => 'nullable|string|max:200',
            'tipo_percepcion'     => 'nullable|string|max:10',
            'concepto_percepcion' => 'nullable|string|max:200',
            'tipo_deduccion'      => 'nullable|string|max:10',
            'concepto_deduccion'  => 'nullable|string|max:200',
            'uuid'            => 'nullable|string|max:36',
        ], [
            'fecha_inicial.required_without' => 'Capture las fechas de emisión o bien las de fecha de pago.',
            'fecha_final.required_without'   => 'Capture las fechas de emisión o bien las de fecha de pago.',
        ]);
    }

    /** ¿La consulta se filtra por fecha de pago del recibo en vez de por fecha de emisión? */
    private function usaFechaPago(array $filtros): bool
    {
        return !empty($filtros['fecha_pago_inicial']) || !empty($filtros['fecha_pago_final']);
    }

    /**
     * Periodo vigente de la consulta, ya sea por emisión o por fecha de pago.
     *
     * @return array{inicial:string,final:string,tipo:string}
     */
    private function periodo(array $filtros): array
    {
        $usaPago = $this->usaFechaPago($filtros);

        return [
            'inicial' => (string) ($usaPago ? $filtros['fecha_pago_inicial'] : $filtros['fecha_inicial'] ?? ''),
            'final'   => (string) ($usaPago ? $filtros['fecha_pago_final']   : $filtros['fecha_final']   ?? ''),
            'tipo'    => $usaPago ? 'Fecha de Pago' : 'Emisión',
        ];
    }

    private function buildQuery(array $filtros)
    {
        $rfc = strtoupper(trim($filtros['rfc']));

        $condiciones = [
            'comprobante.cfdi:emisor.@rfc' => $rfc,
            '$or' => [
                ['comprobante.@tipodecomprobante' => 'N'],
                ['comprobante.cfdi:complemento.nomina12:nomina' => ['$exists' => true]],
                ['comprobante.cfdi:complemento.nomina:nomina'   => ['$exists' => true]],
            ],
        ];

        if ($this->usaFechaPago($filtros)) {
            // La @fechapago del complemento se guarda como fecha simple ("2026-01-15"),
            // sin hora, a diferencia de @fecha que sí la trae. Por eso el límite
            // inferior va sin "T00:00:00" (si no, "2026-01-15" quedaría fuera por
            // comparación de cadenas) y el superior con "T23:59:59", que cubre tanto
            // la fecha simple como cualquier variante con hora.
            $fpi = Carbon::parse($filtros['fecha_pago_inicial'])->format('Y-m-d');
            $fpf = Carbon::parse($filtros['fecha_pago_final'])->format('Y-m-d') . 'T23:59:59';

            // El recibo puede venir en nómina 1.2 o en la 1.1 (histórica).
            $condiciones['$and'] = [[
                '$or' => [
                    ['comprobante.cfdi:complemento.nomina12:nomina.@fechapago' => ['$gte' => $fpi, '$lte' => $fpf]],
                    ['comprobante.cfdi:complemento.nomina:nomina.@fechapago'   => ['$gte' => $fpi, '$lte' => $fpf]],
                ],
            ]];
        } else {
            $condiciones['comprobante.@fecha'] = [
                '$gte' => Carbon::parse($filtros['fecha_inicial'])->format('Y-m-d') . 'T00:00:00',
                '$lte' => Carbon::parse($filtros['fecha_final'])->format('Y-m-d') . 'T23:59:59',
            ];
        }

        $query = Emitida::whereRaw($condiciones);

        if (!empty($filtros['tipo_nomina'])) {
            $tn = $filtros['tipo_nomina'];
            $query->where(function ($q) use ($tn) {
                $q->where('comprobante.cfdi:complemento.nomina12:nomina.@tiponomina', $tn)
                  ->orWhere('comprobante.cfdi:complemento.nomina:nomina.@tiponomina', $tn);
            });
        }

        if (!empty($filtros['estado_sat'])) {
            $query->where('@estadosat', $filtros['estado_sat']);
        }

        if (!empty($filtros['rfc_receptor'])) {
            $query->where('comprobante.cfdi:receptor.@rfc', strtoupper(trim($filtros['rfc_receptor'])));
        }

        if (!empty($filtros['nombre_receptor'])) {
            $query->where('comprobante.cfdi:receptor.@nombre', 'like', '%' . $filtros['nombre_receptor'] . '%');
        }

        if (!empty($filtros['departamento'])) {
            $dep = $filtros['departamento'];
            $query->where(function ($q) use ($dep) {
                $q->where('comprobante.cfdi:complemento.nomina12:nomina.nomina12:receptor.@departamento', 'like', "%{$dep}%")
                  ->orWhere('comprobante.cfdi:complemento.nomina:nomina.nomina:receptor.@departamento', 'like', "%{$dep}%");
            });
        }

        if (!empty($filtros['puesto'])) {
            $puesto = $filtros['puesto'];
            $query->where(function ($q) use ($puesto) {
                $q->where('comprobante.cfdi:complemento.nomina12:nomina.nomina12:receptor.@puesto', 'like', "%{$puesto}%")
                  ->orWhere('comprobante.cfdi:complemento.nomina:nomina.nomina:receptor.@puesto', 'like', "%{$puesto}%");
            });
        }

        // Percepciones / deducciones: el nodo hijo puede ser un objeto o un arreglo;
        // la notación de punto de Mongo cubre ambos casos. Cada filtro se evalúa
        // por separado (tipo y concepto pueden coincidir en renglones distintos).
        $this->filtrarNodoNomina($query, 'percepciones', 'percepcion', '@tipopercepcion', $filtros['tipo_percepcion'] ?? null, $filtros['concepto_percepcion'] ?? null);
        $this->filtrarNodoNomina($query, 'deducciones', 'deduccion', '@tipodeduccion', $filtros['tipo_deduccion'] ?? null, $filtros['concepto_deduccion'] ?? null);

        if (!empty($filtros['uuid'])) {
            $query->where('_id', strtolower(trim($filtros['uuid'])));
        }

        return $query;
    }

    /**
     * Filtra por la clave SAT (@tipopercepcion / @tipodeduccion, coincidencia
     * exacta; "1" se normaliza a "001") y/o por el @concepto (parcial) de los
     * renglones de percepciones o deducciones, en nómina 1.2 y 1.1.
     */
    private function filtrarNodoNomina($query, string $grupo, string $nodo, string $campoTipo, ?string $tipo, ?string $concepto): void
    {
        $rutas = [
            "comprobante.cfdi:complemento.nomina12:nomina.nomina12:{$grupo}.nomina12:{$nodo}",
            "comprobante.cfdi:complemento.nomina:nomina.nomina:{$grupo}.nomina:{$nodo}",
        ];

        $tipo = trim((string) $tipo);
        if ($tipo !== '') {
            if (ctype_digit($tipo)) {
                $tipo = str_pad($tipo, 3, '0', STR_PAD_LEFT);
            }
            $query->where(function ($q) use ($rutas, $campoTipo, $tipo) {
                $q->where("{$rutas[0]}.{$campoTipo}", $tipo)
                  ->orWhere("{$rutas[1]}.{$campoTipo}", $tipo);
            });
        }

        $concepto = trim((string) $concepto);
        if ($concepto !== '') {
            $query->where(function ($q) use ($rutas, $concepto) {
                $q->where("{$rutas[0]}.@concepto", 'like', "%{$concepto}%")
                  ->orWhere("{$rutas[1]}.@concepto", 'like', "%{$concepto}%");
            });
        }
    }

    private function rfcPermitido(string $rfc): bool
    {
        return auth()->user()
            ->sucursales()
            ->with('empresa')
            ->get()
            ->filter(fn($s) => $s->empresa !== null)
            ->map(fn($s) => strtoupper($s->empresa->rfc))
            ->contains($rfc);
    }

    private function nombreEmpresaByRfc(string $rfc): string
    {
        $sucursal = auth()->user()
            ->sucursales()
            ->with('empresa')
            ->get()
            ->filter(fn($s) => $s->empresa !== null && strtoupper($s->empresa->rfc) === $rfc)
            ->first();

        return $sucursal?->empresa?->razonsocial ?? $rfc;
    }
}

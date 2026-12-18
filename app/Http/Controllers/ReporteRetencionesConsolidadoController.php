<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Carbon\Carbon;
use App\Services\RetencionesConsolidadoService;
use App\Exports\RetencionesConsolidadoExport;
use Maatwebsite\Excel\Facades\Excel;

class ReporteRetencionesConsolidadoController extends Controller
{
    public function __construct(private RetencionesConsolidadoService $service)
    {
        $this->middleware(['auth', 'active']);
        $this->middleware('permission:retenciones-consolidado');
    }

    // -----------------------------------------------------------------------
    // Formulario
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

        return view('retenciones-consolidado.report', compact('empresasDisponibles'));
    }

    // -----------------------------------------------------------------------
    // Dashboard consolidado
    // -----------------------------------------------------------------------

    public function viewDashboard(Request $request)
    {
        $validated = $request->validate([
            'rfc'           => 'required|string',
            'fecha_inicial' => 'required|date',
            'fecha_final'   => 'required|date|after_or_equal:fecha_inicial',
            'tipo_analisis' => 'required|in:emitidas,recibidas',
            // Filtros opcionales
            'solo_con_ret'  => 'nullable|boolean',
            'tipo_impuesto' => 'nullable|in:todos,isr,iva',
            'rfc_contraparte' => 'nullable|string|max:13',
            'fuente'        => 'nullable|in:todos,PUE,PPD',
        ]);

        $rfc          = strtoupper(trim($validated['rfc']));
        $fi           = Carbon::parse($validated['fecha_inicial'])->toDateString();
        $ff           = Carbon::parse($validated['fecha_final'])->toDateString();
        $tipo         = $validated['tipo_analisis'];

        $resultado = $this->service->consolidar($rfc, $fi, $ff, $tipo);

        // Aplicar filtros opcionales sobre las líneas ya calculadas
        $lineas = $this->aplicarFiltros($resultado['lineas'], $validated);

        // Recalcular resumen sobre el subconjunto filtrado
        $resumenFiltrado = $this->resumenRapido($lineas);

        $sucursales = auth()->user()->sucursales()->with('empresa')->get();
        $empresa = $sucursales
            ->filter(fn($s) => $s->empresa !== null && strtoupper($s->empresa->rfc) === $rfc)
            ->first()?->empresa;
        $nombreEmpresa = $empresa ? $empresa->razonsocial : $rfc;

        // Guardar datos en sesión para la exportación sin repetir la consulta
        session(['ret_consolidado_lineas'   => $resultado['lineas']]);
        session(['ret_consolidado_contraparte' => $resultado['contraparte']]);
        session(['ret_consolidado_meta'     => compact('rfc', 'fi', 'ff', 'tipo', 'nombreEmpresa')]);

        return view('retenciones-consolidado.dashboard', [
            'rfc'           => $rfc,
            'fi'            => $fi,
            'ff'            => $ff,
            'tipoAnalisis'  => $tipo,
            'nombreEmpresa' => $nombreEmpresa,
            'lineas'        => $lineas,
            'resumen'       => $resultado['resumen'],
            'resumenFiltrado' => $resumenFiltrado,
            'contraparte'   => $resultado['contraparte'],
            'alertas'       => $resultado['alertas'],
            'filtros'       => $validated,
        ]);
    }

    // -----------------------------------------------------------------------
    // Exportar a Excel
    // -----------------------------------------------------------------------

    public function exportarExcel(Request $request)
    {
        $request->validate([
            'rfc'           => 'required|string',
            'fecha_inicial' => 'required|date',
            'fecha_final'   => 'required|date|after_or_equal:fecha_inicial',
            'tipo_analisis' => 'required|in:emitidas,recibidas',
        ]);

        $rfc  = strtoupper(trim($request->rfc));
        $fi   = Carbon::parse($request->fecha_inicial)->toDateString();
        $ff   = Carbon::parse($request->fecha_final)->toDateString();
        $tipo = $request->tipo_analisis;

        // Reutilizar datos de sesión si disponibles y coinciden con el RFC/periodo actual
        $meta   = session('ret_consolidado_meta', []);
        $lineas = session('ret_consolidado_lineas', null);

        if (
            $lineas === null ||
            ($meta['rfc'] ?? '') !== $rfc ||
            ($meta['fi']  ?? '') !== $fi  ||
            ($meta['ff']  ?? '') !== $ff  ||
            ($meta['tipo'] ?? '') !== $tipo
        ) {
            $resultado = $this->service->consolidar($rfc, $fi, $ff, $tipo);
            $lineas     = $resultado['lineas'];
            $contraparte = $resultado['contraparte'];
        } else {
            $contraparte = session('ret_consolidado_contraparte', []);
        }

        $nombreEmpresa = $meta['nombreEmpresa'] ?? $rfc;
        $filename = 'retenciones_consolidado_' . $rfc . '_' . $fi . '_' . $ff . '.xlsx';

        return Excel::download(
            new RetencionesConsolidadoExport($lineas, $contraparte, $rfc, $fi, $ff, $nombreEmpresa),
            $filename
        );
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function aplicarFiltros(array $lineas, array $filtros): array
    {
        return array_values(array_filter($lineas, function ($l) use ($filtros) {
            // Solo con retención
            if (!empty($filtros['solo_con_ret'])) {
                if ($l['isrRet'] == 0 && $l['ivaRet'] == 0) return false;
            }
            // Tipo de impuesto
            $tipoImp = $filtros['tipo_impuesto'] ?? 'todos';
            if ($tipoImp === 'isr' && $l['isrRet'] == 0) return false;
            if ($tipoImp === 'iva' && $l['ivaRet'] == 0) return false;

            // RFC contraparte
            if (!empty($filtros['rfc_contraparte'])) {
                if (stripos($l['rfcContraparte'], $filtros['rfc_contraparte']) === false) return false;
            }
            // Fuente (PUE / PPD / todos)
            $fuente = $filtros['fuente'] ?? 'todos';
            if ($fuente === 'PUE' && $l['fuente'] !== 'PUE') return false;
            if ($fuente === 'PPD' && $l['fuente'] !== 'Complemento de Pago') return false;

            return true;
        }));
    }

    private function resumenRapido(array $lineas): array
    {
        $vigentes = array_filter($lineas, fn($l) => strtolower($l['estadoSat']) !== 'cancelado');
        return [
            'total'     => count($lineas),
            'vigentes'  => count($vigentes),
            'isrTotal'  => round(array_sum(array_column(array_values($vigentes), 'isrRet')), 2),
            'ivaTotal'  => round(array_sum(array_column(array_values($vigentes), 'ivaRet')), 2),
            'baseTotal' => round(array_sum(array_column(array_values($vigentes), 'baseGravable')), 2),
        ];
    }
}

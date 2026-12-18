<?php

namespace App\Http\Controllers;

use App\Exports\DeterminacionImpuestosExport;
use App\Exports\Sheets\DeterminacionResumenSheet;
use App\Jobs\GenerarDeterminacionDetalleJob;
use App\Jobs\GenerarDeterminacionJob;
use App\Models\DeterminacionImpuestoCalculo;
use App\Models\ReportExport;
use App\Services\DeterminacionImpuestosService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel;

class DeterminacionImpuestosController extends Controller
{
    public function __construct(
        private Excel $excel,
        private DeterminacionImpuestosService $servicio
    ) {
        $this->middleware('permission:determinacion-impuestos');
    }

    /** Vista principal: selección de RFC, ejercicio y mes. */
    public function showReport()
    {
        $sucursales = auth()->user()->sucursales()->with('empresa')->get();

        $empresasDisponibles = $sucursales
            ->filter(fn($s) => $s->empresa !== null)
            ->map(fn($s) => $s->empresa)
            ->unique('id')
            ->sortBy('razonsocial')
            ->values();

        return view('determinacion-impuestos.report', [
            'empresasDisponibles' => $empresasDisponibles,
            'ejercicioActual'     => (int) date('Y'),
            'mesActual'           => (int) date('n'),
        ]);
    }

    /**
     * Muestra el último cálculo completado (al instante). Si no hay, o se pidió
     * "Recalcular", encola una corrida nueva en segundo plano y muestra la vista
     * de "calculando" que sondea hasta terminar.
     */
    public function viewDashboard(Request $request)
    {
        [$rfc, $ejercicio, $mes, $forzar] = $this->parametros($request);

        // Recalcular: siempre una corrida nueva (queda en el histórico).
        if ($forzar) {
            return $this->vistaCalculando($this->nuevoCalculo($rfc, $ejercicio, $mes, true));
        }

        // Hay un cálculo completado → se muestra de inmediato.
        if ($completado = DeterminacionImpuestoCalculo::ultimoCompletado($rfc, $ejercicio, $mes)) {
            return $this->render($completado);
        }

        // En proceso → esperar esa corrida; si no hay (o la última falló) → encolar una nueva.
        $ultimo  = DeterminacionImpuestoCalculo::ultimo($rfc, $ejercicio, $mes);
        $calculo = ($ultimo && $ultimo->enProceso())
            ? $ultimo
            : $this->nuevoCalculo($rfc, $ejercicio, $mes, false);

        return $this->vistaCalculando($calculo);
    }

    /** Muestra un cálculo específico del histórico (por id). */
    public function verCalculo(DeterminacionImpuestoCalculo $calculo)
    {
        if (!$calculo->estaListo()) {
            return redirect()->route('determinacion-impuestos.report')
                ->with('error', 'Ese cálculo no está disponible (aún en proceso o con error).');
        }

        return $this->render($calculo);
    }

    /** Estado JSON de una corrida (para el sondeo de la vista "calculando"). */
    public function estado(Request $request)
    {
        $calculo = DeterminacionImpuestoCalculo::find((int) $request->query('calculo'));
        abort_unless($calculo !== null, 404);

        return response()->json([
            'status'  => $calculo->status,
            'listo'   => $calculo->estaListo(),
            'mensaje' => $calculo->mensaje,
        ]);
    }

    /** Descarga el Excel del último cálculo completado (sin recomputar). */
    public function generateExcel(Request $request)
    {
        [$rfc, $ejercicio, $mes] = $this->parametros($request);

        // Si se indica una corrida específica (viendo un cálculo del histórico), se
        // exporta esa; si no, el último completado.
        $calculo = null;
        if ($id = (int) $request->input('calculo')) {
            $calculo = DeterminacionImpuestoCalculo::find($id);
            if ($calculo && !$calculo->estaListo()) {
                $calculo = null;
            }
        }
        $calculo ??= DeterminacionImpuestoCalculo::ultimoCompletado($rfc, $ejercicio, $mes);

        if (!$calculo || !($datos = $calculo->datos())) {
            return back()->with('error', 'La determinación aún no está calculada. Ábrela en el dashboard para generarla y vuelve a exportar.');
        }

        $filename = 'Determinacion de Impuestos - ' . $rfc
                  . ' - ' . $ejercicio . '-' . str_pad((string) $mes, 2, '0', STR_PAD_LEFT) . '.xlsx';

        return $this->excel->download(
            new DeterminacionImpuestosExport($datos, $this->nombreMes($mes), DeterminacionResumenSheet::encabezado(
                $this->razonSocial($rfc), auth()->user(), $calculo, now()
            )),
            $filename
        );
    }

    /**
     * PDF horizontal del dashboard como evidencia de auditoría: congela los datos
     * del cálculo y sella quién lo generó, la empresa, el periodo, cuándo se
     * calculó y cuándo se generó el PDF.
     */
    public function generarPdf(Request $request)
    {
        [$rfc, $ejercicio, $mes] = $this->parametros($request);

        $calculo = null;
        if ($id = (int) $request->input('calculo')) {
            $calculo = DeterminacionImpuestoCalculo::find($id);
            if ($calculo && !$calculo->estaListo()) {
                $calculo = null;
            }
        }
        $calculo ??= DeterminacionImpuestoCalculo::ultimoCompletado($rfc, $ejercicio, $mes);

        if (!$calculo || !($datos = $calculo->datos())) {
            return back()->with('error', 'La determinación aún no está calculada. Ábrela en el dashboard para generarla y vuelve a exportar.');
        }

        $pdf = Pdf::loadView('determinacion-impuestos.pdf', array_merge($datos, [
            'nombreMes'   => $this->nombreMes($mes),
            'razonsocial' => $this->razonSocial($rfc),
            'calculo'     => $calculo,
            'usuario'     => auth()->user(),
            'generadoEn'  => now(),
        ]))->setPaper('letter', 'landscape');

        $filename = 'Determinacion de Impuestos - ' . $rfc
                  . ' - ' . $ejercicio . '-' . str_pad((string) $mes, 2, '0', STR_PAD_LEFT) . '.pdf';

        return $pdf->download($filename);
    }

    /** Fuerza el recálculo del mes consultado (nueva corrida en el histórico). */
    public function recalcular(Request $request)
    {
        $request->merge(['forzar' => 1]);
        return $this->viewDashboard($request);
    }

    /** Crea una corrida (registro del histórico) y la encola. */
    private function nuevoCalculo(string $rfc, int $ejercicio, int $mes, bool $forzar): DeterminacionImpuestoCalculo
    {
        $calculo = DeterminacionImpuestoCalculo::create([
            'rfc'       => $rfc,
            'ejercicio' => $ejercicio,
            'mes'       => $mes,
            'status'    => 'pending',
            'user_id'   => auth()->id(),
        ]);

        GenerarDeterminacionJob::dispatch($calculo->id, $forzar);

        return $calculo;
    }

    /** Renderiza el dashboard a partir de una corrida completada. */
    private function render(DeterminacionImpuestoCalculo $calculo)
    {
        $datos = $calculo->datos();
        if (!$datos) {
            // Payload ilegible: recalcular.
            return $this->vistaCalculando(
                $this->nuevoCalculo($calculo->rfc, $calculo->ejercicio, $calculo->mes, true)
            );
        }

        $ultimo = DeterminacionImpuestoCalculo::ultimoCompletado($calculo->rfc, $calculo->ejercicio, $calculo->mes);

        return view('determinacion-impuestos.dashboard', array_merge($datos, [
            'nombreMes'   => $this->nombreMes($calculo->mes),
            'razonsocial' => $this->razonSocial($calculo->rfc),
            'calculo'   => $calculo,
            'historial' => $this->historial($calculo->rfc, $calculo->ejercicio, $calculo->mes),
            'esUltimo'  => $ultimo !== null && $ultimo->id === $calculo->id,
            'ultimoId'  => $ultimo?->id,
        ]));
    }

    /** Vista intermedia que sondea hasta que la corrida termina. */
    private function vistaCalculando(DeterminacionImpuestoCalculo $calculo)
    {
        return view('determinacion-impuestos.calculando', [
            'calculo'   => $calculo,
            'rfc'       => $calculo->rfc,
            'ejercicio' => $calculo->ejercicio,
            'mes'       => $calculo->mes,
            'nombreMes' => $this->nombreMes($calculo->mes),
        ]);
    }

    /** Últimas corridas (histórico) del RFC/ejercicio/mes. */
    private function historial(string $rfc, int $ejercicio, int $mes)
    {
        return DeterminacionImpuestoCalculo::where(compact('rfc', 'ejercicio', 'mes'))
            ->with('user')->latest('id')->limit(10)->get();
    }

    /**
     * Encola un reporte de detalle (una hoja por tab con sus documentos) en
     * "Mis Reportes", para auditar que se consideró el 100% de la información.
     */
    public function enviarDetalle(Request $request)
    {
        [$rfc, $ejercicio, $mes] = $this->parametros($request);

        $inicio = Carbon::create($ejercicio, $mes, 1)->startOfMonth();

        $report = ReportExport::create([
            'user_id'       => auth()->id(),
            'tipo'          => 'determinacion',
            'rfc'           => $rfc,
            'razon_social'  => $this->razonSocial($rfc),
            'fecha_inicial' => $inicio->toDateString(),
            'fecha_final'   => $inicio->copy()->endOfMonth()->toDateString(),
            'filtros'       => ['ejercicio' => $ejercicio, 'mes' => $mes],
            'status'        => 'pending',
        ]);

        GenerarDeterminacionDetalleJob::dispatch($report->id);

        return redirect()->route('reportes.index')->with('reporte_encolado',
            'El detalle de documentos de ' . $this->nombreMes($mes) . " {$ejercicio} se está generando en segundo plano. "
            . 'Aparecerá aquí con su enlace de descarga al terminar.');
    }

    /** Razón social de la empresa (de las sucursales del usuario) para etiquetar el reporte. */
    private function razonSocial(string $rfc): ?string
    {
        return optional(
            auth()->user()->sucursales()->with('empresa')->get()
                ->pluck('empresa')->filter()->firstWhere('rfc', $rfc)
        )->razonsocial;
    }

    private function parametros(Request $request): array
    {
        $request->validate([
            'rfc'       => 'required|string',
            'ejercicio' => 'required|integer|min:2000|max:2100',
            'mes'       => 'required|integer|min:1|max:12',
        ]);

        return [
            strtoupper($request->rfc),
            (int) $request->ejercicio,
            (int) $request->mes,
            (bool) $request->boolean('forzar'),
        ];
    }

    private function nombreMes(int $mes): string
    {
        $meses = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
                  'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
        return $meses[$mes] ?? (string) $mes;
    }
}

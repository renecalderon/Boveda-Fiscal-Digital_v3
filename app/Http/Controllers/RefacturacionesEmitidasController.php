<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel;
use App\Helpers\RefacturacionHelper;
use App\Exports\RefacturacionesEmitidasExport;

class RefacturacionesEmitidasController extends Controller
{
    public function __construct(private Excel $excel)
    {
        $this->middleware('permission:refacturaciones-emitidas');
    }

    public function showReport()
    {
        $sucursales = auth()->user()->sucursales()->with('empresa')->get();

        $empresasDisponibles = $sucursales
            ->filter(fn($s) => $s->empresa !== null)
            ->map(fn($s) => $s->empresa)
            ->unique('id')
            ->sortBy('razonsocial')
            ->values();

        return view('refacturaciones-emitidas.report', compact('empresasDisponibles'));
    }

    public function viewDashboard(Request $request)
    {
        set_time_limit(300);
        ini_set('memory_limit', '512M');

        $this->validateFiltros($request);

        $refacturaciones = RefacturacionHelper::analizar(
            $request->rfc, $request->fecha_inicial, $request->fecha_final
        );

        return view('refacturaciones-emitidas.dashboard', [
            'rfc'             => $request->rfc,
            'fecha_inicial'   => $request->fecha_inicial,
            'fecha_final'     => $request->fecha_final,
            'refacturaciones' => $refacturaciones,
        ]);
    }

    public function generateExcel(Request $request)
    {
        set_time_limit(300);
        ini_set('memory_limit', '512M');

        $this->validateFiltros($request);

        $refacturaciones = RefacturacionHelper::analizar(
            $request->rfc, $request->fecha_inicial, $request->fecha_final
        );

        $filename = 'Refacturaciones - ' . $request->rfc
                  . ' - ' . $request->fecha_inicial
                  . ' al ' . $request->fecha_final . '.xlsx';

        return $this->excel->download(
            new RefacturacionesEmitidasExport(
                $refacturaciones, $request->rfc, $request->fecha_inicial, $request->fecha_final
            ),
            $filename
        );
    }

    private function validateFiltros(Request $request): void
    {
        $request->validate([
            'rfc'           => 'required|string',
            'fecha_inicial' => 'required|date',
            'fecha_final'   => 'required|date|after_or_equal:fecha_inicial',
        ]);
    }
}

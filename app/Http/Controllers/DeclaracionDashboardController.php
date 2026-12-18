<?php

namespace App\Http\Controllers;

use App\Services\Declaraciones\DeclaracionesAnalysisService;
use App\Services\Declaraciones\EmpresaAccesoService;
use Illuminate\Http\Request;

class DeclaracionDashboardController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:declaraciones-sat-ver');
    }

    public function dashboard(Request $request, EmpresaAccesoService $acceso, DeclaracionesAnalysisService $analisis)
    {
        $filtros = $request->validate([
            'empresa_id' => 'nullable|integer',
            'ejercicio' => 'nullable|integer|min:1900|max:9999',
            'periodo' => 'nullable|integer|between:1,12',
            'tipo_declaracion' => 'nullable|string|max:50',
            'impuesto' => 'nullable|in:ISR,IVA,RETENCIONES,OTROS',
            'estado_extraccion' => 'nullable|string|max:40',
            'estado_pago' => 'nullable|string|max:40',
        ]);

        return view('declaraciones.dashboard', [
            'empresas' => $acceso->empresas($request->user()),
            'datos' => $analisis->dashboard($request->user(), $filtros),
            'filtros' => $filtros,
        ]);
    }

    public function matriz(Request $request, EmpresaAccesoService $acceso, DeclaracionesAnalysisService $analisis)
    {
        $filtros = $request->validate([
            'empresa_id' => 'nullable|integer',
            'ejercicio' => 'nullable|integer|min:1900|max:9999',
        ]);
        $ejercicio = (int) ($filtros['ejercicio'] ?? now()->year);
        $empresaId = isset($filtros['empresa_id']) ? (int) $filtros['empresa_id'] : null;

        return view('declaraciones.matriz', [
            'empresas' => $acceso->empresas($request->user()),
            'resultado' => $analisis->matrizDocumental($request->user(), $ejercicio, $empresaId),
            'filtros' => ['empresa_id' => $empresaId, 'ejercicio' => $ejercicio],
        ]);
    }

    public function analisis(Request $request, EmpresaAccesoService $acceso, DeclaracionesAnalysisService $analisis)
    {
        $datos = $request->validate([
            'empresa_id' => 'nullable|integer',
            'ejercicio' => 'nullable|integer|min:1900|max:9999',
        ]);
        $resultado = !empty($datos['empresa_id']) && !empty($datos['ejercicio'])
            ? $analisis->analisisEmpresa($request->user(), (int) $datos['empresa_id'], (int) $datos['ejercicio'])
            : null;

        return view('declaraciones.analisis', [
            'empresas' => $acceso->empresas($request->user()),
            'resultado' => $resultado,
            'filtros' => $datos,
        ]);
    }

    public function comparativos(Request $request, EmpresaAccesoService $acceso, DeclaracionesAnalysisService $analisis)
    {
        $datos = $request->validate([
            'empresa_id' => 'nullable|integer',
            'periodos' => 'nullable|array|min:2|max:4',
            'periodos.*' => 'regex:/^\d{4}-(0[1-9]|1[0-2])$/|distinct',
        ]);
        $periodos = array_values($datos['periodos'] ?? []);
        $resultado = !empty($datos['empresa_id']) && count($periodos) >= 2
            ? $analisis->comparar($request->user(), (int) $datos['empresa_id'], $periodos)
            : null;

        return view('declaraciones.comparativos', [
            'empresas' => $acceso->empresas($request->user()),
            'resultado' => $resultado,
            'filtros' => $datos,
            'periodos' => $periodos,
        ]);
    }

    public function consulta(Request $request, EmpresaAccesoService $acceso, DeclaracionesAnalysisService $analisis)
    {
        $datos = $request->validate([
            'empresa_id' => 'nullable|integer',
            'ejercicio' => 'nullable|integer|min:1900|max:9999',
            'consulta' => 'nullable|in:isr_ejercicio,iva_trimestre,complementarias,ingresos_nominales,saldos_favor,pagos_pendientes',
            'trimestre' => 'required_if:consulta,iva_trimestre|nullable|integer|between:1,4',
        ]);

        return view('declaraciones.consulta', [
            'empresas' => $acceso->empresas($request->user()),
            'resultado' => !empty($datos['empresa_id']) && !empty($datos['consulta'])
                ? $analisis->consultaHistorica($request->user(), $datos)
                : null,
            'filtros' => $datos,
        ]);
    }
}

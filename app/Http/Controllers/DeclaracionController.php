<?php

namespace App\Http\Controllers;

use App\Exports\DeclaracionesSatExport;
use App\Models\Declaracion;
use App\Models\Empresa;
use App\Services\Declaraciones\DeclaracionesReviewService;
use App\Services\Declaraciones\DeclaracionesService;
use App\Services\Declaraciones\EmpresaAccesoService;
use App\Services\Declaraciones\MontoFiscal;
use Illuminate\Http\Request;

class DeclaracionController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:declaraciones-sat-ver');
    }

    public function index(EmpresaAccesoService $acceso)
    {
        return view('declaraciones.index', [
            'empresas' => $acceso->empresas(request()->user()),
        ]);
    }

    public function datos(Request $request, DeclaracionesService $declaraciones)
    {
        $request->validate([
            'draw' => 'nullable|integer|min:0',
            'start' => 'nullable|integer|min:0',
            'length' => 'nullable|integer|min:1|max:100',
            'empresa_id' => 'nullable|integer',
            'ejercicio' => 'nullable|integer|min:1900|max:9999',
            'periodo' => 'nullable|integer|between:1,12',
            'tipo_declaracion' => 'nullable|in:' . implode(',', array_keys(config('declaraciones.tipos_declaracion'))),
            'tipo_presentacion' => 'nullable|in:' . implode(',', array_keys(config('declaraciones.tipos_presentacion'))),
            'estado_extraccion' => 'nullable|string|max:40',
            'estado_pago' => 'nullable|string|max:40',
        ]);

        $query = $declaraciones->consultaParaUsuario($request->user(), $request->only([
            'empresa_id',
            'ejercicio',
            'periodo',
            'tipo_declaracion',
            'tipo_presentacion',
            'estado_extraccion',
            'estado_pago',
        ]));
        $recordsTotal = (clone $query)->count();

        $declaraciones->buscar($query, $request->input('search.value'));
        $recordsFiltered = (clone $query)->count();

        $columnas = [
            0 => 'rfc',
            1 => 'ejercicio',
            2 => 'periodo',
            3 => 'tipo_declaracion',
            4 => 'tipo_presentacion',
            5 => 'fecha_presentacion',
            6 => 'numero_operacion',
            8 => 'totales.total_cargo',
            9 => 'totales.total_pagar',
            10 => 'estado_pago',
            11 => 'estado_extraccion',
        ];
        $ordenColumna = (int) $request->input('order.0.column', 5);
        $campoOrden = $columnas[$ordenColumna] ?? 'fecha_presentacion';
        $direccion = $request->input('order.0.dir') === 'asc' ? 'asc' : 'desc';

        $registros = $query->orderBy($campoOrden, $direccion)
            ->skip((int) $request->input('start', 0))
            ->take((int) $request->input('length', 25))
            ->get();

        $empresas = Empresa::whereIn('id', $registros->pluck('empresa_id')->filter()->unique()->values())
            ->get(['id', 'razonsocial'])
            ->keyBy('id');
        $conteos = \App\Models\DeclaracionDocumento::whereIn('declaracion_id', $registros->modelKeys())
            ->get(['declaracion_id'])
            ->groupBy('declaracion_id')
            ->map->count();

        return response()->json([
            'draw' => (int) $request->input('draw', 0),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $registros->map(function (Declaracion $declaracion) use ($empresas, $conteos) {
                return [
                    'empresa' => $empresas[$declaracion->empresa_id]->razonsocial ?? '',
                    'rfc' => $declaracion->rfc,
                    'ejercicio' => $declaracion->ejercicio,
                    'periodo' => $declaracion->periodo,
                    'tipo_declaracion' => config("declaraciones.tipos_declaracion.{$declaracion->tipo_declaracion}", $declaracion->tipo_declaracion),
                    'tipo_presentacion' => config("declaraciones.tipos_presentacion.{$declaracion->tipo_presentacion}", $declaracion->tipo_presentacion),
                    'fecha_presentacion' => $declaracion->fecha_presentacion?->format('d/m/Y H:i') ?: 'No identificada',
                    'numero_operacion' => $declaracion->numero_operacion ?: 'Pendiente de extracción',
                    'impuestos' => collect($declaracion->impuestos ?? [])->pluck('nombre')->filter()->implode(', '),
                    'total_cargo' => MontoFiscal::formatear($declaracion->totales['total_cargo'] ?? null),
                    'total_pagar' => MontoFiscal::formatear($declaracion->totales['total_pagar'] ?? null),
                    'estado_pago' => $declaracion->estado_pago,
                    'estado_extraccion' => $declaracion->estado_extraccion,
                    'documentos' => $conteos[$declaracion->id] ?? 0,
                    'url' => route('declaraciones-sat.show', $declaracion),
                ];
            })->values(),
        ]);
    }

    public function exportar(Request $request, DeclaracionesService $declaraciones)
    {
        abort_unless($request->user()->can('declaraciones-sat-exportar'), 403);
        $filtros = $request->validate([
            'empresa_id' => 'nullable|integer',
            'ejercicio' => 'nullable|integer|min:1900|max:9999',
            'periodo' => 'nullable|integer|between:1,12',
            'tipo_declaracion' => 'nullable|string|max:50',
            'tipo_presentacion' => 'nullable|string|max:40',
            'estado_extraccion' => 'nullable|string|max:40',
            'estado_pago' => 'nullable|string|max:40',
        ]);
        $registros = $declaraciones->consultaParaUsuario($request->user(), $filtros)->orderBy('ejercicio')->orderBy('periodo')->get();
        $empresas = Empresa::whereIn('id', $registros->pluck('empresa_id')->unique())->get()->keyBy('id');

        return \Maatwebsite\Excel\Facades\Excel::download(
            new DeclaracionesSatExport($registros, $empresas),
            'declaraciones-sat-' . now()->format('Ymd-His') . '.xlsx'
        );
    }

    public function corregirConcepto(Request $request, Declaracion $declaracion, int $indice, DeclaracionesReviewService $revision)
    {
        $this->authorize('update', $declaracion);
        $datos = $request->validate([
            'valor_normalizado' => ['required', 'regex:/^-?\d+(?:\.\d+)?$/'],
            'observacion' => 'required|string|min:5|max:1000',
        ]);

        try {
            $revision->corregirConcepto($request->user(), $declaracion, $indice, $datos);
        } catch (\InvalidArgumentException $e) {
            throw \Illuminate\Validation\ValidationException::withMessages(['concepto' => $e->getMessage()]);
        }

        return back()->with('success', 'Concepto corregido; el valor original y el historial se conservaron.');
    }

    public function validar(Request $request, Declaracion $declaracion, DeclaracionesReviewService $revision)
    {
        $this->authorize('validate', $declaracion);

        try {
            $revision->validar($request->user(), $declaracion);
        } catch (\InvalidArgumentException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return back()->with('success', 'Declaración validada manualmente.');
    }

    public function show(Declaracion $declaracion)
    {
        $this->authorize('view', $declaracion);
        $declaracion->setRelation('empresa', Empresa::find($declaracion->empresa_id));

        return view('declaraciones.show', [
            'declaracion' => $declaracion,
            'documentos' => $declaracion->documentos()->orderBy('created_at')->get(),
            'historial' => $declaracion->historial()->latest('fecha')->limit(50)->get(),
        ]);
    }
}

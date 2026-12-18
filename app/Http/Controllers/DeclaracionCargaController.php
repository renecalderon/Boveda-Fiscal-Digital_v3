<?php

namespace App\Http\Controllers;

use App\Models\Declaracion;
use App\Services\Declaraciones\DeclaracionesDocumentService;
use App\Services\Declaraciones\EmpresaAccesoService;
use Illuminate\Http\Request;

class DeclaracionCargaController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:declaraciones-sat-cargar');
    }

    public function create(EmpresaAccesoService $acceso)
    {
        return view('declaraciones.create', [
            'empresas' => $acceso->empresas(request()->user()),
        ]);
    }

    public function store(Request $request, DeclaracionesDocumentService $documentos)
    {
        $this->authorize('create', Declaracion::class);
        $maximo = (int) config('declaraciones.max_pdf_kb', 20480);

        $datos = $request->validate([
            'empresa_id' => 'required|integer|min:1',
            'ejercicio' => 'required|integer|min:1900|max:9999',
            'periodo' => 'required|integer|between:1,12',
            'tipo_declaracion' => 'required|in:' . implode(',', array_keys(config('declaraciones.tipos_declaracion'))),
            'tipo_presentacion' => 'required|in:' . implode(',', array_keys(config('declaraciones.tipos_presentacion'))),
            'observaciones' => 'nullable|string|max:5000',
            'documentos' => 'required|array|min:1|max:20',
            'documentos.*' => "required|file|mimes:pdf|max:{$maximo}",
            'tipos_documento' => 'required|array|min:1|max:20',
            'tipos_documento.*' => 'required|in:' . implode(',', array_keys(config('declaraciones.tipos_documento'))),
        ]);

        if (count($datos['documentos']) !== count($datos['tipos_documento'])) {
            return back()->withInput()->withErrors([
                'tipos_documento' => 'Seleccione el tipo de cada documento cargado.',
            ]);
        }

        $resultado = $documentos->cargarManual(
            $request->user(),
            $datos,
            $datos['documentos'],
            $datos['tipos_documento']
        );

        return redirect()
            ->route('declaraciones-sat.show', $resultado['declaracion'])
            ->with('success', sprintf('%d documento(s) almacenado(s). La extracción quedó pendiente de procesamiento.', count($resultado['documentos'])))
            ->with('warning', implode(' ', $resultado['advertencias']));
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\SerieTipo;
use Illuminate\Http\Request;

class SerieTipoController extends Controller
{
    function __construct()
    {
        $this->middleware('permission:serie-tipo-list|serie-tipo-create|serie-tipo-edit|serie-tipo-delete', ['only' => ['index']]);
        $this->middleware('permission:serie-tipo-create', ['only' => ['store']]);
        $this->middleware('permission:serie-tipo-edit', ['only' => ['update']]);
        $this->middleware('permission:serie-tipo-delete', ['only' => ['destroy']]);
    }

    public function index()
    {
        $data = SerieTipo::orderBy('nombre')->paginate(15);
        return view('serie-tipos.index', compact('data'));
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);
        SerieTipo::create($datos);

        return redirect()->route('serie-tipos.index')
            ->with('success', 'Tipo de serie creado con éxito.');
    }

    public function update(Request $request, $id)
    {
        $tipo = SerieTipo::findOrFail($id);
        $tipo->update($this->validar($request, $tipo->id));

        return redirect()->route('serie-tipos.index')
            ->with('success', 'Tipo de serie actualizado.');
    }

    public function destroy($id)
    {
        $tipo = SerieTipo::findOrFail($id);
        if ($tipo->series()->exists()) {
            return redirect()->route('serie-tipos.index')
                ->with('error', 'No se puede eliminar: hay series que usan este tipo.');
        }
        $tipo->delete();

        return redirect()->route('serie-tipos.index')
            ->with('success', 'Tipo de serie eliminado!');
    }

    private function validar(Request $request, $ignoreId = null): array
    {
        $unique = 'unique:serie_tipos,nombre' . ($ignoreId ? ',' . $ignoreId : '');
        $request->validate([
            'nombre'      => "required|string|max:100|$unique",
            'descripcion' => 'nullable|string|max:255',
        ]);

        return [
            'nombre'       => $request->input('nombre'),
            'aplica_isan'  => $request->boolean('aplica_isan'),
            'es_seminuevo' => $request->boolean('es_seminuevo'),
            'descripcion'  => $request->input('descripcion'),
        ];
    }
}

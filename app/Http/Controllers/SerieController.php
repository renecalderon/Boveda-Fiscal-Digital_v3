<?php

namespace App\Http\Controllers;

use App\Models\Serie;
use App\Models\SerieTipo;
use App\Models\Sucursal;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SerieController extends Controller
{
    function __construct()
    {
        $this->middleware('permission:serie-list|serie-create|serie-edit|serie-delete', ['only' => ['index']]);
        $this->middleware('permission:serie-create', ['only' => ['store']]);
        $this->middleware('permission:serie-edit', ['only' => ['update']]);
        $this->middleware('permission:serie-delete', ['only' => ['destroy']]);
    }

    public function index(Request $request)
    {
        $query = Serie::with(['tipo', 'sucursal.empresa'])
            ->join('sucursales', 'series.sucursal_id', '=', 'sucursales.id')
            ->orderBy('sucursales.nombre')
            ->orderBy('series.serie')
            ->select('series.*');

        if ($request->filled('q')) {
            $q = $request->q;
            $query->where(function ($sub) use ($q) {
                $sub->where('series.serie', 'like', "%$q%")
                    ->orWhere('sucursales.nombre', 'like', "%$q%");
            });
        }

        $data = $query->paginate(15)->withQueryString();
        return view('series.index', array_merge(compact('data'), $this->catalogos()));
    }

    public function store(Request $request)
    {
        Serie::create($this->validar($request));

        return redirect()->route('series.index')
            ->with('success', 'Serie creada con éxito.');
    }

    public function update(Request $request, $id)
    {
        $serie = Serie::findOrFail($id);
        $serie->update($this->validar($request, $serie->id));

        return redirect()->route('series.index')
            ->with('success', 'Serie actualizada.');
    }

    public function destroy($id)
    {
        Serie::findOrFail($id)->delete();

        return redirect()->route('series.index')
            ->with('success', 'Serie eliminada!');
    }

    /** Catálogos para los dropdowns del formulario. */
    private function catalogos(): array
    {
        return [
            'sucursales' => Sucursal::with('empresa')->orderBy('nombre')->get(),
            'tipos'      => SerieTipo::orderBy('nombre')->get(),
        ];
    }

    private function validar(Request $request, $ignoreId = null): array
    {
        $request->validate([
            'serie'         => 'required|string|max:50',
            'serie_tipo_id' => 'required|exists:serie_tipos,id',
            'sucursal_id'   => 'required|exists:sucursales,id',
            'descripcion'   => 'nullable|string|max:255',
        ]);

        // La serie no debe repetirse entre sucursales de la misma empresa (el
        // cruce por RFC en la determinación debe ser inequívoco).
        $sucursal = Sucursal::findOrFail($request->input('sucursal_id'));
        $repetida = Serie::where('serie', $request->input('serie'))
            ->whereHas('sucursal', fn($q) => $q->where('empresa_id', $sucursal->empresa_id))
            ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($repetida) {
            throw ValidationException::withMessages([
                'serie' => 'Esa serie ya existe en la misma empresa (otra sucursal). Debe ser única por empresa.',
            ]);
        }

        return $request->only(['serie', 'serie_tipo_id', 'sucursal_id', 'descripcion']);
    }
}

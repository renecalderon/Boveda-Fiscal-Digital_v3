<?php

namespace App\Http\Controllers;

use App\Models\Empresa;
use App\Models\Marca;
use App\Models\Sucursal;
use Illuminate\Http\Request;

class SucursalController extends Controller
{
    function __construct()
    {
        $this->middleware('permission:sucursal-list|sucursal-create|sucursal-edit|sucursal-delete', ['only' => ['index','store']]);
        $this->middleware('permission:sucursal-create', ['only' => ['create','store']]);
        $this->middleware('permission:sucursal-edit', ['only' => ['edit','update']]);
        $this->middleware('permission:sucursal-delete', ['only' => ['destroy']]);
    }

    public function index(Request $request)
    {
        $query = Sucursal::orderBy('id','ASC');
        if ($request->filled('q')) {
            $q = $request->q;
            $query->where(function ($sub) use ($q) {
                $sub->where('nombre', 'like', '%' . $q . '%')
                    ->orWhereHas('empresa', function ($empresa) use ($q) {
                        $empresa->where('razonsocial', 'like', '%' . $q . '%')
                                ->orWhere('rfc', 'like', '%' . $q . '%');
                    });
            });
        }
        $data = $query->paginate(10)->withQueryString();
        return view('sucursales.index', compact('data'));
    }

    public function create()
    {
        //
    }

    public function store(Request $request)
    {
        $this->validate($request, [
            'nombre' => 'required|unique:sucursales,nombre',
            'direccion' => 'required',
            'pagina' => 'required',
            'telefono' => 'required',
            'empresa_id' => 'required|exists:empresas,id',
            'marca_id' => 'required|exists:marcas,id',
        ]);
        
        $createData = $request->only(['nombre', 'direccion', 'pagina', 'telefono', 'empresa_id', 'marca_id']);

        $sucursal = Sucursal::create($createData);

        if ($request->ajax()) {
            return response()->json(['success' => true, 'sucursal' => $sucursal]);
        }

        return redirect()->route('sucursales.index')->with('success', 'Sucursal creada correctamente.');
    }

    public function show($id)
    {
        //
    }

    public function edit($id)
    {
        //
    }

    public function update(Request $request, $id)
    {
        $sucursal = Sucursal::findOrFail($id);

        $this->validate($request, [
            'nombre' => 'required|unique:sucursales,nombre,' . $sucursal->id,
            'direccion' => 'required',
            'pagina' => 'required',
            'telefono' => 'required',
            'empresa_id' => 'required|exists:empresas,id',
            'marca_id' => 'required|exists:marcas,id',
        ]);

        $updateData = $request->only(['nombre', 'direccion', 'pagina', 'telefono', 'empresa_id', 'marca_id']);

        $sucursal->update($updateData);

        if ($request->ajax()) {
            return response()->json(['success' => true, 'sucursal' => $sucursal]);
        }

        return redirect()->route('sucursales.index')->with('success', 'Sucursal actualizada correctamente.');
    }

    public function destroy($id)
    {
        Sucursal::find($id)->delete();

        return redirect()->route('sucursales.index')
            ->with('success', 'Sucursal eliminada!');
    }
}

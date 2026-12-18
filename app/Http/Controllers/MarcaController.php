<?php

namespace App\Http\Controllers;

use App\Models\Marca;
use Illuminate\Http\Request;

class MarcaController extends Controller
{
    function __construct()
    {
        $this->middleware('permission:marca-list|marca-create|marca-edit|marca-delete', ['only' => ['index','store']]);
        $this->middleware('permission:marca-create', ['only' => ['create','store']]);
        $this->middleware('permission:marca-edit', ['only' => ['edit','update']]);
        $this->middleware('permission:marca-delete', ['only' => ['destroy']]);
    }

    public function index()
    {
        $data = Marca::orderBy('id','ASC')->paginate(10);
        return view('marcas.index', compact('data'));
    }

    public function create()
    {
        return view('marcas.create');
    }

    public function store(Request $request)
    {
        $this->validate($request, [
            'prefijo' => 'required|size:2|unique:marcas,prefijo',
            'marca' => 'required|unique:marcas,marca',
        ]);

        Marca::create($request->all());

        return redirect()->route('marcas.index')
            ->with('success', 'Marca creada con exito.');
    }

    public function edit($id)
    {
        $marca = Marca::find($id);

        return view('marcas.edit', compact('marca'));
    }

    public function update(Request $request, $id)
    {
        $this->validate($request, [
            'prefijo' => 'required|size:2',
            'marca' => 'required'
        ]);

        $marca = Marca::find($id);
        $marca->prefijo = $request->input('prefijo');
        $marca->marca = $request->input('marca');
        $marca->save();

        return redirect()->route('marcas.index')
            ->with('success', 'Marca actualizada.');
    }

    public function destroy($id)
    {
        Marca::find($id)->delete();

        return redirect()->route('marcas.index')
            ->with('success', 'Marca eliminada!');
    }
}

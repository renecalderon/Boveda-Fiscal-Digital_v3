<?php

namespace App\Http\Controllers;

use App\Models\Uma;
use Illuminate\Http\Request;

class UmaController extends Controller
{
    function __construct()
    {
        $this->middleware('permission:uma-list|uma-create|uma-edit|uma-delete', ['only' => ['index']]);
        $this->middleware('permission:uma-create', ['only' => ['store']]);
        $this->middleware('permission:uma-edit', ['only' => ['update']]);
        $this->middleware('permission:uma-delete', ['only' => ['destroy']]);
    }

    public function index()
    {
        $data = Uma::orderBy('anio', 'DESC')->paginate(15);
        return view('umas.index', compact('data'));
    }

    public function store(Request $request)
    {
        $this->validate($request, [
            'anio'          => 'required|integer|digits:4|unique:umas,anio',
            'uma'           => 'required|numeric|min:0',
            'fecha_inicio'  => 'required|date',
            'fecha_fin'     => 'required|date|after_or_equal:fecha_inicio',
            'identificable' => 'required|numeric|min:0',
            'reportable'    => 'required|numeric|min:0',
        ]);

        Uma::create($request->all());

        return redirect()->route('umas.index')
            ->with('success', 'UMA creada con éxito.');
    }

    public function update(Request $request, $id)
    {
        $this->validate($request, [
            'anio'          => 'required|integer|digits:4|unique:umas,anio,' . $id,
            'uma'           => 'required|numeric|min:0',
            'fecha_inicio'  => 'required|date',
            'fecha_fin'     => 'required|date|after_or_equal:fecha_inicio',
            'identificable' => 'required|numeric|min:0',
            'reportable'    => 'required|numeric|min:0',
        ]);

        $uma = Uma::findOrFail($id);
        $uma->update($request->all());

        return redirect()->route('umas.index')
            ->with('success', 'UMA actualizada.');
    }

    public function destroy($id)
    {
        Uma::findOrFail($id)->delete();

        return redirect()->route('umas.index')
            ->with('success', 'UMA eliminada!');
    }
}

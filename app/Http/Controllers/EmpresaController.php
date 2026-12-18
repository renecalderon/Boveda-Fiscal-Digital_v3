<?php

namespace App\Http\Controllers;

use App\Models\Empresa;
use App\Models\PldAcceso;
use Illuminate\Http\Request;

class EmpresaController extends Controller
{

    function __construct()
    {
        $this->middleware('permission:empresa-list|empresa-create|empresa-edit|empresa-delete', ['only' => ['index','store']]);
        $this->middleware('permission:empresa-create', ['only' => ['create','store']]);
        $this->middleware('permission:empresa-edit', ['only' => ['edit','update']]);
        $this->middleware('permission:empresa-delete', ['only' => ['destroy']]);
    }

    public function index(Request $request)
    {
        $query = Empresa::query();

        if ($request->filled('q')) {
            $q = $request->input('q');
            $query->where(function($sub) use ($q) {
                $sub->where('rfc', 'like', "%$q%")
                    ->orWhere('codigo_empresa', 'like', "%$q%")
                    ->orWhere('razonsocial', 'like', "%$q%");
            });
        }

        $data = $query->orderBy('razonsocial', 'ASC')->paginate(10)->withQueryString();
        return view('empresas.index', compact('data'));
    }

    public function create()
    {
        //
    }

    public function store(Request $request)
    {
        $request->validate([
            'rfc' => 'required|string|max:13|unique:empresas,rfc',
            'codigo_empresa' => 'required|string|max:10|unique:empresas,codigo_empresa',
            'razonsocial' => 'required|string|max:255',
            'email_administrativo' => 'required|email|max:255',
        ]);

        // Preparar datos para crear
        $createData = [
            'rfc' => $request->rfc,
            'codigo_empresa' => $request->codigo_empresa,
            'razonsocial' => $request->razonsocial,
            'email_administrativo' => $request->email_administrativo,
        ];
        
        $empresa = Empresa::create($createData);
        $this->aplicarPld($request, $empresa);

        if ($request->ajax()) {
            return response()->json(['success' => true, 'empresa' => $empresa]);
        }

        return redirect()->route('empresas.index')->with('success', 'Empresa creada correctamente.');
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
        $empresa = Empresa::findOrFail($id);

        $request->validate([
            'rfc' => 'required|string|max:13|unique:empresas,rfc,' . $empresa->id,
            'codigo_empresa' => 'required|string|max:10|unique:empresas,codigo_empresa,' . $empresa->id,
            'razonsocial' => 'required|string|max:255',
            'email_administrativo' => 'required|email|max:255',
        ]);

        // Datos base para actualizar
        $updateData = [
            'rfc' => $request->rfc,
            'codigo_empresa' => $request->codigo_empresa,
            'razonsocial' => $request->razonsocial,
            'email_administrativo' => $request->email_administrativo,
        ];
        
        // Actualizamos los campos
        $empresa->update($updateData);
        $this->aplicarPld($request, $empresa);

        if ($request->ajax()) {
            return response()->json(['success' => true, 'empresa' => $empresa]);
        }

        return redirect()->route('empresas.index')->with('success', 'Empresa actualizada correctamente.');
    }

    /**
     * Habilita/deshabilita la consulta del buzón PLD (SPPLD). Sólo quien puede
     * sincronizar PLD puede cambiarlo; cada consulta da por efectuadas las
     * notificaciones de la empresa, así que el cambio queda en la bitácora PLD.
     */
    private function aplicarPld(Request $request, Empresa $empresa): void
    {
        if (!$request->has('pld_habilitado') || !$request->user()?->can('pld-notificaciones-sincronizar')) {
            return;
        }

        $nuevo = $request->boolean('pld_habilitado');
        if ($nuevo === (bool) $empresa->pld_habilitado) {
            return;
        }

        $empresa->forceFill([
            'pld_habilitado'     => $nuevo,
            'pld_habilitado_at'  => now(),
            'pld_habilitado_por' => $request->user()->id,
        ])->save();

        PldAcceso::create([
            'user_id'    => $request->user()->id,
            'empresa_id' => $empresa->id,
            'accion'     => PldAcceso::HABILITAR,
            'detalle'    => $nuevo ? 'Consulta del buzón PLD habilitada' : 'Consulta del buzón PLD deshabilitada',
            'ip'         => $request->ip(),
        ]);
    }

    public function destroy($id)
    {
        Empresa::find($id)->delete();

        return redirect()->route('empresas.index')
            ->with('success', 'Empresa eliminada!');
    }
}

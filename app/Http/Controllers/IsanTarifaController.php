<?php

namespace App\Http\Controllers;

use App\Models\IsanTarifa;
use App\Services\IsanTarifaParser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class IsanTarifaController extends Controller
{
    function __construct()
    {
        $this->middleware('permission:isan-tarifa-list|isan-tarifa-create|isan-tarifa-edit|isan-tarifa-delete', ['only' => ['index']]);
        $this->middleware('permission:isan-tarifa-create', ['only' => ['create', 'parse', 'store']]);
        $this->middleware('permission:isan-tarifa-edit', ['only' => ['edit', 'update']]);
        $this->middleware('permission:isan-tarifa-delete', ['only' => ['destroy']]);
    }

    public function index()
    {
        $data = IsanTarifa::orderBy('anio', 'DESC')->paginate(15);
        return view('isan-tarifas.index', compact('data'));
    }

    public function create()
    {
        // Formulario de captura manual (sin PDF): 5 tramos en blanco.
        return view('isan-tarifas.create', ['valores' => $this->valoresVacios()]);
    }

    /**
     * Sube la circular AMDA, la parsea y muestra el formulario precargado para
     * que el usuario revise/corrija antes de guardar (la tabla de tramos suele
     * venir como imagen, así que se precarga como plantilla del último año).
     */
    public function parse(Request $request, IsanTarifaParser $parser)
    {
        $request->validate([
            'pdf' => 'required|file|mimes:pdf|max:10240',
        ]);

        $ruta = $request->file('pdf')->store('isan-tarifas', 'public');
        $parsed = $parser->parse(Storage::disk('public')->path($ruta));

        $valores = $this->valoresDesdeParser($parsed);
        $valores['archivo_pdf'] = $ruta;

        return view('isan-tarifas.revisar', [
            'valores'      => $valores,
            'noDetectados' => $parsed['no_detectados'] ?? [],
            'plantilla'    => $valores['_plantilla_anio'] ?? null,
        ]);
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);

        IsanTarifa::create($datos);

        return redirect()->route('isan-tarifas.index')
            ->with('success', 'Tarifa ISAN creada con éxito.');
    }

    public function edit($id)
    {
        $tarifa = IsanTarifa::findOrFail($id);
        return view('isan-tarifas.edit', [
            'tarifa'  => $tarifa,
            'valores' => $this->valoresDesdeModelo($tarifa),
        ]);
    }

    public function update(Request $request, $id)
    {
        $tarifa = IsanTarifa::findOrFail($id);
        $datos = $this->validar($request, $tarifa->id);

        // Conservar el PDF previo si no se capturó uno nuevo en el form.
        if (empty($datos['archivo_pdf'])) {
            $datos['archivo_pdf'] = $tarifa->archivo_pdf;
        }

        $tarifa->update($datos);

        return redirect()->route('isan-tarifas.index')
            ->with('success', 'Tarifa ISAN actualizada.');
    }

    public function destroy($id)
    {
        $tarifa = IsanTarifa::findOrFail($id);
        if ($tarifa->archivo_pdf) {
            Storage::disk('public')->delete($tarifa->archivo_pdf);
        }
        $tarifa->delete();

        return redirect()->route('isan-tarifas.index')
            ->with('success', 'Tarifa ISAN eliminada!');
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Valida y arma el arreglo listo para create/update (tramos → JSON). */
    private function validar(Request $request, $ignoreId = null): array
    {
        $unique = 'unique:isan_tarifas,anio' . ($ignoreId ? ',' . $ignoreId : '');

        $request->validate([
            'anio'                     => "required|integer|digits:4|$unique",
            'exencion_total'           => 'required|numeric|min:0',
            'reduccion50_desde'        => 'required|numeric|min:0',
            'reduccion50_hasta'        => 'required|numeric|min:0',
            'tasa_reduccion50'         => 'required|numeric|between:0,1',
            'limite_reduccion7'        => 'required|numeric|min:0',
            'tasa_reduccion7'          => 'required|numeric|between:0,1',
            'tramos'                   => 'required|array|min:1',
            'tramos.*.limite_inferior' => 'required|numeric|min:0',
            'tramos.*.limite_superior' => 'nullable|numeric|min:0',
            'tramos.*.cuota_fija'      => 'required|numeric|min:0',
            'tramos.*.tasa'            => 'required|numeric|between:0,1',
        ]);

        $tramos = [];
        $orden = 0;
        foreach ($request->input('tramos', []) as $t) {
            $orden++;
            $ls = ($t['limite_superior'] ?? '') === '' ? null : (float) $t['limite_superior'];
            $tramos[] = [
                'orden'           => $orden,
                'limite_inferior' => (float) $t['limite_inferior'],
                'limite_superior' => $ls,
                'cuota_fija'      => (float) $t['cuota_fija'],
                'tasa'            => (float) $t['tasa'],
            ];
        }

        return [
            'anio'              => (int) $request->input('anio'),
            'exencion_total'    => (float) $request->input('exencion_total'),
            'reduccion50_desde' => (float) $request->input('reduccion50_desde'),
            'reduccion50_hasta' => (float) $request->input('reduccion50_hasta'),
            'tasa_reduccion50'  => (float) $request->input('tasa_reduccion50'),
            'limite_reduccion7' => (float) $request->input('limite_reduccion7'),
            'tasa_reduccion7'   => (float) $request->input('tasa_reduccion7'),
            'tramos'            => $tramos,
            'archivo_pdf'       => $request->input('archivo_pdf') ?: null,
        ];
    }

    private function valoresVacios(): array
    {
        return [
            'anio'              => null,
            'exencion_total'    => null,
            'reduccion50_desde' => null,
            'reduccion50_hasta' => null,
            'tasa_reduccion50'  => 0.5,
            'limite_reduccion7' => null,
            'tasa_reduccion7'   => 0.07,
            'archivo_pdf'       => null,
            'tramos'            => $this->tramosBlanco(5),
        ];
    }

    private function valoresDesdeModelo(IsanTarifa $t): array
    {
        return [
            'anio'              => $t->anio,
            'exencion_total'    => $t->exencion_total,
            'reduccion50_desde' => $t->reduccion50_desde,
            'reduccion50_hasta' => $t->reduccion50_hasta,
            'tasa_reduccion50'  => $t->tasa_reduccion50,
            'limite_reduccion7' => $t->limite_reduccion7,
            'tasa_reduccion7'   => $t->tasa_reduccion7,
            'archivo_pdf'       => $t->archivo_pdf,
            'tramos'            => $t->tramos ?: $this->tramosBlanco(5),
        ];
    }

    private function valoresDesdeParser(array $p): array
    {
        $tramos = $p['tramos'] ?? [];
        $plantillaAnio = null;

        // La tabla suele ser imagen: si no se detectaron tramos, precargar los
        // del último año capturado como plantilla a verificar.
        if (empty($tramos)) {
            $ultima = IsanTarifa::orderBy('anio', 'DESC')->first();
            if ($ultima) {
                $tramos = $ultima->tramos;
                $plantillaAnio = $ultima->anio;
            }
        }
        if (empty($tramos)) {
            $tramos = $this->tramosBlanco(5);
        }

        return [
            'anio'              => $p['anio'] ?? null,
            'exencion_total'    => $p['exencion_total'] ?? null,
            'reduccion50_desde' => $p['reduccion50_desde'] ?? null,
            'reduccion50_hasta' => $p['reduccion50_hasta'] ?? null,
            'tasa_reduccion50'  => 0.5,
            'limite_reduccion7' => $p['limite_reduccion7'] ?? null,
            'tasa_reduccion7'   => $p['tasa_reduccion7'] ?? 0.07,
            'tramos'            => $tramos,
            '_plantilla_anio'   => $plantillaAnio,
        ];
    }

    private function tramosBlanco(int $n): array
    {
        $t = [];
        for ($i = 1; $i <= $n; $i++) {
            $t[] = ['orden' => $i, 'limite_inferior' => '', 'limite_superior' => '', 'cuota_fija' => '', 'tasa' => ''];
        }
        return $t;
    }
}

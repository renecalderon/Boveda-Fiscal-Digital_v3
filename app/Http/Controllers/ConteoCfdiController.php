<?php

namespace App\Http\Controllers;

use App\Exports\ConteoCfdiExport;
use App\Models\Emitida;
use App\Models\Empresa;
use App\Models\Recibida;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Reporte de conteo de CFDIs (emitidos o recibidos) por mes, de todas o de una
 * empresa, en un periodo definido. Matriz RFC × mes. Exportable a Excel.
 * Los CFDIs viven en Mongo, una base por RFC (ver usarMongo()).
 */
class ConteoCfdiController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'active']);
        $this->middleware('permission:conteo-cfdi');
    }

    public function index()
    {
        return view('conteo-cfdi.index', [
            'empresas' => Empresa::orderBy('razonsocial')->get(),
        ]);
    }

    public function generar(Request $request)
    {
        $request->validate([
            'tipo'         => 'required|in:emitidos,recibidos',
            'rfc'          => 'nullable|string',
            'fecha_inicio' => 'required|date',
            'fecha_fin'    => 'required|date|after_or_equal:fecha_inicio',
        ]);

        $tipo = $request->tipo;
        $fi   = $request->fecha_inicio;
        $ff   = $request->fecha_fin;

        // Columnas: cada mes del periodo (YYYY-MM).
        $meses = [];
        $cur = Carbon::parse($fi)->startOfMonth();
        $fin = Carbon::parse($ff)->startOfMonth();
        while ($cur <= $fin) {
            $meses[] = $cur->format('Y-m');
            $cur->addMonth();
        }

        $empresas = $request->filled('rfc')
            ? Empresa::where('rfc', $request->rfc)->get()
            : Empresa::orderBy('razonsocial')->get();

        $modelClass = $tipo === 'emitidos' ? Emitida::class : Recibida::class;
        $campoRfc   = $tipo === 'emitidos' ? 'comprobante.cfdi:emisor.@rfc' : 'comprobante.cfdi:receptor.@rfc';
        $primerMes  = $meses[0] ?? null;
        $ultimoMes  = $meses[count($meses) - 1] ?? null;

        $filas = [];
        foreach ($empresas as $empresa) {
            $rfc = $empresa->rfc;

            // Cada empresa vive en su propia base de Mongo (nombrada por RFC).
            Config::set('database.connections.mongodb.database', $rfc);
            app('db')->purge('mongodb');

            $porMes = array_fill_keys($meses, 0);
            foreach ($meses as $m) {
                // El primer/último mes se recortan al rango exacto capturado.
                $desde = ($m === $primerMes) ? $fi : $m . '-01';
                $hasta = ($m === $ultimoMes) ? $ff : Carbon::parse($m . '-01')->endOfMonth()->toDateString();
                try {
                    $porMes[$m] = $modelClass::where([
                        $campoRfc            => $rfc,
                        'comprobante.@fecha' => ['$gte' => $desde . 'T00:00:00', '$lte' => $hasta . 'T23:59:59'],
                    ])->count();
                } catch (\Throwable $e) {
                    // Base del RFC inexistente o sin datos → se queda en cero.
                }
            }

            $filas[] = [
                'rfc'         => $rfc,
                'razonsocial' => $empresa->razonsocial,
                'meses'       => $porMes,
                'total'       => array_sum($porMes),
            ];
        }

        if ($request->boolean('export')) {
            $filename = 'Conteo CFDI ' . ucfirst($tipo) . ' ' . $fi . ' a ' . $ff . '.xlsx';
            return Excel::download(new ConteoCfdiExport($meses, $filas, $tipo, $fi, $ff), $filename);
        }

        return view('conteo-cfdi.index', [
            'empresas' => Empresa::orderBy('razonsocial')->get(),
            'meses'    => $meses,
            'filas'    => $filas,
            'tipo'     => $tipo,
            'fi'       => $fi,
            'ff'       => $ff,
            'rfcSel'   => $request->rfc,
        ]);
    }
}

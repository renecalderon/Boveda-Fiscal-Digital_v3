<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\ContabilidadElectronicaService;
use App\Exports\ContabilidadElectronicaExport;
use Maatwebsite\Excel\Facades\Excel;

class ContabilidadElectronicaController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'active']);
        $this->middleware('permission:contabilidad-electronica');
    }

    // -----------------------------------------------------------------------
    // Formulario de carga
    // -----------------------------------------------------------------------

    public function showReport()
    {
        return view('contabilidad-electronica.report');
    }

    // -----------------------------------------------------------------------
    // Validación y dashboard
    // -----------------------------------------------------------------------

    public function validar(Request $request)
    {
        $request->validate([
            'catalogo'          => 'required|file|mimes:xml,txt|max:10240',
            'balanza'           => 'required|file|mimes:xml,txt|max:10240',
            'balanza_anterior'  => 'required|file|mimes:xml,txt|max:10240',
        ], [
            'catalogo.required'         => 'El catálogo de cuentas XML es obligatorio.',
            'catalogo.mimes'            => 'El catálogo debe ser un archivo XML.',
            'balanza.required'          => 'La balanza de comprobación XML es obligatoria.',
            'balanza.mimes'             => 'La balanza debe ser un archivo XML.',
            'balanza_anterior.required' => 'La balanza del periodo anterior es obligatoria para las validaciones de continuidad.',
            'balanza_anterior.mimes'    => 'La balanza anterior debe ser un archivo XML.',
        ]);

        $xmlCatalogo = file_get_contents($request->file('catalogo')->getRealPath());
        $xmlBalanza  = file_get_contents($request->file('balanza')->getRealPath());
        $xmlAnterior = $request->hasFile('balanza_anterior')
            ? file_get_contents($request->file('balanza_anterior')->getRealPath())
            : null;

        $resultado = $this->ejecutarAnalisis($xmlCatalogo, $xmlBalanza, $xmlAnterior);

        if (!$resultado['exito']) {
            return back()->withErrors(['xml' => $resultado['error']]);
        }

        $vista = $this->prepararVista($resultado);

        // Guardar en sesión para la exportación posterior (sin re-subir archivos)
        session([
            'ce_resultado'       => $resultado,
            'ce_tablaBalanza'    => $vista['tablaBalanza'],
            'ce_resumenTipos'    => $vista['resumenTipos'],
            'ce_hallazgosPorTipo'=> $vista['hallazgosPorTipo'],
        ]);

        return view('contabilidad-electronica.dashboard', $vista);
    }

    // -----------------------------------------------------------------------
    // Exportar a Excel (lee datos guardados en sesión por validar())
    // -----------------------------------------------------------------------

    public function exportar()
    {
        $resultado        = session('ce_resultado');
        $tablaBalanza     = session('ce_tablaBalanza');
        $resumenTipos     = session('ce_resumenTipos');
        $hallazgosPorTipo = session('ce_hallazgosPorTipo');

        if (!$resultado) {
            return redirect()->route('contabilidad-electronica.report')
                ->withErrors(['xml' => 'Sesión expirada. Cargue los archivos nuevamente para exportar.']);
        }

        $bal          = $resultado['balanza'];
        $periodoLabel = $this->periodoLabel($bal);
        $filename     = 'contabilidad-electronica-' . $bal['rfc']
                        . '-' . str_pad($bal['mes'], 2, '0', STR_PAD_LEFT)
                        . '-' . $bal['anio'] . '.xlsx';

        return Excel::download(
            new ContabilidadElectronicaExport(
                $resultado,
                $tablaBalanza,
                $resumenTipos,
                $hallazgosPorTipo,
                $periodoLabel
            ),
            $filename
        );
    }

    // -----------------------------------------------------------------------
    // Helpers privados
    // -----------------------------------------------------------------------

    private function ejecutarAnalisis(string $xmlCatalogo, string $xmlBalanza, ?string $xmlAnterior): array
    {
        $servicio = new ContabilidadElectronicaService();
        return $servicio->analizar($xmlCatalogo, $xmlBalanza, $xmlAnterior);
    }

    private function prepararVista(array $resultado): array
    {
        $servicio = new ContabilidadElectronicaService();

        $tablaBalanza = $servicio->computarTablaBalanza(
            $resultado['balanza'],
            $resultado['catalogo'],
            $resultado['balanzaAnterior']
        );
        $resumenTipos = $servicio->computarResumenTipos(
            $resultado['balanza'],
            $resultado['catalogo']
        );

        $hallazgosPorTipo = [];
        foreach ($resultado['hallazgos'] as $h) {
            $hallazgosPorTipo[$h['tipo']][] = $h;
        }

        return compact('resultado', 'tablaBalanza', 'resumenTipos', 'hallazgosPorTipo');
    }

    private function periodoLabel(array $bal): string
    {
        $nombreMes = [
            '01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril',
            '05'=>'Mayo','06'=>'Junio','07'=>'Julio','08'=>'Agosto',
            '09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre',
            '13'=>'Anual',
        ];
        return ($nombreMes[$bal['mes']] ?? 'Mes ' . $bal['mes']) . ' ' . $bal['anio'];
    }
}

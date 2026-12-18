<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel;
use App\Models\Emitida;
use App\Models\ReportExport;
use App\Jobs\GenerarAnalisisIngresosJob;
use App\Helpers\IngresoMapper;
use App\Services\AnalisisIngresosReporteService;

class AnalisisIngresosController extends Controller
{
    public function __construct(
        private Excel $excel,
        private AnalisisIngresosReporteService $servicio
    ) {
        $this->middleware('permission:analisis-ingresos');
    }

    public function showReport()
    {
        $sucursales = auth()->user()->sucursales()->with('empresa')->get();

        $empresasDisponibles = $sucursales
            ->filter(fn($s) => $s->empresa !== null)
            ->map(fn($s) => $s->empresa)
            ->unique('id')
            ->sortBy('razonsocial')
            ->values();

        return view('analisis-ingresos.report', compact('empresasDisponibles'));
    }

    public function viewDashboard(Request $request)
    {
        set_time_limit(300);
        ini_set('memory_limit', '512M');

        $this->validateFiltros($request);

        $docs     = $this->servicio->consultarDocs($request->rfc, $request->fecha_inicial, $request->fecha_final);
        $analisis = $this->servicio->computarAnalisis($docs, $request->fecha_inicial, $request->fecha_final);

        // Sin permiso de nómina: descartar el detalle de recibos (Sueldos/Asimilados).
        // El detalle en pantalla se sirve por AJAX y valida el permiso en detalleCategoria();
        // esto es sólo defensa en profundidad. Las filas con cantidades y montos se
        // conservan (vienen de porCategoria).
        if (! auth()->user()->can('analisis-ingresos-nomina')) {
            foreach (AnalisisIngresosReporteService::CATEGORIAS_NOMINA as $catNomina) {
                unset($analisis['docsPorCategoria'][$catNomina]);
            }
        }

        $canceladosPeriodo = $this->servicio->consultarCanceladosPeriodo(
            $request->rfc, $request->fecha_inicial, $request->fecha_final
        );

        $canceladosPosteriores = $this->servicio->consultarCanceladosPosteriores(
            $request->rfc, $request->fecha_inicial, $request->fecha_final
        );

        $refacturaciones = $this->servicio->consultarRefacturaciones(
            $request->rfc, $request->fecha_inicial, $request->fecha_final
        );

        return view('analisis-ingresos.dashboard', [
            ...$analisis,
            'rfc'                   => $request->rfc,
            'fecha_inicial'         => $request->fecha_inicial,
            'fecha_final'           => $request->fecha_final,
            'canceladosPeriodo'     => $canceladosPeriodo,
            'canceladosPosteriores' => $canceladosPosteriores,
            'refacturaciones'       => $refacturaciones,
        ]);
    }

    public function generateExcel(Request $request)
    {
        set_time_limit(300);
        ini_set('memory_limit', '512M');

        $this->validateFiltros($request);

        $puedeNomina = auth()->user()->can('analisis-ingresos-nomina');

        // Volumen alto: el Excel recorre la colección varias veces y arma hojas de
        // ~80 columnas, así que se genera en el worker y queda en "Mis Reportes".
        $total = $this->servicio->contar($request->rfc, $request->fecha_inicial, $request->fecha_final);

        if (AnalisisIngresosReporteService::requiereBackground($total)) {
            return $this->encolarReporte($request, $puedeNomina, $total);
        }

        $filename = 'Analisis de Ingresos - ' . $request->rfc
                  . ' - ' . $request->fecha_inicial
                  . ' al ' . $request->fecha_final . '.xlsx';

        return $this->excel->download(
            $this->servicio->construirExport(
                $request->rfc, $request->fecha_inicial, $request->fecha_final, $puedeNomina
            ),
            $filename
        );
    }

    /** Encola el Excel del análisis y manda al usuario a "Mis Reportes". */
    private function encolarReporte(Request $request, bool $puedeNomina, int $total)
    {
        $report = ReportExport::create([
            'user_id'       => auth()->id(),
            'tipo'          => 'analisis-ingresos',
            'rfc'           => $request->rfc,
            'razon_social'  => $this->razonSocial($request->rfc),
            'fecha_inicial' => $request->fecha_inicial,
            'fecha_final'   => $request->fecha_final,
            'filtros'       => ['puede_nomina' => $puedeNomina],
            'status'        => 'pending',
        ]);

        GenerarAnalisisIngresosJob::dispatch($report->id);

        return redirect()->route('reportes.index')->with('reporte_encolado',
            "El análisis abarca {$total} comprobantes y se está generando en segundo plano. "
            . 'Aparecerá en esta lista con su enlace de descarga al terminar.');
    }

    /** Razón social de la empresa (de las sucursales del usuario) para etiquetar el reporte. */
    private function razonSocial(string $rfc): ?string
    {
        return optional(
            auth()->user()->sucursales()->with('empresa')->get()
                ->pluck('empresa')->filter()->firstWhere('rfc', $rfc)
        )->razonsocial;
    }

    public function generateExcelCategoria(Request $request)
    {
        set_time_limit(300);
        ini_set('memory_limit', '512M');

        $request->validate([
            'rfc'           => 'required|string',
            'fecha_inicial' => 'required|date',
            'fecha_final'   => 'required|date|after_or_equal:fecha_inicial',
            'categoria'     => 'required|string',
        ]);

        $docs      = $this->servicio->consultarDocs($request->rfc, $request->fecha_inicial, $request->fecha_final);
        $categoria = $request->categoria;

        // Exportación especializada para Complemento de Pagos
        if ($categoria === 'Complemento de Pagos') {
            return $this->downloadComplementosPagosExcel(
                $docs, $request->rfc, $request->fecha_inicial, $request->fecha_final
            );
        }

        // Exportación especializada para categorías de tipo I/E con estructura de ReporteEmitidas
        if (in_array($categoria, AnalisisIngresosReporteService::CATEGORIAS_EMITIDAS)) {
            return $this->downloadEmitidasExcel(
                $docs, $request->rfc, $request->fecha_inicial, $request->fecha_final, $categoria
            );
        }

        // Exportación especializada para Sueldos/Asimilados con estructura de ReporteNomina
        if (in_array($categoria, AnalisisIngresosReporteService::CATEGORIAS_NOMINA)) {
            return $this->downloadNominaExcel(
                $docs, $request->rfc, $request->fecha_inicial, $request->fecha_final, $categoria
            );
        }

        $rows      = [];

        foreach ($docs as $doc) {
            $comp = (array) ($doc->comprobante ?? []);
            if (IngresoMapper::obtenerCategoria($comp) !== $categoria) {
                continue;
            }

            $receptor  = (array) ($comp['cfdi:receptor']  ?? []);
            $impuestos = (array) ($comp['cfdi:impuestos']  ?? []);
            $tfd       = (array) ($comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? []);
            $tipo      = strtoupper($comp['@tipodecomprobante'] ?? '');
            $cancelado = strtolower($doc['@estadosat'] ?? '') === 'cancelado';

            $subtotal = (float) ($comp['@subtotal'] ?? 0);
            $iva      = (float) ($impuestos['@totalimpuestostrasladados'] ?? 0);
            $total    = (float) ($comp['@total'] ?? 0);

            if ($tipo === 'P') {
                $ver      = isset($comp['cfdi:complemento']['pago20:pagos']) ? '20' : '10';
                $pagoNodo = $comp['cfdi:complemento']["pago{$ver}:pagos"]["pago{$ver}:pago"] ?? [];
                $pagoList = isset($pagoNodo['@formadepagop']) ? [$pagoNodo] : array_values((array) $pagoNodo);
                $total    = 0.0;
                foreach ($pagoList as $pago) {
                    $doctoRel  = $pago["pago{$ver}:doctorelacionado"] ?? [];
                    $doctoList = isset($doctoRel['@imppagado']) ? [$doctoRel] : array_values((array) $doctoRel);
                    foreach ($doctoList as $d) {
                        $total += (float) ($d['@imppagado'] ?? 0);
                    }
                }
            }

            $rows[] = [
                $tfd['@uuid']            ?? '',
                substr($comp['@fecha']   ?? '', 0, 10),
                $tipo,
                $receptor['@rfc']        ?? '',
                $receptor['@nombre']     ?? '',
                round($subtotal, 2),
                round($iva,      2),
                round($total,    2),
                strtoupper($comp['@metodopago'] ?? ''),
                $comp['@formapago']      ?? '',
                $cancelado ? 'Cancelado' : 'Vigente',
            ];
        }

        $slug     = preg_replace('/[^A-Za-z0-9_\-]/', '_', $categoria);
        $filename = "Analisis_{$slug}_{$request->rfc}.xlsx";

        return $this->excel->download(
            new \App\Exports\AnalisisCategoriaCfdiExport(
                $categoria, $request->rfc, $request->fecha_inicial, $request->fecha_final, $rows
            ),
            $filename
        );
    }

    /**
     * Detalle en pantalla de una categoría, con la misma estructura de columnas que
     * el reporte de Emitidas (o el de Complementos de Pago para los CFDI tipo P).
     * Se sirve por AJAX porque son ~80 columnas: embeberlas en el dashboard
     * inflaría el HTML de todas las categorías aunque no se abra ninguna.
     */
    public function detalleCategoria(Request $request)
    {
        set_time_limit(300);
        ini_set('memory_limit', '512M');

        $request->validate([
            'rfc'           => 'required|string',
            'fecha_inicial' => 'required|date',
            'fecha_final'   => 'required|date|after_or_equal:fecha_inicial',
            'categoria'     => 'required|string',
        ]);

        $categoria = $request->categoria;

        abort_if(
            in_array($categoria, AnalisisIngresosReporteService::CATEGORIAS_NOMINA) && !auth()->user()->can('analisis-ingresos-nomina'),
            403,
            'No tienes permiso para ver el detalle de nómina.'
        );

        $docs = $this->servicio->consultarDocs($request->rfc, $request->fecha_inicial, $request->fecha_final);

        // Las categorías sin estructura propia (nómina) se muestran con la de Emitidas.
        $export = $this->servicio->exportDetalle($categoria, $request->rfc, $request->fecha_inicial, $request->fecha_final, $docs)
            ?? new \App\Exports\AnalisisEmitidasExport(
                $categoria, $request->rfc, $request->fecha_inicial, $request->fecha_final,
                $this->servicio->filasEmitidas($docs, $categoria)
            );

        [$uuidCol, $fechaCol] = $categoria === 'Complemento de Pagos'
            ? ['Folio Fiscal (UUID)', 'Fecha Emisión']
            : ['Folio Fiscal', 'Fecha Factura'];

        $headings = $export->headings();

        return response()->json([
            'headings'  => $headings,
            'rows'      => $export->array(),
            'uuid_idx'  => array_search($uuidCol,  $headings, true),
            'fecha_idx' => array_search($fechaCol, $headings, true),
        ]);
    }

    // -----------------------------------------------------------------------
    // PRIVADOS
    // -----------------------------------------------------------------------

    private function validateFiltros(Request $request): void
    {
        $request->validate([
            'rfc'           => 'required|string',
            'fecha_inicial' => 'required|date',
            'fecha_final'   => 'required|date|after_or_equal:fecha_inicial',
        ]);
    }

    private function downloadNominaExcel(iterable $docs, string $rfc, string $fi, string $ff, string $categoria)
    {
        abort_if(!auth()->user()->can('analisis-ingresos-nomina'), 403, 'No tienes permiso para exportar nómina.');

        $rows = [];

        // Helper: obtiene [complemento_principal, complemento_secundario] manejando nomina12 y nomina1.0, y arrays de 2 nóminas
        $getNomina = function (array $comp): array {
            $nodo = $comp['cfdi:complemento']['nomina12:nomina']
                 ?? $comp['cfdi:complemento']['nomina:nomina']
                 ?? null;
            if ($nodo === null) return [[], []];
            if (isset($nodo[0])) return [(array) $nodo[0], (array) ($nodo[1] ?? [])];
            return [(array) $nodo, []];
        };

        // Helper: extrae percepciones de un nodo nómina → ['cod' => ['gravado' => x, 'exento' => y]]
        $getPercepciones = function (array $nomina): array {
            $percData = $nomina['nomina12:percepciones']['nomina12:percepcion']
                     ?? $nomina['nomina:percepciones']['nomina:percepcion']
                     ?? [];
            if (empty($percData)) return [];
            if (isset($percData['@tipopercepcion'])) $percData = [$percData];
            $result = [];
            foreach ($percData as $p) {
                $tipo = $p['@tipopercepcion'] ?? '';
                $g    = (float) ($p['@importegravado'] ?? 0);
                $e    = (float) ($p['@importeexento']  ?? 0);
                if (isset($result[$tipo])) {
                    $result[$tipo]['gravado'] += $g;
                    $result[$tipo]['exento']  += $e;
                } else {
                    $result[$tipo] = ['gravado' => $g, 'exento' => $e];
                }
            }
            return $result;
        };

        // Helper: extrae deducciones → ['cod' => importe]
        $getDeducciones = function (array $nomina): array {
            $dedData = $nomina['nomina12:deducciones']['nomina12:deduccion']
                    ?? $nomina['nomina:deducciones']['nomina:deduccion']
                    ?? [];
            if (empty($dedData)) return [];
            if (isset($dedData['@tipodeduccion'])) $dedData = [$dedData];
            $result = [];
            foreach ($dedData as $d) {
                $tipo          = $d['@tipodeduccion'] ?? '';
                $result[$tipo] = ($result[$tipo] ?? 0) + (float) ($d['@importe'] ?? 0);
            }
            return $result;
        };

        // Helper: extrae otros pagos → ['cod' => importe]
        $getOtrosPagos = function (array $nomina): array {
            $opData = $nomina['nomina12:otrospagos']['nomina12:otropago']
                   ?? $nomina['nomina:otrospagos']['nomina:otropago']
                   ?? [];
            if (empty($opData)) return [];
            if (isset($opData['@tipootropago'])) $opData = [$opData];
            $result = [];
            foreach ($opData as $op) {
                $tipo          = $op['@tipootropago'] ?? '';
                $result[$tipo] = ($result[$tipo] ?? 0) + (float) ($op['@importe'] ?? 0);
            }
            return $result;
        };

        foreach ($docs as $doc) {
            $comp = (array) ($doc->comprobante ?? []);
            if (IngresoMapper::obtenerCategoria($comp) !== $categoria) continue;

            [$nomina, $nominaSec] = $getNomina($comp);

            // Percepciones: merge principal + secundario
            $percepciones = $getPercepciones($nomina);
            foreach ($getPercepciones($nominaSec) as $tipo => $val) {
                if (isset($percepciones[$tipo])) {
                    $percepciones[$tipo]['gravado'] += $val['gravado'];
                    $percepciones[$tipo]['exento']  += $val['exento'];
                } else {
                    $percepciones[$tipo] = $val;
                }
            }

            $deducciones = $getDeducciones($nomina);
            $otrosPagos  = $getOtrosPagos($nomina);

            $emisor    = (array) ($comp['cfdi:emisor']   ?? []);
            $receptor  = (array) ($comp['cfdi:receptor'] ?? []);
            $tfd       = (array) ($comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? []);

            $registroPatronal = $nomina['nomina12:emisor']['@registropatronal']
                             ?? $nomina['nomina:emisor']['@registropatronal']
                             ?? '';
            $receptorNomina   = (array) ($nomina['nomina12:receptor'] ?? $nomina['nomina:receptor'] ?? []);

            // Totales percepciones
            $totalPercepciones = (float) ($nomina['@totalpercepciones'] ?? 0)
                               + (float) ($nominaSec['@totalpercepciones'] ?? 0);
            $totalDeducciones  = (float) ($nomina['@totaldeducciones']  ?? 0);
            $totalOtrosPagos   = (float) ($nomina['@totalotrospagos']   ?? 0);

            // Nodo percepciones para totales de encabezado
            $percNodo    = (array) ($nomina['nomina12:percepciones'] ?? $nomina['nomina:percepciones'] ?? []);
            $percNodoSec = $nominaSec ? (array) ($nominaSec['nomina12:percepciones'] ?? $nominaSec['nomina:percepciones'] ?? []) : [];

            $totalSueldos    = (float) ($percNodo['@totalsueldos']                 ?? 0) + (float) ($percNodoSec['@totalsueldos']                 ?? 0);
            $totalSepInd     = (float) ($percNodo['@totalseparacionindemnizacion']  ?? 0) + (float) ($percNodoSec['@totalseparacionindemnizacion']  ?? 0);
            $totalJubPen     = (float) ($percNodo['@totaljubilacionpensionretiro']  ?? 0) + (float) ($percNodoSec['@totaljubilacionpensionretiro']  ?? 0);
            $totalGravado    = (float) ($percNodo['@totalgravado']                  ?? 0) + (float) ($percNodoSec['@totalgravado']                  ?? 0);
            $totalExento     = (float) ($percNodo['@totalexento']                   ?? 0) + (float) ($percNodoSec['@totalexento']                   ?? 0);

            // JubilacionPensionRetiro
            $jubNodo     = (array) ($percNodo['nomina12:jubilacionpensionretiro'] ?? $percNodo['nomina:jubilacionpensionretiro'] ?? []);
            $totalUnaExh = $jubNodo['@totalunaexhibicion']   ?? '';
            $totalParc   = $jubNodo['@totalparcialidad']      ?? '';
            $montoDiario = $jubNodo['@montodiario']           ?? '';
            $ingAcumJub  = $jubNodo['@ingresoacumulable']     ?? '';
            $ingNoAcumJub= $jubNodo['@ingresonnoacumulable']  ?? '';

            // SeparacionIndemnizacion (prioritize secondary nomina)
            $sepNodo = $percNodoSec
                ? (array) ($percNodoSec['nomina12:separacionindemnizacion'] ?? $percNodoSec['nomina:separacionindemnizacion'] ?? [])
                : [];
            if (empty($sepNodo)) {
                $sepNodo = (array) ($percNodo['nomina12:separacionindemnizacion'] ?? $percNodo['nomina:separacionindemnizacion'] ?? []);
            }
            $totalPagado  = $sepNodo['@totalpagado']          ?? '';
            $numAnios     = $sepNodo['@numanosservicio']       ?? '';
            $ultimoSueldo = $sepNodo['@ultimosueldomensord']   ?? '';
            $ingAcumSep   = $sepNodo['@ingresoacumulable']     ?? '';
            $ingNoAcumSep = $sepNodo['@ingresonoacumulable']   ?? '';

            // Deducciones encabezado
            $dedNodo        = (array) ($nomina['nomina12:deducciones'] ?? $nomina['nomina:deducciones'] ?? []);
            $totalOtrasDed  = $dedNodo['@totalotrasdeducciones']   ?? '';
            $totalImpRet    = $dedNodo['@totalimpuestosretenidos']  ?? '';
            $isrXML         = $deducciones['002'] ?? '';

            // PERCEPCIONES NETAS
            $sumaPerc = array_sum(array_map(fn($p) => $p['gravado'] + $p['exento'], $percepciones));
            $percNetas = $sumaPerc
                - ($deducciones['006'] ?? 0) - ($deducciones['013'] ?? 0)
                - ($deducciones['020'] ?? 0) - ($deducciones['024'] ?? 0)
                - ($deducciones['025'] ?? 0);

            // MES / AÑO
            $fechaPago = $nomina['@fechapago'] ?? '';
            $mesNum = $anio = $mesTexto = '';
            if ($fechaPago) {
                try {
                    $dt       = new \DateTime($fechaPago);
                    $mesNum   = $dt->format('m');
                    $anio     = $dt->format('Y');
                    $mesesTxt = ['','ENERO','FEBRERO','MARZO','ABRIL','MAYO','JUNIO',
                                 'JULIO','AGOSTO','SEPTIEMBRE','OCTUBRE','NOVIEMBRE','DICIEMBRE'];
                    $mesTexto = $mesesTxt[(int) $mesNum] ?? '';
                } catch (\Exception $e) {}
            }

            // TIPO
            $p46g = (float) ($percepciones['046']['gravado'] ?? 0);
            $tipo = $p46g > 0 ? 'Asimilados' : 'Sueldos y Salarios';

            // CFDIs relacionados
            $uuidRel = $tipoRel = $fechaRel = $statusRel = '';
            $cfdiRels = $comp['cfdi:cfdirelacionados']['cfdi:cfdirelacionado'] ?? [];
            if (!empty($cfdiRels)) {
                $tipoRel = $comp['cfdi:cfdirelacionados']['@tiporelacion'] ?? '';
                $relItem = isset($cfdiRels['@uuid']) ? $cfdiRels : ($cfdiRels[0] ?? []);
                $uuidRel = $relItem['@uuid'] ?? '';
                if ($uuidRel) {
                    $relDoc = Emitida::find($uuidRel);
                    if ($relDoc) {
                        $rComp     = (array) ($relDoc->comprobante ?? []);
                        $fechaRel  = $rComp['@fecha']     ?? '';
                        $statusRel = $relDoc['@estadosat'] ?? '';
                    }
                }
            }

            // Cancelación
            $fechaCan  = $doc['@fechadecancelacion'] ?? '';
            $anioCan   = '';
            $fechaTimbr = $tfd['@fechatimbrado'] ?? '';
            if ($fechaCan && $fechaTimbr) {
                $anioCanExt = substr($fechaCan,   0, 4);
                $anioTimbr  = substr($fechaTimbr, 0, 4);
                if ($anioCanExt === $anioTimbr) {
                    $anioCan = 'Mismo año';
                } elseif ((int) $anioCanExt === (int) $anioTimbr + 1) {
                    $anioCan = 'Año posterior';
                }
            }

            // ---- Construir fila ----
            $row = [
                // 1-24 Datos básicos
                $doc['@estadosat']           ?? '',
                $fechaTimbr,
                ($comp['@serie'] ?? '') . '-' . ($comp['@folio'] ?? ''),
                $tfd['@uuid']                ?? '',
                $receptor['@rfc']            ?? '',
                $receptor['@nombre']         ?? '',
                $emisor['@rfc']              ?? '',
                $registroPatronal,
                $nomina['@tiponomina']       ?? '',
                $fechaPago,
                $nomina['@fechainicialpago'] ?? '',
                $nomina['@fechafinalpago']   ?? '',
                $nomina['@numdiaspagados']   ?? '',
                $totalPercepciones,
                $totalDeducciones,
                $totalOtrosPagos,
                (float) ($comp['@subtotal']  ?? 0),
                (float) ($comp['@descuento'] ?? 0),
                $isrXML,
                (float) ($comp['@total']     ?? 0),
                $comp['@metodopago']         ?? '',
                $comp['@tipodecomprobante']  ?? '',
                $nomina['@version']          ?? '',
                $comp['@moneda']             ?? 'MXN',
                // 25-35 Receptor nómina
                $receptorNomina['@curp']                   ?? '',
                $receptorNomina['@numseguridadsocial']     ?? '',
                $receptorNomina['@fechainiciorellaboral']  ?? '',
                $receptorNomina['@sindicalizado']          ?? '',
                $receptorNomina['@tiporegimen']            ?? '',
                $receptorNomina['@departamento']           ?? '',
                $receptorNomina['@puesto']                 ?? '',
                $receptorNomina['@periodicidadpago']       ?? '',
                (float) ($receptorNomina['@salariobasecotapor']      ?? 0),
                (float) ($receptorNomina['@salariodiariointegrado']  ?? 0),
                $receptorNomina['@claveentfed']            ?? '',
                // 36-52 Totales percepciones/deducciones
                $totalSueldos,
                $totalSepInd,
                $totalJubPen,
                $totalGravado,
                $totalExento,
                $totalUnaExh,
                $totalParc,
                $montoDiario,
                $ingAcumJub,
                $ingNoAcumJub,
                $totalPagado,
                $numAnios,
                $ultimoSueldo,
                $ingAcumSep,
                $ingNoAcumSep,
                $totalOtrasDed,
                $totalImpRet,
            ];

            // 53-134 Percepciones P01-P51 (exento + gravado)
            foreach (['001','002','003','004','005','006','009','010','011','012',
                      '013','014','015','019','020','021','022','023','024','025',
                      '026','027','028','029','030','031','032','033','034','035',
                      '036','037','038','039','044','045','046','047','048','049','051'] as $cod) {
                $row[] = isset($percepciones[$cod]) ? $percepciones[$cod]['exento']  : '';
                $row[] = isset($percepciones[$cod]) ? $percepciones[$cod]['gravado'] : '';
            }

            // 135-235 Deducciones D01-D101
            foreach (range(1, 101) as $n) {
                $row[] = $deducciones[str_pad((string) $n, 3, '0', STR_PAD_LEFT)] ?? '';
            }

            // 236-241 Otros Pagos OP999, OP001-OP005
            foreach (['999','001','002','003','004','005'] as $cod) {
                $row[] = $otrosPagos[$cod] ?? '';
            }

            // 242-247 Estado y relaciones
            $row[] = $fechaCan;
            $row[] = $anioCan;
            $row[] = $uuidRel;
            $row[] = $tipoRel;
            $row[] = $fechaRel;
            $row[] = $statusRel;

            // 248-252 Calculadas
            $row[] = $percNetas;
            $row[] = $tipo;
            $row[] = $mesNum;
            $row[] = $anio;
            $row[] = $mesTexto;

            $rows[] = $row;
        }

        $slug = preg_replace('/[^A-Za-z0-9_\-]/', '_', $categoria);
        return $this->excel->download(
            new \App\Exports\AnalisisNominaExport($categoria, $rfc, $fi, $ff, $rows),
            "Analisis_{$slug}_{$rfc}.xlsx"
        );
    }

    private function downloadEmitidasExcel(iterable $docs, string $rfc, string $fi, string $ff, string $categoria)
    {
        $rows = $this->servicio->filasEmitidas($docs, $categoria);

        $slug = preg_replace('/[^A-Za-z0-9_\-]/', '_', $categoria);
        return $this->excel->download(
            new \App\Exports\AnalisisEmitidasExport($categoria, $rfc, $fi, $ff, $rows),
            "Analisis_{$slug}_{$rfc}.xlsx"
        );
    }

    private function downloadComplementosPagosExcel(iterable $docs, string $rfc, string $fi, string $ff)
    {
        return $this->excel->download(
            new \App\Exports\AnalisisComplementosPagosExport(
                $rfc, $fi, $ff, $this->servicio->filasComplementosPagos($docs)
            ),
            "Complementos_Pagos_{$rfc}.xlsx"
        );
    }
}

<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use App\Exports\AnalisisComplementosPagosExport;
use Maatwebsite\Excel\Facades\Excel;
use Carbon\Carbon;
use App\Models\Emitida;
use App\Helpers\IngresoMapper;

class ComplementosPagosEmitidasController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'active']);
        $this->middleware('permission:complementos-pagos-emitidas');
    }

    // -----------------------------------------------------------------------
    // Formulario de selección de RFC y rango de fechas
    // -----------------------------------------------------------------------

    public function showReport()
    {
        $sucursales = auth()->user()->sucursales()->with('empresa')->get();

        $empresasDisponibles = $sucursales
            ->filter(fn($s) => $s->empresa !== null)
            ->map(fn($s) => $s->empresa)
            ->unique('id')
            ->sortBy('razonsocial')
            ->values();

        return view('complementos-pagos-emitidas.report', compact('empresasDisponibles'));
    }

    // -----------------------------------------------------------------------
    // Generar tabla de resultados
    // -----------------------------------------------------------------------

    public function viewTable(Request $request)
    {
        $request->validate($this->reglasValidacion());

        $ctx    = $this->construirContexto($request);
        $pagos  = $this->consultarPagos($ctx);
        $rows   = $this->aplicarFiltros($this->expandirPagos($pagos, $ctx['rfc']), $request);

        return view('complementos-pagos-emitidas.tabla', [
            'rows'          => $rows,
            'rfc'           => $ctx['rfc'],
            'fecha_inicial' => $ctx['usaPago'] ? $request->fecha_pago_inicial : $request->fecha_inicial,
            'fecha_final'   => $ctx['usaPago'] ? $request->fecha_pago_final   : $request->fecha_final,
            'tipoPeriodo'   => $ctx['usaPago'] ? 'Fecha de Pago' : 'Emisión',
            'totalPagos'    => $pagos->count(),
            'totalFilas'    => count($rows),
            // Filtros originales para reconstruir el POST a 'generate' (export Excel server-side)
            'filtros'       => $request->only([
                'rfc', 'fecha_inicial', 'fecha_final', 'fecha_pago_inicial', 'fecha_pago_final',
                'nombre_receptor', 'rfc_receptor', 'formadepagop', 'estadosat', 'uuid_relacionado',
            ]),
        ]);
    }

    public function generateReport(Request $request)
    {
        $request->validate($this->reglasValidacion());

        $ctx   = $this->construirContexto($request);
        $pagos = $this->consultarPagos($ctx);
        $rows  = $this->aplicarFiltros($this->expandirPagos($pagos, $ctx['rfc']), $request);

        $dispIni  = $ctx['usaPago'] ? $request->fecha_pago_inicial : $request->fecha_inicial;
        $dispFin  = $ctx['usaPago'] ? $request->fecha_pago_final   : $request->fecha_final;
        $etiqueta = $ctx['usaPago'] ? ' por Fecha de Pago' : '';

        $filename = 'Complementos Pagos Emitidos - ' . $ctx['rfc'] . $etiqueta
            . ' (' . $dispIni . ' al ' . $dispFin . ').xlsx';

        return Excel::download(new AnalisisComplementosPagosExport($ctx['rfc'], $dispIni, $dispFin, $rows), $filename);
    }

    // -----------------------------------------------------------------------
    // Validación y construcción de la consulta
    // -----------------------------------------------------------------------

    private function reglasValidacion(): array
    {
        return [
            'rfc'                 => 'required|string',
            // Las fechas de emisión son obligatorias salvo que se use el filtro por fecha de pago
            'fecha_inicial'       => 'nullable|required_without:fecha_pago_inicial|date',
            'fecha_final'         => 'nullable|required_without:fecha_pago_inicial|date|after_or_equal:fecha_inicial',
            // Filtro por fecha de pago (opcional, ambas o ninguna). Tiene prioridad sobre las fechas de emisión.
            'fecha_pago_inicial'  => 'nullable|date|required_with:fecha_pago_final',
            'fecha_pago_final'    => 'nullable|date|required_with:fecha_pago_inicial|after_or_equal:fecha_pago_inicial',
            'nombre_receptor'     => 'nullable|string|max:200',
            'rfc_receptor'        => 'nullable|string|max:20',
            'formadepagop'        => 'nullable|string|max:10',
            'estadosat'           => 'nullable|string|in:Vigente,Cancelado',
            'uuid_relacionado'    => 'nullable|string|max:50',
        ];
    }

    private function construirContexto(Request $request): array
    {
        $rfc = strtoupper(trim($request->rfc));
        $fpi = $request->filled('fecha_pago_inicial') ? Carbon::parse($request->fecha_pago_inicial)->toDateString() : null;
        $fpf = $request->filled('fecha_pago_final')   ? Carbon::parse($request->fecha_pago_final)->toDateString()   : null;
        $fi  = $request->filled('fecha_inicial')      ? Carbon::parse($request->fecha_inicial)->toDateString()      : null;
        $ff  = $request->filled('fecha_final')        ? Carbon::parse($request->fecha_final)->toDateString()        : null;

        return [
            'rfc'     => $rfc,
            'fpi'     => $fpi,
            'fpf'     => $fpf,
            'fi'      => $fi,
            'ff'      => $ff,
            'usaPago' => (bool)($fpi || $fpf),
        ];
    }

    private function consultarPagos(array $ctx)
    {
        Config::set('database.connections.mongodb.database', $ctx['rfc']);
        app('db')->purge('mongodb');

        $query = Emitida::where('comprobante.cfdi:emisor.@rfc', $ctx['rfc'])
            ->where('comprobante.@tipodecomprobante', 'P');

        if ($ctx['usaPago']) {
            // Filtrar por @fechapago del complemento; se ignoran las fechas de emisión.
            $rutasFechaPago = [
                'comprobante.cfdi:complemento.pago20:pagos.pago20:pago.@fechapago',
                'comprobante.cfdi:complemento.pago10:pagos.pago10:pago.@fechapago',
            ];

            $query->where(function ($q) use ($rutasFechaPago, $ctx) {
                foreach ($rutasFechaPago as $i => $ruta) {
                    $metodo = $i === 0 ? 'where' : 'orWhere';
                    $q->{$metodo}(function ($sub) use ($ruta, $ctx) {
                        if ($ctx['fpi']) $sub->where($ruta, '>=', $ctx['fpi'] . 'T00:00:00');
                        if ($ctx['fpf']) $sub->where($ruta, '<=', $ctx['fpf'] . 'T23:59:59');
                    });
                }
            })->orderBy($rutasFechaPago[0], 'asc');
        } else {
            $query->where('comprobante.@fecha', [
                '$gte' => $ctx['fi'] . 'T00:00:00',
                '$lte' => $ctx['ff'] . 'T23:59:59',
            ])->orderBy('comprobante.@fecha', 'asc');
        }

        return $query->get();
    }

    // -----------------------------------------------------------------------
    // Expande cada complemento de pago en una fila por doctorelacionado
    // -----------------------------------------------------------------------

    private function expandirPagos($pagos, string $rfc): array
    {
        $rows = [];
        $num  = 1;

        foreach ($pagos as $pago) {
            $comp       = (array)($pago->comprobante ?? []);
            $complemento = (array)($comp['cfdi:complemento'] ?? []);
            $ver         = isset($complemento['pago20:pagos']) ? '20' : '10';

            $pagosNode   = (array)($complemento["pago{$ver}:pagos"]  ?? []);
            $totalesNode = (array)($pagosNode["pago{$ver}:totales"]  ?? []);

            // Un CFDI de pago puede contener varios nodos <pago>, cada uno con su
            // propia @fechapago y sus propios documentos relacionados. Normalizamos
            // a lista para no descartar (ni colapsar) los pagos múltiples.
            $pagoNodeRaw = $pagosNode["pago{$ver}:pago"] ?? [];
            if (empty($pagoNodeRaw)) continue;
            $pagoNodes = (isset($pagoNodeRaw['@fechapago']) || isset($pagoNodeRaw["pago{$ver}:doctorelacionado"]))
                ? [$pagoNodeRaw]
                : array_values((array)$pagoNodeRaw);

            $emisor   = (array)($comp['cfdi:emisor']   ?? []);
            $receptor = (array)($comp['cfdi:receptor'] ?? []);
            $conceptos = (array)($comp['cfdi:conceptos'] ?? []);
            $concepto  = (array)($conceptos['cfdi:concepto'] ?? []);
            if (isset($concepto[0])) $concepto = (array)$concepto[0];

            $uuid             = (string)($pago->_id ?? '');
            $fecha            = $comp['@fecha'] ?? '';
            $estadoSat        = $pago->{'@estadosat'} ?? '';
            $fechaCancelacion = $pago->{'@fechadecancelacion'} ?? '';
            $canceladoTipo    = '';
            if ($estadoSat === 'Cancelado') {
                $canceladoTipo = (!empty($fechaCancelacion) && substr($fecha, 0, 7) === substr($fechaCancelacion, 0, 7))
                    ? 'Mes actual'
                    : 'Mes posterior';
            }

            // Tipo persona: RFC receptor tiene 13 chars → PF, 12 → PM
            $tipoPersona = strlen($receptor['@rfc'] ?? '') === 13 ? 'Persona Fisica' : 'Persona Moral';

            // Datos a nivel comprobante: comunes a todos los pagos del CFDI.
            $baseComprobante = [
                'tipo'            => $comp['@tipodecomprobante'] ?? '',
                'formaPago'       => $comp['@formapago'] ?? '',
                'usoCfdi'         => $receptor['@usocfdi'] ?? '',
                'fecha'           => $fecha,
                'serie'           => ($comp['@serie'] ?? '') . '-' . ($comp['@folio'] ?? ''),
                'uuid'            => $uuid,
                'regimenEmisor'   => $emisor['@regimenfiscal'] ?? '',
                'rfcEmisor'       => $emisor['@rfc']    ?? '',
                'nombreEmisor'    => $emisor['@nombre'] ?? '',
                'cpEmisor'        => $comp['@lugarexpedicion'] ?? '',
                'tipoPersona'     => $tipoPersona,
                'regimenReceptor' => $receptor['@regimenfiscalreceptor']    ?? '',
                'rfcReceptor'     => $receptor['@rfc']                      ?? '',
                'nombreReceptor'  => $receptor['@nombre']                   ?? '',
                'cpReceptor'      => $receptor['@domiciliofiscalreceptor']  ?? '',
                'descripcion'     => $concepto['@descripcion'] ?? '',
                'objetoImp'       => $concepto['@objetoimp'] ?? '',
                'baseIVA16'       => $totalesNode['@totaltrasladosbaseiva16']     ?? '',
                'impIVA16'        => $totalesNode['@totaltrasladosimpuestoiva16'] ?? '',
                'retIVA'          => $totalesNode['@totalretencionesiva']  ?? '',
                'retISR'          => $totalesNode['@totalretencionesisr']  ?? '',
                'totalPagos'      => $totalesNode['@montototalpagos']      ?? '',
                'estadoSat'       => $estadoSat,
                'fechaCancelacion' => $fechaCancelacion,
                'canceladoTipo'   => $canceladoTipo,
            ];

            // Cada nodo <pago> aporta su propia @fechapago, forma de pago y traslado.
            foreach ($pagoNodes as $pagoNode) {
                $pagoNode   = (array)$pagoNode;
                $impuestosP = (array)($pagoNode["pago{$ver}:impuestosp"] ?? []);
                $trasladosP = (array)($impuestosP["pago{$ver}:trasladosp"] ?? []);
                $trasladoP  = (array)($trasladosP["pago{$ver}:trasladop"]  ?? []);

                $doctoRel = $pagoNode["pago{$ver}:doctorelacionado"] ?? [];
                if (empty($doctoRel)) continue;

                // Normalizar: un solo doc o varios
                $doctoRels = isset($doctoRel['@iddocumento'])
                    ? [$doctoRel]
                    : array_values((array)$doctoRel);

                // La @fechapago corresponde a este nodo <pago>; el filtro por fecha
                // de pago se aplica después renglón por renglón (aplicarFiltros).
                $base = array_merge($baseComprobante, [
                    'formaDePagoP' => $pagoNode['@formadepagop'] ?? '',
                    'tasaOcuotaP'  => $trasladoP['@tasaocuotap'] ?? '',
                    'fechaPago'    => $pagoNode['@fechapago'] ?? '',
                ]);

                foreach ($doctoRels as $dr) {
                    $dr = (array)$dr;

                    $impDR      = (array)($dr["pago{$ver}:impuestosdr"]  ?? []);
                    $trasladoDR = (array)(((array)($impDR["pago{$ver}:trasladosdr"] ?? []))["pago{$ver}:trasladodr"] ?? []);

                    $importeDRFloat = (float)($dr['@importedr'] ?? $trasladoDR['@importedr'] ?? 0);
                    $impPagadoFloat = (float)($dr['@imppagado'] ?? 0);
                    $divisor        = $impPagadoFloat - $importeDRFloat;
                    $tasaEfectiva   = ($divisor != 0) ? round($importeDRFloat / $divisor, 6) : '';

                    // Buscar documento relacionado en EmitidasSAT
                    $metodoPago      = 'N/A';
                    $estadoOrigen    = '';
                    $categoriaOrigen = '';
                    $uuidRel         = $dr['@iddocumento'] ?? '';

                    if (!empty($uuidRel)) {
                        $docRel = Emitida::where('_id', $uuidRel)->first();
                        if ($docRel) {
                            $dcComp          = (array)($docRel->comprobante ?? []);
                            $metodoPago      = $dcComp['@metodopago']  ?? 'N/A';
                            $estadoOrigen    = $docRel->{'@estadosat'} ?? '';
                            $categoriaOrigen = IngresoMapper::obtenerCategoria($dcComp);
                        }
                    }

                    $rows[] = array_merge($base, [
                        'num'            => $num,
                        'uuidRel'        => $uuidRel,
                        'serieRel'       => $dr['@serie'] ?? '',
                        'folioRel'       => $dr['@folio'] ?? '',
                        'metodoPagoOrig' => $metodoPago,
                        'estadoOrigen'   => $estadoOrigen,
                        'catOrigen'      => $categoriaOrigen,
                        'tasaEfectiva'   => $tasaEfectiva,
                        'saldoAnt'       => $dr['@impsaldoant']     ?? '',
                        'impPagado'      => $dr['@imppagado']       ?? '',
                        'saldoInsol'     => $dr['@impsaldoinsoluto'] ?? '',
                        'objetoImpDR'    => $dr['@objetoimpdr']     ?? '',
                        'tasaOcuotaDR'   => $trasladoDR['@tasaocuotadr'] ?? '',
                        'impuestoDR'     => $trasladoDR['@impuestodr']   ?? '',
                        'importeDR'      => $trasladoDR['@importedr']    ?? '',
                        'baseDR'         => $trasladoDR['@basedr']       ?? '',
                    ]);
                    $num++;
                }
            }
        }

        return $rows;
    }

    private function aplicarFiltros(array $rows, Request $request): array
    {
        $nombreReceptor = trim($request->input('nombre_receptor', ''));
        $rfcReceptor    = strtoupper(trim($request->input('rfc_receptor', '')));
        $formadepagop   = trim($request->input('formadepagop', ''));
        $estadosat      = trim($request->input('estadosat', ''));
        $uuidRel        = strtoupper(trim($request->input('uuid_relacionado', '')));
        $fpi = $request->filled('fecha_pago_inicial') ? Carbon::parse($request->fecha_pago_inicial)->toDateString() : null;
        $fpf = $request->filled('fecha_pago_final')   ? Carbon::parse($request->fecha_pago_final)->toDateString()   : null;

        if (!$nombreReceptor && !$rfcReceptor && !$formadepagop && !$estadosat && !$uuidRel && !$fpi && !$fpf) {
            return $rows;
        }

        return array_values(array_filter($rows, function ($row) use (
            $nombreReceptor, $rfcReceptor, $formadepagop, $estadosat, $uuidRel, $fpi, $fpf
        ) {
            if ($nombreReceptor && stripos($row['nombreReceptor'] ?? '', $nombreReceptor) === false) return false;
            if ($rfcReceptor    && strcasecmp($row['rfcReceptor'] ?? '', $rfcReceptor) !== 0) return false;
            if ($formadepagop   && strcasecmp($row['formaDePagoP'] ?? '', $formadepagop) !== 0) return false;
            if ($estadosat      && strcasecmp($row['estadoSat'] ?? '', $estadosat) !== 0) return false;
            if ($uuidRel        && stripos(strtoupper($row['uuidRel'] ?? ''), $uuidRel) === false) return false;
            // Filtro por fecha de pago (@fechapago): compara la parte AAAA-MM-DD.
            $fechaPagoDia = substr($row['fechaPago'] ?? '', 0, 10);
            if ($fpi && ($fechaPagoDia === '' || $fechaPagoDia < $fpi)) return false;
            if ($fpf && ($fechaPagoDia === '' || $fechaPagoDia > $fpf)) return false;
            return true;
        }));
    }
}

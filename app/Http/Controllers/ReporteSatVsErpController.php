<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Empresa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Config;
use App\Models\Recibida;
use App\Models\Emitida;
use App\Models\EmitidaMetadata;
use Carbon\Carbon;

use MongoDB\BSON\ObjectId;
use MongoDB\Driver\Exception\BulkWriteException;

use App\Traits\ObtenerCategoriaComprobante;
use App\Traits\ObtenerRetencionesComprobante;

class ReporteSatVsErpController extends Controller
{
    use ObtenerCategoriaComprobante;
    use ObtenerRetencionesComprobante;

    public function __construct()
    {
        $this->middleware('permission:reporte-sat-erp');
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $empresas = Empresa::select('id', 'razonsocial', 'rfc')
                          ->orderBy('razonsocial')
                          ->get();

        return view('reportes.sat-erp', compact('empresas'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        //
    }

    public function generar(Request $request)
    {
        $tiempoInicio = microtime(true);
        Log::info('==========================================');
        Log::info('=== INICIO DE REPORTE SAT VS ERP ===');
        Log::info('==========================================');

        $request->validate([
            'empresa_id' => 'required|exists:empresas,id',
            'fecha_inicial' => 'required|date',
            'fecha_final' => 'required|date|after_or_equal:fecha_inicial'
        ]);

        // Optimización de memoria
        ini_set('memory_limit', '512M');

        $empresa = Empresa::findOrFail($request->empresa_id);
        $fechaInicial = $request->fecha_inicial;
        $fechaFinal = $request->fecha_final;

        Log::info('Parámetros del reporte:', [
            'empresa' => $empresa->razonsocial,
            'rfc' => $empresa->rfc,
            'fecha_inicial' => $fechaInicial,
            'fecha_final' => $fechaFinal
        ]);

        try {
            // 0. Obtener totales de MongoDB Metadata
            $inicio = microtime(true);
            $documentosSatMetadata = $this->obtenerDocumentosSATMetadata($empresa->rfc, $fechaInicial, $fechaFinal);
            $tiempo = round((microtime(true) - $inicio), 3);
            Log::info("✓ obtenerDocumentosSATMetadata: {$tiempo}s");
            $totalMetadata = $documentosSatMetadata['total_uuids'];
            $sumaMetadata = $documentosSatMetadata['suma_monto'];
            $granSumaMetadata = $documentosSatMetadata['gran_suma_monto'];
            $granTotalMetadata = $documentosSatMetadata['gran_total_uuids'];

            // 1. Obtener datos de MongoDB
            $inicio = microtime(true);
            $documentosSat = $this->obtenerDocumentosSAT($empresa->rfc, $fechaInicial, $fechaFinal);
            $tiempo = round((microtime(true) - $inicio), 3);
            Log::info("✓ obtenerDocumentosSAT: {$tiempo}s");
            $totalSAT = $documentosSat['total_uuids'];
            $sumaSAT = $documentosSat['suma_monto'];
            $granSumaSAT = $documentosSat['gran_suma_monto'];
            $granTotalSAT = $documentosSat['gran_total_uuids'];

            // Calcular porcentaje de completitud
            $porcentaje = $granTotalMetadata > 0 ? ($granTotalSAT / $granTotalMetadata) * 100 : 0;
            $porcentajeRedondeadoSAT = round($porcentaje, 2); // 2 decimales

            // Lista de UUIDs diferentes entre $documentosSatMetadata['documentos'] y $documentosSat['documentos']
            $uuidsDiferentes = array_udiff(
                $documentosSatMetadata['documentos'],
                $documentosSat['documentos'],
                fn($a, $b) => $a['_id'] <=> $b['_id']
            );

            // 2. Obtener código de empresa desde EmpresasFiscal
            $inicio = microtime(true);
            $codigoEmpresa = null;
            $codigoEmpresa = $this->obtenerCodigoEmpresa($empresa->rfc);
            $tiempo = round((microtime(true) - $inicio), 3);
            Log::info("✓ obtenerCodigoEmpresa: {$tiempo}s");

            if (!$codigoEmpresa) {
                return back()->with('error', 'No se encontró el código de empresa para el RFC: ' . $empresa->rfc);
            }

            // 3. Obtener datos de SQL Server
            $inicio = microtime(true);
            $documentosErp = [];
            $documentosErp = $this->obtenerDocumentosErp($codigoEmpresa, $fechaInicial, $fechaFinal);
            $tiempo = round((microtime(true) - $inicio), 3);
            Log::info("✓ obtenerDocumentosErp: {$tiempo}s");
            #dd($codigoEmpresa, $fechaInicial, $fechaFinal, $documentosErp);

            // Calcular porcentaje de completitud de SAT vs ERP
            $porcentaje = $documentosErp['total_uuids'] > 0 ? ($documentosSat['total_uuids'] / $documentosErp['total_uuids']) * 100 : 0;
            $porcentajeRedondeadoERP = round($porcentaje, 2); // 2 decimales

            // 4. Comparar y generar diferencias
            $inicio = microtime(true);
            $soloEnSat = $this->obtenerSoloEnSat($documentosSat['documentos'], $documentosErp['documentos']);
            $tiempo = round((microtime(true) - $inicio), 3);
            Log::info("✓ obtenerSoloEnSat: {$tiempo}s");

            $inicio = microtime(true);
            $soloEnErp = $this->obtenerSoloEnErp($documentosSat['documentos'], $documentosErp['documentos']);
            $tiempo = round((microtime(true) - $inicio), 3);
            Log::info("✓ obtenerSoloEnErp: {$tiempo}s");

            // 5. Obtener documentos con diferencias en valores
            $inicio = microtime(true);
            $documentosConDiferencias = $this->obtenerDocumentosConDiferencias($documentosSat['documentos'], $documentosErp['documentos']);
            $tiempo = round((microtime(true) - $inicio), 3);
            Log::info("✓ obtenerDocumentosConDiferencias: {$tiempo}s");

            // 6. Detectar aplicaciones de anticipo incorrectas
            $inicio = microtime(true);
            $aplicacionesAnticipoIncorrectas = $this->obtenerAplicacionesAnticipoIncorrectas($documentosSat['documentos']);
            $tiempo = round((microtime(true) - $inicio), 3);
            Log::info("✓ obtenerAplicacionesAnticipoIncorrectas: {$tiempo}s");

            $tiempoTotal = round((microtime(true) - $tiempoInicio), 3);
            Log::info('==========================================');
            Log::info("=== TIEMPO TOTAL DEL REPORTE: {$tiempoTotal}s ===");
            Log::info('==========================================');

            // --- Preparar variables para reporte-emitidas-tabla ---

            // Índice de documentos ERP por UUID (para match con SAT)
            $erpIndexByUuid = [];
            foreach ($documentosErp['documentos'] as $erpDoc) {
                $erpDoc = (array) $erpDoc;
                $uuidErp = strtoupper(trim($erpDoc['DUUID'] ?? ''));
                if ($uuidErp) {
                    $erpIndexByUuid[$uuidErp] = $erpDoc;
                }
            }

            // Construir $emitidas con @view por documento
            $emitidas = collect(array_map(function ($doc) use ($erpIndexByUuid) {
                $uuid     = strtoupper(trim($doc['_id'] ?? ''));
                $erpMatch = [];
                if (isset($erpIndexByUuid[$uuid])) {
                    $erp      = $erpIndexByUuid[$uuid];
                    $erpMatch = [
                        'modulo'       => $erp['DMODULO']         ?? '',
                        'serie_folio'  => $erp['DSSerie']         ?? '',
                        'mov'          => $erp['DMovID']           ?? '',
                        'importe'      => (float) ($erp['DTotal']       ?? 0),
                        'impuesto1'    => (float) ($erp['DImpuesto1T']  ?? 0),
                        'estatus'      => $erp['DEstatus']         ?? '',
                        'uuid'         => $erp['DUUID']            ?? '',
                        'fecha_emision'=> $erp['DFechaEmision']    ?? '',
                        'rfc'          => $erp['DCteProvRFC']       ?? '',
                        'nombre'       => $erp['DCteProvNombre']    ?? '',
                    ];
                }
                $doc['@view'] = \App\Helpers\EmitidaMapper::toView($doc, $erpMatch);
                return $doc;
            }, $documentosSat['documentos']));

            $totalEmitidas = count($documentosSat['documentos']);

            // Transformar $soloEnSat → $satSinErp (formato plano para la tabla)
            $satSinErp = array_values(array_map(function ($doc) {
                $comp      = $doc['comprobante'] ?? [];
                $emisor    = $comp['cfdi:emisor']   ?? [];
                $receptor  = $comp['cfdi:receptor'] ?? [];
                $tfd       = $comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? [];
                $impuestos = $comp['cfdi:impuestos'] ?? [];
                $conceptos = $comp['cfdi:conceptos']['cfdi:concepto'] ?? [];
                return [
                    'tipo'                  => $comp['@tipodecomprobante'] ?? '',
                    'metodo'                => $comp['@metodopago']        ?? '',
                    'forma_pago'            => $comp['@formapago']         ?? '',
                    'fecha_factura'         => substr($comp['@fecha'] ?? '', 0, 10),
                    'fecha_timbrado'        => substr($tfd['@fechatimbrado'] ?? '', 0, 10),
                    'folio_fiscal'          => $doc['_id'] ?? '',
                    'regimen_fiscal_emisor' => $emisor['@regimenfiscal'] ?? '',
                    'emisor'                => $emisor['@nombre']        ?? '',
                    'emisor_rfc'            => $emisor['@rfc']           ?? '',
                    'receptor'              => $receptor['@nombre']      ?? '',
                    'receptor_rfc'          => $receptor['@rfc']         ?? '',
                    'concepto'              => $conceptos['@descripcion']
                                              ?? ($conceptos[0]['@descripcion'] ?? ''),
                    'subtotal'              => (float) ($comp['@subtotal'] ?? 0),
                    'iva'                   => (float) ($impuestos['@totalimpuestostrasladados'] ?? 0),
                    'descuento'             => (float) ($comp['@descuento'] ?? 0),
                    'total'                 => (float) ($comp['@total']    ?? 0),
                    'estado_cfdi'           => $doc['@estadosat']         ?? '',
                    'fecha_cancelacion'     => $doc['@fechadecancelacion'] ?? '',
                    'categoria'             => $doc['@categoria']          ?? '',
                ];
            }, $soloEnSat));

            // Transformar $soloEnErp → $erpSinSat (formato plano para la tabla)
            $erpSinSat = array_values(array_map(function ($doc) {
                $doc = (array) $doc;
                return [
                    'empresa'               => '',
                    'modulo'                => $doc['DMODULO']         ?? '',
                    'mov'                   => $doc['DMovID']           ?? '',
                    'serie'                 => $doc['DSSerie']          ?? '',
                    'folio'                 => '',
                    'uuid'                  => $doc['DUUID']            ?? '',
                    'fecha_emision'         => $doc['DFechaEmision']    ?? '',
                    'importe'               => (float) ($doc['DTotal']  ?? 0),
                    'rfc'                   => $doc['DCteProvRFC']       ?? '',
                    'nombre'                => $doc['DCteProvNombre']    ?? '',
                    'estatus'               => $doc['DEstatus']          ?? '',
                    'sat_uuid_found'        => false,
                    'sat_serie_folio_found' => false,
                ];
            }, $soloEnErp));

            // Construir $stats
            $satUnmatched = count($soloEnSat);
            $erpUnmatched = count($soloEnErp);
            $erpTotal     = $documentosErp['total_uuids'];
            $satMatched   = $totalSAT - $satUnmatched;
            $erpMatched   = $erpTotal  - $erpUnmatched;
            $stats = [
                'sat_total'           => $totalSAT,
                'sat_total_monto'     => $sumaSAT,
                'sat_matched'         => $satMatched,
                'sat_match_rate'      => $totalSAT > 0 ? round($satMatched / $totalSAT * 100, 1) : 0,
                'sat_matched_monto'   => 0,
                'sat_unmatched'       => $satUnmatched,
                'sat_unmatched_monto' => 0,
                'erp_total'           => $erpTotal,
                'erp_total_monto'     => $documentosErp['suma_total'] ?? 0,
                'erp_matched'         => $erpMatched,
                'erp_match_rate'      => $erpTotal > 0 ? round($erpMatched / $erpTotal * 100, 1) : 0,
                'erp_unmatched'       => $erpUnmatched,
                'erp_unmatched_monto' => 0,
                'diff_monto'          => $sumaSAT - ($documentosErp['suma_total'] ?? 0),
                'dup_total'           => 0,
                'sat_pages'           => 1, 'sat_page' => 1,
                'erp_pages'           => 1, 'erp_page' => 1,
                'dup_pages'           => 1,
            ];

            $fechaInicialCarbon = Carbon::parse($fechaInicial);
            $fechaFinalCarbon   = Carbon::parse($fechaFinal);

            return view('reportes.reporte-emitidas-tabla', [
                'empresa'       => $empresa,
                'fechaInicial'  => $fechaInicialCarbon,
                'fechaFinal'    => $fechaFinalCarbon,
                'emitidas'      => $emitidas,
                'totalEmitidas' => $totalEmitidas,
                'satSinErp'     => $satSinErp,
                'erpSinSat'     => $erpSinSat,
                'duplicados'    => [],
                'stats'         => $stats,
                'mainPages'     => 1,
            ]);

        } catch (\Exception $e) {
            Log::error('Error en reporte SAT vs ERP: ' . $e->getMessage());
            return back()->with('error', 'Error al generar el reporte: ' . $e->getMessage());
        }
    }

    private function obtenerDocumentosSATMetadata($rfc, $fechaInicial, $fechaFinal)
    {
        try {
            // Configurar la conexión MongoDB para la base de datos específica (RFC)
            Config::set('database.connections.mongodb.database', $rfc);
            app('db')->purge('mongodb');

            $fechaInicialCarbon = Carbon::parse($fechaInicial)->startOfDay();
            $fechaFinalCarbon = Carbon::parse($fechaFinal)->endOfDay();

            $conditions = [
                'RfcEmisor' => $rfc,
                'EfectoComprobante' => ['$in' => ['I', 'E', 'P ']],
                'FechaEmision' => [
                    '$gte' => $fechaInicialCarbon->toDateString().' 00:00:00',
                    '$lte' => $fechaFinalCarbon->toDateString().' 23:59:59'
                ],
            ];

            $query = EmitidaMetadata::where($conditions)->select(['_id', 'Monto'])->get();

            // Solo obtener totales
            // Obtener totales considerando 'N'
            $conditions['EfectoComprobante'] = ['$in' => ['I', 'E', 'P', 'N']];
            $queryConN = EmitidaMetadata::where($conditions)->select(['_id', 'Monto'])->get();

            return [
                'total_uuids' => $query->count(),
                'suma_monto' => (float) $query->sum('Monto'),
                'gran_total_uuids' => $queryConN->count(),
                'gran_suma_monto' => (float) $queryConN->sum('comprobante.@total'),
                'documentos' => $query->toArray()
            ];

         } catch (\Exception $e) {
             Log::error('Error consultando MongoDB Metadata: ' . $e->getMessage());
             throw $e;
         }
    }

    private function obtenerDocumentosSAT($rfc, $fechaInicial, $fechaFinal)
    {
        $tiempoInicioFuncion = microtime(true);

        try {
            // Configurar la conexión MongoDB para la base de datos específica (RFC)
            $inicio = microtime(true);
            Config::set('database.connections.mongodb.database', $rfc);
            app('db')->purge('mongodb');
            $tiempo = round((microtime(true) - $inicio), 3);
            Log::info("  - Configurar conexión MongoDB: {$tiempo}s");

            $fechaInicialCarbon = Carbon::parse($fechaInicial)->startOfDay();
            $fechaFinalCarbon = Carbon::parse($fechaFinal)->endOfDay();

            $conditions = [
                'comprobante.cfdi:emisor.@rfc' => $rfc,
                'comprobante.@tipodecomprobante' => ['$in' => ['I', 'E', 'P']],
                'comprobante.@fecha' => [
                    '$gte' => $fechaInicialCarbon->toDateString().'T00:00:00',
                    '$lte' => $fechaFinalCarbon->toDateString().'T23:59:59'
                ],
            ];

            // OPTIMIZACIÓN: Solo campos necesarios para la vista sat-erp-resultado.blade.php
            $inicio = microtime(true);
            $query = Emitida::where($conditions)
                ->select([
                    // Campos básicos requeridos
                    '_id',
                    'comprobante.@serie',
                    'comprobante.@folio',
                    'comprobante.@fecha',
                    'comprobante.@tipodecomprobante',
                    'comprobante.@metodopago',
                    'comprobante.@formapago',
                    'comprobante.@subtotal',
                    'comprobante.@descuento',
                    'comprobante.@total',
                    'comprobante.@usocfdi',
                    'comprobante.@moneda',

                    // Emisor y Receptor
                    'comprobante.cfdi:emisor',
                    'comprobante.cfdi:receptor',

                    // Timbrado fiscal
                    'comprobante.cfdi:complemento.tfd:timbrefiscaldigital.@uuid',
                    'comprobante.cfdi:complemento.tfd:timbrefiscaldigital.@fechatimbrado',

                    // Venta de vehículos (si existe)
                    'comprobante.cfdi:conceptos.cfdi:concepto.cfdi:complementoconcepto.ventavehiculos:ventavehiculos',

                    // Vehículo usado (si existe)
                    'comprobante.cfdi:complemento.vehiculousado:vehiculousado.@niv',
                    'comprobante.cfdi:complemento.vehiculousado:vehiculousado.@modelo',
                    'comprobante.cfdi:complemento.vehiculousado:vehiculousado.@montoadquisicion',
                    'comprobante.cfdi:complemento.vehiculousado:vehiculousado.@valor',

                    // Complemento de pagos (si existe)
                    'comprobante.cfdi:complemento.pago20:pagos.pago20:totales.@totaltrasladosbaseiva16',
                    'comprobante.cfdi:complemento.pago20:pagos.pago20:totales.@totaltrasladosimpuestoiva16',
                    'comprobante.cfdi:complemento.pago20:pagos.pago20:totales.@montototalpagos',
                    'comprobante.cfdi:complemento.pago10:pagos.pago10:pago.@monto',

                    // Conceptos
                    'comprobante.cfdi:conceptos.cfdi:concepto.@descripcion',
                    'comprobante.cfdi:conceptos.cfdi:concepto.@claveprodserv',

                    // Impuestos (nodo completo, evita colisión con sub-campos)
                    'comprobante.cfdi:impuestos',

                    // CFDI Relacionados (nodo completo)
                    'comprobante.cfdi:cfdirelacionados',

                    // Addenda
                    'comprobante.cfdi:addenda.addenda.foliosamda.folio.@numero',

                    // Estados y fechas
                    '@estadosat',
                    '@fechadecancelacion',
                ])
                ->orderBy('comprobante.@fecha', 'desc')
                ->get();

            $tiempo = round((microtime(true) - $inicio), 3);
            $cantidadDocs = $query->count();
            Log::info("  - Query MongoDB Emitida: {$tiempo}s ({$cantidadDocs} docs)");

                // Agregar categoría a cada documento
                $inicio = microtime(true);
                $documentosConCategoria = $query->map(function($documento) {
                    $docArray = $documento->toArray();

                // Agregar la categoría usando el trait
                $docArray['@categoria'] = $this->obtenerCategoriaComprobante($docArray);

                // Agregar retenciones
                $docArray['retenciones'] = $this->obtenerRetenciones($docArray);

                // Agregar resumen de impuestos
                $docArray['resumen_impuestos'] = $this->obtenerResumenImpuestos($docArray);

                return $docArray;
            })->toArray();

            $tiempo = round((microtime(true) - $inicio), 3);
            Log::info("  - Procesar categorías e impuestos: {$tiempo}s");

            // Obtener suma de totales de la consulta por categoria
            $inicio = microtime(true);
            $totalesPorCategoria = $this->calcularTotalesPorCategoria($documentosConCategoria);
            $tiempo = round((microtime(true) - $inicio), 3);
            Log::info("  - Calcular totales por categoría: {$tiempo}s");

            // Obtener totales considerando 'N'
            $inicio = microtime(true);
            $conditions['comprobante.@tipodecomprobante'] = ['$in' => ['I', 'E', 'P', 'N']];
            $queryConNomina = Emitida::where($conditions)->select(['_id', 'comprobante.@total'])->get();
            $tiempo = round((microtime(true) - $inicio), 3);
            Log::info("  - Query con Nómina: {$tiempo}s");

            $tiempoTotalFuncion = round((microtime(true) - $tiempoInicioFuncion), 3);
            Log::info("  TOTAL obtenerDocumentosSAT: {$tiempoTotalFuncion}s");

            return [
                'total_uuids' => $query->count(),
                'suma_monto' => (float) $query->sum('comprobante.@total'),
                'gran_total_uuids' => $queryConNomina->count(),
                'gran_suma_monto' => (float) $queryConNomina->sum('comprobante.@total'),
                'documentos' => $documentosConCategoria,
                'totales_por_categoria' => $totalesPorCategoria,
            ];

        } catch (\Exception $e) {
            Log::error('Error consultando MongoDB: ' . $e->getMessage());
            throw $e;
        }
    }

    private function obtenerCodigoEmpresa($rfc)
    {
        try {
            return DB::connection('ALDEN_BI_sqlsrv')
                     ->table('EmpresasFiscal')
                     ->where('RFC', $rfc)
                     ->value('Empresa');
        } catch (\Exception $e) {
            Log::error('Error consultando EmpresasFiscal: ' . $e->getMessage());
            throw $e;
        }
    }

    private function obtenerDocumentosErp($codigoEmpresa, $fechaInicial, $fechaFinal)
    {
        try {
            // Convertir fechas al formato correcto para SQL Server
            $fechaInicialFormatted = Carbon::parse($fechaInicial)->format('Y-m-d');
            $fechaFinalFormatted = Carbon::parse($fechaFinal)->format('Y-m-d');

            // Obtener movimientos de las empresas
            $nombreConexion = 'ALDEN_BI_sqlsrv';
            if (array_key_exists($nombreConexion, config('database.connections'))) {
                $query = DB::connection($nombreConexion)
                    ->table('AldenDWHFiscal')
                    ->where('DEmpresa', $codigoEmpresa)
                    ->whereDate('DFechaEmision', '>=', $fechaInicialFormatted)
                    ->whereDate('DFechaEmision', '<=', $fechaFinalFormatted)
                    ->whereIn('DMODULO', ['VTAS', 'CXCF'])
                    #->whereNotNull('DUUID')
                    ->select(
                        'DMovID',
                        'DUUID',
                        'DFechaEmision',
                        'DSubtotal',
                        'DImpuestosT',
                        'DImpuesto1T',
                        'DImpuesto2T',
                        'DTotal',
                        'DCteProvNombre',
                        'DCteProvRFC',
                        'DSSerie',
                        'DEstatus'
                    )
                    ->get();

                    // Detectar y analizar duplicados y se muestran en storage/logs/laravel.log
                    #$this->analizarDuplicados($query, $codigoEmpresa);
            }

            return [
                'total_uuids' => $query->count(),
                'suma_subtotal' => (float) $query->sum('DSubtotal'),
                'suma_impuestos' => (float) $query->sum('DImpuestosT'),
                'suma_total' => (float) $query->sum('DTotal'),
                'documentos' => $query->toArray()
            ];
        } catch (\Exception $e) {
            Log::error('Error consultando Base de Datos de ERP: ' . $e->getMessage());
            throw $e;
        }
    }

    private function obtenerSoloEnSat($documentosSat, $documentosErp)
    {
        $tiempoInicio = microtime(true);

        // Extraer UUIDs de SQL Server (usar DUUID, no uuid)
        $inicio = microtime(true);
        $uuidsErp = [];
        foreach ($documentosErp as $doc) {
            $uuidsErp[] = is_object($doc) ? $doc->DUUID : $doc['DUUID'];
        }
        $tiempo = round((microtime(true) - $inicio), 3);
        Log::info("  - Extraer UUIDs ERP: {$tiempo}s");

        $inicio = microtime(true);
        $resultado = array_filter($documentosSat, function($doc) use ($uuidsErp) {
            $satId = $doc['_id'];
            $encontrado = in_array($satId, $uuidsErp);
            return !$encontrado; // Solo los que NO están en ERP
        });
        $tiempo = round((microtime(true) - $inicio), 3);
        $cantidadSoloSat = count($resultado);
        Log::info("  - Filtrar documentos: {$tiempo}s ({$cantidadSoloSat} docs solo en SAT)");


        // Eliminar documentos que sí existen en ERP (por si acaso) en base al UUID
        // OPTIMIZACIÓN: Consultas en lotes (chunks) para evitar límite de 2100 parámetros SQL Server
        $inicio = microtime(true);
        if (!empty($resultado)) {
            $nombreConexion = 'ALDEN_BI_sqlsrv';

            // Extraer todos los UUIDs a verificar
            $uuidsAVerificar = array_map(function($doc) {
                return $doc['_id'];
            }, $resultado);

            // Dividir en chunks de 2000 para evitar límite de SQL Server (2100 parámetros)
            $chunkSize = 2000;
            $uuidsExistentesEnErp = [];
            $chunks = array_chunk($uuidsAVerificar, $chunkSize);

            foreach ($chunks as $chunk) {
                $uuidsEncontrados = DB::connection($nombreConexion)
                    ->table('AldenDWHFiscal')
                    ->whereIn('DUUID', $chunk)
                    ->pluck('DUUID')
                    ->toArray();

                $uuidsExistentesEnErp = array_merge($uuidsExistentesEnErp, $uuidsEncontrados);
            }

            // Crear set para búsqueda rápida
            $uuidsExistentesSet = array_flip($uuidsExistentesEnErp);

            // Filtrar resultado eliminando los que sí existen en ERP
            $resultado = array_filter($resultado, function($doc) use ($uuidsExistentesSet) {
                return !isset($uuidsExistentesSet[$doc['_id']]);
            });

            $cantidadEliminados = count($uuidsExistentesEnErp);
            $cantidadFinal = count($resultado);
            $cantidadChunks = count($chunks);
            Log::info("  - Verificar existencia en ERP ({$cantidadChunks} lotes): eliminados {$cantidadEliminados}, final {$cantidadFinal}");
        }
        $tiempo = round((microtime(true) - $inicio), 3);
        Log::info("  - Tiempo verificación en ERP: {$tiempo}s");

        $tiempoTotal = round((microtime(true) - $tiempoInicio), 3);
        Log::info("  TOTAL obtenerSoloEnSat: {$tiempoTotal}s");

        return $resultado;
    }

    private function obtenerSoloEnErp($docsSat, $docsErp)
    {
        $tiempoInicio = microtime(true);

        // 1. Extraer UUIDs de MongoDB
        $inicio = microtime(true);
        $uuidsSat = array_map(function($doc) {
            return $doc['_id'];
        }, $docsSat);

        // Convertir a conjunto para búsqueda más rápida
        $uuidsSatSet = array_flip($uuidsSat);
        $tiempo = round((microtime(true) - $inicio), 3);
        Log::info("  - Extraer y preparar UUIDs SAT: {$tiempo}s");

        // Filtrar documentos ERP que NO están en SAT
        $inicio = microtime(true);
        $resultado = array_filter($docsErp, function($doc) use ($uuidsSatSet) {
            $erpUuid = is_object($doc) ? $doc->DUUID : $doc['DUUID'];
            return !isset($uuidsSatSet[$erpUuid]); // Más eficiente que in_array
        });
        $tiempo = round((microtime(true) - $inicio), 3);
        $cantidadSoloErp = count($resultado);
        Log::info("  - Filtrar docs ERP: {$tiempo}s ({$cantidadSoloErp} docs solo en ERP)");

        // Recorrer $resultado y buscar el UUID en modelo Emitida
        // OPTIMIZACIÓN: Consultas en lotes (chunks) para mejor rendimiento
        $inicio = microtime(true);
        if (!empty($resultado)) {
            // Extraer todos los UUIDs a verificar
            $uuidsAVerificar = array_map(function($doc) {
                return is_object($doc) ? $doc->DUUID : $doc['DUUID'];
            }, $resultado);

            // Dividir en chunks de 2000 por consistencia (aunque MongoDB no tiene el límite de SQL Server)
            $chunkSize = 2000;
            $uuidsExistentesEnMongo = [];
            $chunks = array_chunk($uuidsAVerificar, $chunkSize);

            foreach ($chunks as $chunk) {
                $uuidsEncontrados = Emitida::whereIn('_id', $chunk)
                    ->pluck('_id')
                    ->toArray();

                $uuidsExistentesEnMongo = array_merge($uuidsExistentesEnMongo, $uuidsEncontrados);
            }

            // Crear set para búsqueda rápida
            $uuidsExistentesSet = array_flip($uuidsExistentesEnMongo);

            // Filtrar resultado eliminando los que sí existen en MongoDB
            $resultado = array_filter($resultado, function($doc) use ($uuidsExistentesSet) {
                $uuid = is_object($doc) ? $doc->DUUID : $doc['DUUID'];
                return !isset($uuidsExistentesSet[$uuid]);
            });

            $cantidadEliminados = count($uuidsExistentesEnMongo);
            $cantidadFinal = count($resultado);
            $cantidadChunks = count($chunks);
            Log::info("  - Verificar existencia en MongoDB ({$cantidadChunks} lotes): eliminados {$cantidadEliminados}, final {$cantidadFinal}");
        }
        $tiempo = round((microtime(true) - $inicio), 3);
        Log::info("  - Tiempo verificación en MongoDB: {$tiempo}s");

        $tiempoTotal = round((microtime(true) - $tiempoInicio), 3);
        Log::info("  TOTAL obtenerSoloEnErp: {$tiempoTotal}s");

        return $resultado;
    }

    /**
     * Compara documentos SAT vs ERP y encuentra diferencias en montos
     *
     * @param array $documentosSat
     * @param array $documentosErp
     * @return array
     */
    private function obtenerDocumentosConDiferencias($documentosSat, $documentosErp)
    {
        $tiempoInicio = microtime(true);
        $diferencias = [];

        try {
            // Crear índice de documentos ERP por UUID para búsqueda rápida
            $inicio = microtime(true);
            $indiceErp = [];
            foreach ($documentosErp as $docErp) {
                $uuid = is_object($docErp) ? $docErp->DUUID : $docErp['DUUID'];
                $indiceErp[$uuid] = $docErp;
            }
            $tiempo = round((microtime(true) - $inicio), 3);
            Log::info("  - Crear índice ERP: {$tiempo}s");

            Log::info('Iniciando comparación de diferencias:', [
                'documentos_sat' => count($documentosSat),
                'documentos_erp' => count($documentosErp),
                'indice_erp_creado' => count($indiceErp)
            ]);

            // Comparar cada documento SAT con su contraparte ERP
            $inicio = microtime(true);
            foreach ($documentosSat as $docSat) {
                $uuidSat = $docSat['_id'];

                // Verificar si existe en ERP
                if (isset($indiceErp[$uuidSat])) {
                    $docErp = $indiceErp[$uuidSat];

                    // Extraer valores para comparación
                    $comparacion = $this->compararValoresDocumento($docSat, $docErp);

                    // Si hay diferencias, agregar al resultado
                    if ($comparacion['tiene_diferencias']) {
                        $diferencias[] = [
                            'uuid' => $uuidSat,
                            'documento_sat' => $docSat,
                            'documento_erp' => $docErp,
                            'diferencias' => $comparacion['diferencias'],
                            'resumen_diferencias' => $comparacion['resumen'],
                            'valores_calculados_sat' => $comparacion['valores_sat'],
                            'valores_calculados_erp' => $comparacion['valores_erp']
                        ];
                    }
                }
            }
            $tiempo = round((microtime(true) - $inicio), 3);
            Log::info("  - Comparar documentos: {$tiempo}s");

            $tiempo = round((microtime(true) - $inicio), 3);
            Log::info("  - Comparar documentos: {$tiempo}s");

            Log::info('Comparación completada:', [
                'documentos_con_diferencias' => count($diferencias)
            ]);

            $tiempoTotal = round((microtime(true) - $tiempoInicio), 3);
            Log::info("  TOTAL obtenerDocumentosConDiferencias: {$tiempoTotal}s");

            return $diferencias;

        } catch (\Exception $e) {
            Log::error('Error comparando documentos: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Compara los valores específicos entre un documento SAT y ERP
     *
     * @param array $docSat
     * @param object|array $docErp
     * @return array
     */
    private function compararValoresDocumento($docSat, $docErp)
    {
        try {
            // Verificar si es complemento de pagos
            $tipoComprobante = $docSat['comprobante']['@tipodecomprobante'] ?? '';
            $esComplementoPagos = $tipoComprobante === 'P';

            // Extraer valores SAT
            if ($esComplementoPagos) {
                // Para complementos de pagos, intentar múltiples rutas posibles
                $satSubtotal = 0;

                // Intentar Pagos 2.0 - múltiples variaciones
                $rutasPagos20 = [
                    $docSat['comprobante']['cfdi:complemento']['pago20:pagos']['pago20:totales']['@totaltrasladosbaseiva16'] ?? null,
                    $docSat['comprobante']['cfdi:complemento']['pago20:pagos']['pago20:pago']['@monto'] ?? null,
                    $docSat['comprobante']['cfdi:complemento']['pago20:pagos']['pago20:pago'][0]['@monto'] ?? null,
                ];

                foreach ($rutasPagos20 as $valor) {
                    if ($valor !== null && $valor > 0) {
                        $satSubtotal = (float) $valor;
                        break;
                    }
                }

                // Si aún es 0, intentar Pagos 1.0 - múltiples variaciones
                if ($satSubtotal === 0) {
                    $rutasPagos10 = [
                        $docSat['comprobante']['cfdi:complemento']['pago10:pagos']['pago10:pago']['@monto'] ?? null,
                        $docSat['comprobante']['cfdi:complemento']['pago10:pagos']['pago10:pago'][0]['@monto'] ?? null,
                    ];

                    foreach ($rutasPagos10 as $valor) {
                        if ($valor !== null && $valor > 0) {
                            $satSubtotal = (float) $valor;
                            break;
                        }
                    }
                }

                // Si aún es 0, usar el total del comprobante como último recurso
                if ($satSubtotal === 0) {
                    $totalComprobante = (float) ($docSat['comprobante']['@total'] ?? 0);
                    if ($totalComprobante > 0) {
                        $satSubtotal = $totalComprobante;
                    }
                }

                $satSubtotalBruto = $satSubtotal;
                $satDescuento = 0; // Los complementos de pagos normalmente no tienen descuento

                // Manejar impuestos según la versión de pagos
                if (isset($docSat['comprobante']['cfdi:complemento']['pago20:pagos'])) {
                    // Para Pagos 2.0, usar el campo específico de impuestos
                    $impuestoValue = $docSat['comprobante']['cfdi:complemento']['pago20:pagos']['pago20:totales']['@totaltrasladosimpuestoiva16'] ?? null;

                    // Debug: log para ver qué valor se está obteniendo
                    \Log::info("Debug Pagos 2.0 - UUID: {$docSat['comprobante']['cfdi:complemento']['tfd:timbrefiscaldigital']['@uuid']}, Impuesto crudo: " . json_encode($impuestoValue));

                    $satImpuestos = (float) ($impuestoValue ?? 0);
                } else {
                    // Para Pagos 1.0, no comparar impuestos (establecer en null para omitir comparación)
                    $satImpuestos = null;
                }
            } else {
                // Para facturas normales (tipo I), usar lógica anterior
                $satSubtotalBruto = (float) ($docSat['comprobante']['@subtotal'] ?? 0);
                $satDescuento = (float) ($docSat['comprobante']['@descuento'] ?? 0);
                $satSubtotal = $satSubtotalBruto - $satDescuento; // Subtotal neto después del descuento
                $satImpuestos = (float) ($docSat['comprobante']['cfdi:impuestos']['@totalimpuestostrasladados'] ?? 0);
            }
            $satTotal = (float) ($docSat['resumen_impuestos']['total'] ?? $docSat['comprobante']['@total'] ?? 0);

            // Extraer valores ERP
            $erpSubtotalBase = (float) (is_object($docErp) ? $docErp->DSubtotal : $docErp['DSubtotal']);
            $erpImpuesto2T = (float) (is_object($docErp) ? ($docErp->DImpuesto2T ?? 0) : ($docErp['DImpuesto2T'] ?? 0));
            $erpSerie = is_object($docErp) ? ($docErp->DSSerie ?? '') : ($docErp['DSSerie'] ?? '');

            // Validación especial para VINs: si DSSerie contiene un VIN, sumar DImpuesto2T al subtotal
            $tieneVin = !empty($erpSerie) && strlen(trim($erpSerie)) >= 10; // VINs típicamente tienen 17 caracteres
            $erpSubtotal = $tieneVin ? ($erpSubtotalBase + $erpImpuesto2T) : $erpSubtotalBase;

            $erpImpuestos = (float) (is_object($docErp) ? ($docErp->DImpuesto1T ?? 0) : ($docErp['DImpuesto1T'] ?? 0));
            $erpTotal = (float) (is_object($docErp) ? $docErp->DTotal : $docErp['DTotal']);

            // Log para debug de VINs
            if ($tieneVin) {
                \Log::info("Documento con VIN detectado", [
                    'uuid' => $docSat['_id'],
                    'vin' => $erpSerie,
                    'subtotal_original' => $erpSubtotalBase,
                    'impuesto2t' => $erpImpuesto2T,
                    'subtotal_ajustado' => $erpSubtotal
                ]);
            }

            // Definir tolerancia para diferencias mínimas (centavos)
            $tolerancia = 0.02;

            $diferencias = [];
            $tieneDiferencias = false;

            // Comparar subtotal (ahora considerando descuento)
            if (abs($satSubtotal - $erpSubtotal) > $tolerancia) {
                $diferencias['subtotal'] = [
                    'sat' => $satSubtotal,
                    'sat_bruto' => $satSubtotalBruto,
                    'sat_descuento' => $satDescuento,
                    'erp' => $erpSubtotal,
                    'diferencia' => $satSubtotal - $erpSubtotal,
                    'diferencia_abs' => abs($satSubtotal - $erpSubtotal)
                ];
                $tieneDiferencias = true;
            }

            // Comparar impuestos trasladados (solo si $satImpuestos no es null)
            if ($satImpuestos !== null && abs($satImpuestos - $erpImpuestos) > $tolerancia) {
                $diferencias['impuestos'] = [
                    'sat' => $satImpuestos,
                    'erp' => $erpImpuestos,
                    'diferencia' => $satImpuestos - $erpImpuestos,
                    'diferencia_abs' => abs($satImpuestos - $erpImpuestos)
                ];
                $tieneDiferencias = true;
            }

            // Comparar total
            if (abs($satTotal - $erpTotal) > $tolerancia) {
                $diferencias['total'] = [
                    'sat' => $satTotal,
                    'erp' => $erpTotal,
                    'diferencia' => $satTotal - $erpTotal,
                    'diferencia_abs' => abs($satTotal - $erpTotal)
                ];
                $tieneDiferencias = true;
            }

            // Crear resumen
            $resumen = [
                'total_diferencias' => count($diferencias),
                'diferencia_total_abs' => isset($diferencias['total']) ? $diferencias['total']['diferencia_abs'] : 0,
                'campos_con_diferencias' => array_keys($diferencias),
                'descuento_aplicado' => $satDescuento > 0,
                'es_complemento_pagos' => $esComplementoPagos,
                'tipo_comprobante' => $tipoComprobante,
                'version_pagos' => $esComplementoPagos ? (isset($docSat['comprobante']['cfdi:complemento']['pago20:pagos']) ? '2.0' : '1.0') : null,
                'compara_impuestos' => $satImpuestos !== null
            ];

            return [
                'tiene_diferencias' => $tieneDiferencias,
                'diferencias' => $diferencias,
                'resumen' => $resumen,
                'valores_sat' => [
                    'subtotal_bruto' => $satSubtotalBruto,
                    'descuento' => $satDescuento,
                    'subtotal_neto' => $satSubtotal,
                    'impuestos' => $satImpuestos,
                    'total' => $satTotal,
                    'tipo_comprobante' => $tipoComprobante,
                    'es_complemento_pagos' => $esComplementoPagos,

                ],
                'valores_erp' => [
                    'subtotal_base' => $erpSubtotalBase,
                    'impuesto2t' => $erpImpuesto2T,
                    'subtotal' => $erpSubtotal,
                    'impuestos' => $erpImpuestos,
                    'total' => $erpTotal,
                    'vin' => $erpSerie,
                    'tiene_vin' => $tieneVin,
                    'ajuste_vin_aplicado' => $tieneVin
                ]
            ];

        } catch (\Exception $e) {
            Log::error('Error comparando valores de documento: ' . $e->getMessage());
            return [
                'tiene_diferencias' => false,
                'diferencias' => [],
                'resumen' => ['error' => $e->getMessage()]
            ];
        }
    }

    public static function extraerDatosVentaVehiculos($documento)
    {
        $resultado = [
            'tiene_venta_vehiculos' => false,
            'vehiculos' => []
        ];

        try {
            // Verificar que existe la estructura del concepto
            if (!isset($documento['comprobante']['cfdi:conceptos']['cfdi:concepto'])) {
                return $resultado;
            }

            $concepto = $documento['comprobante']['cfdi:conceptos']['cfdi:concepto'];

            // Verificar que existe el complemento concepto
            if (!isset($concepto['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos'])) {
                return $resultado;
            }

            $ventaVehiculos = $concepto['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos'];

            // El complemento puede ser un objeto único o un array de objetos
            $vehiculosArray = [];
            if (isset($ventaVehiculos['@version'])) {
                // Es un objeto único
                $vehiculosArray = [$ventaVehiculos];
            } else {
                // Es un array de objetos
                $vehiculosArray = $ventaVehiculos;
            }

            $resultado['tiene_venta_vehiculos'] = true;

            // Procesar cada vehículo
            foreach ($vehiculosArray as $vehiculo) {
                $datosVehiculo = [
                    'version' => $vehiculo['@version'] ?? '',
                    'clave_vehicular' => $vehiculo['@clavevehicular'] ?? '',
                    'niv' => $vehiculo['@niv'] ?? '',
                    'informacion_aduanera' => [
                        'tiene_info_aduanera' => false,
                        'numero' => '',
                        'fecha' => '',
                        'aduana' => ''
                    ]
                ];

                // Verificar si tiene información aduanera
                if (isset($vehiculo['ventavehiculos:informacionaduanera'])) {
                    $infoAduanera = $vehiculo['ventavehiculos:informacionaduanera'];
                    $datosVehiculo['informacion_aduanera'] = [
                        'tiene_info_aduanera' => true,
                        'numero' => $infoAduanera['@numero'] ?? '',
                        'fecha' => $infoAduanera['@fecha'] ?? '',
                        'aduana' => $infoAduanera['@aduana'] ?? ''
                    ];
                }

                $resultado['vehiculos'][] = $datosVehiculo;
            }

            return $resultado;

        } catch (\Exception $e) {
            Log::error('Error extrayendo datos de venta vehículos: ' . $e->getMessage());
            return $resultado;
        }
    }

    public static function obtenerClaveVehicularYNiv($documento)
    {
        $datosVehiculos = self::extraerDatosVentaVehiculos($documento);

        if ($datosVehiculos['tiene_venta_vehiculos'] && !empty($datosVehiculos['vehiculos'])) {
            $primerVehiculo = $datosVehiculos['vehiculos'][0];
            return [
                'clave_vehicular' => $primerVehiculo['clave_vehicular'],
                'niv' => $primerVehiculo['niv']
            ];
        }

        return [
            'clave_vehicular' => '',
            'niv' => ''
        ];
    }

    /**
     * Detecta aplicaciones de anticipo que relacionan a un CFDI de anticipo
     * cuando lo correcto sería que relacionen a un CFDI de tipo factura
     *
     * @param array $documentos
     * @return array
     */
    private function obtenerAplicacionesAnticipoIncorrectas($documentos)
    {
        $incorrectas = [];

        try {
            foreach ($documentos as $doc) {
                // Verificar si es una aplicación de anticipo
                $categoria = $doc['@categoria'] ?? '';

                if ($categoria === 'Aplicación de Anticipo') {
                    // Verificar si tiene CFDI relacionados
                    $cfdiRelacionados = $doc['comprobante']['cfdi:cfdirelacionados'] ?? null;

                    if ($cfdiRelacionados) {
                        // Puede ser un array de múltiples relaciones o un solo objeto
                        $relaciones = [];

                        if (isset($cfdiRelacionados['@tiporelacion'])) {
                            // Es un solo objeto de relación
                            $relaciones = [$cfdiRelacionados];
                        } else {
                            // Es un array de relaciones
                            $relaciones = $cfdiRelacionados;
                        }

                        foreach ($relaciones as $relacion) {
                            $tipoRelacion = $relacion['@tiporelacion'] ?? '';
                            $uuidsRelacionados = [];

                            // Extraer UUIDs relacionados
                            if (isset($relacion['cfdi:cfdirelacionado'])) {
                                $cfdiRel = $relacion['cfdi:cfdirelacionado'];

                                if (isset($cfdiRel['@uuid'])) {
                                    // Un solo UUID
                                    $uuidsRelacionados[] = $cfdiRel['@uuid'];
                                } else {
                                    // Múltiples UUIDs
                                    foreach ($cfdiRel as $rel) {
                                        if (isset($rel['@uuid'])) {
                                            $uuidsRelacionados[] = $rel['@uuid'];
                                        }
                                    }
                                }
                            }

                            // Verificar cada UUID relacionado
                            foreach ($uuidsRelacionados as $uuidRelacionado) {
                                // Buscar el documento relacionado en la colección
                                $docRelacionado = Emitida::where('_id', $uuidRelacionado)->first();

                                if ($docRelacionado) {
                                    $tipoComprobanteRelacionado = $docRelacionado['comprobante']['@tipodecomprobante'] ?? '';

                                    // Si el documento relacionado es un anticipo (tipo 'I' sin factura base), es incorrecto
                                    // Una aplicación de anticipo debe relacionar a una factura (tipo 'I' con conceptos)
                                    if ($tipoComprobanteRelacionado === 'I') {
                                        // Verificar si el documento relacionado es realmente un anticipo
                                        // Los anticipos típicamente tienen conceptos con descripción "Anticipo"
                                        $conceptos = $docRelacionado['comprobante']['cfdi:conceptos']['cfdi:concepto'] ?? [];
                                        $esAnticipo = false;

                                        if (!empty($conceptos)) {
                                            $primerConcepto = is_array($conceptos) && isset($conceptos[0]) ? $conceptos[0] : $conceptos;
                                            $descripcion = $primerConcepto['@descripcion'] ?? '';

                                            if (stripos($descripcion, 'anticipo') !== false ||
                                                stripos($descripcion, 'pago anticipado') !== false) {
                                                $esAnticipo = true;
                                            }
                                        }

                                        // Si relaciona a un anticipo, es incorrecto
                                        if ($esAnticipo) {
                                            $incorrectas[] = [
                                                'aplicacion_anticipo' => [
                                                    'uuid' => $doc['_id'],
                                                    'serie' => $doc['comprobante']['@serie'] ?? '',
                                                    'folio' => $doc['comprobante']['@folio'] ?? '',
                                                    'fecha' => $doc['comprobante']['@fecha'] ?? '',
                                                    'total' => $doc['comprobante']['@total'] ?? 0,
                                                    'rfc_receptor' => $doc['comprobante']['cfdi:receptor']['@rfc'] ?? '',
                                                    'receptor' => $doc['comprobante']['cfdi:receptor']['@nombre'] ?? '',
                                                    'estadosat' => $doc['@estadosat'] ?? 'Vigente',
                                                ],
                                                'anticipo_relacionado' => [
                                                    'uuid' => $uuidRelacionado,
                                                    'serie' => $docRelacionado['comprobante']['@serie'] ?? '',
                                                    'folio' => $docRelacionado['comprobante']['@folio'] ?? '',
                                                    'fecha' => $docRelacionado['comprobante']['@fecha'] ?? '',
                                                    'total' => $docRelacionado['comprobante']['@total'] ?? 0,
                                                    'descripcion_concepto' => $descripcion,
                                                    'estadosat' => $docRelacionado['@estadosat'] ?? 'Vigente',
                                                ],
                                                'tipo_relacion' => $tipoRelacion,
                                                'problema' => 'Aplicación de anticipo relaciona a un CFDI de anticipo en lugar de factura'
                                            ];
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }

            Log::info("Aplicaciones de anticipo incorrectas encontradas: " . count($incorrectas));
            return $incorrectas;

        } catch (\Exception $e) {
            Log::error('Error detectando aplicaciones de anticipo incorrectas: ' . $e->getMessage());
            return [];
        }
    }

    private function analizarDuplicados($query, $codigoEmpresa)
    {
        // Convertir a array para análisis
        $documentos = $query->toArray();

        // Agrupar por DUUID
        $gruposPorUuid = [];
        foreach ($documentos as $doc) {
            $uuid = is_object($doc) ? $doc->DUUID : $doc['DUUID'];
            if (!isset($gruposPorUuid[$uuid])) {
                $gruposPorUuid[$uuid] = [];
            }
            $gruposPorUuid[$uuid][] = $doc;
        }

        // Filtrar solo los que tienen duplicados
        $duplicados = array_filter($gruposPorUuid, function($grupo) {
            return count($grupo) > 1;
        });

        // Estadísticas generales
        $totalDocumentos = count($documentos);
        $uuidsUnicos = count($gruposPorUuid);
        $uuidsConDuplicados = count($duplicados);
        $totalRegistrosDuplicados = array_sum(array_map('count', $duplicados));

        Log::info('=== ANÁLISIS DE DUPLICADOS ERP ===', [
            'empresa' => $codigoEmpresa,
            'total_documentos' => $totalDocumentos,
            'uuids_unicos' => $uuidsUnicos,
            'uuids_con_duplicados' => $uuidsConDuplicados,
            'total_registros_duplicados' => $totalRegistrosDuplicados,
            'porcentaje_duplicados' => round(($totalRegistrosDuplicados / $totalDocumentos) * 100, 2) . '%'
        ]);

        // Analizar los primeros 10 casos de duplicados
        $contadorEjemplos = 0;
        foreach ($duplicados as $uuid => $registros) {
            if ($contadorEjemplos >= 10) break; // Limitar a 10 ejemplos

            Log::info("DUPLICADO #{$contadorEjemplos}: UUID {$uuid}", [
                'cantidad_registros' => count($registros),
                'registros' => array_map(function($reg) {
                    return [
                        'DMovID' => is_object($reg) ? $reg->DMovID : $reg['DMovID'],
                        'DFechaEmision' => is_object($reg) ? $reg->DFechaEmision : $reg['DFechaEmision'],
                        'DSubtotal' => is_object($reg) ? $reg->DSubtotal : $reg['DSubtotal'],
                        'DTotal' => is_object($reg) ? $reg->DTotal : $reg['DTotal'],
                        'DCteProvNombre' => is_object($reg) ? $reg->DCteProvNombre : $reg['DCteProvNombre']
                    ];
                }, $registros)
            ]);

            $contadorEjemplos++;
        }

        // Análisis de patrones de duplicación
        $patronesDuplicacion = [
            'mismo_movid' => 0,
            'misma_fecha' => 0,
            'mismo_total' => 0,
            'mismo_cliente' => 0,
            'completamente_identicos' => 0
        ];

        foreach ($duplicados as $uuid => $registros) {
            if (count($registros) == 2) { // Solo analizar duplicados simples (2 registros)
                $reg1 = $registros[0];
                $reg2 = $registros[1];

                // Convertir a array si son objetos
                $r1 = is_object($reg1) ? (array) $reg1 : $reg1;
                $r2 = is_object($reg2) ? (array) $reg2 : $reg2;

                if ($r1['DMovID'] == $r2['DMovID']) $patronesDuplicacion['mismo_movid']++;
                if ($r1['DFechaEmision'] == $r2['DFechaEmision']) $patronesDuplicacion['misma_fecha']++;
                if ($r1['DTotal'] == $r2['DTotal']) $patronesDuplicacion['mismo_total']++;
                if ($r1['DCteProvNombre'] == $r2['DCteProvNombre']) $patronesDuplicacion['mismo_cliente']++;

                // Verificar si son completamente idénticos (excepto claves primarias)
                $camposComparar = ['DUUID', 'DFechaEmision', 'DSubtotal', 'DImpuestosT', 'DTotal', 'DCteProvNombre', 'DCteProvRFC'];
                $sonIdenticos = true;
                foreach ($camposComparar as $campo) {
                    if (($r1[$campo] ?? '') !== ($r2[$campo] ?? '')) {
                        $sonIdenticos = false;
                        break;
                    }
                }
                if ($sonIdenticos) $patronesDuplicacion['completamente_identicos']++;
            }
        }

        Log::info('PATRONES DE DUPLICACIÓN:', $patronesDuplicacion);

        // Top 5 UUIDs con más duplicados
        $topDuplicados = array_slice(
            array_map(function($uuid, $registros) {
                return [
                    'uuid' => $uuid,
                    'cantidad' => count($registros),
                    'primer_registro' => [
                        'DMovID' => is_object($registros[0]) ? $registros[0]->DMovID : $registros[0]['DMovID'],
                        'DTotal' => is_object($registros[0]) ? $registros[0]->DTotal : $registros[0]['DTotal']
                    ]
                ];
            }, array_keys($duplicados), $duplicados),
            0, 5
        );

        // Ordenar por cantidad descendente
        usort($topDuplicados, function($a, $b) {
            return $b['cantidad'] - $a['cantidad'];
        });

        Log::info('TOP 5 UUIDs CON MÁS DUPLICADOS:', $topDuplicados);

        // Resumen para el dd() si necesitas
        if ($uuidsConDuplicados > 0) {
            Log::warning("⚠️ ATENCIÓN: Se encontraron {$uuidsConDuplicados} UUIDs duplicados de {$uuidsUnicos} totales");

            // Opcional: Mostrar en pantalla para debug inmediato
            /*
            dd([
                'empresa' => $codigoEmpresa,
                'resumen' => [
                    'total_documentos' => $totalDocumentos,
                    'uuids_unicos' => $uuidsUnicos,
                    'uuids_duplicados' => $uuidsConDuplicados,
                    'porcentaje_duplicacion' => round(($totalRegistrosDuplicados / $totalDocumentos) * 100, 2) . '%'
                ],
                'top_duplicados' => $topDuplicados,
                'patrones' => $patronesDuplicacion
            ]);
            */
        }

        Log::info('=== FIN ANÁLISIS DUPLICADOS ===');
    }
}

<?php

namespace App\Services;

use Illuminate\Support\Facades\Config;
use Carbon\Carbon;

/**
 * Lógica compartida de consulta/resolución de CFDI para los reportes de
 * Facturas Emitidas y Recibidas. Las subclases sólo definen el modelo, el
 * mapper, la clase de Export, el campo RFC de la base query y los filtros
 * avanzados específicos (emisor vs receptor).
 *
 * Trabaja sobre arreglos de filtros (no sobre Request) para poder reutilizarse
 * desde un Job en cola, fuera del ciclo HTTP.
 */
abstract class ReporteCfdiService
{
    /** Clase del modelo Eloquent-Mongo (Emitida::class / Recibida::class). */
    abstract protected function modelClass(): string;

    /** Clase del mapper (EmitidaMapper::class / RecibidaMapper::class). */
    abstract protected function mapperClass(): string;

    /** Campo Mongo que ata el CFDI al RFC del titular del reporte. */
    abstract protected function rfcField(): string;

    /** Construye la instancia de Export para Maatwebsite. */
    abstract public function export(array $datos): object;

    /** Encabezados de columna del reporte (mismos que el Excel). */
    public function headings(): array
    {
        $mapper = $this->mapperClass();
        return $mapper::headings();
    }

    /**
     * Convierte una factura en su fila plana (mismo mapeo que el Excel).
     * Se usa para escribir CSV en streaming en el Job de background.
     */
    public function fila($factura, int $num, array $datos): array
    {
        $mapper = $this->mapperClass();
        return $mapper::toRow(
            $factura,
            $num,
            $datos['relDocs'],
            $datos['aplicMap'],
            $datos['origenMap'],
            $datos['pagoMap'],
            $datos['ncMap'],
        );
    }

    /** Filtros avanzados específicos del módulo (emisor/receptor). */
    abstract protected function aplicarFiltrosAdicionales($facturas, array $filtros);

    /** ¿El usuario pidió algún filtro avanzado (los que se aplican en PHP)? */
    abstract protected function hayFiltrosAdicionales(array $filtros): bool;

    /** Tamaño de lote para los escaneos por chunks (conteo / materialización). */
    protected const CHUNK = 2000;

    /**
     * Cuenta los CFDI que realmente quedarían en el reporte.
     *
     * Sin filtros avanzados es un COUNT barato sobre la base query. Con filtros
     * avanzados (que se evalúan en PHP) escanea por lotes para obtener el total
     * real sin materializar todo en memoria: así el umbral de "background"
     * refleja el resultado filtrado y no una cota superior inflada.
     */
    public function contar(array $filtros): int
    {
        $this->prepararConexion($filtros);

        if (!$this->hayFiltrosAdicionales($filtros)) {
            return $this->baseQuery($filtros)->count();
        }

        $total = 0;
        $this->baseQuery($filtros)->chunkById(self::CHUNK, function ($lote) use (&$total, $filtros) {
            $total += $this->aplicarFiltrosAdicionales($lote, $filtros)->count();
        }, '_id');

        return $total;
    }

    /** ¿Alguna de las claves trae un valor no vacío en los filtros? */
    protected function algunFiltro(array $filtros, array $claves): bool
    {
        foreach ($claves as $clave) {
            if (trim((string) ($filtros[$clave] ?? '')) !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * ¿El CFDI está liquidado (pagado)? Replica la lógica de los módulos PPD:
     *   - Un comprobante PUE se considera pagado al timbrar.
     *   - El flag @pagos === true (calculado por el backend) marca liquidación.
     *   - En su defecto, se evalúa el saldo: @diferencia si existe, si no
     *     @total - @pagado. Saldo ~0 (o negativo/sobrepagado) = pagado.
     *
     * El umbral 0.01 absorbe redondeos de centavos. Pensado para CFDIs PPD;
     * combínalo con metodopago=PPD para resultados significativos.
     */
    protected function estaPagada($factura): bool
    {
        return $this->saldoPendiente($factura) <= 0.0;
    }

    /**
     * Saldo por cobrar/pagar del CFDI, con la misma regla que estaPagada():
     * los liquidados (PUE, @pagos true, o saldo bajo el umbral de centavos)
     * devuelven 0.0. Público para que el asistente pueda reportar el saldo
     * sin duplicar la regla.
     */
    public function saldoPendiente($factura): float
    {
        $comp = (array) ($factura->comprobante ?? []);

        if (strcasecmp($comp['@metodopago'] ?? '', 'PUE') === 0) {
            return 0.0;
        }
        if (($factura->{'@pagos'} ?? null) === true) {
            return 0.0;
        }

        $total      = (float) ($comp['@total'] ?? 0);
        $pagado     = isset($factura->{'@pagado'})     ? (float) $factura->{'@pagado'}     : 0.0;
        $diferencia = isset($factura->{'@diferencia'}) ? (float) $factura->{'@diferencia'} : null;

        $saldo = $diferencia !== null ? $diferencia : ($total - $pagado);

        return $saldo < 0.01 ? 0.0 : $saldo;
    }

    /**
     * Recorre por lotes las facturas del periodo/filtros SIN materializarlas ni
     * resolver documentos relacionados, entregando cada lote ya filtrado al
     * callback. Pensado para agregaciones en vivo (asistente de IA): la memoria
     * queda acotada al lote y el consumidor puede cortar el escaneo devolviendo
     * false desde el callback.
     *
     * Usa un CURSOR (un solo barrido) en vez de chunkById. chunkById relanza la
     * consulta por cada lote con "_id > último", y como el filtro de fecha/RFC no
     * está indexado, cada relanzamiento vuelve a recorrer la colección completa.
     * Para el reporte en cola eso da igual; para una respuesta del chat es la
     * diferencia entre contestar y agotar el tiempo del servidor web.
     *
     * Con $maxSegundos la consulta lleva maxTimeMS: si el barrido excede ese
     * presupuesto, es MongoDB quien aborta la operación (lanzando
     * ExecutionTimeoutException) en vez de dejar colgada la petición web. El
     * llamador decide si eso es un error o un resultado parcial.
     *
     * @param  callable  $callback  fn(\Illuminate\Support\Collection $lote, int $leidos): ?bool
     */
    public function porLotes(array $filtros, callable $callback, int $chunkSize = 1000, ?int $maxSegundos = null): void
    {
        $this->prepararConexion($filtros);

        $query = $this->baseQuery($filtros);

        if ($maxSegundos !== null && $maxSegundos > 0) {
            $query->options(['maxTimeMS' => $maxSegundos * 1000]);
        }

        $lote = [];

        foreach ($query->cursor() as $factura) {
            $lote[] = $factura;

            if (count($lote) < $chunkSize) {
                continue;
            }

            if ($this->entregarLote($lote, $filtros, $callback) === false) {
                return;
            }

            $lote = [];
        }

        if (!empty($lote)) {
            $this->entregarLote($lote, $filtros, $callback);
        }
    }

    /** Aplica los filtros avanzados a un lote del cursor y se lo pasa al callback. */
    private function entregarLote(array $lote, array $filtros, callable $callback): bool
    {
        $leidos   = count($lote);
        $facturas = $this->aplicarFiltrosAdicionales(collect($lote), $filtros);

        return $callback($facturas, $leidos) !== false;
    }

    /**
     * Devuelve sólo la colección de facturas del periodo/filtros (sin resolver
     * documentos relacionados). Útil para la descarga ZIP de XML/PDF.
     */
    public function facturas(array $filtros)
    {
        return $this->consultarFacturas($filtros);
    }

    /**
     * Materializa el set completo de datos del reporte: facturas + los 5 mapas
     * de documentos relacionados. Devuelve un arreglo listo para el Export.
     */
    public function construirDatos(array $filtros): array
    {
        $facturas = $this->consultarFacturas($filtros);

        return array_merge(['facturas' => $facturas], $this->datosParaColeccion($facturas));
    }

    /**
     * Construye los 5 mapas de documentos relacionados (relacionados, aplicaciones
     * de anticipo, origen de anticipo, pagos y notas de crédito) para una colección
     * de facturas ya cargada. Permite reutilizar el mapeo completo del reporte
     * (headings()/fila()) desde otros módulos sin volver a consultar las facturas.
     *
     * @return array{relDocs: array, aplicMap: array, origenMap: array, pagoMap: array, ncMap: array}
     */
    public function datosParaColeccion($facturas): array
    {
        $relDocs   = $this->resolverRelacionados($facturas);
        $aplicMap  = $this->resolverAplicacionesAnticipo($facturas, $relDocs);
        $origenMap = $this->resolverOrigenAnticipo($facturas, $relDocs);
        $pagoMap   = $this->resolverPagos($facturas);
        $ncMap     = $this->resolverNotasCredito($facturas);

        return compact('relDocs', 'aplicMap', 'origenMap', 'pagoMap', 'ncMap');
    }

    /**
     * Escribe el reporte completo como CSV en streaming, procesando las
     * facturas por lotes: para cada lote resuelve solo SUS documentos
     * relacionados y escribe esas filas, liberando memoria entre lotes.
     *
     * La memoria queda acotada al tamaño del lote (no al total), por lo que
     * soporta decenas/cientos de miles de comprobantes sin agotar la RAM.
     *
     * @param  resource  $handle  Manejador de archivo abierto en modo escritura.
     * @return int  Número de filas (facturas) escritas.
     */
    public function generarCsv(array $filtros, $handle, int $chunkSize = 1000): int
    {
        $this->prepararConexion($filtros);

        // BOM UTF-8 para que Excel respete los acentos + encabezados.
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $this->headings());

        $num = 0;

        $this->baseQuery($filtros)->chunkById($chunkSize, function ($lote) use (&$num, $handle, $filtros) {
            // Filtros avanzados (PHP) aplicados al lote.
            $facturas = $this->aplicarFiltrosAdicionales($lote, $filtros);

            // Resolver documentos relacionados SOLO de este lote.
            $relDocs = $this->resolverRelacionados($facturas);
            $datos   = [
                'relDocs'   => $relDocs,
                'aplicMap'  => $this->resolverAplicacionesAnticipo($facturas, $relDocs),
                'origenMap' => $this->resolverOrigenAnticipo($facturas, $relDocs),
                'pagoMap'   => $this->resolverPagos($facturas),
                'ncMap'     => $this->resolverNotasCredito($facturas),
            ];

            foreach ($facturas as $factura) {
                fputcsv($handle, $this->fila($factura, ++$num, $datos));
            }
        }, '_id');

        return $num;
    }

    /** Apunta la conexión Mongo a la base de datos del RFC consultado. */
    protected function prepararConexion(array $filtros): void
    {
        Config::set('database.connections.mongodb.database', $filtros['rfc']);
        app('db')->purge('mongodb');
    }

    /** Base query Mongo: titular + tipos I/E/P + rango de fechas. */
    protected function baseQuery(array $filtros)
    {
        $rfc   = $filtros['rfc'];
        $fi    = Carbon::parse($filtros['fecha_inicial'])->toDateString();
        $ff    = Carbon::parse($filtros['fecha_final'])->toDateString();
        $model = $this->modelClass();

        return $model::where([
            $this->rfcField()                => $rfc,
            'comprobante.@tipodecomprobante' => ['$in' => $this->tiposComprobante($filtros)],
            'comprobante.@fecha'             => [
                '$gte' => $fi . 'T00:00:00',
                '$lte' => $ff . 'T23:59:59',
            ],
        ]);
    }

    /** Tipos de comprobante permitidos en el filtro (multi-selección). */
    protected const TIPOS_COMPROBANTE = ['I', 'E', 'P', 'T'];

    /** Tipos que el reporte incluye cuando no se elige ninguno. */
    protected const TIPOS_COMPROBANTE_DEFAULT = ['I', 'E', 'P'];

    /**
     * Normaliza el filtro tipodecomprobante: acepta arreglo (multi-select),
     * string simple o separado por comas (asistente / reportes guardados).
     */
    protected function tiposComprobante(array $filtros): array
    {
        $valor = $filtros['tipodecomprobante'] ?? [];
        $lista = is_array($valor) ? $valor : explode(',', (string) $valor);

        $tipos = array_values(array_intersect(
            self::TIPOS_COMPROBANTE,
            array_map(fn ($t) => strtoupper(trim((string) $t)), $lista)
        ));

        return $tipos ?: self::TIPOS_COMPROBANTE_DEFAULT;
    }

    protected function consultarFacturas(array $filtros)
    {
        $this->prepararConexion($filtros);

        // Sin filtros avanzados: la base query ya está acotada por el umbral del
        // controlador, así que materializarla de una es seguro.
        if (!$this->hayFiltrosAdicionales($filtros)) {
            return $this->baseQuery($filtros)->get();
        }

        // Con filtros avanzados la base query puede ser enorme aunque el
        // resultado sea pequeño. Escaneamos por lotes y acumulamos sólo lo que
        // pasa el filtro, manteniendo la memoria acotada al set ya filtrado.
        $facturas = collect();
        $this->baseQuery($filtros)->chunkById(self::CHUNK, function ($lote) use ($facturas, $filtros) {
            foreach ($this->aplicarFiltrosAdicionales($lote, $filtros) as $factura) {
                $facturas->push($factura);
            }
        }, '_id');

        return $facturas;
    }

    // ── Helpers compartidos de normalización ────────────────────────────────

    public function normalizarConceptos(array $comprobante): array
    {
        $raw = $comprobante['cfdi:conceptos']['cfdi:concepto'] ?? [];
        if (empty($raw)) return [];
        if (isset($raw['@claveprodserv'])) return [$raw];
        return array_values((array) $raw);
    }

    /**
     * Verifica si el comprobante es una venta de auto cuyo complemento
     * ventavehiculos contiene el VIN/NIV buscado (coincidencia parcial).
     */
    protected function coincideVin(array $comprobante, string $vin): bool
    {
        foreach ($this->normalizarConceptos($comprobante) as $c) {
            $vv = $c['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos'] ?? null;
            if (empty($vv)) continue;
            $nodos = isset($vv['@niv']) ? [$vv] : array_values((array) $vv);
            foreach ($nodos as $nodo) {
                if (stripos($nodo['@niv'] ?? '', $vin) !== false) return true;
            }
        }
        return false;
    }

    protected function hayImpuesto(mixed $items, string $impuesto): bool
    {
        if (empty($items)) return false;
        if (isset($items['@impuesto'])) $items = [$items];
        foreach ((array) $items as $item) {
            if (strcasecmp($item['@impuesto'] ?? '', $impuesto) === 0) return true;
        }
        return false;
    }

    // ── Resolución batch de documentos relacionados ──────────────────────────

    /**
     * Extrae todos los UUIDs relacionados de los documentos y los resuelve
     * en una sola consulta batch a MongoDB. Devuelve mapa [UUID_upper => modelo].
     */
    protected function resolverRelacionados($facturas): array
    {
        $model    = $this->modelClass();
        $allUuids = [];
        foreach ($facturas as $f) {
            $rel = $f->comprobante['cfdi:cfdirelacionados'] ?? [];
            $relacionados = $rel['cfdi:cfdirelacionado'] ?? [];
            if (empty($relacionados)) continue;

            if (isset($relacionados['@uuid'])) {
                $allUuids[] = $relacionados['@uuid'];
            } else {
                foreach ($relacionados as $r) {
                    if (isset($r['@uuid'])) {
                        $allUuids[] = $r['@uuid'];
                    }
                }
            }
        }

        if (empty($allUuids)) {
            return [];
        }

        $docs = $model::whereIn('_id', array_values(array_unique($allUuids)))->get();

        $map = [];
        foreach ($docs as $doc) {
            $id = strtoupper((string) ($doc->_id ?? ''));
            if ($id !== '') {
                $map[$id] = $doc;
            }
        }
        return $map;
    }

    /**
     * Para cada Factura, encuentra todas las Aplicaciones de Anticipo (tipo E, tipoRelacion=07)
     * que la relacionan directamente O que relacionan a Anticipos que la Factura también relaciona.
     * Devuelve mapa [UUID_factura_upper => [modelo, ...]].
     */
    protected function resolverAplicacionesAnticipo($facturas, array $relDocs): array
    {
        $model  = $this->modelClass();
        $mapper = $this->mapperClass();

        $facturaUuids      = [];
        $anticipoToFactura = [];

        foreach ($facturas as $f) {
            $comp = (array) ($f->comprobante ?? []);
            if ($mapper::obtenerCategoria($comp) !== 'Factura') continue;

            $id = strtoupper((string) ($f->_id ?? ''));
            if ($id === '') continue;

            $facturaUuids[] = $id;

            $cfdiRel      = $comp['cfdi:cfdirelacionados'] ?? [];
            $relacionados = $cfdiRel['cfdi:cfdirelacionado'] ?? [];
            if (empty($relacionados)) continue;

            $relList = isset($relacionados['@uuid']) ? [$relacionados] : array_values((array) $relacionados);
            foreach ($relList as $r) {
                if (!isset($r['@uuid'])) continue;
                $uid = strtoupper($r['@uuid']);
                $doc = $relDocs[$uid] ?? null;
                if ($doc) {
                    $dc = (array) ($doc->comprobante ?? []);
                    if ($mapper::obtenerCategoria($dc) === 'Anticipo') {
                        $anticipoToFactura[$uid] = $id;
                    }
                }
            }
        }

        if (empty($facturaUuids) && empty($anticipoToFactura)) {
            return [];
        }

        $buscarUuids = array_values(array_unique(array_merge($facturaUuids, array_keys($anticipoToFactura))));

        $egresos = $model::where([
            'comprobante.@tipodecomprobante'                               => 'E',
            'comprobante.cfdi:cfdirelacionados.@tiporelacion'              => '07',
            'comprobante.cfdi:cfdirelacionados.cfdi:cfdirelacionado.@uuid' => ['$in' => $buscarUuids],
        ])->get();

        $map = [];
        foreach ($egresos as $egreso) {
            $eComp    = (array) ($egreso->comprobante ?? []);
            $eRel     = $eComp['cfdi:cfdirelacionados']['cfdi:cfdirelacionado'] ?? [];
            $eRelList = isset($eRel['@uuid']) ? [$eRel] : array_values((array) $eRel);

            foreach ($eRelList as $r) {
                if (!isset($r['@uuid'])) continue;
                $uid = strtoupper($r['@uuid']);

                if (in_array($uid, $facturaUuids)) {
                    $map[$uid][] = $egreso;
                }
                if (isset($anticipoToFactura[$uid])) {
                    $fid = $anticipoToFactura[$uid];
                    $map[$fid][] = $egreso;
                }
            }
        }

        return $map;
    }

    /**
     * Para cada 'Aplicacion de Anticipo' (tipo E, tipoRelacion=07), encuentra las Facturas
     * (tipo I, tipoRelacion=07) que relacionan al Anticipo que la Aplicacion relaciona.
     * Devuelve mapa [UUID_aplicacion_upper => [modelo_factura, ...]].
     */
    protected function resolverOrigenAnticipo($facturas, array $relDocs): array
    {
        $model  = $this->modelClass();
        $mapper = $this->mapperClass();

        $anticipoToAplicacion = [];

        foreach ($facturas as $f) {
            $comp = (array) ($f->comprobante ?? []);
            if ($mapper::obtenerCategoria($comp) !== 'Aplicacion de Anticipo') continue;
            $tipoRel = $comp['cfdi:cfdirelacionados']['@tiporelacion'] ?? '';
            if ($tipoRel !== '07') continue;

            $id = strtoupper((string) ($f->_id ?? ''));
            if ($id === '') continue;

            $relacionados = $comp['cfdi:cfdirelacionados']['cfdi:cfdirelacionado'] ?? [];
            if (empty($relacionados)) continue;

            $relList = isset($relacionados['@uuid']) ? [$relacionados] : array_values((array) $relacionados);
            foreach ($relList as $r) {
                if (!isset($r['@uuid'])) continue;
                $uid = strtoupper($r['@uuid']);
                $doc = $relDocs[$uid] ?? null;
                if (!$doc) continue;
                $dc = (array) ($doc->comprobante ?? []);
                if ($mapper::obtenerCategoria($dc) !== 'Anticipo') continue;

                $anticipoToAplicacion[$uid][] = $id;
            }
        }

        if (empty($anticipoToAplicacion)) {
            return [];
        }

        $anticipoUuids = array_keys($anticipoToAplicacion);

        $facturaOrigen = $model::where([
            'comprobante.@tipodecomprobante'                               => 'I',
            'comprobante.cfdi:cfdirelacionados.@tiporelacion'              => '07',
            'comprobante.cfdi:cfdirelacionados.cfdi:cfdirelacionado.@uuid' => ['$in' => $anticipoUuids],
        ])->get();

        $map = [];
        foreach ($facturaOrigen as $origen) {
            $oComp    = (array) ($origen->comprobante ?? []);
            $oRel     = $oComp['cfdi:cfdirelacionados']['cfdi:cfdirelacionado'] ?? [];
            $oRelList = isset($oRel['@uuid']) ? [$oRel] : array_values((array) $oRel);

            foreach ($oRelList as $r) {
                if (!isset($r['@uuid'])) continue;
                $uid = strtoupper($r['@uuid']);
                if (!isset($anticipoToAplicacion[$uid])) continue;

                foreach ($anticipoToAplicacion[$uid] as $aplicId) {
                    $map[$aplicId][] = $origen;
                }
            }
        }

        return $map;
    }

    /**
     * Para cada Factura, encuentra los Complementos de Pago (tipo P) que la referencian
     * en sus nodos pago10 o pago20, extrae el @imppagado especifico a esa factura
     * y pre-computa los datos para el mapper.
     * Devuelve mapa [UUID_factura_upper => [['uuid','fecha','importe','metodo','estado','categoria'], ...]].
     */
    protected function resolverPagos($facturas): array
    {
        $model  = $this->modelClass();
        $mapper = $this->mapperClass();

        $facturaUuids = [];
        foreach ($facturas as $f) {
            $comp = (array) ($f->comprobante ?? []);
            if ($mapper::obtenerCategoria($comp) !== 'Factura') continue;
            $id = strtoupper((string) ($f->_id ?? ''));
            if ($id !== '') {
                $facturaUuids[] = $id;
            }
        }

        if (empty($facturaUuids)) {
            return [];
        }

        // array_values() es obligatorio: array_unique() conserva las claves, y un
        // UUID sin letras a-f (mayúsculas === minúsculas) deja huecos en el arreglo.
        // Sin reindexar, el driver lo serializa como documento BSON y Mongo
        // responde "$in needs an array".
        $searchUuids = array_values(array_unique(array_merge(
            $facturaUuids,
            array_map('strtolower', $facturaUuids)
        )));

        $pagos = $model::where([
            'comprobante.@tipodecomprobante' => 'P',
            '$or' => [
                ['comprobante.cfdi:complemento.pago10:pagos.pago10:pago.pago10:doctorelacionado.@iddocumento' => ['$in' => $searchUuids]],
                ['comprobante.cfdi:complemento.pago20:pagos.pago20:pago.pago20:doctorelacionado.@iddocumento' => ['$in' => $searchUuids]],
            ],
        ])->get();

        $map = [];
        foreach ($pagos as $pago) {
            if (($pago['@estadosat'] ?? '') === 'Cancelado') continue;

            $pComp     = (array) ($pago->comprobante ?? []);
            $ver       = isset($pComp['cfdi:complemento']['pago20:pagos']) ? '20' : '10';
            $categoria = $mapper::obtenerCategoria($pComp);
            $uuid      = (string) ($pago->_id ?? '');
            $fecha     = str_replace('T', ' ', $pComp['@fecha'] ?? 'N/A');
            $estado    = $pago['@estadosat'] ?? 'N/A';

            $pagoNodo = $pComp['cfdi:complemento']["pago{$ver}:pagos"]["pago{$ver}:pago"] ?? [];
            $pagoList = isset($pagoNodo['@formadepagop']) ? [$pagoNodo] : array_values((array) $pagoNodo);

            foreach ($pagoList as $pagoItem) {
                $metodo    = $pagoItem['@formadepagop'] ?? 'N/A';
                $doctoRel  = $pagoItem["pago{$ver}:doctorelacionado"] ?? [];
                $doctoList = isset($doctoRel['@iddocumento']) ? [$doctoRel] : array_values((array) $doctoRel);

                foreach ($doctoList as $doc) {
                    $idDoc = strtoupper($doc['@iddocumento'] ?? '');
                    if (!in_array($idDoc, $facturaUuids)) continue;
                    $importe = (float) ($doc['@imppagado'] ?? 0);
                    if ($importe <= 0) continue;

                    $map[$idDoc][] = [
                        'uuid'      => $uuid,
                        'fecha'     => $fecha,
                        'importe'   => $importe,
                        'metodo'    => $metodo,
                        'estado'    => $estado,
                        'categoria' => $categoria,
                    ];
                }
            }
        }

        return $map;
    }

    /**
     * Para cada Factura, encuentra las Notas de Credito (tipo E, tipoRelacion=01)
     * que la relacionan. Devuelve mapa [UUID_factura_upper => [modelo, ...]].
     */
    protected function resolverNotasCredito($facturas): array
    {
        $model  = $this->modelClass();
        $mapper = $this->mapperClass();

        $facturaUuids = [];
        foreach ($facturas as $f) {
            $comp = (array) ($f->comprobante ?? []);
            if ($mapper::obtenerCategoria($comp) !== 'Factura') continue;
            $id = strtoupper((string) ($f->_id ?? ''));
            if ($id !== '') {
                $facturaUuids[] = $id;
            }
        }

        if (empty($facturaUuids)) {
            return [];
        }

        $notasCredito = $model::where([
            'comprobante.@tipodecomprobante'                               => 'E',
            'comprobante.cfdi:cfdirelacionados.@tiporelacion'              => '01',
            'comprobante.cfdi:cfdirelacionados.cfdi:cfdirelacionado.@uuid' => ['$in' => $facturaUuids],
        ])->get();

        $map = [];
        foreach ($notasCredito as $nc) {
            $nComp    = (array) ($nc->comprobante ?? []);
            $nRel     = $nComp['cfdi:cfdirelacionados']['cfdi:cfdirelacionado'] ?? [];
            $nRelList = isset($nRel['@uuid']) ? [$nRel] : array_values((array) $nRel);

            foreach ($nRelList as $r) {
                if (!isset($r['@uuid'])) continue;
                $uid = strtoupper($r['@uuid']);
                if (in_array($uid, $facturaUuids)) {
                    $map[$uid][] = $nc;
                }
            }
        }

        return $map;
    }
}

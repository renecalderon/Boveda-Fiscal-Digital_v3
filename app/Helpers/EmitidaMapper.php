<?php

namespace App\Helpers;

class EmitidaMapper
{
    // -----------------------------------------------------------------------
    // ENCABEZADOS — toda columna nueva/eliminada va aquí y se refleja
    // automáticamente en la tabla HTML y en el Excel.
    // -----------------------------------------------------------------------
    public static function headings(): array
    {
        return [
            '#', 'Tipo', 'Metodo', 'F.Pago', 'Fecha Factura', 'Fecha Timbrado', 'SerieFolio',
            'VIN Principal', 'C.Vehicular', 'VIN a Cuenta', 'Año', 'M.Adquisicion', 'M.Enajenacion',
            'Valor', 'AMDA', 'Folio Fiscal', 'T.Relacion', 'CFDI Relacionado',
            'F.CFDI Relacionado', 'Total CFDI Relacionado', 'IVA A. CFDI Relacionado',
            'Metodo CFDI Rel', 'Edo.CFDI Relacionado', 'Categoria Relacionado',
            'R.Fiscal Emisor', 'Emisor', 'Emisor RFC', 'CP Emisor', 'Receptor', 'Receptor RFC', 'CP Receptor',
            'R.Fiscal Receptor', 'Concepto', 'Moneda', 'TipoCambio', 'Total Original',
            'Subtotal', '% IVA', 'IVA', 'Desc', 'Total',
            'T.I.Ret', 'ISR Ret', 'IVA Ret', '% IVA Ret',
            'T.I.Traslado', 'IVA Traslado', 'IVA Tasa',
            'Uso', 'Estado CFDI', 'F.Cancel', 'Mes Cancelacion', 'Año Cancelacion', 'Categoria',
            'UUID A.Anticipo', 'F.A.Anticipo', 'Total A.Anticipo', 'Metodo A.Anticipo', 'Edo.A.Anticipo', 'Cat.A.Anticipo',
            'UUID Origen', 'F.Origen', 'Total Origen', 'Metodo Origen', 'Edo Origen', 'Cat Origen',
            'UUID Pago', 'F.Pago Doc', 'Total Pago', 'Metodo Pago', 'Edo Pago', 'Cat Pago',
            'UUID NC', 'F.NC', 'Total NC', 'Metodo NC', 'Edo NC', 'Cat NC',
            'Saldo', 'Diferencia Aplicacion Anticipo',
        ];
    }

    // -----------------------------------------------------------------------
    // MAPEO DE UNA FILA — toda lógica de extracción va aquí.
    // Las columnas que requieren consultas cruzadas a otros documentos
    // se dejan vacías (marcadas con "// TODO: cross-doc").
    // -----------------------------------------------------------------------
    public static function toRow($factura, int $num, array $relDocs = [], array $aplicMap = [], array $origenMap = [], array $pagoMap = [], array $ncMap = []): array
    {
        $comp     = (array) ($factura->comprobante ?? []);
        $emisor   = (array) ($comp['cfdi:emisor']   ?? []);
        $receptor = (array) ($comp['cfdi:receptor'] ?? []);
        $tfd      = (array) ($comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? []);
        $impuestos = (array) ($comp['cfdi:impuestos'] ?? []);

        // --- Tipo y factores de conversión ---
        $tipo       = strtoupper($comp['@tipodecomprobante'] ?? '');
        $signo      = ($tipo === 'E') ? -1 : 1;
        $moneda     = strtoupper($comp['@moneda'] ?? 'MXN');
        $tipoCambio = (float) ($comp['@tipocambio'] ?? 1);
        $tc         = ($moneda === 'USD' && $tipoCambio > 0) ? $tipoCambio : 1.0;

        // --- Importes con signo y tipo de cambio ---
        $subtotal      = (float) ($comp['@subtotal']  ?? 0) * $signo * $tc;
        $totalOriginal = (float) ($comp['@total']     ?? 0);
        $total         = $totalOriginal * $signo * $tc;
        $descuento     = (float) ($comp['@descuento'] ?? 0) * $signo * $tc;

        $traslado              = (array) ($impuestos['cfdi:traslados']['cfdi:traslado'] ?? []);
        $porcentajeIva         = $traslado['@tasaocuota'] ?? 0;
        $totalImpuestosTrasl   = (float) ($impuestos['@totalimpuestostrasladados'] ?? 0) * $signo * $tc;
        $totalImpuestosRet     = (float) ($impuestos['@totalimpuestosretenidos']   ?? 0) * $tc;
        $totalImpuestosTraslDir = (float) ($impuestos['@totalimpuestostrasladados'] ?? 0) * $tc;
        $base    = ($subtotal - $descuento);
        $tasaDir = $base != 0 ? round($totalImpuestosTraslDir / $base, 6) : 0;

        // --- Retenciones ---
        $isrRet = 0.0; $ivaRet = 0.0; $ivaRetTasa = 0.0; $ivaTraslado = 0.0;
        $retData = $impuestos['cfdi:retenciones']['cfdi:retencion'] ?? [];
        if (!empty($retData)) {
            if (isset($retData['@impuesto'])) {
                $retData = [$retData];
            }
            foreach ((array) $retData as $ret) {
                if (($ret['@impuesto'] ?? '') === '001') {
                    $isrRet += (float) ($ret['@importe'] ?? 0) * $tc;
                }
                if (($ret['@impuesto'] ?? '') === '002') {
                    $ivaRet     += (float) ($ret['@importe'] ?? 0) * $tc;
                    $ivaRetTasa  = (float) ($comp['@subtotal'] ?? 0) != 0
                        ? round($totalImpuestosRet / (float) ($comp['@subtotal'] ?? 1), 2)
                        : 0;
                }
            }
        }
        if (!empty($traslado['@impuesto']) && $traslado['@impuesto'] === '002') {
            $ivaTraslado = (float) ($traslado['@importe'] ?? 0) * $tc;
        }

        // --- VIN / Venta de vehículos ---
        $vin = ''; $claveVehicular = '';
        $conceptos = $comp['cfdi:conceptos']['cfdi:concepto'] ?? [];
        if (isset($conceptos['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos']['@niv'])) {
            $vv = $conceptos['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos'];
            $vin = $vv['@niv'] ?? '';
            $claveVehicular = $vv['@clavevehicular'] ?? '';
        } elseif (isset($conceptos['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos'][0]['@niv'])) {
            $vv = $conceptos['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos'][0];
            $vin = $vv['@niv'] ?? '';
            $claveVehicular = $vv['@clavevehicular'] ?? '';
        } elseif (is_array($conceptos) && !isset($conceptos['@descripcion'])) {
            foreach ($conceptos as $c) {
                if (isset($c['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos']['@niv'])) {
                    $vin = $c['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos']['@niv'];
                    $claveVehicular = $c['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos']['@clavevehicular'] ?? '';
                    break;
                }
            }
        }

        // --- Vehículo usado ---
        $vu = (array) ($comp['cfdi:complemento']['vehiculousado:vehiculousado'] ?? []);

        // --- AMDA ---
        $amda = $comp['cfdi:addenda']['addenda']['foliosamda']['folio']['@numero'] ?? '';

        // --- UUID y fechas ---
        $uuid          = strtoupper($tfd['@uuid'] ?? (string) ($factura->_id ?? ''));
        $fechaFactura  = str_replace('T', ' ', $comp['@fecha'] ?? '');
        $fechaTimbrado = $tfd['@fechatimbrado'] ?? '';
        $serieFolio    = ($comp['@serie'] ?? '') . '-' . ($comp['@folio'] ?? '');

        // --- CFDI relacionados (UUIDs del propio documento, sin consulta cruzada) ---
        $cfdiRel      = $comp['cfdi:cfdirelacionados'] ?? [];
        $tipoRelacion = $cfdiRel['@tiporelacion'] ?? '';
        $uuidRel      = '';
        if (!empty($cfdiRel['cfdi:cfdirelacionado'])) {
            $rel = $cfdiRel['cfdi:cfdirelacionado'];
            if (isset($rel['@uuid'])) {
                $uuidRel = $rel['@uuid'];
            } else {
                $uuidRel = implode(', ', array_column((array) $rel, '@uuid'));
            }
        }

        // --- CFDI relacionado: cross-doc lookup (datos del documento relacionado) ---
        $fechasRel = []; $totalesRel = []; $metodosRel = []; $estadosRel = []; $categoriasRel = [];
        $sumaTotalAnticipoRel = 0.0;
        if (!empty($cfdiRel['cfdi:cfdirelacionado'])) {
            $rel     = $cfdiRel['cfdi:cfdirelacionado'];
            $relList = isset($rel['@uuid']) ? [$rel] : array_values((array) $rel);
            foreach ($relList as $r) {
                if (!isset($r['@uuid'])) continue;
                $uid = strtoupper($r['@uuid']);
                $doc = $relDocs[$uid] ?? null;
                if ($doc) {
                    $dc              = (array) ($doc->comprobante ?? []);
                    $fechasRel[]     = str_replace('T', ' ', $dc['@fecha'] ?? 'N/A');
                    $totalesRel[]    = (float) ($dc['@total'] ?? 0);
                    $metodosRel[]    = $dc['@metodopago'] ?? 'N/A';
                    $estadosRel[]    = $doc['@estadosat'] ?? 'N/A';
                    $cat             = self::obtenerCategoria($dc);
                    $categoriasRel[] = $cat;
                    if ($cat === 'Anticipo') {
                        $sumaTotalAnticipoRel += (float) ($dc['@total'] ?? 0);
                    }
                } else {
                    $fechasRel[]     = 'N/A';
                    $totalesRel[]    = 0;
                    $metodosRel[]    = 'N/A';
                    $estadosRel[]    = 'N/A';
                    $categoriasRel[] = 'N/A';
                }
            }
        }
        $sumaTotalRel = array_sum($totalesRel);
        $ivaAcumRel   = $tasaDir != 0
            ? round(($sumaTotalRel / (1 + abs($tasaDir))) * abs($tasaDir), 2)
            : 0;

        // --- Concepto ---
        $concepto = $conceptos['@descripcion'] ?? ($conceptos[0]['@descripcion'] ?? '');

        // --- Categoría ---
        $categoria = self::obtenerCategoria($comp);

        // --- Estado SAT y cancelación ---
        $estadoCFDI  = $factura['@estadosat']        ?? '';
        $fechaCancel = $factura['@fechadecancelacion'] ?? '';
        $mesCancel   = ''; $anioCancel = '';
        if (!empty($fechaCancel)) {
            $fechaEm = $comp['@fecha'] ?? '';
            $ae = substr($fechaEm, 0, 4);    $me = substr($fechaEm, 5, 2);
            $ac = substr($fechaCancel, 0, 4); $mc = substr($fechaCancel, 5, 2);
            $mesCancel  = ($ae === $ac && $me === $mc) ? 'Mismo mes'  : 'Mes posterior';
            $anioCancel = ($ae === $ac)                 ? 'Mismo año'
                : (((int) $ac === (int) $ae + 1)        ? 'Año posterior' : '');
        }

        // --- UUID A.Anticipo: aplicaciones de anticipo que relacionan a esta Factura ---
        $docId = strtoupper((string) ($factura->_id ?? ''));
        $aplicaciones = $aplicMap[$docId] ?? [];
        $uuidsAplic = []; $fechasAplic = []; $totalesAplic = [];
        $metodosAplic = []; $estadosAplic = []; $categoriasAplic = [];
        foreach ($aplicaciones as $aplic) {
            $aComp             = (array) ($aplic->comprobante ?? []);
            $uuidsAplic[]      = (string) ($aplic->_id ?? 'N/A');
            $fechasAplic[]     = str_replace('T', ' ', $aComp['@fecha'] ?? 'N/A');
            $totalesAplic[]    = (float) ($aComp['@total'] ?? 0);
            $metodosAplic[]    = $aComp['@metodopago'] ?? 'N/A';
            $estadosAplic[]    = $aplic['@estadosat'] ?? 'N/A';
            $categoriasAplic[] = self::obtenerCategoria($aComp);
        }

        // --- UUID Origen: Facturas que relacionan al Anticipo que esta Aplicacion de Anticipo relaciona ---
        $origenes      = $origenMap[$docId] ?? [];
        $uuidsOrigen   = []; $fechasOrigen   = []; $totalesOrigen   = [];
        $metodosOrigen = []; $estadosOrigen  = []; $categoriasOrigen = [];
        foreach ($origenes as $origen) {
            $oComp              = (array) ($origen->comprobante ?? []);
            $uuidsOrigen[]      = (string) ($origen->_id ?? 'N/A');
            $fechasOrigen[]     = str_replace('T', ' ', $oComp['@fecha'] ?? 'N/A');
            $totalesOrigen[]    = (float) ($oComp['@total'] ?? 0);
            $metodosOrigen[]    = $oComp['@metodopago'] ?? 'N/A';
            $estadosOrigen[]    = $origen['@estadosat'] ?? 'N/A';
            $categoriasOrigen[] = self::obtenerCategoria($oComp);
        }

        // --- UUID Pago: Complementos de pago pre-computados en el controller ---
        $pagos       = $pagoMap[$docId] ?? [];
        $uuidsPago   = []; $fechasPago   = []; $totalPago      = [];
        $metodosPago = []; $estadosPago  = []; $categoriasPago = [];
        foreach ($pagos as $p) {
            $uuidsPago[]      = $p['uuid'];
            $fechasPago[]     = $p['fecha'];
            $totalPago[]      = $p['importe'];
            $metodosPago[]    = $p['metodo'];
            $estadosPago[]    = $p['estado'];
            $categoriasPago[] = $p['categoria'];
        }

        // --- UUID NC: Notas de Crédito que relacionan a esta Factura ---
        $notas        = $ncMap[$docId] ?? [];
        $uuidsNC      = []; $fechasNC   = []; $totalesNC      = [];
        $metodosNC    = []; $estadosNC  = []; $categoriasNC   = [];
        foreach ($notas as $nota) {
            $nComp          = (array) ($nota->comprobante ?? []);
            $uuidsNC[]      = (string) ($nota->_id ?? 'N/A');
            $fechasNC[]     = str_replace('T', ' ', $nComp['@fecha'] ?? 'N/A');
            $totalesNC[]    = (float) ($nComp['@total'] ?? 0);
            $metodosNC[]    = $nComp['@metodopago'] ?? 'N/A';
            $estadosNC[]    = $nota['@estadosat'] ?? 'N/A';
            $categoriasNC[] = self::obtenerCategoria($nComp);
        }

        // --- Saldo y Diferencia (solo para Facturas) ---
        $saldo      = '';
        $diferencia = '';
        if ($categoria === 'Factura') {
            $saldo      = round(
                              $totalOriginal
                              - array_sum($totalesAplic)
                              - array_sum($totalPago)
                              - array_sum($totalesNC),
                              6
                          );
            $diferencia = round(array_sum($totalesAplic) - $sumaTotalAnticipoRel, 6);
        }

        return [
            $num,
            $tipo,
            $comp['@metodopago'] ?? '',
            $comp['@formapago']  ?? '',
            $fechaFactura,
            $fechaTimbrado,
            $serieFolio,
            $vin,
            $claveVehicular,
            $vu['@niv']              ?? '',
            $vu['@modelo']           ?? '',
            $vu['@montoadquisicion'] ?? '',
            $vu['@montoenajenacion'] ?? '',
            $vu['@valor']            ?? '',
            $amda,
            $uuid,
            $tipoRelacion,
            $uuidRel,
            implode(', ', $fechasRel),        // F.CFDI Relacionado
            $sumaTotalRel,                     // Total CFDI Relacionado
            $ivaAcumRel,                       // IVA A. CFDI Relacionado
            implode(', ', $metodosRel),        // Metodo CFDI Rel
            implode(', ', $estadosRel),        // Edo.CFDI Relacionado
            implode(', ', $categoriasRel),     // Categoria Relacionado
            $emisor['@regimenfiscal']           ?? '',
            $emisor['@nombre']                  ?? '',
            $emisor['@rfc']                     ?? '',
            $comp['@lugarexpedicion']           ?? '',   // CP Emisor
            $receptor['@nombre']                ?? '',
            $receptor['@rfc']                   ?? '',
            $receptor['@domiciliofiscalreceptor'] ?? '', // CP Receptor
            $receptor['@regimenfiscalreceptor'] ?? '',
            $concepto,
            $moneda,
            $tipoCambio,
            $totalOriginal,
            $subtotal,
            $porcentajeIva,
            $totalImpuestosTrasl,
            $descuento,
            $total,
            $totalImpuestosRet,
            $isrRet,
            $ivaRet,
            $ivaRetTasa,
            $totalImpuestosTraslDir,
            $ivaTraslado,
            $tasaDir,
            $receptor['@usocfdi'] ?? '',
            $estadoCFDI,
            $fechaCancel,
            $mesCancel,
            $anioCancel,
            $categoria,
            implode(', ', $uuidsAplic),        // UUID A.Anticipo
            implode(', ', $fechasAplic),       // F.A.Anticipo
            array_sum($totalesAplic),          // Total A.Anticipo
            implode(', ', $metodosAplic),      // Metodo A.Anticipo
            implode(', ', $estadosAplic),      // Edo.A.Anticipo
            implode(', ', $categoriasAplic),   // Cat.A.Anticipo
            implode(', ', $uuidsOrigen),       // UUID Origen
            implode(', ', $fechasOrigen),      // F.Origen
            array_sum($totalesOrigen),         // Total Origen
            implode(', ', $metodosOrigen),     // Metodo Origen
            implode(', ', $estadosOrigen),     // Edo Origen
            implode(', ', $categoriasOrigen),  // Cat Origen
            implode(', ', $uuidsPago),         // UUID Pago
            implode(', ', $fechasPago),        // F.Pago Doc
            array_sum($totalPago),             // Total Pago
            implode(', ', $metodosPago),       // Metodo Pago
            implode(', ', $estadosPago),       // Edo Pago
            implode(', ', $categoriasPago),    // Cat Pago
            implode(', ', $uuidsNC),           // UUID NC
            implode(', ', $fechasNC),          // F.NC
            array_sum($totalesNC),             // Total NC
            implode(', ', $metodosNC),         // Metodo NC
            implode(', ', $estadosNC),         // Edo NC
            implode(', ', $categoriasNC),      // Cat NC
            $saldo,                            // Saldo
            $diferencia,                       // Diferencia Aplicacion Anticipo
        ];
    }

    /**
     * Construye el array de visualización (@view) para un documento como array
     * (como los que devuelve obtenerDocumentosSAT en ReporteSatVsErpController).
     * Acepta opcionalmente datos de match ERP para las columnas erp_*.
     */
    public static function toView(array $docArr, array $erpMatch = []): array
    {
        $comp      = $docArr['comprobante'] ?? [];
        $emisor    = $comp['cfdi:emisor']   ?? [];
        $receptor  = $comp['cfdi:receptor'] ?? [];
        $tfd       = $comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? [];
        $impuestos = $comp['cfdi:impuestos'] ?? [];
        $conceptos = $comp['cfdi:conceptos']['cfdi:concepto'] ?? [];

        $tipo       = strtoupper($comp['@tipodecomprobante'] ?? '');
        $signo      = ($tipo === 'E') ? -1 : 1;
        $moneda     = strtoupper($comp['@moneda'] ?? 'MXN');
        $tipoCambio = (float) ($comp['@tipocambio'] ?? 1);
        $tc         = ($moneda === 'USD' && $tipoCambio > 0) ? $tipoCambio : 1.0;

        $subtotal      = (float) ($comp['@subtotal']  ?? 0) * $signo * $tc;
        $totalOriginal = (float) ($comp['@total']     ?? 0);
        $total         = $totalOriginal * $signo * $tc;
        $descuento     = (float) ($comp['@descuento'] ?? 0) * $signo * $tc;

        $traslado            = $impuestos['cfdi:traslados']['cfdi:traslado'] ?? [];
        $porcentajeIva       = $traslado['@tasaocuota'] ?? 0;
        $totalImpuestosTrasl = (float) ($impuestos['@totalimpuestostrasladados'] ?? 0) * $signo * $tc;
        $totalImpuestosRet   = (float) ($impuestos['@totalimpuestosretenidos']   ?? 0) * $tc;
        $base    = $subtotal - $descuento;
        $tasaDir = $base != 0 ? round($totalImpuestosTrasl / $base, 6) : 0;

        $isrRet = 0.0; $ivaRet = 0.0; $ivaRetTasa = 0.0; $ivaTraslado = 0.0;
        $retData = $impuestos['cfdi:retenciones']['cfdi:retencion'] ?? [];
        if (!empty($retData)) {
            if (isset($retData['@impuesto'])) { $retData = [$retData]; }
            foreach ((array) $retData as $ret) {
                if (($ret['@impuesto'] ?? '') === '001') {
                    $isrRet += (float) ($ret['@importe'] ?? 0) * $tc;
                }
                if (($ret['@impuesto'] ?? '') === '002') {
                    $ivaRet    += (float) ($ret['@importe'] ?? 0) * $tc;
                    $ivaRetTasa = (float) ($comp['@subtotal'] ?? 0) != 0
                        ? round($totalImpuestosRet / (float) ($comp['@subtotal'] ?? 1), 2)
                        : 0;
                }
            }
        }
        if (!empty($traslado['@impuesto']) && $traslado['@impuesto'] === '002') {
            $ivaTraslado = (float) ($traslado['@importe'] ?? 0) * $tc;
        }

        // VIN / Venta de vehículos
        $vin = ''; $claveVehicular = '';
        if (isset($conceptos['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos']['@niv'])) {
            $vv = $conceptos['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos'];
            $vin = $vv['@niv'] ?? ''; $claveVehicular = $vv['@clavevehicular'] ?? '';
        } elseif (isset($conceptos['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos'][0]['@niv'])) {
            // El complemento puede venir como lista (varios ventavehiculos); tomar el 1º.
            $vv = $conceptos['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos'][0];
            $vin = $vv['@niv'] ?? ''; $claveVehicular = $vv['@clavevehicular'] ?? '';
        } elseif (is_array($conceptos) && !isset($conceptos['@descripcion'])) {
            foreach ($conceptos as $c) {
                if (isset($c['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos']['@niv'])) {
                    $vin = $c['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos']['@niv'];
                    $claveVehicular = $c['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos']['@clavevehicular'] ?? '';
                    break;
                }
            }
        }
        $vu = $comp['cfdi:complemento']['vehiculousado:vehiculousado'] ?? [];

        $amda = $comp['cfdi:addenda']['addenda']['foliosamda']['folio']['@numero'] ?? '';

        $uuid          = strtoupper($tfd['@uuid'] ?? ($docArr['_id'] ?? ''));
        $fechaFactura  = str_replace('T', ' ', $comp['@fecha'] ?? '');
        $fechaTimbrado = $tfd['@fechatimbrado'] ?? '';

        $cfdiRel      = $comp['cfdi:cfdirelacionados'] ?? [];
        $tipoRelacion = $cfdiRel['@tiporelacion'] ?? '';
        $uuidRel      = '';
        if (!empty($cfdiRel['cfdi:cfdirelacionado'])) {
            $rel     = $cfdiRel['cfdi:cfdirelacionado'];
            $uuidRel = isset($rel['@uuid'])
                ? $rel['@uuid']
                : implode(', ', array_column((array) $rel, '@uuid'));
        }

        $concepto  = $conceptos['@descripcion'] ?? ($conceptos[0]['@descripcion'] ?? '');
        $categoria = $docArr['@categoria'] ?? self::obtenerCategoria($comp);

        $estadoCFDI  = $docArr['@estadosat']          ?? '';
        $fechaCancel = $docArr['@fechadecancelacion']  ?? '';
        $mesCancel   = ''; $anioCancel = '';
        if (!empty($fechaCancel)) {
            $fechaEm = $comp['@fecha'] ?? '';
            $ae = substr($fechaEm, 0, 4);     $me = substr($fechaEm, 5, 2);
            $ac = substr($fechaCancel, 0, 4); $mc = substr($fechaCancel, 5, 2);
            $mesCancel  = ($ae === $ac && $me === $mc) ? 'Mismo mes' : 'Mes posterior';
            $anioCancel = ($ae === $ac) ? 'Mismo año'
                : (((int) $ac === (int) $ae + 1) ? 'Año posterior' : '');
        }

        return [
            'tipo_comprobante'           => $tipo,
            'metodo_pago'                => $comp['@metodopago'] ?? '',
            'forma_pago'                 => $comp['@formapago']  ?? '',
            'fecha_factura'              => $fechaFactura,
            'fecha_timbrado'             => $fechaTimbrado,
            'serie'                      => $comp['@serie'] ?? '',
            'folio'                      => $comp['@folio'] ?? '',
            'vin_principal'              => $vin,
            'clave_vehicular'            => $claveVehicular,
            'niv'                        => $vu['@niv']              ?? '',
            'modelo'                     => $vu['@modelo']           ?? '',
            'monto_adquisicion'          => $vu['@montoadquisicion'] ?? '',
            'monto_enajenacion'          => $vu['@montoenajenacion'] ?? '',
            'valor'                      => $vu['@valor']            ?? '',
            'amda'                       => $amda,
            'uuid'                       => $uuid,
            'tipo_relacion'              => $tipoRelacion,
            'cfdi_relacionado'           => $uuidRel,
            'fecha_cfdi_relacionado'     => '',
            'total_cfdi_relacionado'     => 0,
            'iva_cfdi_relacionado'       => 0,
            'metodo_cfdi_relacionado'    => '',
            'estado_cfdi_relacionado'    => '',
            'categoria_cfdi_relacionado' => '',
            'regimen_fiscal_emisor'      => $emisor['@regimenfiscal']           ?? '',
            'nombre_emisor'              => $emisor['@nombre']                  ?? '',
            'rfc_emisor'                 => $emisor['@rfc']                     ?? '',
            'nombre_receptor'            => $receptor['@nombre']                ?? '',
            'rfc_receptor'               => $receptor['@rfc']                   ?? '',
            'regimen_fiscal_receptor'    => $receptor['@regimenfiscalreceptor'] ?? '',
            'concepto'                   => $concepto,
            'moneda'                     => $moneda,
            'tipo_cambio'                => $tipoCambio,
            'total_original'             => $totalOriginal,
            'subtotal'                   => $subtotal,
            'porcentaje_iva'             => $porcentajeIva,
            'total_impuestos_trasladados'=> $totalImpuestosTrasl,
            'descuento'                  => $descuento,
            'total'                      => $total,
            'total_impuestos_retenidos'  => $totalImpuestosRet,
            'uso_cfdi'                   => $receptor['@usocfdi'] ?? '',
            'estado_sat'                 => $estadoCFDI,
            'fecha_cancelacion'          => $fechaCancel,
            'mes_cancelacion'            => $mesCancel,
            'ano_cancelacion'            => $anioCancel,
            'categoria'                  => $categoria,
            'uuid_anticipo'              => '',
            'fecha_anticipo'             => '',
            'total_anticipo'             => 0,
            'metodo_anticipo'            => '',
            'estado_anticipo'            => '',
            'categoria_anticipo'         => '',
            'uuid_origen'                => '',
            'fecha_origen'               => '',
            'total_origen'               => 0,
            'metodo_origen'              => '',
            'estado_origen'              => '',
            'categoria_origen'           => '',
            'uuid_pago'                  => '',
            'fecha_pago'                 => '',
            'total_pago'                 => 0,
            'metodo_pago_comp'           => '',
            'estado_pago'                => '',
            'categoria_pago'             => '',
            'uuid_nc'                    => '',
            'fecha_nc'                   => '',
            'total_nc'                   => 0,
            'metodo_nc'                  => '',
            'estado_nc'                  => '',
            'categoria_nc'               => '',
            'saldo'                      => '',
            'diferencia_anticipo'        => '',
            // ERP data (from matched record if available)
            'erp_modulo'                 => $erpMatch['modulo']               ?? '',
            'erp_serie_folio'            => $erpMatch['serie_folio']          ?? '',
            'erp_mov'                    => $erpMatch['mov']                  ?? '',
            'erp_importe'                => $erpMatch['importe']              ?? 0,
            'erp_impuesto1'              => $erpMatch['impuesto1']            ?? 0,
            'erp_estatus'                => $erpMatch['estatus']              ?? '',
            'erp_uuid'                   => $erpMatch['uuid']                 ?? '',
            'erp_fecha_emision'          => $erpMatch['fecha_emision']        ?? '',
            'erp_fecha_timbrado'         => '',
            'erp_cancelado'              => '',
            'erp_rfc'                    => $erpMatch['rfc']                  ?? '',
            'erp_nombre'                 => $erpMatch['nombre']               ?? '',
            'erp_fecha'                  => '',
            'erp_aplica_cancela'         => '',
            'erp_aplica_cancela_folio'   => '',
            'erp_aplica_cancela_uuid'    => '',
        ];
    }

    public static function obtenerCategoria(array $comp): string
    {
        $tipo = strtoupper($comp['@tipodecomprobante'] ?? '');
        switch ($tipo) {
            case 'I':
                $clave = $comp['cfdi:conceptos']['cfdi:concepto']['@claveprodserv'] ?? '';
                $desc  = strtoupper($comp['cfdi:conceptos']['cfdi:concepto']['@descripcion'] ?? '');
                if ($clave === '84111506' || $desc === 'ANTICIPO DEL BIEN O SERVICIO') {
                    return 'Anticipo';
                }
                return 'Factura';
            case 'E':
                $clave   = $comp['cfdi:conceptos']['cfdi:concepto']['@claveprodserv'] ?? '';
                $tipoRel = $comp['cfdi:cfdirelacionados']['@tiporelacion'] ?? '';
                if ($clave === '84111506' && $tipoRel === '07') {
                    return 'Aplicacion de Anticipo';
                }
                return 'Notas de Credito';
            case 'P': return 'Complemento de Pagos';
            case 'N': return 'Sueldos';
            default:  return 'No identificado';
        }
    }
}

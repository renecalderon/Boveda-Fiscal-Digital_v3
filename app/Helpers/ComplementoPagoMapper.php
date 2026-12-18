<?php

namespace App\Helpers;

/**
 * Columnas del reporte de Complementos de Pago.
 *
 * Es la fuente única del orden y las etiquetas: lo usan AnalisisComplementosPagosExport
 * y el detalle de Determinación de Impuestos, de modo que un CFDI de pago se vea con las
 * mismas columnas en todos los módulos.
 */
class ComplementoPagoMapper
{
    /** Orden canónico: encabezado => clave de la fila. */
    public static function columnas(): array
    {
        return [
            '#'                        => 'num',
            'Tipo CFDI'                => 'tipo',
            'Forma Pago'               => 'formaPago',
            'Uso CFDI'                 => 'usoCfdi',
            'Fecha Emisión'            => 'fecha',
            'Serie-Folio'              => 'serie',
            'Folio Fiscal (UUID)'      => 'uuid',
            'Régimen Emisor'           => 'regimenEmisor',
            'RFC Emisor'               => 'rfcEmisor',
            'Nombre Emisor'            => 'nombreEmisor',
            'CP Emisor'                => 'cpEmisor',
            'Tipo Persona'             => 'tipoPersona',
            'Régimen Receptor'         => 'regimenReceptor',
            'RFC Receptor'             => 'rfcReceptor',
            'Nombre Receptor'          => 'nombreReceptor',
            'CP Receptor'              => 'cpReceptor',
            'Descripción'              => 'descripcion',
            'FormaDePagoP'             => 'formaDePagoP',
            'ObjImp'                   => 'objetoImp',
            'Base IVA16 (totales)'     => 'baseIVA16',
            'Tasa (pago)'              => 'tasaOcuotaP',
            'IVA Trasladado (totales)' => 'impIVA16',
            'Retención IVA (totales)'  => 'retIVA',
            'Retención ISR (totales)'  => 'retISR',
            'Total Pagos'              => 'totalPagos',
            'Estado SAT'               => 'estadoSat',
            'Fecha Cancelación'        => 'fechaCancelacion',
            'Tipo Cancelación'         => 'canceladoTipo',
            'UUID Relacionado'         => 'uuidRel',
            'Serie DR'                 => 'serieRel',
            'Folio DR'                 => 'folioRel',
            'Método Pago Origen'       => 'metodoPagoOrig',
            'Estado Origen'            => 'estadoOrigen',
            'Categoría Origen'         => 'catOrigen',
            'Tasa Efectiva'            => 'tasaEfectiva',
            'Fecha Pago'               => 'fechaPago',
            'Imp. Saldo Anterior'      => 'saldoAnt',
            'Imp. Pagado'              => 'impPagado',
            'Imp. Saldo Insoluto'      => 'saldoInsol',
            'ObjImpDR'                 => 'objetoImpDR',
            'TasaOCuotaDR'             => 'tasaOcuotaDR',
            'ImpuestoDR'               => 'impuestoDR',
            'ImporteDR'                => 'importeDR',
            'BaseDR'                   => 'baseDR',
        ];
    }

    public static function headings(): array
    {
        return array_keys(self::columnas());
    }

    /**
     * Fila POSICIONAL (mismo orden que headings()) para un CFDI de pago.
     *
     * El reporte de Complementos de Pago abre un renglón por documento relacionado;
     * aquí se condensa en uno solo porque el detalle de Determinación lleva un renglón
     * por nodo <pago>. Los campos a nivel documento relacionado se agregan: los códigos
     * e identificadores se concatenan y los importes se suman, igual que hace
     * EmitidaMapper con sus columnas cruzadas.
     *
     * @param object     $doc       CFDI de pago (modelo Emitida/Recibida)
     * @param array|null $pagoNode  nodo <pago> concreto; null = todos los del CFDI
     * @param array      $relDocs   [UUID => doc] de los documentos relacionados, ya precargados
     */
    public static function toRow(object $doc, ?array $pagoNode = null, array $relDocs = [], int $num = 0): array
    {
        $comp     = (array) ($doc->comprobante ?? []);
        $emisor   = (array) ($comp['cfdi:emisor']   ?? []);
        $receptor = (array) ($comp['cfdi:receptor'] ?? []);
        $tfd      = (array) ($comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? []);
        $ver      = isset($comp['cfdi:complemento']['pago20:pagos']) ? '20' : '10';

        $estadoSat = $doc['@estadosat']          ?? '';
        $fechaCan  = $doc['@fechadecancelacion'] ?? '';
        $canceladoTipo = '';
        if (strtolower((string) $estadoSat) === 'cancelado' && $fechaCan) {
            $canceladoTipo = substr((string) ($comp['@fecha'] ?? ''), 0, 7) === substr((string) $fechaCan, 0, 7)
                ? 'Mes actual' : 'Mes posterior';
        }

        $concepto = $comp['cfdi:conceptos']['cfdi:concepto'] ?? [];
        if (isset($concepto[0])) $concepto = (array) $concepto[0];

        $totales = $comp['cfdi:complemento']["pago{$ver}:pagos"]["pago{$ver}:totales"] ?? [];

        // Nodos <pago> a considerar
        if ($pagoNode !== null) {
            $pagoList = [$pagoNode];
        } else {
            $pNodo    = $comp['cfdi:complemento']["pago{$ver}:pagos"]["pago{$ver}:pago"] ?? [];
            $pagoList = isset($pNodo['@fechapago']) ? [$pNodo] : array_values((array) $pNodo);
        }

        $formasP = $tasasP = $fechasP = [];
        $uuidsRel = $seriesRel = $foliosRel = $metodosOrig = $estadosOrig = $catsOrig = [];
        $objImpDR = $tasasDR = $impuestosDR = [];
        $saldoAnt = $impPagado = $saldoInsol = $importeDR = $baseDR = 0.0;
        $tasasEfectivas = [];

        foreach ($pagoList as $p) {
            $p = (array) $p;
            $formasP[] = $p['@formadepagop'] ?? '';
            $fechasP[] = substr((string) ($p['@fechapago'] ?? ''), 0, 10);
            $trasP     = (array) (((array) ($p["pago{$ver}:impuestosp"] ?? []))["pago{$ver}:trasladosp"] ?? []);
            $tasasP[]  = ((array) ($trasP["pago{$ver}:trasladop"] ?? []))['@tasaocuotap'] ?? '';

            $drs     = $p["pago{$ver}:doctorelacionado"] ?? [];
            $drList  = isset($drs['@iddocumento']) ? [$drs] : array_values((array) $drs);
            foreach ($drList as $dr) {
                $dr = (array) $dr;
                $uuidRel     = $dr['@iddocumento'] ?? '';
                $uuidsRel[]  = $uuidRel;
                $seriesRel[] = $dr['@serie'] ?? '';
                $foliosRel[] = $dr['@folio'] ?? '';

                $rel = $relDocs[strtoupper((string) $uuidRel)] ?? null;
                if ($rel) {
                    $relComp       = (array) ($rel->comprobante ?? []);
                    $metodosOrig[] = strtoupper($relComp['@metodopago'] ?? 'N/A');
                    $estadosOrig[] = $rel['@estadosat'] ?? 'N/A';
                    $catsOrig[]    = IngresoMapper::obtenerCategoria($relComp);
                } else {
                    $metodosOrig[] = 'N/A';
                    $estadosOrig[] = 'N/A';
                    $catsOrig[]    = 'N/A';
                }

                $trDR = (array) (((array) ($dr["pago{$ver}:impuestosdr"] ?? []))["pago{$ver}:trasladosdr"] ?? []);
                $trDR = (array) ($trDR["pago{$ver}:trasladodr"] ?? []);

                $objImpDR[]    = $dr['@objetoimpdr']    ?? '';
                $tasasDR[]     = $trDR['@tasaocuotadr'] ?? '';
                $impuestosDR[] = $trDR['@impuestodr']   ?? '';

                $impDRf  = (float) ($trDR['@importedr'] ?? $dr['@importedr'] ?? 0);
                $pagadoF = (float) ($dr['@imppagado'] ?? 0);

                $saldoAnt   += (float) ($dr['@impsaldoant']      ?? 0);
                $impPagado  += $pagadoF;
                $saldoInsol += (float) ($dr['@impsaldoinsoluto'] ?? 0);
                $importeDR  += $impDRf;
                $baseDR     += (float) ($trDR['@basedr'] ?? 0);

                $divisor = $pagadoF - $impDRf;
                $tasasEfectivas[] = ($divisor != 0 && $impDRf != 0) ? round($impDRf / $divisor, 6) : '';
            }
        }

        // Sin unique ni filtrado: se conserva una entrada por documento relacionado para
        // que las columnas multivaluadas se puedan leer en paralelo (la serie de la
        // posición 2 corresponde al folio de la posición 2). Mismo criterio que EmitidaMapper.
        $unir = fn(array $v) => implode(', ', $v);

        $fila = [
            'num'              => $num,
            'tipo'             => $comp['@tipodecomprobante'] ?? '',
            'formaPago'        => $comp['@formapago']         ?? '',
            'usoCfdi'          => $receptor['@usocfdi']       ?? '',
            'fecha'            => $comp['@fecha']             ?? '',
            'serie'            => ($comp['@serie'] ?? '') . '-' . ($comp['@folio'] ?? ''),
            'uuid'             => strtoupper((string) ($tfd['@uuid'] ?? $doc->_id ?? '')),
            'regimenEmisor'    => $emisor['@regimenfiscal']   ?? '',
            'rfcEmisor'        => $emisor['@rfc']             ?? '',
            'nombreEmisor'     => $emisor['@nombre']          ?? '',
            'cpEmisor'         => $comp['@lugarexpedicion']   ?? '',
            'tipoPersona'      => strlen((string) ($receptor['@rfc'] ?? '')) === 13 ? 'Persona Fisica' : 'Persona Moral',
            'regimenReceptor'  => $receptor['@regimenfiscalreceptor']   ?? '',
            'rfcReceptor'      => $receptor['@rfc']                     ?? '',
            'nombreReceptor'   => $receptor['@nombre']                  ?? '',
            'cpReceptor'       => $receptor['@domiciliofiscalreceptor'] ?? '',
            'descripcion'      => $concepto['@descripcion'] ?? '',
            'formaDePagoP'     => $unir($formasP),
            'objetoImp'        => $concepto['@objetoimp'] ?? '',
            'baseIVA16'        => $totales['@totaltrasladosbaseiva16']     ?? '',
            'tasaOcuotaP'      => $unir($tasasP),
            'impIVA16'         => $totales['@totaltrasladosimpuestoiva16'] ?? '',
            'retIVA'           => $totales['@totalretencionesiva']         ?? '',
            'retISR'           => $totales['@totalretencionesisr']         ?? '',
            'totalPagos'       => $totales['@montototalpagos']             ?? '',
            'estadoSat'        => $estadoSat,
            'fechaCancelacion' => $fechaCan,
            'canceladoTipo'    => $canceladoTipo,
            'uuidRel'          => $unir($uuidsRel),
            'serieRel'         => $unir($seriesRel),
            'folioRel'         => $unir($foliosRel),
            'metodoPagoOrig'   => $unir($metodosOrig),
            'estadoOrigen'     => $unir($estadosOrig),
            'catOrigen'        => $unir($catsOrig),
            'tasaEfectiva'     => $unir(array_map('strval', $tasasEfectivas)),
            'fechaPago'        => $unir($fechasP),
            'saldoAnt'         => round($saldoAnt,   2),
            'impPagado'        => round($impPagado,  2),
            'saldoInsol'       => round($saldoInsol, 2),
            'objetoImpDR'      => $unir($objImpDR),
            'tasaOcuotaDR'     => $unir($tasasDR),
            'impuestoDR'       => $unir($impuestosDR),
            'importeDR'        => round($importeDR, 2),
            'baseDR'           => round($baseDR,    2),
        ];

        return array_map(fn($clave) => $fila[$clave] ?? '', array_values(self::columnas()));
    }
}

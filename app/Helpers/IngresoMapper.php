<?php

namespace App\Helpers;

class IngresoMapper
{
    // -----------------------------------------------------------------------
    // ENCABEZADOS
    // -----------------------------------------------------------------------
    public static function headings(): array
    {
        return [
            '#', 'Tipo', 'Metodo', 'Uso', 'Fecha Factura', 'Fecha Timbrado', 'SerieFolio',
            'Folio Fiscal',
            'UUID1 Relacionado', 'UUID2', 'UUID3', 'UUID4', 'UUID5', 'UUID6',
            'Emisor', 'Emisor RFC', 'Receptor', 'Receptor RFC', 'Concepto',
            'IMSS', 'C.Infonavit', 'Caja Ahorro', 'Prestamo',
            'BaseISAN', 'Subtotal', 'IVA', 'ISPT', 'Desc', 'Total',
            'Estado CFDI', 'F.Cancel', 'Categoria',
        ];
    }

    // -----------------------------------------------------------------------
    // HEADINGS PARA LA TABLA DE TOTALES
    // -----------------------------------------------------------------------
    public static function headingsTotales(): array
    {
        return [
            'Tipo CFDI', 'IMSS', 'Credito Infonavit', 'Caja de Ahorro',
            'Prestamo Caja de Ahorro', 'Subtotal', 'IVA', 'ISPT', 'Descuento', 'Total',
        ];
    }

    // -----------------------------------------------------------------------
    // MAPEO DE UNA FILA
    // -----------------------------------------------------------------------
    public static function toRow($doc, int $num): array
    {
        $comp      = (array) ($doc->comprobante ?? []);
        $emisor    = (array) ($comp['cfdi:emisor']   ?? []);
        $receptor  = (array) ($comp['cfdi:receptor'] ?? []);
        $tfd       = (array) ($comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? []);
        $impuestos = (array) ($comp['cfdi:impuestos'] ?? []);
        $tipo      = strtoupper($comp['@tipodecomprobante'] ?? '');

        // --- Nómina: IMSS, Infonavit, Caja, Prestamo, ISPT ---
        $imss = $infonavit = $caja = $prestamo = $ispt = '';
        if ($tipo === 'N') {
            $nomina      = (array) ($comp['cfdi:complemento']['nomina12:nomina'] ?? []);
            $deducciones = (array) ($nomina['nomina12:deducciones'] ?? []);
            $ispt        = (float) ($deducciones['@totalimpuestosretenidos'] ?? 0);

            $deducList = $deducciones['nomina12:deduccion'] ?? [];
            $deducList = isset($deducList['@concepto']) ? [$deducList] : array_values((array) $deducList);

            foreach ($deducList as $d) {
                switch (strtoupper($d['@concepto'] ?? '')) {
                    case 'IMSS':                    $imss      = (float) ($d['@importe'] ?? 0); break;
                    case 'CREDITO INFONAVIT':       $infonavit = (float) ($d['@importe'] ?? 0); break;
                    case 'CAJA DE AHORRO':          $caja      = (float) ($d['@importe'] ?? 0); break;
                    case 'PRESTAMO CAJA DE AHORRO': $prestamo  = (float) ($d['@importe'] ?? 0); break;
                }
            }
        }

        // --- UUIDs relacionados (hasta 6) ---
        $uuids = array_fill(0, 6, '');
        if ($tipo === 'P') {
            $ver      = isset($comp['cfdi:complemento']['pago20:pagos']) ? '20' : '10';
            $doctoRel = $comp['cfdi:complemento']["pago{$ver}:pagos"]["pago{$ver}:pago"]["pago{$ver}:doctorelacionado"] ?? [];
            if (isset($doctoRel['@iddocumento'])) {
                $uuids[0] = $doctoRel['@iddocumento'];
            } else {
                foreach (array_values((array) $doctoRel) as $i => $d) {
                    if ($i < 6) $uuids[$i] = $d['@iddocumento'] ?? '';
                }
            }
        } else {
            $rel = $comp['cfdi:cfdirelacionados']['cfdi:cfdirelacionado'] ?? [];
            if (isset($rel['@uuid'])) {
                $uuids[0] = $rel['@uuid'];
            } else {
                foreach (array_values((array) $rel) as $i => $r) {
                    if ($i < 6) $uuids[$i] = $r['@uuid'] ?? '';
                }
            }
        }

        $fechaFactura  = str_replace('T', ' ', $comp['@fecha'] ?? '');
        $uuid          = strtoupper($tfd['@uuid'] ?? (string) ($doc->_id ?? ''));
        $serieFolio    = ($comp['@serie'] ?? '') . '-' . ($comp['@folio'] ?? '');
        $concepto      = substr(
            $comp['cfdi:conceptos']['cfdi:concepto']['@descripcion']
            ?? ($comp['cfdi:conceptos']['cfdi:concepto'][0]['@descripcion'] ?? ''),
            0,
            50
        );

        return [
            $num,
            $tipo,
            $comp['@metodopago']    ?? '',
            $receptor['@usocfdi']   ?? '',
            $fechaFactura,
            $tfd['@fechatimbrado']  ?? '',
            $serieFolio,
            $uuid,
            $uuids[0], $uuids[1], $uuids[2], $uuids[3], $uuids[4], $uuids[5],
            $emisor['@nombre']   ?? '',
            $emisor['@rfc']      ?? '',
            $receptor['@nombre'] ?? '',
            $receptor['@rfc']    ?? '',
            $concepto,
            $imss,
            $infonavit,
            $caja,
            $prestamo,
            $doc['@baseisan'] ?? '',
            (float) ($comp['@subtotal']  ?? 0),
            (float) ($impuestos['@totalimpuestostrasladados'] ?? 0),
            $ispt,
            (float) ($comp['@descuento'] ?? 0),
            (float) ($comp['@total']     ?? 0),
            $doc['@estadosat']           ?? '',
            $doc['@fechadecancelacion']  ?? '',
            self::obtenerCategoria($comp),
        ];
    }

    // -----------------------------------------------------------------------
    // CONSTRUYE UNA FILA DE TOTALES PARA EL RESUMEN
    // -----------------------------------------------------------------------
    public static function totalesRow(string $label, float $imss, float $infonavit, float $caja, float $prestamo, float $subtotal, float $iva, float $ispt, float $descuento, float $total): array
    {
        return [$label, $imss ?: '', $infonavit ?: '', $caja ?: '', $prestamo ?: '', $subtotal ?: '', $iva ?: '', $ispt ?: '', $descuento ?: '', $total ?: ''];
    }

    // -----------------------------------------------------------------------
    // CATEGORÍA
    // -----------------------------------------------------------------------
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
                return strtoupper($comp['@metodopago'] ?? '') === 'PPD'
                    ? 'Factura PPD'
                    : 'Factura PUE';

            case 'E':
                // El discriminador confiable es el tipo de relación del CFDI:
                //   07 = Aplicación de anticipo · 01 = Nota de crédito.
                // No basta la claveprodserv 84111506: algunas notas de crédito por
                // devolución la traen y se confundían con aplicaciones de anticipo.
                $desc = strtoupper($comp['cfdi:conceptos']['cfdi:concepto']['@descripcion'] ?? '');
                if (self::tipoRelacion($comp) === '07'
                    || $desc === 'APLICACIÓN DE ANTICIPO' || $desc === 'APLICACION DE ANTICIPO') {
                    return 'Aplicacion de Anticipo';
                }
                return 'Notas de Credito';

            case 'P': return 'Complemento de Pagos';

            case 'N':
                $tipoRegimen = $comp['cfdi:complemento']['nomina12:nomina']['nomina12:receptor']['@tiporegimen'] ?? '';
                return $tipoRegimen === '09' ? 'Asimilados' : 'Sueldos';

            default: return 'No identificado';
        }
    }

    /**
     * Tipo de relación del CFDI (c_TipoRelacion del SAT). El nodo
     * cfdi:cfdirelacionados puede venir como grupo único o como arreglo de
     * grupos (CFDI 4.0); devuelve el primer @tiporelacion presente.
     */
    private static function tipoRelacion(array $comp): string
    {
        $rel = $comp['cfdi:cfdirelacionados'] ?? [];
        if (isset($rel['@tiporelacion'])) {
            return (string) $rel['@tiporelacion'];
        }
        foreach (array_values((array) $rel) as $grupo) {
            if (isset($grupo['@tiporelacion'])) {
                return (string) $grupo['@tiporelacion'];
            }
        }
        return '';
    }
}

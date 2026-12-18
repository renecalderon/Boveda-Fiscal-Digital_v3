<?php

namespace App\Services;

use App\Models\Recibida;
use App\Helpers\RecibidaMapper;
use App\Exports\FacturasRecibidasExport;

class RecibidasReporteService extends ReporteCfdiService
{
    protected function modelClass(): string
    {
        return Recibida::class;
    }

    protected function mapperClass(): string
    {
        return RecibidaMapper::class;
    }

    protected function rfcField(): string
    {
        return 'comprobante.cfdi:receptor.@rfc';
    }

    public function export(array $datos): object
    {
        return new FacturasRecibidasExport(
            $datos['facturas'],
            $datos['relDocs'],
            $datos['aplicMap'],
            $datos['origenMap'],
            $datos['pagoMap'],
            $datos['ncMap'],
        );
    }

    protected function hayFiltrosAdicionales(array $filtros): bool
    {
        return $this->algunFiltro($filtros, [
            'nombre_emisor', 'rfc_emisor', 'regimenfiscalemisorm',
            'serie', 'folio', 'metodopago', 'formapago', 'formadepagop',
            'regimenfiscalreceptor', 'usocfdi',
            'claveprodserv', 'claveunidad', 'unidad', 'descripcion', 'noidentificacion', 'objetoimp',
            'impuesto_trasladado', 'impuesto_retenido', 'estadosat', 'vin', 'estado_pago',
        ]);
    }

    protected function aplicarFiltrosAdicionales($facturas, array $filtros)
    {
        $estadoPago            = strtolower(trim($filtros['estado_pago'] ?? ''));
        $nombreEmisor          = trim($filtros['nombre_emisor'] ?? '');
        $rfcEmisor             = strtoupper(trim($filtros['rfc_emisor'] ?? ''));
        $regimenfiscalemisorm  = trim($filtros['regimenfiscalemisorm'] ?? '');
        $serie                 = trim($filtros['serie'] ?? '');
        $folio                 = trim($filtros['folio'] ?? '');
        $metodopago            = strtoupper(trim($filtros['metodopago'] ?? ''));
        $formapago             = trim($filtros['formapago'] ?? '');
        $formadepagop          = trim($filtros['formadepagop'] ?? '');
        $regimenfiscalreceptor = trim($filtros['regimenfiscalreceptor'] ?? '');
        $usocfdi               = trim($filtros['usocfdi'] ?? '');
        $claveprodserv         = trim($filtros['claveprodserv'] ?? '');
        $claveunidad           = trim($filtros['claveunidad'] ?? '');
        $unidad                = trim($filtros['unidad'] ?? '');
        $descripcion           = trim($filtros['descripcion'] ?? '');
        $noidentificacion      = trim($filtros['noidentificacion'] ?? '');
        $objetoimp             = trim($filtros['objetoimp'] ?? '');
        $impuestoTrasladado    = trim($filtros['impuesto_trasladado'] ?? '');
        $impuestoRetenido      = trim($filtros['impuesto_retenido'] ?? '');
        $estadosat             = trim($filtros['estadosat'] ?? '');
        $vin                   = strtoupper(trim($filtros['vin'] ?? ''));

        $hayFiltroConcepto = $claveprodserv || $claveunidad || $unidad || $descripcion
                             || $noidentificacion || $objetoimp;

        if (!$this->hayFiltrosAdicionales($filtros)) {
            return $facturas;
        }

        return $facturas->filter(function ($f) use (
            $estadoPago, $nombreEmisor, $rfcEmisor, $regimenfiscalemisorm,
            $serie, $folio,
            $metodopago, $formapago, $formadepagop, $regimenfiscalreceptor, $usocfdi,
            $claveprodserv, $claveunidad, $unidad, $descripcion,
            $noidentificacion, $objetoimp, $impuestoTrasladado, $impuestoRetenido,
            $hayFiltroConcepto, $estadosat, $vin
        ) {
            $comp     = (array) ($f->comprobante ?? []);
            $emisor   = (array) ($comp['cfdi:emisor'] ?? []);
            $receptor = (array) ($comp['cfdi:receptor'] ?? []);

            if ($estadoPago === 'pendiente' && $this->estaPagada($f)) return false;
            if ($estadoPago === 'pagada'    && !$this->estaPagada($f)) return false;

            if ($estadosat && strcasecmp($f['@estadosat'] ?? '', $estadosat) !== 0) return false;
            if ($vin && !$this->coincideVin($comp, $vin)) return false;

            if ($nombreEmisor         && stripos($emisor['@nombre'] ?? '', $nombreEmisor) === false) return false;
            if ($rfcEmisor            && strcasecmp($emisor['@rfc'] ?? '', $rfcEmisor) !== 0) return false;
            if ($regimenfiscalemisorm  && strcasecmp($emisor['@regimenfiscal'] ?? '', $regimenfiscalemisorm) !== 0) return false;
            if ($serie                && strcasecmp($comp['@serie'] ?? '', $serie) !== 0) return false;
            if ($folio                && strcasecmp($comp['@folio'] ?? '', $folio) !== 0) return false;
            if ($metodopago           && strcasecmp($comp['@metodopago'] ?? '', $metodopago) !== 0) return false;
            if ($formapago            && strcasecmp($comp['@formapago'] ?? '', $formapago) !== 0) return false;
            if ($regimenfiscalreceptor && strcasecmp($receptor['@regimenfiscalreceptor'] ?? '', $regimenfiscalreceptor) !== 0) return false;
            if ($usocfdi              && strcasecmp($receptor['@usocfdi'] ?? '', $usocfdi) !== 0) return false;

            if ($formadepagop) {
                $complemento = $comp['cfdi:complemento'] ?? [];
                $found = false;
                foreach (['pago10:pagos' => 'pago10:pago', 'pago20:pagos' => 'pago20:pago'] as $pagosKey => $pagoKey) {
                    $pagos = $complemento[$pagosKey][$pagoKey] ?? [];
                    if (empty($pagos)) continue;
                    $pagoList = isset($pagos['@formadepagop']) ? [$pagos] : array_values((array) $pagos);
                    foreach ($pagoList as $p) {
                        if (strcasecmp($p['@formadepagop'] ?? '', $formadepagop) === 0) {
                            $found = true;
                            break 2;
                        }
                    }
                }
                if (!$found) return false;
            }

            if ($impuestoTrasladado) {
                $items = $comp['cfdi:impuestos']['cfdi:traslados']['cfdi:traslado'] ?? [];
                if (!$this->hayImpuesto($items, $impuestoTrasladado)) return false;
            }

            if ($impuestoRetenido) {
                $items = $comp['cfdi:impuestos']['cfdi:retenciones']['cfdi:retencion'] ?? [];
                if (!$this->hayImpuesto($items, $impuestoRetenido)) return false;
            }

            if ($hayFiltroConcepto) {
                $conceptos = $this->normalizarConceptos($comp);
                $match = false;
                foreach ($conceptos as $c) {
                    if ($claveprodserv    && strcasecmp($c['@claveprodserv'] ?? '', $claveprodserv) !== 0) continue;
                    if ($claveunidad      && strcasecmp($c['@claveunidad'] ?? '', $claveunidad) !== 0) continue;
                    if ($unidad          && strcasecmp($c['@unidad'] ?? '', $unidad) !== 0) continue;
                    if ($descripcion     && stripos($c['@descripcion'] ?? '', $descripcion) === false) continue;
                    if ($noidentificacion && strcasecmp($c['@noidentificacion'] ?? '', $noidentificacion) !== 0) continue;
                    if ($objetoimp       && strcasecmp($c['@objetoimp'] ?? '', $objetoimp) !== 0) continue;
                    $match = true;
                    break;
                }
                if (!$match) return false;
            }

            return true;
        });
    }
}

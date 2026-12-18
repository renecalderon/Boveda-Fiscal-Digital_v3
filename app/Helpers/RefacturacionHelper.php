<?php

namespace App\Helpers;

use App\Models\Emitida;
use Illuminate\Support\Facades\Config;
use Carbon\Carbon;

/**
 * Detecta refacturaciones: CFDI emitidos que sustituyen a un comprobante previo
 * (cfdi:cfdirelacionados con @tiporelacion '04' = Sustitución de los CFDI previos)
 * y verifica que el CFDI sustituido esté realmente CANCELADO en el SAT.
 *
 * Si el comprobante sustituido sigue Vigente, se marca un error porque el ingreso
 * queda duplicado (regla de cancelación CFDI 4.0).
 */
class RefacturacionHelper
{
    /**
     * @return array{total_count:int, con_error:int, sin_verificar:int, docs:array}
     */
    public static function analizar(string $rfc, string $fi, string $ff): array
    {
        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        $fi = Carbon::parse($fi)->toDateString();
        $ff = Carbon::parse($ff)->toDateString();

        // CFDI sustitutos emitidos en el periodo (tipoRelación 04).
        // Se excluyen los comprobantes de tipo N (Nómina).
        $cursor = Emitida::where([
            'comprobante.cfdi:emisor.@rfc'                    => $rfc,
            'comprobante.@fecha'                              => [
                '$gte' => $fi . 'T00:00:00',
                '$lte' => $ff . 'T23:59:59',
            ],
            'comprobante.cfdi:cfdirelacionados.@tiporelacion' => '04',
        ])
            ->where('comprobante.@tipodecomprobante', '!=', 'N')
            ->select(['comprobante', '@estadosat', '@fechadecancelacion'])->get();

        // Recolectar todos los UUID sustituidos para hacer un lookup en lote
        $todosUuids = [];
        foreach ($cursor as $doc) {
            $comp = (array) ($doc->comprobante ?? []);
            if (strtoupper($comp['@tipodecomprobante'] ?? '') === 'N') continue;
            foreach (self::uuidsSustituidos($comp) as $u) {
                $todosUuids[$u] = $u;
            }
        }

        $sustituidos = [];
        if (!empty($todosUuids)) {
            $relCursor = Emitida::whereIn('_id', array_values($todosUuids))
                ->select(['comprobante', '@estadosat', '@fechadecancelacion'])
                ->get();
            foreach ($relCursor as $r) {
                $sustituidos[strtoupper((string) $r->_id)] = $r;
            }
        }

        $docs       = [];
        $totalCount = 0;
        $conError   = 0;
        $sinVerif   = 0;

        foreach ($cursor as $doc) {
            $comp     = (array) ($doc->comprobante ?? []);
            if (strtoupper($comp['@tipodecomprobante'] ?? '') === 'N') continue; // omitir Nómina
            $tfd      = (array) ($comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? []);
            $receptor = (array) ($comp['cfdi:receptor'] ?? []);

            $sUuid       = strtoupper($tfd['@uuid'] ?? (string) ($doc->_id ?? ''));
            $sSerieFolio = ($comp['@serie'] ?? '') . '-' . ($comp['@folio'] ?? '');
            $sFecha      = $comp['@fecha'] ?? '';
            $sTotal      = (float) ($comp['@total'] ?? 0);
            $sEstado     = $doc['@estadosat'] ?? '';

            foreach (self::uuidsSustituidos($comp) as $oUuid) {
                $rel = $sustituidos[$oUuid] ?? null;

                if ($rel === null) {
                    $oEstado     = 'No encontrada';
                    $oSerieFolio = $oFecha = $oFechaCan = '';
                    $oTotal      = 0.0;
                    $encontrada  = false;
                    $error       = false;
                    $sinVerif++;
                } else {
                    $rComp       = (array) ($rel->comprobante ?? []);
                    $oEstado     = $rel['@estadosat'] ?? '';
                    $oSerieFolio = ($rComp['@serie'] ?? '') . '-' . ($rComp['@folio'] ?? '');
                    $oFecha      = $rComp['@fecha'] ?? '';
                    $oTotal      = (float) ($rComp['@total'] ?? 0);
                    $oFechaCan   = $rel['@fechadecancelacion'] ?? '';
                    $encontrada  = true;
                    $error       = strtolower($oEstado) !== 'cancelado';
                    if ($error) $conError++;
                }

                $totalCount++;

                $docs[] = [
                    's_uuid'        => $sUuid,
                    's_serie_folio' => $sSerieFolio,
                    's_fecha'       => $sFecha,
                    's_total'       => $sTotal,
                    's_estado'      => $sEstado,
                    'rfc_receptor'  => $receptor['@rfc']    ?? '',
                    'nombre'        => $receptor['@nombre'] ?? '',
                    'o_uuid'        => $oUuid,
                    'o_serie_folio' => $oSerieFolio,
                    'o_fecha'       => $oFecha,
                    'o_total'       => $oTotal,
                    'o_estado'      => $oEstado,
                    'o_fecha_can'   => $oFechaCan,
                    'encontrada'    => $encontrada,
                    'error'         => $error,
                ];
            }
        }

        // Errores primero, luego sin verificar, luego correctos; por fecha del sustituto desc.
        usort($docs, function ($a, $b) {
            $pa = $a['error'] ? 0 : (!$a['encontrada'] ? 1 : 2);
            $pb = $b['error'] ? 0 : (!$b['encontrada'] ? 1 : 2);
            return $pa <=> $pb ?: strcmp($b['s_fecha'], $a['s_fecha']);
        });

        return [
            'total_count'   => $totalCount,
            'con_error'     => $conError,
            'sin_verificar' => $sinVerif,
            'docs'          => $docs,
        ];
    }

    /**
     * Extrae los UUID sustituidos (tipoRelación 04) de un comprobante.
     * Maneja un solo nodo cfdi:cfdirelacionados o un arreglo de nodos.
     */
    private static function uuidsSustituidos(array $comp): array
    {
        $relNodes = $comp['cfdi:cfdirelacionados'] ?? [];
        if (empty($relNodes)) return [];

        $relList = isset($relNodes['@tiporelacion']) ? [$relNodes] : array_values((array) $relNodes);
        $out = [];
        foreach ($relList as $node) {
            if (($node['@tiporelacion'] ?? '') !== '04') continue;
            $rels = $node['cfdi:cfdirelacionado'] ?? [];
            $rels = isset($rels['@uuid']) ? [$rels] : array_values((array) $rels);
            foreach ($rels as $r) {
                $u = strtoupper($r['@uuid'] ?? '');
                if ($u !== '') $out[] = $u;
            }
        }
        return array_values(array_unique($out));
    }
}

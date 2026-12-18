<?php

namespace App\Services\Cancelaciones;

use App\Models\Emitida;
use App\Models\Recibida;
use App\Services\Cancelaciones\Data\SolicitudCancelacionData;
use Illuminate\Support\Facades\Config;
use InvalidArgumentException;

class RelacionadoCfdiRepository
{
    public function buscar(string $rfc, string $uuid): ?array
    {
        try {
            $uuid = SolicitudCancelacionData::normalizarUuid($uuid);
        } catch (InvalidArgumentException) {
            return null;
        }

        $rfc = strtoupper(trim($rfc));
        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        foreach ([Emitida::class => 'EmitidasSAT', Recibida::class => 'RecibidasSAT'] as $modelo => $coleccion) {
            $documento = $modelo::query()->where('_id', $uuid)->first();
            if (!$documento) {
                continue;
            }

            $comprobante = (array) ($documento->comprobante ?? []);
            $rfcEmisor = strtoupper((string) ($comprobante['cfdi:emisor']['@rfc'] ?? ''));
            $rfcReceptor = strtoupper((string) ($comprobante['cfdi:receptor']['@rfc'] ?? ''));
            $rfcDocumento = $coleccion === 'EmitidasSAT' ? $rfcEmisor : $rfcReceptor;
            if ($rfcDocumento !== $rfc) {
                continue;
            }

            return [
                'uuid' => $uuid,
                'coleccion' => $coleccion,
                'comprobante' => $comprobante,
                'estado_sat' => (string) ($documento['@estadosat'] ?? ''),
                'rfc_emisor' => $rfcEmisor,
                'rfc_receptor' => $rfcReceptor,
            ];
        }

        return null;
    }
}

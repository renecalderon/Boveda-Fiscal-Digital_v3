<?php

namespace App\Services\Sat;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Consulta al SAT (web service público del QR, sin FIEL) el estado actual de
 * los documentos de una red de CFDIs, incluido el estatus del proceso de
 * cancelación ("En proceso", "Solicitud rechazada", …). Lo usan las pantallas
 * de Consulta de CFDI de emitidas y de recibidas.
 *
 * Cuando el SAT reporta Cancelado y la bóveda aún no, se persiste
 * @estadosat = "Cancelado" (igual que RedDocumentosController). Nunca se
 * degrada un Cancelado a Vigente en Mongo: si difieren en ese sentido el
 * llamador sólo muestra el estado del SAT.
 *
 * Si el SAT no responde se dejan de consultar los restantes para no sumar un
 * timeout por documento; esos quedan fuera del resultado y el llamador usa el
 * estado de la bóveda.
 */
class EstadoRedEnVivoService
{
    public function __construct(
        private ConsultaEstadoCfdiService $consultaEstado,
        private EstadoCfdiActualizador $actualizador
    ) {
    }

    /**
     * @param  string  $tipo  'Emitidas' | 'Recibidas'
     * @return array<string, array{estado:?string, estatus_cancelacion:string}> por UUID
     */
    public function consultar(string $rfc, string $tipo, Collection $docs): array
    {
        $resultado  = [];
        $cancelados = [];

        foreach ($docs as $doc) {
            $uuid = strtoupper((string) ($doc->_id ?? ''));
            $comp = (array) ($doc->comprobante ?? []);

            $sat = $this->consultaEstado->consultar($comp, $uuid);
            if ($sat === null) {
                Log::warning('consulta-cfdi: el SAT no respondió; se usa el estado de la bóveda', ['rfc' => $rfc, 'tipo' => $tipo, 'uuid' => $uuid]);
                break;
            }
            $resultado[$uuid] = $sat;

            if ($sat['estado'] === 'Cancelado'
                && strcasecmp((string) ($doc['@estadosat'] ?? ''), 'Cancelado') !== 0) {
                $cancelados[] = ['uuid' => $uuid]; // el web service no da la fecha
            }
        }

        if (!empty($cancelados)) {
            try {
                $this->actualizador->marcarCancelados($rfc, $tipo, $cancelados);
            } catch (\Throwable $e) {
                Log::error('consulta-cfdi: no se pudo marcar cancelados en la bóveda', ['rfc' => $rfc, 'tipo' => $tipo, 'error' => $e->getMessage()]);
            }
        }

        return $resultado;
    }

    /**
     * Campos de estado para la respuesta de un documento: el del SAT en vivo
     * si respondió; si no, el guardado en la bóveda.
     *
     * @return array{estado_sat:string, estado_en_vivo:bool, estado_boveda:string, estatus_cancelacion:string}
     */
    public static function camposEstado($doc, array $enVivo): array
    {
        $uuid         = strtoupper((string) ($doc->_id ?? ''));
        $sat          = $enVivo[$uuid] ?? null;
        $estadoBoveda = (string) ($doc['@estadosat'] ?? '');
        $estadoSat    = $sat['estado'] ?? null;

        return [
            'estado_sat'          => $estadoSat ?? $estadoBoveda,
            'estado_en_vivo'      => $estadoSat !== null,
            'estado_boveda'       => $estadoBoveda,
            'estatus_cancelacion' => $sat['estatus_cancelacion'] ?? '',
        ];
    }
}

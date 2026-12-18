<?php

namespace App\Traits;

use Illuminate\Support\Facades\Config;
use App\Models\Emitida;

trait ExtraeCfdiDeSustitucion
{
    /**
     * Determina si un RFC corresponde a persona física o moral
     * RFC Persona Física: 13 caracteres
     * RFC Persona Moral: 12 caracteres
     *
     * @param string $rfc
     * @return string 'fisica'|'moral'
     */
    public function extraerCfdiDeSustitucion($documento, $rfc = null)
    {
        $resultado = [
            'tiene_sustitucion' => false,
            'tipo_relacion' => '',
            'uuid' => '',
            'fecha' => '',
            'estado_sat' => '',
            'serie' => '',
            'folio' => ''
        ];

        try {
            // Verificar si existe la estructura de CFDI relacionados
            $cfdiRelacionados = $documento['comprobante']['cfdi:cfdirelacionados'] ?? null;
            
            if (!$cfdiRelacionados) {
                return $resultado;
            }

            // Obtener tipo de relación
            $tipoRelacion = $cfdiRelacionados['@tiporelacion'] ?? '';
            
            // Solo procesar si es tipo de relación '04' (sustitución)
            if ($tipoRelacion !== '04') {
                return $resultado;
            }

            $resultado['tiene_sustitucion'] = true;
            $resultado['tipo_relacion'] = $tipoRelacion;

            // Manejar tanto objeto único como array de relacionados
            $cfdiRelacionado = $cfdiRelacionados['cfdi:cfdirelacionado'] ?? null;
            
            if (!$cfdiRelacionado) {
                return $resultado;
            }

            // Si es array, tomar el primer elemento
            if (is_array($cfdiRelacionado) && isset($cfdiRelacionado[0])) {
                $uuidRelacionado = $cfdiRelacionado[0]['@uuid'] ?? '';
            } else {
                $uuidRelacionado = $cfdiRelacionado['@uuid'] ?? '';
            }

            $resultado['uuid'] = $uuidRelacionado;

            // Si se proporciona RFC, buscar información adicional en MongoDB
            if ($rfc && $uuidRelacionado) {
                $facturaRelacionada = $this->buscarFacturaRelacionada($uuidRelacionado, $rfc);
                
                if ($facturaRelacionada) {
                    $resultado['fecha'] = $facturaRelacionada['comprobante']['@fecha'] ?? '';
                    $resultado['estado_sat'] = $facturaRelacionada['@estadosat'] ?? '';
                    $resultado['serie'] = $facturaRelacionada['comprobante']['@serie'] ?? '';
                    $resultado['folio'] = $facturaRelacionada['comprobante']['@folio'] ?? '';
                }
            }

        } catch (\Exception $e) {
            \Log::warning('Error extrayendo CFDI de sustitución: ' . $e->getMessage());
        }

        return $resultado;
    }

    private function buscarFacturaRelacionada($uuid, $rfc)
    {
        try {
            // Configurar la conexión MongoDB para la base de datos específica (RFC)
            Config::set('database.connections.mongodb.database', $rfc);
            app('db')->purge('mongodb');

            // Buscar la factura por UUID
            $factura = Emitida::where('_id', $uuid)
                ->select([
                    '_id',
                    'comprobante.@serie',
                    'comprobante.@folio', 
                    'comprobante.@fecha',
                    '@estadosat'
                ])
                ->first();

            return $factura ? $factura->toArray() : null;

        } catch (\Exception $e) {
            \Log::warning('Error buscando factura relacionada: ' . $e->getMessage());
            return null;
        }
    }
}
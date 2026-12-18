<?php

namespace App\Traits;

use Illuminate\Support\Facades\Log;

trait ObtenerRetencionesComprobante
{
    /**
     * Obtiene las retenciones e impuestos trasladados de un comprobante CFDI
     *
     * @param array $datosXML Array del documento XML del comprobante
     * @return array Array con los datos de retenciones e impuestos
     */
    public function obtenerRetenciones($datosXML)
    {
        try {
            $retenciones = $this->inicializarRetenciones();
            
            // Procesar retenciones
            $this->procesarRetenciones($datosXML, $retenciones);
            
            // Procesar traslados (IVA trasladado)
            $this->procesarTraslados($datosXML, $retenciones);
            
            return $retenciones;
            
        } catch (\Exception $e) {
            Log::error('Error procesando retenciones del comprobante: ' . $e->getMessage(), [
                'uuid' => $datosXML['_id'] ?? 'N/A'
            ]);
            return $this->inicializarRetenciones();
        }
    }

    /**
     * Inicializa el array de retenciones con valores por defecto
     *
     * @return array
     */
    private function inicializarRetenciones()
    {
        return [
            'ISR_Retenido_Importe' => 0.00,
            'IVA_Retenido_Importe' => 0.00,
            'IVA_Retenido_Tasa' => 0.00,
            'IVA_Traslado_Importe' => 0.00,
            'IVA_Traslado_Tasa' => 0.00,
            'IEPS_Retenido_Importe' => 0.00,
            'IEPS_Traslado_Importe' => 0.00,
            'total_retenciones' => 0.00,
            'total_traslados' => 0.00
        ];
    }

    /**
     * Procesa las retenciones del comprobante
     *
     * @param array $datosXML
     * @param array &$retenciones
     */
    private function procesarRetenciones($datosXML, &$retenciones)
    {
        // Verificar si existen retenciones
        if (!isset($datosXML['comprobante']['cfdi:impuestos']['cfdi:retenciones']['cfdi:retencion'])) {
            return;
        }

        $retencionesXML = $datosXML['comprobante']['cfdi:impuestos']['cfdi:retenciones']['cfdi:retencion'];
        
        // Verificar si es una sola retención o un array de retenciones
        if (isset($retencionesXML['@impuesto'])) {
            // Es una sola retención
            $this->procesarRetencionIndividual($retencionesXML, $retenciones);
        } else {
            // Es un array de retenciones
            foreach ($retencionesXML as $retencion) {
                if (isset($retencion['@impuesto'])) {
                    $this->procesarRetencionIndividual($retencion, $retenciones);
                }
            }
        }

        // Calcular tasa de IVA retenido si hay subtotal
        if ($retenciones['IVA_Retenido_Importe'] > 0) {
            $subtotal = (float) ($datosXML['comprobante']['@subtotal'] ?? 0);
            if ($subtotal > 0) {
                $totalRetenido = (float) ($datosXML['comprobante']['cfdi:impuestos']['@totalimpuestosretenidos'] ?? 0);
                $retenciones['IVA_Retenido_Tasa'] = round($totalRetenido / $subtotal, 6);
            }
        }

        // Calcular total de retenciones
        $retenciones['total_retenciones'] = $retenciones['ISR_Retenido_Importe'] + 
                                          $retenciones['IVA_Retenido_Importe'] + 
                                          $retenciones['IEPS_Retenido_Importe'];
    }

    /**
     * Procesa una retención individual
     *
     * @param array $retencion
     * @param array &$retenciones
     */
    private function procesarRetencionIndividual($retencion, &$retenciones)
    {
        $impuesto = $retencion['@impuesto'] ?? '';
        $importe = (float) ($retencion['@importe'] ?? 0);

        switch ($impuesto) {
            case '001': // ISR
                $retenciones['ISR_Retenido_Importe'] += $importe;
                break;
                
            case '002': // IVA
                $retenciones['IVA_Retenido_Importe'] += $importe;
                break;
                
            case '003': // IEPS
                $retenciones['IEPS_Retenido_Importe'] += $importe;
                break;
        }
    }

    /**
     * Procesa los impuestos trasladados del comprobante
     *
     * @param array $datosXML
     * @param array &$retenciones
     */
    private function procesarTraslados($datosXML, &$retenciones)
    {
        // Verificar si existen traslados
        if (!isset($datosXML['comprobante']['cfdi:impuestos']['cfdi:traslados']['cfdi:traslado'])) {
            return;
        }

        $trasladosXML = $datosXML['comprobante']['cfdi:impuestos']['cfdi:traslados']['cfdi:traslado'];
        
        // Verificar si es un solo traslado o un array de traslados
        if (isset($trasladosXML['@impuesto'])) {
            // Es un solo traslado
            $this->procesarTrasladoIndividual($trasladosXML, $retenciones);
        } else {
            // Es un array de traslados
            foreach ($trasladosXML as $traslado) {
                if (isset($traslado['@impuesto'])) {
                    $this->procesarTrasladoIndividual($traslado, $retenciones);
                }
            }
        }

        // Calcular total de traslados
        $retenciones['total_traslados'] = $retenciones['IVA_Traslado_Importe'] + 
                                        $retenciones['IEPS_Traslado_Importe'];
    }

    /**
     * Procesa un traslado individual
     *
     * @param array $traslado
     * @param array &$retenciones
     */
    private function procesarTrasladoIndividual($traslado, &$retenciones)
    {
        $impuesto = $traslado['@impuesto'] ?? '';
        $importe = (float) ($traslado['@importe'] ?? 0);
        $tasaOCuota = (float) ($traslado['@tasaocuota'] ?? 0);

        switch ($impuesto) {
            case '002': // IVA
                $retenciones['IVA_Traslado_Importe'] += $importe;
                // Solo guardar la tasa si no se ha establecido antes
                if ($retenciones['IVA_Traslado_Tasa'] == 0) {
                    $retenciones['IVA_Traslado_Tasa'] = $tasaOCuota;
                }
                break;
                
            case '003': // IEPS
                $retenciones['IEPS_Traslado_Importe'] += $importe;
                break;
        }
    }

    /**
     * Obtiene el total correcto según el tipo de comprobante
     *
     * @param array $datosXML
     * @return float
     */
    public function obtenerTotalComprobante($datosXML)
    {
        $tipoComprobante = $datosXML['comprobante']['@tipodecomprobante'] ?? '';
        
        // Para complementos de pago (tipo P), buscar el total en los campos específicos
        if ($tipoComprobante === 'P') {
            // Intentar obtener de pago 2.0 primero
            $totalPago20 = $this->obtenerTotalPago20($datosXML);
            if ($totalPago20 > 0) {
                return $totalPago20;
            }
            
            // Si no hay pago 2.0, intentar obtener de pago 1.0
            $totalPago10 = $this->obtenerTotalPago10($datosXML);
            if ($totalPago10 > 0) {
                return $totalPago10;
            }
        }
        
        // Para ingreso, egreso y otros tipos, usar el total normal
        return (float) ($datosXML['comprobante']['@total'] ?? 0);
    }

    /**
     * Obtiene el total del complemento de pagos 2.0
     *
     * @param array $datosXML
     * @return float
     */
    private function obtenerTotalPago20($datosXML)
    {
        $rutaPago20 = 'comprobante.cfdi:complemento.pago20:pagos.pago20:totales.@montototalpagos';
        
        // Navegar por la estructura anidada
        $estructura = $datosXML;
        $claves = explode('.', $rutaPago20);
        
        foreach ($claves as $clave) {
            if (isset($estructura[$clave])) {
                $estructura = $estructura[$clave];
            } else {
                return 0.00;
            }
        }
        
        return (float) $estructura;
    }

    /**
     * Obtiene el total del complemento de pagos 1.0
     *
     * @param array $datosXML
     * @return float
     */
    private function obtenerTotalPago10($datosXML)
    {
        $rutaPago10 = 'comprobante.cfdi:complemento.pago10:pagos.pago10:pago.@monto';
        
        // Navegar por la estructura anidada
        $estructura = $datosXML;
        $claves = explode('.', $rutaPago10);
        
        foreach ($claves as $clave) {
            if (isset($estructura[$clave])) {
                $estructura = $estructura[$clave];
            } else {
                return 0.00;
            }
        }
        
        // El campo @monto puede ser un array si hay múltiples pagos
        if (is_array($estructura)) {
            return array_sum(array_map('floatval', $estructura));
        }
        
        return (float) $estructura;
    }

    /**
     * Obtiene información específica de complemento de pagos
     *
     * @param array $datosXML
     * @return array
     */
    public function obtenerDatosComplementoPagos($datosXML)
    {
        $tipoComprobante = $datosXML['comprobante']['@tipodecomprobante'] ?? '';
        
        if ($tipoComprobante !== 'P') {
            return [
                'es_complemento_pago' => false,
                'version' => null,
                'total_pagos' => 0.00,
                'base_iva_16' => 0.00
            ];
        }

        // Verificar versión 2.0
        $totalPago20 = $this->obtenerTotalPago20($datosXML);
        $baseIva20 = $this->obtenerBaseIva20($datosXML);
        
        if ($totalPago20 > 0) {
            return [
                'es_complemento_pago' => true,
                'version' => '2.0',
                'total_pagos' => $totalPago20,
                'base_iva_16' => $baseIva20
            ];
        }

        // Verificar versión 1.0
        $totalPago10 = $this->obtenerTotalPago10($datosXML);
        
        if ($totalPago10 > 0) {
            return [
                'es_complemento_pago' => true,
                'version' => '1.0', 
                'total_pagos' => $totalPago10,
                'base_iva_16' => 0.00 // Versión 1.0 no maneja base IVA
            ];
        }

        return [
            'es_complemento_pago' => false,
            'version' => null,
            'total_pagos' => 0.00,
            'base_iva_16' => 0.00
        ];
    }

    /**
     * Obtiene la base IVA 16% del complemento de pagos 2.0
     *
     * @param array $datosXML
     * @return float
     */
    private function obtenerBaseIva20($datosXML)
    {
        $rutaBaseIva = 'comprobante.cfdi:complemento.pago20:pagos.pago20:totales.@totaltrasladosbaseiva16';
        
        // Navegar por la estructura anidada
        $estructura = $datosXML;
        $claves = explode('.', $rutaBaseIva);
        
        foreach ($claves as $clave) {
            if (isset($estructura[$clave])) {
                $estructura = $estructura[$clave];
            } else {
                return 0.00;
            }
        }
        
        return (float) $estructura;
    }

    /**
     * Obtiene un resumen simplificado de impuestos
     *
     * @param array $datosXML
     * @return array
     */
    public function obtenerResumenImpuestos($datosXML)
    {
        $retenciones = $this->obtenerRetenciones($datosXML);
        $complementoPagos = $this->obtenerDatosComplementoPagos($datosXML);
        $totalCorrecto = $this->obtenerTotalComprobante($datosXML);
        
        return [
            'tipo_comprobante' => $datosXML['comprobante']['@tipodecomprobante'] ?? '',
            'subtotal' => (float) ($datosXML['comprobante']['@subtotal'] ?? 0),
            'descuento' => (float) ($datosXML['comprobante']['@descuento'] ?? 0),
            'total_retenciones' => $retenciones['total_retenciones'],
            'total_traslados' => $retenciones['total_traslados'],
            'total' => $totalCorrecto, // Usar el total correcto según el tipo
            'total_original' => (float) ($datosXML['comprobante']['@total'] ?? 0), // Mantener referencia al original
            'iva_trasladado' => $retenciones['IVA_Traslado_Importe'],
            'iva_retenido' => $retenciones['IVA_Retenido_Importe'],
            'isr_retenido' => $retenciones['ISR_Retenido_Importe'],
            'complemento_pagos' => $complementoPagos
        ];
    }
}
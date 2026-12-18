<?php

namespace App\Traits;

trait ObtenerCategoriaComprobante
{
    /**
     * Obtiene la categoría del comprobante basada en el tipo y concepto
     * Categorías: Anticipo, Factura, Aplicación de Anticipo, Nota de Crédito, Complemento de Pagos, Sueldos
     *
     * @param array $documento - Documento completo de MongoDB
     * @return string Categoría del comprobante
     */
    public function obtenerCategoriaComprobante($documento)
    {
        try {
            // Valor por defecto
            $categoria = 'No identificado';
            
            // Obtener tipo de comprobante
            $tipo = strtoupper($documento['comprobante']['@tipodecomprobante'] ?? '');
            
            switch ($tipo) {
                case 'I': // Ingreso
                    $categoria = $this->clasificarIngreso($documento);
                    break;
                    
                case 'E': // Egreso
                    $categoria = $this->clasificarEgreso($documento);
                    break;
                    
                case 'P': // Pago
                    $categoria = 'Complemento de Pagos';
                    break;
                    
                case 'N': // Nómina
                    $categoria = 'Sueldos';
                    break;
                    
                case 'T': // Traslado
                    $categoria = 'Traslado';
                    break;
                    
                default:
                    $categoria = 'No identificado';
                    break;
            }
            
            return $categoria;
            
        } catch (\Exception $e) {
            \Log::warning('Error obteniendo categoría del comprobante: ' . $e->getMessage());
            return 'No identificado';
        }
    }

    /**
     * Clasifica comprobantes de tipo Ingreso (I)
     *
     * @param array $documento
     * @return string
     */
    private function clasificarIngreso($documento)
    {
        try {
            // Obtener información del concepto
            $concepto = $this->obtenerPrimerConcepto($documento);
            
            if (!$concepto) {
                return 'Factura'; // Por defecto para ingresos
            }
            
            $claveProdServ = $concepto['@claveprodserv'] ?? '';
            $descripcion = strtoupper($concepto['@descripcion'] ?? '');
            
            // Verificar si es anticipo
            if ($claveProdServ === '84111506' || $descripcion === 'ANTICIPO DEL BIEN O SERVICIO') {
                return 'Anticipo';
            }
            
            // Verificar otros patrones de anticipo
            if ($this->esAnticipo($descripcion)) {
                return 'Anticipo';
            }
            
            return 'Factura';
            
        } catch (\Exception $e) {
            \Log::warning('Error clasificando ingreso: ' . $e->getMessage());
            return 'Factura';
        }
    }

    /**
     * Clasifica comprobantes de tipo Egreso (E)
     *
     * @param array $documento
     * @return string
     */
    private function clasificarEgreso($documento)
    {
        try {
            // Obtener información del concepto
            $concepto = $this->obtenerPrimerConcepto($documento);
            
            if (!$concepto) {
                return 'Notas de Credito'; // Por defecto para egresos
            }
            
            $claveProdServ = $concepto['@claveprodserv'] ?? '';
            $descripcion = $concepto['@descripcion'] ?? '';
            
            // Verificar si es aplicación de anticipo
            if ($claveProdServ === '84111506' && $this->esAplicacionAnticipo($descripcion)) {
                return 'Aplicacion de Anticipo';
            }
            
            return 'Notas de Credito';
            
        } catch (\Exception $e) {
            \Log::warning('Error clasificando egreso: ' . $e->getMessage());
            return 'Notas de Credito';
        }
    }

    /**
     * Obtiene el primer concepto del comprobante
     *
     * @param array $documento
     * @return array|null
     */
    private function obtenerPrimerConcepto($documento)
    {
        try {
            $conceptos = $documento['comprobante']['cfdi:conceptos']['cfdi:concepto'] ?? null;
            
            if (!$conceptos) {
                return null;
            }
            
            // Si es array de conceptos, tomar el primero
            if (isset($conceptos[0])) {
                return $conceptos[0];
            }
            
            // Si es objeto único
            if (isset($conceptos['@descripcion']) || isset($conceptos['@claveprodserv'])) {
                return $conceptos;
            }
            
            return null;
            
        } catch (\Exception $e) {
            \Log::warning('Error obteniendo primer concepto: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Verifica si la descripción corresponde a un anticipo
     *
     * @param string $descripcion
     * @return bool
     */
    private function esAnticipo($descripcion)
    {
        $patronesAnticipo = [
            'ANTICIPO DEL BIEN O SERVICIO',
            'Anticipo del bien o servicio',
        ];
        
        foreach ($patronesAnticipo as $patron) {
            if (str_contains($descripcion, $patron)) {
                return true;
            }
        }
        
        return false;
    }

    /**
     * Verifica si la descripción corresponde a aplicación de anticipo
     *
     * @param string $descripcion
     * @return bool
     */
    private function esAplicacionAnticipo($descripcion)
    {
        $patronesAplicacion = [
            'APLICACIÓN DE ANTICIPO',
            'APLICACION DE ANTICIPO', 
            'Aplicación de anticipo',
            'Aplicacion de anticipo',
            'aplicación de anticipo',
            'aplicacion de anticipo'
        ];
        
        return in_array($descripcion, $patronesAplicacion, true);
    }

    /**
     * Obtiene el catálogo completo de categorías
     *
     * @return array
     */
    public function getCatalogoCategoriasComprobante()
    {
        return [
            'Anticipo' => 'Ingreso por anticipo del bien o servicio',
            'Factura' => 'Ingreso por venta de bienes o servicios',
            'Aplicacion de Anticipo' => 'Egreso por aplicación de anticipo previamente recibido',
            'Notas de Credito' => 'Egreso por devolución, descuento o bonificación',
            'Complemento de Pagos' => 'Complemento que relaciona pagos con facturas',
            'Sueldos' => 'Comprobante de nómina (sueldos y salarios)',
            'Traslado' => 'Comprobante de traslado de mercancías',
            'No identificado' => 'Tipo de comprobante no reconocido'
        ];
    }

    /**
     * Verifica si un comprobante es de una categoría específica
     *
     * @param array $documento
     * @param string $categoriaEsperada
     * @return bool
     */
    public function esCategoria($documento, $categoriaEsperada)
    {
        $categoria = $this->obtenerCategoriaComprobante($documento);
        return $categoria === $categoriaEsperada;
    }

    /**
     * Obtiene estadísticas de categorías para un conjunto de documentos
     *
     * @param array $documentos
     * @return array
     */
    public function obtenerEstadisticasCategorias($documentos)
    {
        $estadisticas = [];
        
        foreach ($documentos as $documento) {
            $categoria = $this->obtenerCategoriaComprobante($documento);
            $estadisticas[$categoria] = ($estadisticas[$categoria] ?? 0) + 1;
        }
        
        return $estadisticas;
    }

    public function calcularTotalesPorCategoria($documentos)
    {
        $totales = [
            'Anticipo' => [
                'cantidad' => 0,
                'subtotal' => 0,
                'total' => 0,
                'impuestos_trasladados' => 0,
                'impuestos_retenidos' => 0
            ],
            'Factura' => [
                'cantidad' => 0,
                'subtotal' => 0,
                'total' => 0,
                'impuestos_trasladados' => 0,
                'impuestos_retenidos' => 0
            ],
            'Notas de Credito' => [
                'cantidad' => 0,
                'subtotal' => 0,
                'total' => 0,
                'impuestos_trasladados' => 0,
                'impuestos_retenidos' => 0
            ],
            'Aplicacion de Anticipo' => [
                'cantidad' => 0,
                'subtotal' => 0,
                'total' => 0,
                'impuestos_trasladados' => 0,
                'impuestos_retenidos' => 0
            ],
            'Complemento de Pagos' => [
                'cantidad' => 0,
                'base_iva_16' => 0,
                'impuesto_iva_16' => 0,
                'monto_total_pagos_v20' => 0,
                'monto_total_pagos_v10' => 0
            ],
            'Sueldos' => [
                'cantidad' => 0,
                'subtotal' => 0,
                'total' => 0,
                'impuestos_trasladados' => 0,
                'impuestos_retenidos' => 0
            ],
            'No identificado' => [
                'cantidad' => 0,
                'subtotal' => 0,
                'total' => 0
            ]
        ];

        try {
            foreach ($documentos as $documento) {
                // Convertir a array si es objeto de Laravel
                $doc = is_array($documento) ? $documento : $documento->toArray();
                
                // Obtener categoría
                $categoria = $this->obtenerCategoriaComprobante($doc);
                
                // Incrementar contador
                $totales[$categoria]['cantidad']++;
                
                // Sumar según la categoría
                if (in_array($categoria, ['Anticipo', 'Factura', 'Notas de Credito', 'Aplicacion de Anticipo', 'Sueldos'])) {
                    $this->sumarTotalesGenerales($totales[$categoria], $doc);
                } elseif ($categoria === 'Complemento de Pagos') {
                    $this->sumarTotalesComplementoPagos($totales[$categoria], $doc);
                } else {
                    // No identificado - solo totales básicos
                    $totales[$categoria]['subtotal'] += (float) ($doc['comprobante']['@subtotal'] ?? 0);
                    $totales[$categoria]['total'] += (float) ($doc['comprobante']['@total'] ?? 0);
                }
            }

            // Calcular gran total
            $totales['GRAN_TOTAL'] = $this->calcularGranTotal($totales);

            return $totales;

        } catch (\Exception $e) {
            \Log::error('Error calculando totales por categoría: ' . $e->getMessage());
            return $totales;
        }
    }

    /**
     * Suma totales para categorías generales (Factura, Anticipo, etc.)
     */
    private function sumarTotalesGenerales(&$totalesCategoria, $documento)
    {
        $comprobante = $documento['comprobante'] ?? [];
        
        $totalesCategoria['subtotal'] += (float) ($comprobante['@subtotal'] ?? 0);
        $totalesCategoria['total'] += (float) ($comprobante['@total'] ?? 0);
        
        // Impuestos
        $impuestos = $comprobante['cfdi:impuestos'] ?? [];
        $totalesCategoria['impuestos_trasladados'] += (float) ($impuestos['@totalimpuestostrasladados'] ?? 0);
        $totalesCategoria['impuestos_retenidos'] += (float) ($impuestos['@totalimpuestosretenidos'] ?? 0);
    }

    /**
     * Suma totales para complementos de pago
     */
    private function sumarTotalesComplementoPagos(&$totalesCategoria, $documento)
    {
        // Usar el trait de retenciones para obtener datos precisos del complemento
        if (method_exists($this, 'obtenerDatosComplementoPagos')) {
            $datosComplemento = $this->obtenerDatosComplementoPagos($documento);
            
            if ($datosComplemento['es_complemento_pago']) {
                $totalesCategoria['base_iva_16'] += $datosComplemento['base_iva_16'];
                
                if ($datosComplemento['version'] === '2.0') {
                    $totalesCategoria['monto_total_pagos_v20'] += $datosComplemento['total_pagos'];
                } else {
                    $totalesCategoria['monto_total_pagos_v10'] += $datosComplemento['total_pagos'];
                }
            }
        } else {
            // Fallback al método original si no hay trait de retenciones
            $this->sumarTotalesComplementoPagosLegacy($totalesCategoria, $documento);
        }
    }
    
    /**
     * Método legacy para sumar totales de complementos de pago
     */
    private function sumarTotalesComplementoPagosLegacy(&$totalesCategoria, $documento)
    {
        $comprobante = $documento['comprobante'] ?? [];
        $complemento = $comprobante['cfdi:complemento'] ?? [];
        
        // Complemento de Pagos 2.0
        if (isset($complemento['pago20:pagos']['pago20:totales'])) {
            $totales20 = $complemento['pago20:pagos']['pago20:totales'];
            $totalesCategoria['base_iva_16'] += (float) ($totales20['@totaltrasladosbaseiva16'] ?? 0);
            $totalesCategoria['impuesto_iva_16'] += (float) ($totales20['@totaltrasladosimpuestosiva16'] ?? 0);
            $totalesCategoria['monto_total_pagos_v20'] += (float) ($totales20['@montototalpagos'] ?? 0);
        }
        
        // Complemento de Pagos 1.0
        if (isset($complemento['pago10:pagos']['pago10:pago'])) {
            $pago10 = $complemento['pago10:pagos']['pago10:pago'];
            
            // Puede ser array o objeto único
            if (isset($pago10['@monto'])) {
                // Objeto único
                $totalesCategoria['monto_total_pagos_v10'] += (float) ($pago10['@monto'] ?? 0);
            } elseif (is_array($pago10)) {
                // Array de pagos
                foreach ($pago10 as $pago) {
                    $totalesCategoria['monto_total_pagos_v10'] += (float) ($pago['@monto'] ?? 0);
                }
            }
        }
    }

    /**
     * Calcula el gran total de todas las categorías
     */
    private function calcularGranTotal($totales)
    {
        $granTotal = [
            'cantidad_total' => 0,
            'subtotal_total' => 0,
            'total_general' => 0,
            'impuestos_trasladados_total' => 0,
            'impuestos_retenidos_total' => 0,
            'pagos_total' => 0
        ];

        foreach ($totales as $categoria => $datos) {
            if ($categoria === 'GRAN_TOTAL') continue;
            
            $granTotal['cantidad_total'] += $datos['cantidad'];
            
            if (isset($datos['subtotal'])) {
                $granTotal['subtotal_total'] += $datos['subtotal'];
            }
            
            if (isset($datos['total'])) {
                $granTotal['total_general'] += $datos['total'];
            }
            
            if (isset($datos['impuestos_trasladados'])) {
                $granTotal['impuestos_trasladados_total'] += $datos['impuestos_trasladados'];
            }
            
            if (isset($datos['impuestos_retenidos'])) {
                $granTotal['impuestos_retenidos_total'] += $datos['impuestos_retenidos'];
            }
            
            // Sumar pagos (v2.0 y v1.0)
            if (isset($datos['monto_total_pagos_v20'])) {
                $granTotal['pagos_total'] += $datos['monto_total_pagos_v20'];
            }
            
            if (isset($datos['monto_total_pagos_v10'])) {
                $granTotal['pagos_total'] += $datos['monto_total_pagos_v10'];
            }
        }

        return $granTotal;
    }
}
<?php

namespace App\Helpers;

/**
 * Funciones reutilizables para la generación de reportes
 * Estas funciones son utilizadas en múltiples reportes para mantener consistencia
 */

/**
 * Inserta un valor en una celda de Excel de forma segura con manejo de errores
 *
 * @param object $sheet Hoja de PHPExcel
 * @param int $col Número de columna
 * @param int $row Número de fila
 * @param mixed $valor Valor a insertar
 * @param bool $esNumero Si el valor es numérico
 * @param string $debugInfo Información para depuración
 */
function insertarCeldaSegura($sheet, $col, $row, $valor, $esNumero = false, $debugInfo = '') {
    try {
        $valorLimpio = sanitizarParaExcel($valor);
        
        if ($esNumero) {
            $sheet->setCellValueByColumnAndRow($col, $row, $valorLimpio);
        } else {
            // Forzar tipo STRING para evitar interpretación como fórmula o fecha
            $sheet->setCellValueExplicitByColumnAndRow($col, $row, $valorLimpio, \PHPExcel_Cell_DataType::TYPE_STRING);
        }
    } catch (Exception $e) {
        // Si falla, intentar con valor ultra-simple (solo texto plano)
        try {
            $valorUltraSeguro = preg_replace('/[^a-zA-Z0-9\s\-_.,]/', '', (string)$valor);
            $valorUltraSeguro = substr($valorUltraSeguro, 0, 500);
            $sheet->setCellValueExplicitByColumnAndRow($col, $row, $valorUltraSeguro, \PHPExcel_Cell_DataType::TYPE_STRING);
        } catch (Exception $e2) {
            // Último recurso: celda vacía con marcador de error
            $sheet->setCellValueByColumnAndRow($col, $row, '[ERROR]');
        }
    }
}

/**
 * Sanitiza datos antes de insertarlos en Excel
 * Elimina caracteres problemáticos manteniendo contenido válido
 *
 * @param mixed $valor Valor a sanitizar
 * @return string Valor sanitizado
 */
function sanitizarParaExcel($valor) {
    if (is_null($valor) || $valor === '') {
        return '';
    }
    
    // Si es numérico, devolverlo sin modificar
    if (is_numeric($valor)) {
        return $valor;
    }
    
    // Convertir a string
    $valor = (string)$valor;
    
    // Sanitización balanceada: eliminar caracteres problemáticos pero mantener contenido válido
    
    // 1. Eliminar caracteres NULL y de control peligrosos (excepto tab, LF, CR que son seguros)
    $valor = preg_replace('/[\x00-\x08\x0B-\x0C\x0E-\x1F\x7F]/', '', $valor);
    
    // 2. Eliminar caracteres de control extendidos
    $valor = preg_replace('/[\x80-\x9F]/', '', $valor);
    
    // 3. Convertir a UTF-8 válido si no lo es
    if (!mb_check_encoding($valor, 'UTF-8')) {
        $valor = mb_convert_encoding($valor, 'UTF-8', 'UTF-8');
    }
    
    // 4. Eliminar caracteres Unicode problemáticos específicos (surrogates, BOM)
    $valor = str_replace(["\xEF\xBB\xBF", "\xFF\xFE", "\xFE\xFF"], '', $valor); // BOM
    
    // 5. Normalizar espacios en blanco (convertir tabs y saltos a espacios simples)
    $valor = str_replace(["\t", "\n", "\r"], ' ', $valor);
    $valor = preg_replace('/\s+/', ' ', $valor);
    $valor = trim($valor);
    
    return $valor;
}

/**
 * Obtiene una categoría de CFDI para un comprobante
 * Esta función se utiliza en múltiples reportes para categorizar facturas
 *
 * @param array $factura Datos del comprobante
 * @return string Categoría del CFDI
 */
function obtenerCategoriaCFDI($factura) {
    if (empty($factura)) {
        return 'Desconocida';
    }

    // Si no hay comprobante, retornar desconocida
    if (!isset($factura['comprobante'])) {
        return 'Desconocida';
    }

    $comprobante = $factura['comprobante'];
    
    // Obtener tipo de comprobante
    $tipoComprobante = $comprobante['@tipodecomprobante'] ?? 'I';
    
    // Verificar si tiene conceptos
    if (!isset($comprobante['cfdi:conceptos'])) {
        return 'Desconocida';
    }

    $conceptos = $comprobante['cfdi:conceptos']['cfdi:concepto'] ?? [];
    
    // Si es un array de conceptos, tomar el primero
    if (is_array($conceptos) && isset($conceptos[0])) {
        $concepto = $conceptos[0];
    } else {
        $concepto = $conceptos;
    }

    $claveProdServ = $concepto['@claveprodserv'] ?? '';
    
    // Lógica para categorizar
    if ($tipoComprobante === 'E') {
        // Es un egreso/factura
        if (strpos($claveProdServ, '001') !== false || strpos($claveProdServ, '78102101') !== false) {
            return 'Anticipo';
        }
        return 'Factura';
    } elseif ($tipoComprobante === 'N') {
        return 'Nota de Crédito';
    } elseif ($tipoComprobante === 'P') {
        return 'Pago';
    }

    return 'Desconocida';
}

/**
 * Formatea una cantidad numérica para Excel manteniendo decimales
 *
 * @param mixed $cantidad Cantidad a formatear
 * @param int $decimales Número de decimales
 * @return float Cantidad formateada
 */
function formatearCantidad($cantidad, $decimales = 2) {
    if (!is_numeric($cantidad)) {
        return 0.00;
    }
    
    return (float) number_format((float)$cantidad, $decimales, '.', '');
}

/**
 * Convierte una fecha a formato estándar
 *
 * @param string $fecha Fecha en cualquier formato
 * @param string $formato Formato de salida (default 'Y-m-d')
 * @return string Fecha convertida
 */
function formatearFecha($fecha, $formato = 'Y-m-d') {
    if (empty($fecha)) {
        return '';
    }

    try {
        // Si ya tiene el formato T, es ISO 8601
        if (strpos($fecha, 'T') !== false) {
            $fecha = preg_replace("/T.*$/", "", $fecha);
        }
        
        $fechaObj = \DateTime::createFromFormat('Y-m-d', $fecha);
        if (!$fechaObj) {
            // Intentar otros formatos comunes
            $fechaObj = \DateTime::createFromFormat('d/m/Y', $fecha);
        }
        
        if ($fechaObj) {
            return $fechaObj->format($formato);
        }
    } catch (\Exception $e) {
        return '';
    }

    return $fecha;
}

/**
 * Obtiene el valor numérico seguro de un array
 *
 * @param array $array Array de datos
 * @param string $key Clave a buscar
 * @param mixed $default Valor por defecto
 * @return mixed Valor encontrado o por defecto
 */
function obtenerValor($array, $key, $default = '') {
    return $array[$key] ?? $default;
}

/**
 * Obtiene un valor anidado de un array usando notación de punto
 *
 * @param array $array Array de datos
 * @param string $key Clave anidada (ej: 'comprobante.@fecha')
 * @param mixed $default Valor por defecto
 * @return mixed Valor encontrado o por defecto
 */
function obtenerValorAnidado($array, $key, $default = '') {
    $keys = explode('.', $key);
    $valor = $array;
    
    foreach ($keys as $k) {
        if (is_array($valor) && isset($valor[$k])) {
            $valor = $valor[$k];
        } else {
            return $default;
        }
    }
    
    return $valor;
}

/**
 * Crea un archivo Excel con estilos estándar para reportes
 *
 * @param string $titulo Título del reporte
 * @param string $subtitulo Subtítulo del reporte
 * @return \PHPExcel Objeto PHPExcel configurado
 */
function crearExcelReporte($titulo, $subtitulo = '') {
    $excel = new \PHPExcel();
    
    $excel->getProperties()
        ->setCreator("Sistema de Validación")
        ->setTitle($titulo)
        ->setSubject($subtitulo ?: $titulo)
        ->setDescription("Reporte generado automáticamente");
    
    return $excel;
}

/**
 * Establece los encabezados estándar de una hoja de reporte
 *
 * @param object $sheet Hoja de PHPExcel
 * @param array $headers Array de encabezados
 * @param int $filaEncabezado Número de fila (default 2)
 */
function establecerEncabezados($sheet, $headers, $filaEncabezado = 2) {
    $col = 0;
    foreach ($headers as $header) {
        $sheet->setCellValueByColumnAndRow($col, $filaEncabezado, $header);
        $sheet->getStyleByColumnAndRow($col, $filaEncabezado)->getFont()->setBold(true);
        $col++;
    }
}

/**
 * Establece el título principal de un reporte
 *
 * @param object $sheet Hoja de PHPExcel
 * @param string $titulo Título principal
 * @param int $filaInicio Fila del título (default 1)
 * @param int $columnasAMerge Columnas a fusionar (default 50)
 */
function establecerTitulo($sheet, $titulo, $filaInicio = 1, $columnasAMerge = 50) {
    $sheet->setCellValueByColumnAndRow(0, $filaInicio, $titulo);
    
    $style = $sheet->getStyleByColumnAndRow(0, $filaInicio);
    $style->getFont()->setBold(true)->setSize(14);
    $style->getAlignment()->setHorizontal(\PHPExcel_Style_Alignment::HORIZONTAL_CENTER);
    
    // Convertir número de columna a letra para fusionar
    $columnaFinal = \PHPExcel_Cell::stringFromColumnIndex($columnasAMerge - 1);
    $sheet->mergeCells("A{$filaInicio}:{$columnaFinal}{$filaInicio}");
}

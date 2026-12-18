<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * Motor de análisis de riesgo fiscal preventivo.
 *
 * Recibe arrays normalizados de documentos emitidos y recibidos y devuelve:
 *   - alertas: lista ordenada por severidad (alto > medio > bajo)
 *   - score:   0-100 (100 = sin riesgos detectados)
 *   - conteo:  cantidad de alertas por nivel
 */
class MotorRiesgoFiscal
{
    private array $alertas     = [];
    private int   $penalizacion = 0;

    // Penalización base por nivel
    private const PESO = ['alto' => 20, 'medio' => 10, 'bajo' => 4];

    // -----------------------------------------------------------------------
    // PUNTO DE ENTRADA
    // -----------------------------------------------------------------------

    public function analizar(array $emitidas, array $recibidas): array
    {
        $this->alertas      = [];
        $this->penalizacion = 0;

        if (!empty($emitidas)) {
            $this->riesgoCancelaciones($emitidas);
            $this->riesgoPpdSinComplemento($emitidas);
            $this->riesgoConcentracionClientes($emitidas);
            $this->riesgoMontosAtipicos($emitidas);
            $this->riesgoDuplicadosPotenciales($emitidas);
            $this->riesgoDuplicadosComplementosPago($emitidas);
            $this->riesgoConsistenciaPago($emitidas);
            $this->riesgoCancelacionesTardias($emitidas);
        }

        if (!empty($recibidas)) {
            $this->riesgoGastosDeduciblesSinSoporte($recibidas);
            $this->riesgoConcentracionProveedores($recibidas);
        }

        usort($this->alertas, function ($a, $b) {
            $orden = ['alto' => 0, 'medio' => 1, 'bajo' => 2];
            return ($orden[$a['nivel']] ?? 3) <=> ($orden[$b['nivel']] ?? 3);
        });

        return [
            'alertas' => $this->alertas,
            'score'   => max(0, 100 - $this->penalizacion),
            'conteo'  => [
                'alto'  => count(array_filter($this->alertas, fn($a) => $a['nivel'] === 'alto')),
                'medio' => count(array_filter($this->alertas, fn($a) => $a['nivel'] === 'medio')),
                'bajo'  => count(array_filter($this->alertas, fn($a) => $a['nivel'] === 'bajo')),
                'total' => count($this->alertas),
            ],
        ];
    }

    // -----------------------------------------------------------------------
    // REGLAS FISCALES
    // -----------------------------------------------------------------------

    /**
     * CANC-001 / CANC-002
     * Detecta tasa de cancelación alta en facturas de ingreso (tipo I).
     * Umbral alto: > 20 % | Umbral medio: > 10 %
     */
    private function riesgoCancelaciones(array $emitidas): void
    {
        $ingresos = array_values(array_filter($emitidas, fn($d) => $d['tipo'] === 'I'));
        $total    = count($ingresos);
        if ($total === 0) return;

        $cancelados    = array_filter($ingresos, fn($d) => $d['status'] === 'Cancelado');
        $tasa          = count($cancelados) / $total * 100;
        $montoCancelado = array_sum(array_column($cancelados, 'total'));

        if ($tasa > 20) {
            $this->alerta(
                'CANC-001', 'alto', 'Cancelaciones',
                sprintf(
                    'Tasa de cancelación de facturas de ingreso: %.1f%% (%d de %d). Supera el umbral crítico del 20%%.',
                    $tasa, count($cancelados), $total
                ),
                $montoCancelado,
                'El SAT cruza la tasa de cancelación por industria. Una tasa > 20% puede desencadenar una revisión electrónica o cuestionamiento de materialidad de las operaciones canceladas.',
                'Documentar la causa de cada cancelación (correo, acta, nota de devolución). Preparar expediente de materialidad para las cancelaciones de mayor importe antes de la declaración.',
                array_values($cancelados)
            );
        } elseif ($tasa > 10) {
            $this->alerta(
                'CANC-002', 'medio', 'Cancelaciones',
                sprintf(
                    'Tasa de cancelación de facturas de ingreso: %.1f%% (%d de %d). Supera el umbral de atención del 10%%.',
                    $tasa, count($cancelados), $total
                ),
                $montoCancelado,
                'Los sistemas de inteligencia del SAT monitorean tasas de cancelación anómalas para el sector. Una tendencia creciente puede escalar a revisión.',
                'Revisar el proceso de emisión de facturas para reducir errores. Conservar evidencia documental de cada cancelación realizada.',
                array_values($cancelados)
            );
        }
    }

    /**
     * PPD-001 / PPD-002
     * Facturas de ingreso con métodoPago=PPD que no tienen complemento de pago cubriendo su UUID.
     * Umbral alto: > 60 días | Umbral medio: > 30 días
     *
     * Usa el campo ppd_cubierto pre-calculado por el controller via consulta MongoDB
     * sin restricción de fechas, evitando falsos positivos cuando el complemento
     * se emitió en un periodo distinto al consultado.
     */
    private function riesgoPpdSinComplemento(array $emitidas): void
    {
        $ppd = array_filter($emitidas, fn($d) =>
            $d['tipo'] === 'I' && $d['metodoPago'] === 'PPD' && $d['status'] === 'Vigente'
        );
        if (empty($ppd)) return;

        // ppd_cubierto fue resuelto con una consulta real a MongoDB (sin restricción de fechas)
        $sinComplemento = array_values(array_filter($ppd, fn($d) =>
            $d['ppd_cubierto'] === false
        ));
        if (empty($sinComplemento)) return;

        $hoy       = Carbon::now();
        $masDe60   = array_values(array_filter($sinComplemento, fn($d) =>
            $hoy->copy()->diffInDays(Carbon::parse($d['fecha'])) > 60
        ));
        $masDe30   = array_values(array_filter($sinComplemento, fn($d) =>
            $hoy->copy()->diffInDays(Carbon::parse($d['fecha'])) > 30
        ));

        if (!empty($masDe60)) {
            $this->alerta(
                'PPD-001', 'alto', 'Complementos de Pago',
                sprintf(
                    '%d factura(s) PPD vigente(s) llevan más de 60 días sin complemento de pago registrado.',
                    count($masDe60)
                ),
                array_sum(array_column($masDe60, 'total')),
                'Si el cobro ya se realizó y no se emitió complemento, hay IVA trasladado no declarado en base efectiva. El SAT puede presumir ingresos acumulables no reportados. Multa por no emitir: 17,020–97,330 MXN por CFDI (Art. 83 CFF).',
                'Emitir complementos de pago faltantes antes de presentar la declaración mensual. Verificar con tesorería los depósitos recibidos vs. facturas PPD pendientes.',
                $masDe60
            );
        } elseif (!empty($masDe30)) {
            $this->alerta(
                'PPD-002', 'medio', 'Complementos de Pago',
                sprintf(
                    '%d factura(s) PPD vigente(s) llevan entre 30 y 60 días sin complemento de pago registrado.',
                    count($masDe30)
                ),
                array_sum(array_column($masDe30, 'total')),
                'Puede generar diferencias en la conciliación de IVA base efectiva. El SAT compara el IVA trasladado en CFDIs contra el declarado en DIOT y declaración mensual.',
                'Confirmar con el área de tesorería si los pagos fueron recibidos y emitir los complementos correspondientes.',
                $masDe30
            );
        }
    }

    /**
     * CONC-001 / CONC-002
     * Concentración excesiva de ingresos en uno o tres clientes.
     * Alto: top 1 > 60% | Medio: top 3 > 80%
     */
    private function riesgoConcentracionClientes(array $emitidas): void
    {
        $ingresos = array_filter($emitidas, fn($d) => $d['tipo'] === 'I' && $d['status'] === 'Vigente');
        if (empty($ingresos)) return;

        $totalMonto = array_sum(array_column($ingresos, 'total'));
        if ($totalMonto <= 0) return;

        $porCliente = [];
        foreach ($ingresos as $d) {
            $rfc = $d['rfcReceptor'] ?: 'SIN-RFC';
            $porCliente[$rfc] = ($porCliente[$rfc] ?? 0) + $d['total'];
        }
        arsort($porCliente);

        $top1Rfc   = array_key_first($porCliente);
        $top1Monto = reset($porCliente);
        $pct1      = $top1Monto / $totalMonto * 100;

        $top3      = array_slice($porCliente, 0, 3, true);
        $pct3      = array_sum($top3) / $totalMonto * 100;

        if ($pct1 > 60) {
            $top1Docs = array_values(array_filter($ingresos, fn($d) => $d['rfcReceptor'] === $top1Rfc));
            $this->alerta(
                'CONC-001', 'alto', 'Materialidad / Concentración',
                sprintf(
                    'El RFC %s concentra el %.1f%% de los ingresos vigentes del periodo ($%s).',
                    $top1Rfc, $pct1, number_format($top1Monto, 0)
                ),
                $top1Monto,
                'Alta dependencia de un solo cliente activa análisis de vinculación (Art. 179 LISR precios de transferencia) y riesgo de empresa relacionada. Si ese cliente entra al 69-B, el impacto afecta la totalidad del ingreso.',
                'Verificar contratos, evidencia de entrega, y que no exista vinculación empresarial no declarada. Revisar RFC en la lista negra del SAT (69-B).',
                $top1Docs
            );
        } elseif ($pct3 > 80) {
            $top3Rfcs = array_keys($top3);
            $top3Docs = array_values(array_filter($ingresos, fn($d) => in_array($d['rfcReceptor'], $top3Rfcs)));
            $this->alerta(
                'CONC-002', 'medio', 'Materialidad / Concentración',
                sprintf(
                    'Los 3 principales clientes concentran el %.1f%% de los ingresos vigentes del periodo.',
                    $pct3
                ),
                array_sum($top3),
                'Alta concentración en pocos clientes puede indicar empresa de propósito específico o relaciones de vinculación no declaradas.',
                'Asegurar documentación soporte (contratos, entregables, correspondencia) con los principales clientes. Verificar que los precios sean de mercado.',
                $top3Docs
            );
        }
    }

    /**
     * MON-001
     * Montos estadísticamente atípicos (> 2.5 desviaciones estándar del promedio).
     */
    private function riesgoMontosAtipicos(array $emitidas): void
    {
        $ingresos = array_values(array_filter($emitidas, fn($d) => $d['tipo'] === 'I' && $d['status'] === 'Vigente'));
        if (count($ingresos) < 6) return;

        $totales  = array_column($ingresos, 'total');
        $media    = array_sum($totales) / count($totales);
        $variance = array_sum(array_map(fn($t) => pow($t - $media, 2), $totales)) / count($totales);
        $stddev   = sqrt($variance);
        if ($stddev < 1) return;

        $atipicos = array_values(array_filter($ingresos, fn($d) =>
            abs($d['total'] - $media) > 2.5 * $stddev
        ));
        if (empty($atipicos)) return;

        $this->alerta(
            'MON-001', 'bajo', 'Patrones / Estadística',
            sprintf(
                '%d factura(s) con monto inusualmente alto o bajo (±2.5 σ). Media: $%s | Desviación: $%s.',
                count($atipicos), number_format($media, 0), number_format($stddev, 0)
            ),
            array_sum(array_column($atipicos, 'total')),
            'Los sistemas de minería de datos del SAT marcan montos estadísticamente anómalos para el mismo contribuyente. Pueden activar revisiones electrónicas automatizadas.',
            'Verificar que cada factura atípica cuente con contrato, evidencia de entrega y justificación de precio proporcional al monto.',
            $atipicos
        );
    }

    /**
     * DUP-001
     * Posibles facturas duplicadas: mismo rfcReceptor + nombreReceptor + subtotal + total
     * + tipo de comprobante + forma de pago + método de pago
     * + mismos conceptos (via conceptosHash). Se acepta diferencia de fecha de hasta 7 días
     * para capturar refacturaciones accidentales en periodos de corte.
     */
    private function riesgoDuplicadosPotenciales(array $emitidas): void
    {
        // Evaluar por separado tipo I (facturas de ingreso) y tipo E (notas de crédito).
        // Comparten la misma lógica de detección pero producen alertas con distinto código
        // e impacto fiscal para dar contexto preciso al usuario.
        foreach (['I', 'E'] as $tipoDoc) {
            $this->detectarDuplicadosPorTipo($emitidas, $tipoDoc);
        }
    }

    /**
     * Lógica común de detección de duplicados para un tipo de comprobante dado.
     * Tipo I → DUP-001 (nivel medio)
     * Tipo E → DUP-003 (nivel medio)
     */
    private function detectarDuplicadosPorTipo(array $emitidas, string $tipoDoc): void
    {
        // Deduplicar por UUID antes de comparar: evita falsos duplicados cuando
        // MongoDB devuelve el mismo documento más de una vez.
        $unicos = [];
        foreach (array_filter($emitidas, fn($d) => $d['tipo'] === $tipoDoc && $d['status'] === 'Vigente') as $d) {
            $unicos[$d['uuid']] = $d;
        }
        $docs = array_values($unicos);

        if (count($docs) < 2) return;

        // Mapa de todos los documentos involucrados en al menos un par duplicado.
        // Indexado por UUID para que cada documento aparezca una sola vez, aunque
        // sea parte de múltiples pares (ej. 5 facturas idénticas generan 10 pares
        // pero solo 5 documentos únicos).
        $involucrados = [];
        $pares        = 0;
        $vistos       = [];

        for ($i = 0; $i < count($docs); $i++) {
            for ($j = $i + 1; $j < count($docs); $j++) {
                $a = $docs[$i];
                $b = $docs[$j];

                // UUID idéntico → mismo documento, no es duplicado
                if (!empty($a['uuid']) && $a['uuid'] === $b['uuid']) continue;

                // Mismo receptor
                if ($a['rfcReceptor'] !== $b['rfcReceptor']) continue;
                if (strtolower(trim($a['nombreReceptor'])) !== strtolower(trim($b['nombreReceptor']))) continue;

                // Mismo importe
                if (abs($a['subtotal'] - $b['subtotal']) >= 0.01) continue;
                if (abs($a['total']    - $b['total'])    >= 0.01) continue;

                // Mismo tipo de comprobante, forma y método de pago (si existen)
                if ($a['tipo']       !== $b['tipo'])       continue;
                if (($a['formaPago']  ?? '') !== '' && ($b['formaPago']  ?? '') !== '' && $a['formaPago']  !== $b['formaPago'])  continue;
                if (($a['metodoPago'] ?? '') !== '' && ($b['metodoPago'] ?? '') !== '' && $a['metodoPago'] !== $b['metodoPago']) continue;

                // Mismos conceptos (hash canónico generado en normalizar())
                $hashA = $a['conceptosHash'] ?? '';
                $hashB = $b['conceptosHash'] ?? '';
                if ($hashA === '' || $hashA !== $hashB) continue;

                // Ventana de 7 días para capturar refacturaciones de fin de mes
                $dias = abs(Carbon::parse($a['fecha'])->diffInDays(Carbon::parse($b['fecha'])));
                if ($dias > 7) continue;

                $clavepar = implode('|', array_filter([$a['uuid'], $b['uuid']]));
                if (isset($vistos[$clavepar])) continue;
                $vistos[$clavepar] = true;

                // Registrar AMBOS documentos del par (indexado por UUID para no duplicar)
                $involucrados[$a['uuid']] = $a;
                $involucrados[$b['uuid']] = $b;
                $pares++;
            }
        }

        if (empty($involucrados)) return;

        $docsUnicos = array_values($involucrados);

        if ($tipoDoc === 'I') {
            $this->alerta(
                'DUP-001', 'medio', 'CFDIs Duplicados',
                sprintf(
                    '%d facturas de ingreso (tipo I) con contenido potencialmente duplicado: mismo RFC/nombre receptor, subtotal, total, forma y método de pago, y conceptos idénticos, emitidas con diferencia de fecha ≤ 7 días (forman %d par(es) de posible refacturación accidental).',
                    count($docsUnicos),
                    $pares
                ),
                array_sum(array_column($docsUnicos, 'total')),
                'CFDIs duplicados pueden inflar artificialmente los ingresos declarados o evidenciar fallas en el sistema de facturación. El SAT detecta esto automáticamente en el cruce de declaraciones.',
                'Revisar cada par identificado. Si son erróneos, cancelar el duplicado antes de la declaración del mes.',
                $docsUnicos
            );
        } else {
            // Tipo E — Nota de Crédito
            $this->alerta(
                'DUP-003', 'medio', 'CFDIs Duplicados',
                sprintf(
                    '%d notas de crédito (tipo E) con contenido potencialmente duplicado: mismo RFC/nombre receptor, subtotal, total y conceptos idénticos, emitidas con diferencia de fecha ≤ 7 días (forman %d par(es) de posible emisión accidental).',
                    count($docsUnicos),
                    $pares
                ),
                array_sum(array_column($docsUnicos, 'total')),
                'Notas de crédito duplicadas reducen artificialmente los ingresos acumulados y el IVA trasladado. Una nota de crédito emitida dos veces por el mismo concepto puede ser objetada por el SAT como deducción improcedente para el receptor.',
                'Verificar si ambas notas fueron aplicadas al mismo CFDI de ingreso. Cancelar la duplicada y notificar al receptor para que ajuste su contabilidad.',
                $docsUnicos
            );
        }
    }

    /**
     * DUP-002
     * Complementos de pago duplicados: dos o más complementos (tipo P, Vigente) que
     * referencian el mismo UUID de factura PPD. Esto implica que se registró dos veces
     * el pago del mismo documento, inflando el IVA acreditable y las deducciones.
     */
    private function riesgoDuplicadosComplementosPago(array $emitidas): void
    {
        // Solo complementos de pago vigentes con al menos un UUID relacionado
        $complementos = array_values(array_filter($emitidas, fn($d) =>
            $d['tipo'] === 'P' &&
            $d['status'] === 'Vigente' &&
            !empty($d['uuidsRelacionados'])
        ));

        if (count($complementos) < 2) return;

        // Clave de duplicidad: uuid_factura_relacionada + importe_pagado para ese UUID.
        // Dos parcialidades legítimas de la misma factura tienen distinto importe → no son duplicados.
        // Solo se marca duplicado cuando el mismo UUID fue cobrado el mismo monto en 2+ complementos.
        $mapaClaves = []; // ["uuid:importe" => [idx, ...]]
        foreach ($complementos as $idx => $comp) {
            foreach ($comp['uuidsRelacionados'] as $i => $uuidRel) {
                $uuidRel = strtolower(trim($uuidRel));
                $importe = round((float) ($comp['importesPagados'][$i] ?? 0), 2);
                $clave   = $uuidRel . ':' . number_format($importe, 2, '.', '');
                $mapaClaves[$clave][] = $idx;
            }
        }

        $involucrados      = [];
        $facturasAfectadas = [];
        foreach ($mapaClaves as $clave => $idxList) {
            if (count($idxList) < 2) continue;
            [$uuidFactura, $importeStr] = explode(':', $clave, 2);
            $facturasAfectadas[] = strtoupper($uuidFactura) . ' ($' . number_format((float) $importeStr, 2) . ')';
            foreach ($idxList as $idx) {
                $uuid = $complementos[$idx]['uuid'];
                $involucrados[$uuid] = $complementos[$idx];
            }
        }

        if (empty($involucrados)) return;

        $docsUnicos   = array_values($involucrados);
        $facturasStr  = implode(', ', array_slice($facturasAfectadas, 0, 3));
        if (count($facturasAfectadas) > 3) {
            $facturasStr .= ' y ' . (count($facturasAfectadas) - 3) . ' más';
        }

        $this->alerta(
            'DUP-002', 'alto', 'CFDIs Duplicados',
            sprintf(
                '%d complemento(s) de pago (tipo P) duplicados: referencian el mismo UUID de factura PPD con el mismo importe pagado más de una vez. Factura(s)/importe(s) afectado(s): %s.',
                count($docsUnicos),
                $facturasStr
            ),
            array_sum(array_column($docsUnicos, 'total')),
            'Registrar el mismo pago dos veces con complementos duplicados infla el IVA acreditable y las deducciones. El SAT cruza los UUIDs relacionados en sus revisiones electrónicas y puede determinar un crédito fiscal indebido.',
            'Identificar cuál complemento es el correcto y cancelar el duplicado ante el SAT. Si el periodo ya fue declarado, presentar declaración complementaria corrigiendo el IVA acreditable.',
            $docsUnicos
        );
    }

    /**
     * MET-001
     * Inconsistencia: metodoPago=PPD con formaPago=01 (Efectivo), combinación inválida fiscalmente.
     */
    private function riesgoConsistenciaPago(array $emitidas): void
    {
        $ingresos = array_filter($emitidas, fn($d) => $d['tipo'] === 'I' && $d['status'] === 'Vigente');
        // 01=Efectivo implica cobro inmediato → debe ser PUE
        $incompat = array_values(array_filter($ingresos, fn($d) =>
            $d['metodoPago'] === 'PPD' && $d['formaPago'] === '01'
        ));
        if (empty($incompat)) return;

        $this->alerta(
            'MET-001', 'bajo', 'Método / Forma de Pago',
            sprintf(
                '%d factura(s) con metodoPago=PPD y formaPago=01 (Efectivo), combinación fiscalmente inválida.',
                count($incompat)
            ),
            array_sum(array_column($incompat, 'total')),
            'El Art. 29-A fracción VII-b del CFF establece que el pago en efectivo es de exhibición única, por lo que debe declararse como PUE. Combinar PPD+Efectivo puede generar rechazo por el SAT.',
            'Corregir o cancelar y reemitir estas facturas con metodoPago=PUE. Si ya fueron declaradas, revisar si requieren nota aclaratoria.',
            $incompat
        );
    }

    /**
     * CANC-003
     * Facturas de ingreso canceladas cuya fecha de emisión supera los 30 días (cancelación extemporánea).
     */
    private function riesgoCancelacionesTardias(array $emitidas): void
    {
        $cancelados = array_values(array_filter($emitidas, fn($d) =>
            $d['tipo'] === 'I' && $d['status'] === 'Cancelado'
        ));
        $tardias = array_values(array_filter($cancelados, fn($d) =>
            Carbon::now()->diffInDays(Carbon::parse($d['fecha'])) > 30
        ));
        if (empty($tardias)) return;

        $this->alerta(
            'CANC-003', 'medio', 'Cancelaciones',
            sprintf(
                '%d factura(s) de ingreso canceladas con más de 30 días desde su emisión (cancelación extemporánea).',
                count($tardias)
            ),
            array_sum(array_column($tardias, 'total')),
            'Las cancelaciones posteriores a 30 días requieren aceptación del receptor (Art. 29-A CFF). Generan inconsistencias en declaraciones previas ya presentadas.',
            'Verificar si la cancelación fue aceptada por el receptor. Si el periodo ya fue declarado, evaluar si requiere declaración complementaria.',
            $tardias
        );
    }

    /**
     * DEDU-001
     * Gastos recibidos con metodoPago=PPD sin complemento de pago del proveedor.
     * Usa el campo ppd_cubierto pre-calculado por el controller via consulta
     * a RecibidasSAT sin restricción de fechas.
     */
    private function riesgoGastosDeduciblesSinSoporte(array $recibidas): void
    {
        $ppd = array_filter($recibidas, fn($d) =>
            $d['tipo'] === 'I' && $d['metodoPago'] === 'PPD' && $d['status'] === 'Vigente'
        );
        if (empty($ppd)) return;

        $sinPago = array_values(array_filter($ppd, fn($d) => $d['ppd_cubierto'] === false));
        if (empty($sinPago)) return;

        $this->alerta(
            'DEDU-001', 'medio', 'Deducciones / IVA Acreditable',
            sprintf(
                '%d gasto(s) deducible(s) recibido(s) con metodoPago=PPD sin complemento de pago del proveedor registrado.',
                count($sinPago)
            ),
            array_sum(array_column($sinPago, 'total')),
            'Sin el complemento de pago del proveedor, el SAT puede rechazar la deducción (ISR) y el acreditamiento del IVA de ese gasto, ya que no se demuestra pago efectivo (Art. 27 fracc. III LISR y Art. 5 LIVA).',
            'Solicitar a los proveedores el complemento de pago correspondiente. Conservar estado de cuenta que acredite el pago realizado.',
            $sinPago
        );
    }

    /**
     * CONC-003
     * Concentración excesiva de gastos en un solo proveedor (> 70%).
     */
    private function riesgoConcentracionProveedores(array $recibidas): void
    {
        $gastos = array_filter($recibidas, fn($d) => $d['tipo'] === 'I' && $d['status'] === 'Vigente');
        if (empty($gastos)) return;

        $totalMonto = array_sum(array_column($gastos, 'total'));
        if ($totalMonto <= 0) return;

        $porProv = [];
        foreach ($gastos as $d) {
            $rfc = $d['rfcEmisor'] ?: 'SIN-RFC';
            $porProv[$rfc] = ($porProv[$rfc] ?? 0) + $d['total'];
        }
        arsort($porProv);

        $top1Rfc   = array_key_first($porProv);
        $top1Monto = reset($porProv);
        $pct1      = $top1Monto / $totalMonto * 100;

        if ($pct1 > 70) {
            $top1Docs = array_values(array_filter($gastos, fn($d) => $d['rfcEmisor'] === $top1Rfc));
            $this->alerta(
                'CONC-003', 'bajo', 'Materialidad / Concentración',
                sprintf(
                    'El proveedor %s concentra el %.1f%% de los gastos deducibles del periodo ($%s).',
                    $top1Rfc, $pct1, number_format($top1Monto, 0)
                ),
                $top1Monto,
                'Alta concentración en un proveedor puede indicar operaciones vinculadas, precios de transferencia no documentados, o riesgo EFOS si ese RFC entra al 69-B.',
                'Verificar RFC en lista 69-B del SAT (sat.gob.mx). Asegurar contratos, evidencia de servicio y precios de mercado con este proveedor.',
                $top1Docs
            );
        }
    }

    // -----------------------------------------------------------------------
    // HELPERS PRIVADOS
    // -----------------------------------------------------------------------

    private function alerta(
        string $codigo,
        string $nivel,
        string $categoria,
        string $descripcion,
        float  $montoRiesgo,
        string $impacto,
        string $recomendacion,
        array  $docs = []
    ): void {
        $evidencia = $this->topDocumentos($docs, 5);
        $this->alertas[] = compact(
            'codigo', 'nivel', 'categoria', 'descripcion',
            'montoRiesgo', 'impacto', 'recomendacion', 'evidencia'
        ) + ['documentos' => $docs];
        $this->penalizacion += self::PESO[$nivel] ?? 0;
    }

    private function topDocumentos(array $docs, int $limit): array
    {
        usort($docs, fn($a, $b) => $b['total'] <=> $a['total']);
        return array_map(fn($d) => [
            'uuid'      => strtoupper(substr($d['uuid'], 0, 8)) . '...',
            'fecha'     => $d['fecha'],
            'receptor'  => $d['rfcReceptor'] ?? ($d['rfcEmisor'] ?? ''),
            'total'     => number_format($d['total'], 2),
        ], array_slice($docs, 0, $limit));
    }
}

<?php

namespace App\Services\Declaraciones;

use App\Models\Declaracion;
use App\Models\DeclaracionHistorial;
use App\Models\User;
use InvalidArgumentException;

class DeclaracionesReviewService
{
    public function corregirConcepto(User $usuario, Declaracion $declaracion, int $indice, array $datos): Declaracion
    {
        $conceptos = $declaracion->conceptos ?? [];
        if (!isset($conceptos[$indice])) {
            throw new InvalidArgumentException('El concepto indicado no existe.');
        }

        $anterior = $conceptos[$indice];
        $conceptos[$indice] = array_merge($anterior, [
            'valor_normalizado' => $datos['valor_normalizado'],
            'valor_anterior' => $anterior['valor_normalizado'],
            'estado_validacion' => 'corregido',
            'corregido_por' => $usuario->id,
            'fecha_correccion' => now()->toDateTimeString(),
            'observacion_correccion' => $datos['observacion'],
        ]);
        $declaracion->conceptos = $conceptos;
        if (in_array($anterior['clave'], ['isr_a_cargo', 'iva_a_cargo', 'impuesto_a_cargo', 'a_cargo'], true)) {
            $totales = $declaracion->totales ?? [];
            $totales['total_cargo'] = $datos['valor_normalizado'];
            $declaracion->totales = $totales;
        } elseif ($anterior['clave'] === 'cantidad_a_pagar') {
            $totales = $declaracion->totales ?? [];
            $totales['total_pagar'] = $datos['valor_normalizado'];
            $declaracion->totales = $totales;
        }
        $declaracion->estado = Declaracion::ESTADO_PENDIENTE_REVISION;
        $declaracion->updated_by = $usuario->id;
        $declaracion->save();

        DeclaracionHistorial::create([
            'declaracion_id' => $declaracion->id,
            'documento_id' => $anterior['documento_id'] ?? null,
            'empresa_id' => $declaracion->empresa_id,
            'usuario_id' => $usuario->id,
            'accion' => 'correccion_concepto',
            'datos_anteriores' => $anterior,
            'datos_nuevos' => $conceptos[$indice],
            'fecha' => now(),
        ]);

        return $declaracion;
    }

    public function validar(User $usuario, Declaracion $declaracion): Declaracion
    {
        $documentosActivos = $declaracion->documentos()->whereIn('estado_procesamiento', ['pendiente', 'procesando', 'error'])->exists();
        if ($documentosActivos) {
            throw new InvalidArgumentException('No se puede validar mientras existan documentos pendientes, en proceso o con error.');
        }

        $anterior = ['estado' => $declaracion->estado, 'estado_extraccion' => $declaracion->estado_extraccion];
        $conceptos = array_map(fn (array $concepto) => array_merge($concepto, [
            'estado_validacion' => 'validado_manualmente',
            'validado_por' => $usuario->id,
            'fecha_validacion' => now()->toDateTimeString(),
        ]), $declaracion->conceptos ?? []);
        $declaracion->conceptos = $conceptos;
        $declaracion->estado = Declaracion::ESTADO_VALIDADA;
        $declaracion->estado_extraccion = Declaracion::EXTRACCION_PROCESADA;
        $declaracion->updated_by = $usuario->id;
        $declaracion->save();

        DeclaracionHistorial::create([
            'declaracion_id' => $declaracion->id,
            'empresa_id' => $declaracion->empresa_id,
            'usuario_id' => $usuario->id,
            'accion' => 'validacion_manual',
            'datos_anteriores' => $anterior,
            'datos_nuevos' => ['estado' => $declaracion->estado, 'conceptos_validados' => count($conceptos)],
            'fecha' => now(),
        ]);

        return $declaracion;
    }
}

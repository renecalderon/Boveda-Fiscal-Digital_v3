<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Fila de agregado mensual por RFC/ejercicio/mes/categoría del módulo
 * "Determinación de Impuestos". Vive en la BD relacional por defecto (MySQL).
 */
class DeterminacionImpuestoAgregado extends Model
{
    protected $table = 'determinacion_impuestos_agregados';

    protected $fillable = [
        'rfc', 'ejercicio', 'mes', 'categoria',
        'num', 'subtotal', 'isan', 'iva', 'total', 'calculado_at',
    ];

    protected $casts = [
        'ejercicio'    => 'integer',
        'mes'          => 'integer',
        'num'          => 'integer',
        'subtotal'     => 'float',
        'isan'         => 'float',
        'iva'          => 'float',
        'total'        => 'float',
        'calculado_at' => 'datetime',
    ];
}

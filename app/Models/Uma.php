<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * UMA (Unidad de Medida y Actualización) por año y sus umbrales de la Ley
 * Antilavado (LFPIORPI) en número de UMAs. Vive en la BD relacional (MySQL).
 */
class Uma extends Model
{
    use HasFactory;

    protected $table = 'umas';

    protected $fillable = [
        'anio',
        'uma',
        'fecha_inicio',
        'fecha_fin',
        'identificable',
        'reportable',
    ];

    protected $casts = [
        'anio'          => 'integer',
        'uma'           => 'decimal:2',
        'fecha_inicio'  => 'date',
        'fecha_fin'     => 'date',
        'identificable' => 'decimal:2',
        'reportable'    => 'decimal:2',
    ];
}

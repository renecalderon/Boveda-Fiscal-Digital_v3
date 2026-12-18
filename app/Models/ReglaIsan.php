<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Regla fiscal del ISAN por propulsión y ejercicio (ver migración
 * create_reglas_isan_table). aplica_isan=false → propulsión exenta ese año.
 */
class ReglaIsan extends Model
{
    use HasFactory;

    protected $table = 'reglas_isan';

    protected $fillable = [
        'ejercicio', 'tipo_propulsion', 'aplica_isan', 'tiene_estimulo',
        'porcentaje_estimulo', 'fundamento_legal', 'fecha_inicio', 'fecha_fin',
    ];

    protected $casts = [
        'ejercicio'      => 'integer',
        'aplica_isan'    => 'boolean',
        'tiene_estimulo' => 'boolean',
        'fecha_inicio'   => 'date',
        'fecha_fin'      => 'date',
    ];
}

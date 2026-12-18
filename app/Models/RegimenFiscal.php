<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Catálogo c_RegimenFiscal del SAT (código → descripción). Vive en la BD
 * relacional por defecto (MySQL).
 */
class RegimenFiscal extends Model
{
    protected $table = 'regimenes_fiscales';

    protected $fillable = [
        'codigo',
        'descripcion',
        'fisica',
        'moral',
    ];

    protected $casts = [
        'fisica' => 'boolean',
        'moral'  => 'boolean',
    ];
}

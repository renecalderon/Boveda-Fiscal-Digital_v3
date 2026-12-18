<?php

namespace App\Models;

use App\Traits\ExponeMongoId;
use MongoDB\Laravel\Eloquent\Model;

class ConfiguracionCancelacion extends Model
{
    use ExponeMongoId;

    protected $connection = 'mongodb_cancelaciones';
    protected $table = 'ConfiguracionCancelaciones';

    protected $fillable = [
        'clave', 'empresa_id', 'rfc', 'valor', 'vigente_desde', 'vigente_hasta',
        'fuente', 'version', 'activo',
    ];

    protected $casts = [
        'empresa_id' => 'integer',
        'valor' => 'array',
        'vigente_desde' => 'datetime',
        'vigente_hasta' => 'datetime',
        'activo' => 'boolean',
    ];
}

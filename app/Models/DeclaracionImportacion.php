<?php

namespace App\Models;

use App\Traits\ExponeMongoId;
use App\Traits\RelacionaModelosSql;
use MongoDB\Laravel\Eloquent\Model;

class DeclaracionImportacion extends Model
{
    use ExponeMongoId, RelacionaModelosSql;

    public const ESTADO_EN_PROCESO = 'en_proceso';
    public const ESTADO_COMPLETADA = 'completada';
    public const ESTADO_COMPLETADA_CON_ERRORES = 'completada_con_errores';
    public const ESTADO_ERROR = 'error';

    protected $connection = 'mongodb';
    protected $table = 'declaraciones_importaciones';

    protected $fillable = [
        'empresa_id',
        'origen',
        'directorio',
        'fecha_inicio',
        'fecha_fin',
        'estadisticas',
        'documento_ids',
        'errores',
        'estado',
        'usuario_id',
    ];

    protected $casts = [
        'empresa_id' => 'integer',
        'fecha_inicio' => 'datetime',
        'fecha_fin' => 'datetime',
        'estadisticas' => 'array',
        'documento_ids' => 'array',
        'errores' => 'array',
        'usuario_id' => 'integer',
    ];

    public function empresa()
    {
        return $this->belongsToSql(Empresa::class);
    }

    public function usuario()
    {
        return $this->belongsToSql(User::class, 'usuario_id');
    }
}

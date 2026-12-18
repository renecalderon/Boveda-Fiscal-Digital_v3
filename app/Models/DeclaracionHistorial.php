<?php

namespace App\Models;

use App\Traits\ExponeMongoId;
use App\Traits\RelacionaModelosSql;
use App\Traits\RestringeDeclaracionPorEmpresa;
use MongoDB\Laravel\Eloquent\Model;

class DeclaracionHistorial extends Model
{
    use ExponeMongoId, RelacionaModelosSql, RestringeDeclaracionPorEmpresa;

    public $timestamps = false;

    protected $connection = 'mongodb';
    protected $table = 'declaraciones_historial';

    protected $fillable = [
        'declaracion_id',
        'documento_id',
        'empresa_id',
        'usuario_id',
        'accion',
        'datos_anteriores',
        'datos_nuevos',
        'fecha',
    ];

    protected $casts = [
        'empresa_id' => 'integer',
        'usuario_id' => 'integer',
        'datos_anteriores' => 'array',
        'datos_nuevos' => 'array',
        'fecha' => 'datetime',
    ];

    public function declaracion()
    {
        return $this->belongsTo(Declaracion::class, 'declaracion_id', '_id');
    }

    public function documento()
    {
        return $this->belongsTo(DeclaracionDocumento::class, 'documento_id', '_id');
    }

    public function empresa()
    {
        return $this->belongsToSql(Empresa::class);
    }

    public function usuario()
    {
        return $this->belongsToSql(User::class, 'usuario_id');
    }
}

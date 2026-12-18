<?php

namespace App\Models;

use App\Traits\ExponeMongoId;
use App\Traits\RelacionaModelosSql;
use MongoDB\Laravel\Eloquent\Model;

class AcuseCancelacion extends Model
{
    use ExponeMongoId, RelacionaModelosSql;

    public $timestamps = false;

    protected $connection = 'mongodb_cancelaciones';
    protected $table = 'AcusesCancelacion';

    protected $fillable = [
        'solicitud_id', 'recibida_id', 'empresa_id', 'rfc', 'uuid', 'tipo', 'origen',
        'disk', 'path', 'mime', 'tamano', 'sha256', 'obtenido_at', 'metadata',
    ];

    protected $casts = [
        'empresa_id' => 'integer',
        'recibida_id' => 'integer',
        'tamano' => 'integer',
        'obtenido_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function solicitud()
    {
        return $this->belongsTo(SolicitudCancelacion::class, 'solicitud_id', '_id');
    }

    public function recibida()
    {
        return $this->belongsToSql(CancelacionRecibida::class);
    }

    public function empresa()
    {
        return $this->belongsToSql(Empresa::class);
    }
}

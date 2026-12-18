<?php

namespace App\Models;

use App\Traits\ExponeMongoId;
use App\Traits\RelacionaModelosSql;
use LogicException;
use MongoDB\Laravel\Eloquent\Model;

class HistorialCancelacion extends Model
{
    use ExponeMongoId, RelacionaModelosSql;

    public $timestamps = false;

    protected $connection = 'mongodb_cancelaciones';
    protected $table = 'HistorialCancelaciones';

    protected $fillable = [
        'solicitud_id', 'lote_id', 'empresa_id', 'rfc', 'uuid', 'usuario_id', 'origen',
        'accion', 'estado_anterior', 'estado_nuevo', 'datos', 'fecha', 'secuencia',
        'hash_anterior', 'hash_evento',
    ];

    protected $casts = [
        'empresa_id' => 'integer',
        'usuario_id' => 'integer',
        'datos' => 'array',
        'fecha' => 'datetime',
        'secuencia' => 'integer',
    ];

    public function save(array $options = [])
    {
        if ($this->exists) {
            throw new LogicException('El historial de cancelaciones no admite modificaciones.');
        }

        return parent::save($options);
    }

    public function delete()
    {
        if ($this->exists) {
            throw new LogicException('El historial de cancelaciones no admite eliminaciones.');
        }

        return parent::delete();
    }

    public function solicitud()
    {
        return $this->belongsTo(SolicitudCancelacion::class, 'solicitud_id', '_id');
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

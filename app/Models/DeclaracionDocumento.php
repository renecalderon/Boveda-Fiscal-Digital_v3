<?php

namespace App\Models;

use App\Traits\ExponeMongoId;
use App\Traits\RelacionaModelosSql;
use App\Traits\RestringeDeclaracionPorEmpresa;
use MongoDB\Laravel\Eloquent\Model;

class DeclaracionDocumento extends Model
{
    use ExponeMongoId, RelacionaModelosSql, RestringeDeclaracionPorEmpresa;

    public const PROCESAMIENTO_PENDIENTE = 'pendiente';
    public const PROCESAMIENTO_PROCESANDO = 'procesando';
    public const PROCESAMIENTO_PROCESADO = 'procesado';
    public const PROCESAMIENTO_PENDIENTE_REVISION = 'pendiente_revision';
    public const PROCESAMIENTO_ERROR = 'error';

    protected $connection = 'mongodb';
    protected $table = 'declaraciones_documentos';

    protected $fillable = [
        'declaracion_id',
        'empresa_id',
        'rfc',
        'tipo_documento',
        'nombre_original',
        'storage_disk',
        'storage_path',
        'mime_type',
        'size',
        'sha256',
        'texto_storage_path',
        'texto_sha256',
        'metadata',
        'procesamiento',
        'estado_procesamiento',
        'fecha_procesamiento',
        'origen',
        'origen_referencia',
        'created_by',
    ];

    protected $attributes = [
        'estado_procesamiento' => self::PROCESAMIENTO_PENDIENTE,
    ];

    protected $casts = [
        'empresa_id' => 'integer',
        'size' => 'integer',
        'metadata' => 'array',
        'procesamiento' => 'array',
        'fecha_procesamiento' => 'datetime',
        'created_by' => 'integer',
    ];

    public function declaracion()
    {
        return $this->belongsTo(Declaracion::class, 'declaracion_id', '_id');
    }

    public function empresa()
    {
        return $this->belongsToSql(Empresa::class);
    }

    public function historial()
    {
        return $this->hasMany(DeclaracionHistorial::class, 'documento_id', '_id');
    }
}

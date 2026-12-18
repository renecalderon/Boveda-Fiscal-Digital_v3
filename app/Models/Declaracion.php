<?php

namespace App\Models;

use App\Traits\ExponeMongoId;
use App\Traits\RelacionaModelosSql;
use App\Traits\RestringeDeclaracionPorEmpresa;
use MongoDB\Laravel\Eloquent\Model;

class Declaracion extends Model
{
    use ExponeMongoId, RelacionaModelosSql, RestringeDeclaracionPorEmpresa;

    public const ESTADO_REGISTRADA = 'registrada';
    public const ESTADO_PENDIENTE_REVISION = 'pendiente_revision';
    public const ESTADO_VALIDADA = 'validada';
    public const ESTADO_ERROR = 'error';

    public const EXTRACCION_PENDIENTE = 'pendiente';
    public const EXTRACCION_PROCESANDO = 'procesando';
    public const EXTRACCION_PROCESADA = 'procesada';
    public const EXTRACCION_PENDIENTE_REVISION = 'pendiente_revision';
    public const EXTRACCION_ERROR = 'error';

    public const PAGO_SIN_EVIDENCIA = 'sin_evidencia';
    public const PAGO_PENDIENTE_ACREDITAR = 'pendiente_acreditar';
    public const PAGO_PAGADO = 'pagado';
    public const PAGO_NO_APLICA = 'no_aplica';

    protected $connection = 'mongodb';
    protected $table = 'declaraciones';

    protected $fillable = [
        'empresa_id',
        'rfc',
        'ejercicio',
        'periodo',
        'tipo_declaracion',
        'tipo_presentacion',
        'declaracion_padre_id',
        'numero_operacion',
        'fecha_presentacion',
        'fecha_vencimiento',
        'impuestos',
        'conceptos',
        'totales',
        'pago',
        'estado',
        'estado_extraccion',
        'estado_pago',
        'observaciones',
        'created_by',
        'updated_by',
    ];

    protected $attributes = [
        'estado' => self::ESTADO_REGISTRADA,
        'estado_extraccion' => self::EXTRACCION_PENDIENTE,
        'estado_pago' => self::PAGO_SIN_EVIDENCIA,
    ];

    protected $casts = [
        'empresa_id' => 'integer',
        'ejercicio' => 'integer',
        'periodo' => 'integer',
        'fecha_presentacion' => 'datetime',
        'fecha_vencimiento' => 'datetime',
        'impuestos' => 'array',
        'conceptos' => 'array',
        'totales' => 'array',
        'pago' => 'array',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];

    public function empresa()
    {
        return $this->belongsToSql(Empresa::class);
    }

    public function documentos()
    {
        return $this->hasMany(DeclaracionDocumento::class, 'declaracion_id', '_id');
    }

    public function historial()
    {
        return $this->hasMany(DeclaracionHistorial::class, 'declaracion_id', '_id');
    }

    public function declaracionPadre()
    {
        return $this->belongsTo(self::class, 'declaracion_padre_id', '_id');
    }

    public function complementarias()
    {
        return $this->hasMany(self::class, 'declaracion_padre_id', '_id');
    }

    public function creadoPor()
    {
        return $this->belongsToSql(User::class, 'created_by');
    }

    public function actualizadoPor()
    {
        return $this->belongsToSql(User::class, 'updated_by');
    }
}

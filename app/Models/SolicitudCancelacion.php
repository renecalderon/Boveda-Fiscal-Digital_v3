<?php

namespace App\Models;

use App\Traits\ExponeMongoId;
use App\Traits\RelacionaModelosSql;
use MongoDB\Laravel\Eloquent\Model;

class SolicitudCancelacion extends Model
{
    use ExponeMongoId, RelacionaModelosSql;

    public const DIRECCION_EMITIDA = 'emitida';
    public const DIRECCION_RECIBIDA = 'recibida';

    public const BORRADOR = 'borrador';
    public const CONFIRMADA = 'confirmada';
    public const ENVIANDO = 'enviando';
    public const ENVIADA = 'enviada';
    public const EN_PROCESO = 'en_proceso';
    public const CANCELADA = 'cancelada';
    public const RECHAZADA = 'rechazada';
    public const PLAZO_VENCIDO = 'plazo_vencido';
    public const RESULTADO_DESCONOCIDO = 'resultado_desconocido';

    public const COMUNICACION_SIN_CONSULTA = 'sin_consulta';
    public const COMUNICACION_CORRECTA = 'correcta';
    public const COMUNICACION_ERROR = 'error';

    protected $connection = 'mongodb_cancelaciones';
    protected $table = 'SolicitudesCancelacion';

    protected $fillable = [
        'empresa_id', 'rfc', 'uuid', 'direccion', 'lote_id', 'motivo', 'uuid_sustituto',
        'estado_solicitud', 'estado_cfdi_sat', 'estatus_cancelacion_sat', 'estado_comunicacion',
        'proveedor_pac', 'operacion_pac', 'codigo_respuesta', 'mensaje_respuesta', 'respuesta_sat',
        'solicitado_por', 'confirmado_por', 'confirmado_at', 'solicitado_at',
        'ultima_consulta_at', 'proxima_consulta_at', 'intentos',
        'idempotency_key', 'payload_hash', 'solicitud_activa_key', 'ultimo_error',
    ];

    protected $attributes = [
        'estado_solicitud' => self::BORRADOR,
        'estado_comunicacion' => self::COMUNICACION_SIN_CONSULTA,
        'intentos' => 0,
    ];

    protected $casts = [
        'empresa_id' => 'integer',
        'solicitado_por' => 'integer',
        'confirmado_por' => 'integer',
        'confirmado_at' => 'datetime',
        'solicitado_at' => 'datetime',
        'ultima_consulta_at' => 'datetime',
        'proxima_consulta_at' => 'datetime',
        'intentos' => 'integer',
        'respuesta_sat' => 'array',
    ];

    public function empresa()
    {
        return $this->belongsToSql(Empresa::class);
    }

    public function solicitante()
    {
        return $this->belongsToSql(User::class, 'solicitado_por');
    }

    public function confirmante()
    {
        return $this->belongsToSql(User::class, 'confirmado_por');
    }

    public function historial()
    {
        return $this->hasMany(HistorialCancelacion::class, 'solicitud_id', '_id');
    }

    public function acuses()
    {
        return $this->hasMany(AcuseCancelacion::class, 'solicitud_id', '_id');
    }
}

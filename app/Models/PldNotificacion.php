<?php

namespace App\Models;

use App\Enums\EstadoRevisionPld;
use Illuminate\Database\Eloquent\Model;

/**
 * Notificación del buzón PLD (comunicado u oficio del SPPLD) de una empresa.
 * estado_revision es seguimiento interno, no el estado de lectura del SAT.
 */
class PldNotificacion extends Model
{
    public const SECCION_COMUNICADO = 'comunicado';
    public const SECCION_OFICIO = 'oficio';

    protected $table = 'pld_notificaciones';

    protected $fillable = [
        'empresa_id', 'rfc', 'seccion', 'folio_sat', 'remitente', 'asunto', 'fecha_emision', 'contenido',
        'estado_revision', 'revisada_por', 'revisada_at', 'notas_revision',
        'primera_sincronizacion_id', 'ultima_sincronizacion_id', 'detectada_at', 'vista_sat_at', 'metadata',
    ];

    protected $casts = [
        'estado_revision' => EstadoRevisionPld::class,
        'fecha_emision'   => 'date',
        'revisada_at'     => 'datetime',
        'detectada_at'    => 'datetime',
        'vista_sat_at'    => 'datetime',
        'metadata'        => 'array',
    ];

    protected $attributes = [
        'estado_revision' => 'nueva',
    ];

    public function empresa()
    {
        return $this->belongsTo(Empresa::class);
    }

    public function documentos()
    {
        return $this->hasMany(PldNotificacionDocumento::class, 'notificacion_id');
    }

    public function revisor()
    {
        return $this->belongsTo(User::class, 'revisada_por');
    }

    public function primeraSincronizacion()
    {
        return $this->belongsTo(PldSincronizacion::class, 'primera_sincronizacion_id');
    }

    public function ultimaSincronizacion()
    {
        return $this->belongsTo(PldSincronizacion::class, 'ultima_sincronizacion_id');
    }

    public function accesos()
    {
        return $this->hasMany(PldAcceso::class, 'notificacion_id');
    }
}

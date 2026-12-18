<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Adjunto listado en una notificación PLD. documento_id NULL = aún no
 * descargado; vacio_en_sat_at = el SAT lo devuelve vacío y ya no se reintenta.
 */
class PldNotificacionDocumento extends Model
{
    protected $table = 'pld_notificacion_documentos';

    protected $fillable = [
        'notificacion_id', 'nombre_original', 'documento_id', 'descargado_at',
        'intentos_descarga', 'vacio_en_sat_at', 'error_descarga',
    ];

    protected $casts = [
        'descargado_at'     => 'datetime',
        'vacio_en_sat_at'   => 'datetime',
        'intentos_descarga' => 'integer',
    ];

    public function notificacion()
    {
        return $this->belongsTo(PldNotificacion::class, 'notificacion_id');
    }

    public function documento()
    {
        return $this->belongsTo(PldDocumento::class, 'documento_id');
    }
}

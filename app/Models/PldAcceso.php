<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Bitácora: quién vio, descargó o cambió el estado de una notificación PLD. */
class PldAcceso extends Model
{
    public const UPDATED_AT = null;

    public const VER = 'ver';
    public const DESCARGAR = 'descargar';
    public const CAMBIAR_ESTADO = 'cambiar_estado';
    public const SINCRONIZAR = 'sincronizar';
    public const REENVIAR_AVISO = 'reenviar_aviso';
    public const HABILITAR = 'habilitar';

    protected $table = 'pld_accesos';

    protected $fillable = ['user_id', 'empresa_id', 'notificacion_id', 'notificacion_documento_id', 'accion', 'detalle', 'ip'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function notificacion()
    {
        return $this->belongsTo(PldNotificacion::class, 'notificacion_id');
    }
}

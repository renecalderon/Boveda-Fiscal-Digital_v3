<?php

namespace App\Models;

use App\Enums\EstadoSincronizacionPld;
use Illuminate\Database\Eloquent\Model;

/**
 * Una consulta al módulo Notificaciones del SPPLD para una empresa.
 * consulta_sat_at es la fecha legal de la consulta (el SPPLD da por efectuadas
 * las notificaciones el día en que se consulta el módulo).
 */
class PldSincronizacion extends Model
{
    public const ORIGEN_MANUAL = 'manual';
    public const ORIGEN_PROGRAMADA = 'programada';

    protected $table = 'pld_sincronizaciones';

    protected $fillable = [
        'empresa_id', 'rfc', 'user_id', 'origen', 'estado', 'intentos',
        'iniciada_at', 'finalizada_at', 'consulta_sat_at', 'aviso_pendientes',
        'comunicados_encontrados', 'oficios_encontrados', 'notificaciones_nuevas', 'adjuntos_descargados',
        'evidencia_ruta', 'evidencia_sha256', 'mensaje_error',
        'aviso_enviado_at', 'aviso_destinatarios', 'aviso_resultado',
    ];

    protected $casts = [
        'estado'           => EstadoSincronizacionPld::class,
        'aviso_pendientes' => 'boolean',
        'iniciada_at'      => 'datetime',
        'finalizada_at'    => 'datetime',
        'consulta_sat_at'  => 'datetime',
        'aviso_enviado_at'    => 'datetime',
        'aviso_destinatarios' => 'array',
    ];

    public function empresa()
    {
        return $this->belongsTo(Empresa::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * ¿Es la primera consulta exitosa de la empresa? Trae todo el histórico
     * del buzón (en ACA, 55 comunicados masivos de la UIF desde 2021).
     */
    public function esCargaInicial(): bool
    {
        return !static::where('empresa_id', $this->empresa_id)
            ->where('id', '<', $this->id)
            ->whereIn('estado', [EstadoSincronizacionPld::Completada->value, EstadoSincronizacionPld::Parcial->value])
            ->exists();
    }
}

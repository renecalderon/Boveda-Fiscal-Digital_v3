<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Registro de una ejecución del módulo "Actualizar estado": normaliza los
 * @estadosat faltantes/ inválidos a "Vigente" y marca como "Cancelado" los
 * CFDIs que el SAT reporta cancelados en el rango consultado.
 */
class SatEstadoEjecucion extends Model
{
    protected $table = 'sat_estado_ejecuciones';

    protected $fillable = [
        'user_id', 'rfc', 'tipo',
        'fecha_inicial', 'fecha_final',
        'status', 'normalizados', 'cancelados', 'mensaje', 'completed_at',
    ];

    protected $casts = [
        'fecha_inicial' => 'date',
        'fecha_final'   => 'date',
        'completed_at'  => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function isPendiente(): bool
    {
        return in_array($this->status, ['pending', 'processing', 'normalizando'], true);
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }
}

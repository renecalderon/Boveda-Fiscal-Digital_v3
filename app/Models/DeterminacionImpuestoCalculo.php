<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Una corrida del cálculo de la determinación (las 5 cédulas) para un
 * RFC/ejercicio/mes. Append-only: cada "Recalcular" crea un registro nuevo,
 * conservando el historial. El payload es el arreglo de `generar()` serializado.
 */
class DeterminacionImpuestoCalculo extends Model
{
    protected $table = 'determinacion_impuestos_calculos';

    protected $fillable = [
        'rfc', 'ejercicio', 'mes', 'status', 'payload', 'mensaje', 'calculado_at', 'user_id',
    ];

    protected $casts = [
        'ejercicio'    => 'integer',
        'mes'          => 'integer',
        'calculado_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function estaListo(): bool
    {
        return $this->status === 'completed' && $this->payload !== null;
    }

    public function enProceso(): bool
    {
        return in_array($this->status, ['pending', 'processing'], true);
    }

    /** Resultado de generar() rehidratado, o null si aún no está. */
    public function datos(): ?array
    {
        if ($this->payload === null) {
            return null;
        }
        $datos = @unserialize($this->payload);
        return is_array($datos) ? $datos : null;
    }

    /** Último cálculo (cualquier estado) para un RFC/ejercicio/mes. */
    public static function ultimo(string $rfc, int $ejercicio, int $mes): ?self
    {
        return static::where(compact('rfc', 'ejercicio', 'mes'))->latest('id')->first();
    }

    /** Último cálculo COMPLETADO para un RFC/ejercicio/mes. */
    public static function ultimoCompletado(string $rfc, int $ejercicio, int $mes): ?self
    {
        return static::where(compact('rfc', 'ejercicio', 'mes'))
            ->where('status', 'completed')
            ->whereNotNull('payload')
            ->latest('id')
            ->first();
    }
}

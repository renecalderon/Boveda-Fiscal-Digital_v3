<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReportExport extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'tipo', 'rfc', 'razon_social',
        'fecha_inicial', 'fecha_final', 'filtros',
        'status', 'file_path', 'file_name', 'rows', 'error', 'completed_at',
    ];

    protected $casts = [
        'filtros'       => 'array',
        'fecha_inicial' => 'date',
        'fecha_final'   => 'date',
        'completed_at'  => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isPendiente(): bool
    {
        return in_array($this->status, ['pending', 'processing'], true);
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    /** Etiqueta legible del módulo/origen del reporte. */
    public function getTipoLabelAttribute(): string
    {
        return [
            'emitidas'           => 'Emitidas',
            'recibidas'          => 'Recibidas',
            'documento'          => 'Documento (Asistente)',
            'determinacion'      => 'Determinación de Impuestos',
            'analisis-ingresos'  => 'Análisis de Ingresos',
        ][$this->tipo] ?? ucfirst((string) $this->tipo);
    }
}

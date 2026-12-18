<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Bitácora local (MySQL) de las solicitudes de cancelación que los proveedores
 * piden sobre CFDI que nos emitieron, junto con nuestra decisión y el respaldo
 * del acuse devuelto por el PAC. La evidencia privada se archiva también en S3.
 *
 * El "estado de verdad" lo tiene el SAT/PAC; esta tabla es caché + auditoría.
 */
class CancelacionRecibida extends Model
{
    use HasFactory;

    public const ESTATUS_PENDIENTE = 'pendiente';
    public const ESTATUS_ACEPTADA  = 'aceptada';
    public const ESTATUS_RECHAZADA = 'rechazada';
    public const ESTATUS_EXPIRADA  = 'expirada';

    protected $table = 'cancelaciones_recibidas';

    protected $fillable = [
        'rfc_receptor',
        'uuid',
        'rfc_emisor',
        'nombre_emisor',
        'serie',
        'folio',
        'total',
        'fecha_solicitud',
        'motivo',
        'folio_sustitucion',
        'estatus',
        'decision',
        'respondido_por',
        'respondido_at',
        'acuse',
        'acuse_codigo',
        'acuse_mensaje',
        'acuse_raw',
        'raw',
    ];

    protected $casts = [
        'total'           => 'decimal:2',
        'fecha_solicitud' => 'datetime',
        'respondido_at'   => 'datetime',
        'raw'             => 'array',
        'acuse_raw'       => 'array',
    ];

    public function respondidoPor()
    {
        return $this->belongsTo(User::class, 'respondido_por');
    }

    public function estaPendiente(): bool
    {
        return $this->estatus === self::ESTATUS_PENDIENTE;
    }
}

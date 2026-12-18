<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Empresa extends Model
{
    use HasFactory;

    protected $table = 'empresas';

    protected $fillable = [
        'rfc',
        'codigo_empresa',
        'razonsocial',
        'email_administrativo',
        'dia_registro_facturas',
    ];

    protected $casts = [
        'pld_habilitado'    => 'boolean',
        'pld_habilitado_at' => 'datetime',
    ];

    /** Empresas habilitadas para consultar el buzón PLD (SPPLD) del SAT. */
    public function scopePldHabilitadas($query)
    {
        return $query->where('pld_habilitado', true);
    }
}

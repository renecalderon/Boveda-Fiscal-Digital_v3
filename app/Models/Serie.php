<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Serie de facturación de una agencia (Sucursal), con su tipo. Ver migración
 * create_series_table.
 */
class Serie extends Model
{
    use HasFactory;

    protected $table = 'series';

    protected $fillable = [
        'serie',
        'serie_tipo_id',
        'sucursal_id',
        'descripcion',
    ];

    public function tipo()
    {
        return $this->belongsTo(SerieTipo::class, 'serie_tipo_id');
    }

    public function sucursal()
    {
        return $this->belongsTo(Sucursal::class, 'sucursal_id');
    }
}

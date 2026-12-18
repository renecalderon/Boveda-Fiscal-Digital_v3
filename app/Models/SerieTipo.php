<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Tipo de serie (Nuevos, Seminuevos, Refacciones, Servicio, …). Ver migración
 * create_serie_tipos_table para el significado de los flags.
 */
class SerieTipo extends Model
{
    use HasFactory;

    protected $table = 'serie_tipos';

    protected $fillable = [
        'nombre',
        'aplica_isan',
        'es_seminuevo',
        'es_intercambio',
        'descripcion',
    ];

    protected $casts = [
        'aplica_isan'    => 'boolean',
        'es_seminuevo'   => 'boolean',
        'es_intercambio' => 'boolean',
    ];

    public function series()
    {
        return $this->hasMany(Serie::class);
    }
}

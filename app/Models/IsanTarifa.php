<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Tarifa del ISAN por año (ver migración create_isan_tarifas_table). Los 5
 * tramos viven en `tramos` (JSON → array). Fuente de verdad del cálculo del
 * ISAN, leída por App\Services\IsanTarifaService.
 */
class IsanTarifa extends Model
{
    use HasFactory;

    protected $table = 'isan_tarifas';

    protected $fillable = [
        'anio',
        'exencion_total',
        'reduccion50_desde',
        'reduccion50_hasta',
        'tasa_reduccion50',
        'limite_reduccion7',
        'tasa_reduccion7',
        'tramos',
        'archivo_pdf',
    ];

    protected $casts = [
        'anio'              => 'integer',
        'exencion_total'    => 'decimal:2',
        'reduccion50_desde' => 'decimal:2',
        'reduccion50_hasta' => 'decimal:2',
        'tasa_reduccion50'  => 'decimal:4',
        'limite_reduccion7' => 'decimal:2',
        'tasa_reduccion7'   => 'decimal:4',
        'tramos'            => 'array',
    ];
}

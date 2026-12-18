<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Catálogo de claves vehiculares del SAT (Anexo 15). Ver la migración
 * create_catalogo_clave_vehicular_table. Solo describe el vehículo; las reglas
 * fiscales del ISAN se aplican en otro lado.
 */
class ClaveVehicular extends Model
{
    use HasFactory;

    protected $table = 'catalogo_clave_vehicular';

    protected $fillable = [
        'clave_vehicular', 'empresa', 'marca', 'submarca', 'modelo', 'version',
        'descripcion_completa', 'motor', 'cilindrada', 'cilindros', 'transmision',
        'puertas', 'tipo_propulsion', 'es_gasolina', 'es_diesel', 'es_hibrido',
        'es_hibrido_conectable', 'es_electrico', 'es_hidrogeno',
        'requiere_revision_isan', 'observaciones',
    ];

    protected $casts = [
        'cilindrada'             => 'decimal:2',
        'cilindros'              => 'integer',
        'puertas'                => 'integer',
        'es_gasolina'            => 'boolean',
        'es_diesel'              => 'boolean',
        'es_hibrido'             => 'boolean',
        'es_hibrido_conectable'  => 'boolean',
        'es_electrico'           => 'boolean',
        'es_hidrogeno'           => 'boolean',
        'requiere_revision_isan' => 'boolean',
    ];
}

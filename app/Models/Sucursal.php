<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Sucursal extends Model
{
    use HasFactory;

    protected $table = 'sucursales';

    protected $fillable = [
        'nombre',
        'direccion',
        'pagina',
        'telefono',
        'active',
        'dia_registro_facturas',
        'empresa_id',
        'marca_id'
    ];

    // No usamos cast para el campo SET
    protected $casts = [];

    public function empresa()
    {
        return $this->hasOne('App\Models\Empresa', 'id', 'empresa_id');
    }

    public function marca()
    {
        return $this->hasOne('App\Models\Marca', 'id', 'marca_id');
    }

    public function users()
    {
        return $this->belongsToMany(User::class, 'sucursal_user');
    }
}

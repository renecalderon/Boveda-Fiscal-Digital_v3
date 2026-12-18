<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UsoCfdi extends Model
{
    use HasFactory;

    protected $table = 'usos_cfdi';

    protected $fillable = [
        'codigo',
        'descripcion',
        'fisica',
        'moral',
    ];

    protected $casts = [
        'fisica' => 'boolean',
        'moral'  => 'boolean',
    ];

    public function proveedores()
    {
        return $this->belongsToMany(Proveedor::class, 'proveedor_uso_cfdi');
    }
}

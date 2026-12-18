<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Lo que un usuario ha hecho con una novedad.
 *
 * Hay un solo renglón por par novedad/usuario, garantizado por índice único.
 * Que no exista renglón significa que el usuario todavía no la ha visto.
 */
class NovedadUsuario extends Model
{
    protected $table = 'novedad_usuario';

    protected $fillable = [
        'novedad_id',
        'user_id',
        'visto_en',
        'cerrado_en',
        'no_mostrar_nuevamente',
    ];

    protected $casts = [
        'visto_en'              => 'datetime',
        'cerrado_en'            => 'datetime',
        'no_mostrar_nuevamente' => 'boolean',
    ];

    public function novedad()
    {
        return $this->belongsTo(Novedad::class, 'novedad_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

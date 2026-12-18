<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    protected $fillable = [
        'name',
        'apellido_paterno',
        'apellido_materno',
        'email',
        'celular',
        'active',
        'telegram_id',
        'sucursal_id',
        'password',
    ];

    /**
     * Nombre y apellidos en una sola cadena, sin espacios de más cuando algún
     * apellido falta. El nombre se guarda partido en tres columnas y varias
     * vistas lo vuelven a unir a mano; ésta es la versión única.
     */
    public function getNombreCompletoAttribute(): string
    {
        return trim(implode(' ', array_filter([
            $this->name,
            $this->apellido_paterno,
            $this->apellido_materno,
        ])));
    }

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
    ];

    public function sucursales()
    {
        return $this->belongsToMany(Sucursal::class, 'sucursal_user');
    }

    public function proveedores()
    {
        return $this->hasMany(Proveedor::class);
    }

    public function scopeActive($query)
    {
        return $query->where('active', 1);
    }
}

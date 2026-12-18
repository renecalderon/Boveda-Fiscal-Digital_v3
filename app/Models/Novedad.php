<?php

namespace App\Models;

use App\Enums\ImportanciaNovedad;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Una novedad del sistema: funcionalidad nueva, mejora, corrección o aviso.
 *
 * La vigencia no se guarda como estado sino que se deduce de `activo`,
 * `fecha_inicio` y `fecha_fin`, de modo que una novedad deja de mostrarse por
 * sí sola al pasar su fecha de fin, sin ningún proceso programado.
 */
class Novedad extends Model
{
    use HasFactory;

    protected $table = 'novedades';

    protected $fillable = [
        'titulo',
        'slug',
        'resumen',
        'contenido',
        'importancia',
        'modulo',
        'version',
        'fecha_inicio',
        'fecha_fin',
        'activo',
        'roles',
        'usuarios',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'fecha_inicio' => 'datetime',
        'fecha_fin'    => 'datetime',
        'activo'       => 'boolean',
        'roles'        => 'array',
        'usuarios'     => 'array',
        'importancia'  => ImportanciaNovedad::class,
    ];

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Interacciones de todos los usuarios con esta novedad.
     */
    public function interacciones()
    {
        return $this->hasMany(NovedadUsuario::class, 'novedad_id');
    }

    /**
     * Los usuarios que han interactuado con ella, con su interacción en el
     * pivote.
     */
    public function usuarios()
    {
        return $this->belongsToMany(User::class, 'novedad_usuario', 'novedad_id', 'user_id')
            ->withPivot(['visto_en', 'cerrado_en', 'no_mostrar_nuevamente'])
            ->withTimestamps();
    }

    /**
     * La interacción del usuario en sesión, para no cargar las de todos.
     *
     * Sin argumentos a propósito: así se puede pasar a with() y resolverse en
     * una sola consulta junto con el listado.
     */
    public function interaccionPropia()
    {
        return $this->hasOne(NovedadUsuario::class, 'novedad_id')
            ->where('user_id', auth()->id());
    }

    // ------------------------------------------------------------------
    // Scopes de vigencia
    // ------------------------------------------------------------------

    /**
     * Marcadas como activas, sin mirar fechas.
     */
    public function scopeActivas(Builder $query): Builder
    {
        return $query->where('activo', true);
    }

    /**
     * Activas y dentro de su periodo de publicación: las que hay que mostrar.
     */
    public function scopeVigentes(Builder $query): Builder
    {
        $ahora = now();

        return $query->where('activo', true)
            ->where('fecha_inicio', '<=', $ahora)
            ->where(function (Builder $sinFin) use ($ahora) {
                $sinFin->whereNull('fecha_fin')
                    ->orWhere('fecha_fin', '>=', $ahora);
            });
    }

    /**
     * Activas cuya fecha de inicio todavía no llega.
     */
    public function scopeProgramadas(Builder $query): Builder
    {
        return $query->where('activo', true)->where('fecha_inicio', '>', now());
    }

    /**
     * Ya pasó su fecha de fin, sin importar la bandera.
     */
    public function scopeVencidas(Builder $query): Builder
    {
        return $query->whereNotNull('fecha_fin')->where('fecha_fin', '<', now());
    }

    public function scopeInactivas(Builder $query): Builder
    {
        return $query->where('activo', false);
    }

    /**
     * Orden de presentación: primero lo crítico, luego lo más reciente.
     */
    public function scopeOrdenadas(Builder $query): Builder
    {
        return $query->orderByRaw(ImportanciaNovedad::ordenSql() . ' DESC')
            ->orderByDesc('fecha_inicio')
            ->orderByDesc('id');
    }

    /**
     * Las que alcanzan a este usuario.
     *
     * Sin roles ni usuarios definidos, la novedad es para todos. Es el punto
     * por donde entrarán después otros criterios de segmentación (empresa,
     * sucursal) sin tocar a quien consulta.
     */
    public function scopeParaUsuario(Builder $query, User $usuario): Builder
    {
        $roles = $usuario->getRoleNames()->all();

        return $query->where(function (Builder $alcance) use ($usuario, $roles) {
            $alcance->where(function (Builder $paraTodos) {
                $paraTodos->whereNull('roles')->whereNull('usuarios');
            });

            foreach ($roles as $rol) {
                $alcance->orWhereJsonContains('roles', $rol);
            }

            $alcance->orWhereJsonContains('usuarios', $usuario->id);
        });
    }

    // ------------------------------------------------------------------
    // Estado calculado
    // ------------------------------------------------------------------

    /**
     * Estado visual: inactiva, programada, vencida o vigente.
     */
    public function getEstadoAttribute(): string
    {
        if (!$this->activo) {
            return 'inactiva';
        }

        if ($this->fecha_fin && $this->fecha_fin->isPast()) {
            return 'vencida';
        }

        if ($this->fecha_inicio && $this->fecha_inicio->isFuture()) {
            return 'programada';
        }

        return 'vigente';
    }

    public function getEstadoEtiquetaAttribute(): string
    {
        return match ($this->estado) {
            'inactiva'   => 'Inactiva',
            'programada' => 'Programada',
            'vencida'    => 'Vencida',
            default      => 'Vigente',
        };
    }

    public function getEstadoBadgeAttribute(): string
    {
        return match ($this->estado) {
            'inactiva'   => 'badge-secondary',
            'programada' => 'badge-info',
            'vencida'    => 'badge-dark',
            default      => 'badge-success',
        };
    }

    /**
     * Slug único a partir del título. Se recalcula sólo al crear, para no
     * romper enlaces existentes cuando se corrige un título.
     */
    public static function slugUnico(string $titulo, ?int $ignorarId = null): string
    {
        $base = Str::slug(Str::limit($titulo, 80, ''));
        $base = $base !== '' ? $base : 'novedad';
        $slug = $base;
        $n = 2;

        while (static::where('slug', $slug)
            ->when($ignorarId, fn ($q) => $q->where('id', '!=', $ignorarId))
            ->exists()) {
            $slug = $base . '-' . $n++;
        }

        return $slug;
    }
}

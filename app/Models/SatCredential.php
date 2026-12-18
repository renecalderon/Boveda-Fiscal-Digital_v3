<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Credencial FIEL o CSD de un RFC. La contraseña se guarda cifrada con
 * Laravel Crypt y los archivos permanecen fuera del árbol público.
 */
class SatCredential extends Model
{
    public const TIPO_FIEL = 'fiel';
    public const TIPO_CSD = 'csd';

    protected $attributes = [
        'tipo' => self::TIPO_FIEL,
    ];

    protected $fillable = [
        'rfc', 'tipo', 'razon_social', 'password', 'cer_path', 'key_path', 'numero_certificado',
        'valido_desde', 'valido_hasta', 'revocado_el', 'activo',
        'validado_at', 'validacion_sat', 'validacion_mensaje', 'cargada_por',
    ];

    protected $casts = [
        'password'       => 'encrypted',
        'activo'         => 'boolean',
        'validacion_sat' => 'boolean',
        'valido_desde'   => 'datetime',
        'valido_hasta'   => 'datetime',
        'revocado_el'    => 'datetime',
        'validado_at'    => 'datetime',
    ];

    protected $hidden = ['password'];

    public function scopeFiel($query)
    {
        return $query->where('tipo', self::TIPO_FIEL);
    }

    public function scopeCsd($query)
    {
        return $query->where('tipo', self::TIPO_CSD);
    }

    /** Usuario que cargó la credencial por última vez (auditoría). */
    public function cargadaPor()
    {
        return $this->belongsTo(User::class, 'cargada_por');
    }

    /** Empresa dueña del RFC, si está registrada. */
    public function empresa()
    {
        return $this->hasOne(Empresa::class, 'rfc', 'rfc');
    }

    /** Días que faltan para que venza el certificado (negativo si ya venció). */
    public function diasParaVencer(): ?int
    {
        if ($this->valido_hasta === null) {
            return null;
        }

        return (int) floor(now()->floatDiffInDays($this->valido_hasta, false));
    }

    /** ¿El certificado está dentro de su periodo de vigencia? */
    public function estaVigente(): bool
    {
        if ($this->valido_desde === null || $this->valido_hasta === null) {
            return false;
        }

        return now()->between($this->valido_desde, $this->valido_hasta);
    }

    /**
     * ¿La última validación salió limpia y el certificado sigue holgadamente
     * vigente? Mientras se cumpla no hay nada que editar: los archivos y la
     * contraseña ya demostraron funcionar contra el SAT. El listado oculta el
     * botón de editar en ese caso, y reaparece solo cuando algo cambia — el
     * certificado entra en sus últimos 30 días, vence, o la prueba contra el
     * SAT deja de pasar.
     */
    public function validacionCompleta(): bool
    {
        return $this->validado_at !== null
            && $this->validacion_sat === true
            && $this->estadoVigencia() === 'vigente';
    }

    /**
     * Estado para el listado: 'revocada' (el SAT la revocó, aunque siga
     * dentro de su periodo), 'aun-no-vigente' (recién emitida, su periodo
     * todavía no empieza), 'vencida', 'por-vencer' (30 días o menos),
     * 'vigente' o 'sin-validar' cuando nunca se ha comprobado.
     */
    public function estadoVigencia(): string
    {
        if ($this->valido_hasta === null) {
            return 'sin-validar';
        }
        if ($this->revocado_el !== null) {
            return 'revocada';
        }
        if (!$this->estaVigente()) {
            return $this->valido_desde !== null && now()->lt($this->valido_desde) ? 'aun-no-vigente' : 'vencida';
        }

        return ($this->diasParaVencer() ?? 999) <= 30 ? 'por-vencer' : 'vigente';
    }

    /**
     * Valor de revocado_el que corresponde a un resultado de ValidadorFiel.
     * Sólo se toca cuando el OCSP del SAT respondió: revocada => su fecha,
     * vigente => null. Si no respondió se conserva lo que había, salvo que el
     * certificado haya cambiado (otra FIEL del mismo RFC): la revocación era
     * del certificado anterior y no se arrastra.
     *
     * @return array{revocado_el?: ?string}
     */
    public function datosDeRevocacion(array $resultado): array
    {
        return match ($resultado['estado_sat'] ?? null) {
            'revocado' => ['revocado_el' => $resultado['revocado_el'] ?? now()->format('Y-m-d H:i:s')],
            'vigente'  => ['revocado_el' => null],
            default    => $this->numero_certificado !== null
                && $this->numero_certificado !== ($resultado['numero_certificado'] ?? null)
                    ? ['revocado_el' => null]
                    : [],
        };
    }

    /** Ruta absoluta del certificado (.cer). */
    public function cerPath(): string
    {
        return $this->resolverRuta($this->cer_path, 'cer');
    }

    /** Ruta absoluta de la llave (.key). */
    public function keyPath(): string
    {
        return $this->resolverRuta($this->key_path, 'key');
    }

    /**
     * Resuelve la ruta del archivo probando varios candidatos y devolviendo el
     * primero que exista (robusto ante rutas guardadas absolutas, relativas o
     * nulas, y ante distintos CWD/contenedores):
     *   1. cer_path/key_path guardado (absoluto, o relativo a la raíz del proyecto).
     *   2. Por defecto: {config('sat.cert_path')}/{RFC}.{ext}
     */
    private function resolverRuta(?string $ruta, string $extension): string
    {
        $candidatos = [];

        if (!empty($ruta)) {
            $candidatos[] = str_starts_with($ruta, '/') ? $ruta : base_path($ruta);
        }

        $base = rtrim((string) config('sat.cert_path'), '/');
        $candidatos[] = $base . '/' . strtoupper($this->rfc) . '.' . $extension;

        foreach ($candidatos as $candidato) {
            if (is_file($candidato)) {
                return $candidato;
            }
        }

        // Ninguno existe: se devuelve el primero para el mensaje de error.
        return $candidatos[0];
    }
}

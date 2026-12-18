<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

/**
 * SatListasService
 *
 * Consulta si un RFC aparece en las listas negras del SAT:
 *   - Art. 69-B: EFOS (Empresas que Facturan Operaciones Simuladas)
 *   - Art. 69:   Incumplidos / Créditos fiscales firmes
 *
 * Los resultados se cachean por 24 horas para no golpear la DB en cada consulta.
 */
class SatListasService
{
    /**
     * Tiempo de caché en segundos (24 horas).
     */
    protected int $cacheTtl = 86400;

    // -------------------------------------------------------------------------
    // CONSULTA INDIVIDUAL
    // -------------------------------------------------------------------------

    /**
     * Devuelve true si el RFC está en la lista 69-B (EFOS).
     */
    public function esEfos(string $rfc): bool
    {
        return $this->buscarEn69b($rfc) !== null;
    }

    /**
     * Devuelve true si el RFC está en la lista 69 (incumplidos).
     */
    public function esIncumplido(string $rfc): bool
    {
        return $this->buscarEn69($rfc) !== null;
    }

    /**
     * Devuelve el registro de 69-B para el RFC o null si no existe.
     */
    public function buscarEn69b(string $rfc): ?object
    {
        $rfc = strtoupper(trim($rfc));
        $key = "sat_69b_{$rfc}";

        return Cache::remember($key, $this->cacheTtl, function () use ($rfc) {
            return DB::table('sat_lista_69b')->where('rfc', $rfc)->first();
        });
    }

    /**
     * Devuelve el registro de 69 para el RFC o null si no existe.
     */
    public function buscarEn69(string $rfc): ?object
    {
        $rfc = strtoupper(trim($rfc));
        $key = "sat_69_{$rfc}";

        return Cache::remember($key, $this->cacheTtl, function () use ($rfc) {
            return DB::table('sat_lista_69')->where('rfc', $rfc)->first();
        });
    }

    // -------------------------------------------------------------------------
    // CONSULTA EN LOTE (para analizar varios RFCs de una vez)
    // -------------------------------------------------------------------------

    /**
     * Recibe un array de RFCs y devuelve dos arrays asociativos:
     *   'efos'        => [ rfc => registro, ... ]
     *   'incumplidos' => [ rfc => registro, ... ]
     *
     * Solo incluye los RFCs que aparecen en cada lista.
     */
    public function consultarLote(array $rfcs): array
    {
        $rfcs = array_values(array_unique(array_map('strtoupper', $rfcs)));

        if (empty($rfcs)) {
            return ['efos' => [], 'incumplidos' => []];
        }

        $efos = DB::table('sat_lista_69b')
            ->whereIn('rfc', $rfcs)
            ->get()
            ->keyBy('rfc')
            ->toArray();

        $incumplidos = DB::table('sat_lista_69')
            ->whereIn('rfc', $rfcs)
            ->get()
            ->keyBy('rfc')
            ->toArray();

        return [
            'efos'        => $efos,
            'incumplidos' => $incumplidos,
        ];
    }

    // -------------------------------------------------------------------------
    // ESTADO DE LA BASE DE DATOS LOCAL
    // -------------------------------------------------------------------------

    /**
     * Devuelve información sobre la última actualización de cada lista.
     */
    public function estadoListas(): array
    {
        $tablas = [
            '69b' => 'sat_lista_69b',
            'art69'  => 'sat_lista_69',
        ];
        // Mapa para la columna `lista` del log (evita que PHP convierta '69' a int)
        $claveLog = ['69b' => '69b', 'art69' => '69'];

        $estado = [];

        foreach ($tablas as $clave => $tabla) {
            $count  = DB::table($tabla)->count();
            $ultima = DB::table('sat_listas_log')
                ->where('lista', $claveLog[$clave])
                ->where('resultado', 'ok')
                ->orderByDesc('ejecutado_at')
                ->first();

            $estado[$claveLog[$clave]] = [
                'registros'        => $count,
                'ultima_actualizacion' => $ultima?->ejecutado_at,
                'dias_desde_update' => $ultima
                    ? now()->diffInDays($ultima->ejecutado_at)
                    : null,
                'requiere_update'   => $ultima
                    ? now()->diffInDays($ultima->ejecutado_at) > 35
                    : true,
            ];
        }

        return $estado;
    }

    /**
     * Indica si alguna lista tiene más de 35 días sin actualizar (o nunca fue cargada).
     */
    public function necesitaActualizacion(): bool
    {
        $estado = $this->estadoListas();
        foreach ($estado as $lista) {
            if ($lista['requiere_update'] || $lista['registros'] === 0) {
                return true;
            }
        }
        return false;
    }
}

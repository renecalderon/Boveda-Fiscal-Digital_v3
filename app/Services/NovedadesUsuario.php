<?php

namespace App\Services;

use App\Enums\ImportanciaNovedad;
use App\Models\Novedad;
use App\Models\NovedadUsuario;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Qué novedades le tocan a cada usuario y qué ha hecho con ellas.
 *
 * Es el único lugar que decide si una novedad se muestra: el popup, el
 * historial y el contador de la campana preguntan aquí, para que las tres
 * cosas no puedan divergir.
 */
class NovedadesUsuario
{
    /**
     * Cuánto vive el contador de la campana. Corto a propósito: el número no
     * es crítico y así una novedad recién publicada aparece casi enseguida,
     * sin consultar en cada render de página.
     */
    private const MINUTOS_CACHE_CONTADOR = 5;

    /**
     * Novedades vigentes que le tocan al usuario y que todavía deben salir en
     * el popup: las que no marcó como "no volver a mostrar" y no cerró en la
     * sesión actual.
     *
     * @param  array<int>  $cerradasEnSesion  Ids cerrados durante esta sesión.
     * @return Collection<int, Novedad>
     */
    public function pendientes(User $usuario, array $cerradasEnSesion = []): Collection
    {
        return Novedad::query()
            ->vigentes()
            ->paraUsuario($usuario)
            ->whereDoesntHave('interacciones', function ($interaccion) use ($usuario) {
                $interaccion->where('user_id', $usuario->id)
                    ->where('no_mostrar_nuevamente', true);
            })
            ->when($cerradasEnSesion, fn ($query) => $query->whereNotIn('id', $cerradasEnSesion))
            ->ordenadas()
            ->get();
    }

    /**
     * Novedades vigentes que el usuario puede consultar en el historial.
     *
     * Incluye las que marcó como "no volver a mostrar": esa marca sólo apaga
     * el popup automático, no oculta la novedad.
     *
     * @param  array<string, mixed>  $filtros
     */
    public function historial(User $usuario, array $filtros = [])
    {
        return Novedad::query()
            ->vigentes()
            ->paraUsuario($usuario)
            ->with('interaccionPropia')
            ->when(
                !empty($filtros['texto']),
                fn ($query) => $query->where(function ($busqueda) use ($filtros) {
                    $termino = '%' . $filtros['texto'] . '%';
                    $busqueda->where('titulo', 'like', $termino)
                        ->orWhere('resumen', 'like', $termino)
                        ->orWhere('contenido', 'like', $termino);
                })
            )
            ->when(!empty($filtros['modulo']), fn ($query) => $query->where('modulo', $filtros['modulo']))
            ->when(!empty($filtros['importancia']), fn ($query) => $query->where('importancia', $filtros['importancia']))
            ->when(!empty($filtros['desde']), fn ($query) => $query->whereDate('fecha_inicio', '>=', $filtros['desde']))
            ->when(!empty($filtros['hasta']), fn ($query) => $query->whereDate('fecha_inicio', '<=', $filtros['hasta']))
            ->ordenadas();
    }

    /**
     * Qué tiene pendiente el usuario: cuántas novedades vigentes no ha
     * descartado y si alguna es crítica, para que la campana lo distinga.
     *
     * El criterio es "no descartadas", no "no vistas": el número refleja lo
     * que sigue disponible para consultar, y sólo baja cuando el usuario pulsa
     * "No volver a mostrar" o cuando la novedad deja de estar vigente. Leerla
     * no lo modifica.
     *
     * Una sola consulta, cacheada por usuario.
     *
     * @return array{total: int, criticas: int}
     */
    public function resumenPendientes(User $usuario): array
    {
        return Cache::remember(
            $this->claveContador($usuario->id),
            now()->addMinutes(self::MINUTOS_CACHE_CONTADOR),
            function () use ($usuario) {
                $pendientes = Novedad::query()
                    ->vigentes()
                    ->paraUsuario($usuario)
                    ->whereDoesntHave('interacciones', function ($interaccion) use ($usuario) {
                        $interaccion->where('user_id', $usuario->id)
                            ->where('no_mostrar_nuevamente', true);
                    })
                    ->get(['id', 'importancia']);

                return [
                    'total'    => $pendientes->count(),
                    'criticas' => $pendientes
                        ->where('importancia', ImportanciaNovedad::Critica)
                        ->count(),
                ];
            }
        );
    }

    /**
     * Cuántas novedades vigentes tiene el usuario sin descartar.
     */
    public function contarPendientes(User $usuario): int
    {
        return $this->resumenPendientes($usuario)['total'];
    }

    /**
     * Registra que el usuario vio la novedad. La primera vez fija `visto_en`;
     * las siguientes no la mueven, para conservar cuándo se enteró.
     */
    public function marcarVista(Novedad $novedad, User $usuario): NovedadUsuario
    {
        $interaccion = $this->interaccion($novedad, $usuario);

        if (!$interaccion->visto_en) {
            $interaccion->visto_en = now();
            $interaccion->save();

            $this->olvidarContador($usuario->id);
        }

        return $interaccion;
    }

    /**
     * El usuario cerró el popup. Deja constancia de cuándo, pero la novedad
     * volverá a aparecer en la próxima sesión: cerrar no es descartar.
     */
    public function marcarCerrada(Novedad $novedad, User $usuario): NovedadUsuario
    {
        $interaccion = $this->interaccion($novedad, $usuario);

        $interaccion->cerrado_en = now();
        $interaccion->visto_en ??= now();
        $interaccion->save();

        $this->olvidarContador($usuario->id);

        return $interaccion;
    }

    /**
     * El usuario no quiere volver a ver esta novedad en el popup. Sigue
     * disponible en el historial.
     */
    public function marcarNoMostrar(Novedad $novedad, User $usuario): NovedadUsuario
    {
        $interaccion = $this->interaccion($novedad, $usuario);

        $interaccion->no_mostrar_nuevamente = true;
        $interaccion->visto_en ??= now();
        $interaccion->save();

        $this->olvidarContador($usuario->id);

        return $interaccion;
    }

    /**
     * Invalida el contador de un usuario, o de todos cuando se publica o se
     * edita una novedad y no se sabe a quién alcanza.
     */
    public function olvidarContador(?int $userId = null): void
    {
        if ($userId) {
            Cache::forget($this->claveContador($userId));

            return;
        }

        // Sin usuario concreto se sube la versión del espacio de claves: las
        // anteriores dejan de resolverse y caducan solas. Evita recorrer la
        // tabla de usuarios y funciona con cualquier driver de caché.
        Cache::forever('novedades.contador.version', $this->version() + 1);
    }

    /**
     * Devuelve la interacción del par novedad/usuario, creándola si es la
     * primera vez. El índice único de la tabla evita duplicados.
     */
    private function interaccion(Novedad $novedad, User $usuario): NovedadUsuario
    {
        return NovedadUsuario::firstOrCreate([
            'novedad_id' => $novedad->id,
            'user_id'    => $usuario->id,
        ]);
    }

    private function claveContador(int $userId): string
    {
        return sprintf('novedades.contador.v%d.u%d', $this->version(), $userId);
    }

    private function version(): int
    {
        return (int) Cache::get('novedades.contador.version', 1);
    }
}

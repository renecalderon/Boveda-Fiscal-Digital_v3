<?php

namespace App\Http\Controllers;

use App\Enums\ImportanciaNovedad;
use App\Models\Novedad;
use App\Services\NovedadesUsuario;
use Illuminate\Http\Request;

/**
 * "Qué hay de nuevo": lo que el usuario final ve.
 *
 * Las acciones del popup (visto, cerrar, no volver a mostrar) las resuelve el
 * componente Livewire contra el mismo servicio, así que aquí sólo está el
 * historial.
 */
class NovedadesUsuarioController extends Controller
{
    public function __construct()
    {
        // Consultar novedades es para cualquier usuario autenticado: no lleva
        // permiso propio, igual que ver el inicio del sistema.
        $this->middleware(['auth']);
    }

    public function index(Request $request, NovedadesUsuario $novedades)
    {
        $filtros = $request->only(['texto', 'modulo', 'importancia', 'desde', 'hasta']);

        $listado = $novedades->historial($request->user(), $filtros)
            ->paginate(10)
            ->appends($request->query());

        return view('novedades.index', [
            'novedades'    => $listado,
            'filtros'      => $filtros,
            'importancias' => ImportanciaNovedad::opciones(),
            'modulos'      => $this->modulosVisibles($request),
        ]);
    }

    /**
     * Detalle de una novedad. Entrar a leerla cuenta como haberla visto.
     */
    public function show(Request $request, Novedad $novedad, NovedadesUsuario $novedades)
    {
        abort_unless($this->alcanzaAlUsuario($request, $novedad), 404);

        $novedades->marcarVista($novedad, $request->user());

        return view('novedades.show', compact('novedad'));
    }

    /**
     * ¿Esta novedad es visible para quien la pide? Se resuelve con los mismos
     * scopes del historial para no tener dos criterios.
     */
    private function alcanzaAlUsuario(Request $request, Novedad $novedad): bool
    {
        return Novedad::query()
            ->whereKey($novedad->getKey())
            ->vigentes()
            ->paraUsuario($request->user())
            ->exists();
    }

    /**
     * @return array<int, string>
     */
    private function modulosVisibles(Request $request): array
    {
        return Novedad::query()
            ->vigentes()
            ->paraUsuario($request->user())
            ->whereNotNull('modulo')
            ->distinct()
            ->orderBy('modulo')
            ->pluck('modulo')
            ->all();
    }
}

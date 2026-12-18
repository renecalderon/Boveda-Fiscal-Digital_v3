<?php

namespace App\Http\Livewire;

use App\Models\Novedad;
use App\Services\NovedadesUsuario;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Modal de lectura de una novedad desde el historial.
 *
 * Se monta una vez en la pantalla "Qué hay de nuevo" y espera el evento que
 * dispara el listado. Sólo guarda el id: el contenido se lee al renderizar,
 * para no arrastrar el HTML completo de la novedad en cada petición.
 */
class NovedadesDetalle extends Component
{
    public ?int $novedadId = null;

    public bool $abierto = false;

    #[On('novedad-abrir')]
    public function abrir(int $id, NovedadesUsuario $servicio): void
    {
        $novedad = $this->buscar($id);

        // Fuera de su alcance no se abre nada: el mismo criterio que usa el
        // historial para listarlas.
        if (!$novedad) {
            return;
        }

        $this->novedadId = $novedad->id;
        $this->abierto   = true;

        // Abrirla a leer sí cuenta como haberla visto.
        $servicio->marcarVista($novedad, Auth::user());

        $this->dispatch('novedades-contador-actualizado');
    }

    public function cerrar(): void
    {
        $this->abierto   = false;
        $this->novedadId = null;
    }

    /**
     * La novedad que se está mostrando, o null si el modal está cerrado.
     */
    public function novedad(): ?Novedad
    {
        return $this->novedadId ? $this->buscar($this->novedadId) : null;
    }

    /**
     * Busca la novedad dentro de lo que este usuario puede ver.
     */
    private function buscar(int $id): ?Novedad
    {
        if (!Auth::check()) {
            return null;
        }

        return Novedad::query()
            ->whereKey($id)
            ->vigentes()
            ->paraUsuario(Auth::user())
            ->first();
    }

    public function render()
    {
        return view('livewire.novedades.detalle', [
            'novedad' => $this->novedad(),
        ]);
    }
}

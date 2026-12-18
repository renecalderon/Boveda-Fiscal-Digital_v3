<?php

namespace App\Http\Livewire;

use App\Services\NovedadesUsuario;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Campana del navbar con el número de novedades que el usuario no ha
 * descartado.
 *
 * El conteo sale del servicio, que lo tiene cacheado por usuario: renderizar
 * el layout no dispara una consulta a la tabla.
 */
class NovedadesCampana extends Component
{
    public int $pendientes = 0;

    /** Cuántas de las pendientes son críticas, para pintarlas en rojo. */
    public int $criticas = 0;

    public function mount(): void
    {
        $this->actualizar();
    }

    /**
     * El popup avisa cuando el usuario descarta una novedad, para que el
     * número baje sin recargar la página.
     */
    #[On('novedades-contador-actualizado')]
    public function actualizar(): void
    {
        if (!Auth::check()) {
            $this->pendientes = 0;
            $this->criticas = 0;

            return;
        }

        $resumen = app(NovedadesUsuario::class)->resumenPendientes(Auth::user());

        $this->pendientes = $resumen['total'];
        $this->criticas   = $resumen['criticas'];
    }

    /**
     * Texto del tooltip, para que el indicador se entienda sin abrirlo.
     */
    public function titulo(): string
    {
        if ($this->pendientes === 0) {
            return 'Qué hay de nuevo';
        }

        return $this->pendientes === 1
            ? 'Tienes 1 novedad'
            : "Tienes {$this->pendientes} novedades";
    }

    public function render()
    {
        return view('livewire.novedades.campana');
    }
}

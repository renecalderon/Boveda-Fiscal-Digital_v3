<?php

namespace App\Http\Livewire;

use App\Models\Novedad;
use App\Services\NovedadesUsuario;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * El aviso de novedades que aparece al entrar al sistema.
 *
 * Va montado una sola vez en el layout, no colgado del login: así también lo
 * ve quien entra con la sesión ya abierta por "recordarme", y no hay que tocar
 * el controlador de autenticación.
 *
 * Las novedades pendientes se recorren dentro de un único modal con navegación
 * "1 de N"; nunca se abren varios modales a la vez.
 */
class NovedadesPopup extends Component
{
    /** Clave de sesión con los ids cerrados durante esta sesión. */
    public const SESION_CERRADAS = 'novedades.cerradas';

    /** @var array<int, array<string, mixed>> */
    public array $novedades = [];

    public int $indice = 0;

    public bool $abierto = false;

    /** Muestra la confirmación de "no volver a mostrar" del renglón actual. */
    public bool $confirmandoNoMostrar = false;

    public function mount(NovedadesUsuario $servicio): void
    {
        if (!Auth::check()) {
            return;
        }

        $pendientes = $servicio->pendientes(Auth::user(), $this->cerradasEnSesion());

        if ($pendientes->isEmpty()) {
            return;
        }

        // Se pasa a arreglo para no arrastrar modelos completos en cada
        // petición de Livewire; sólo lo que el modal pinta.
        $this->novedades = $pendientes->map(fn (Novedad $novedad) => [
            'id'          => $novedad->id,
            'titulo'      => $novedad->titulo,
            'resumen'     => $novedad->resumen,
            'contenido'   => $novedad->contenido,
            'importancia' => $novedad->importancia->value,
            'etiqueta'    => $novedad->importancia->etiqueta(),
            'badge'       => $novedad->importancia->badge(),
            'icono'       => $novedad->importancia->icono(),
            'color_fondo' => $novedad->importancia->colorFondo(),
            'color_texto' => $novedad->importancia->colorTexto(),
            'modulo'      => $novedad->modulo,
            'version'     => $novedad->version,
            'fecha'       => optional($novedad->fecha_inicio)->format('d/m/Y'),
        ])->all();

        $this->abierto = true;
    }

    public function render()
    {
        return view('livewire.novedades.popup');
    }

    /**
     * La novedad que el usuario tiene delante.
     *
     * Es un método y no una propiedad computada a propósito: Livewire cachea
     * las computadas durante la petición, y aquí el arreglo cambia dentro de
     * la misma acción al descartar una novedad.
     *
     * @return array<string, mixed>|null
     */
    public function actual(): ?array
    {
        return $this->novedades[$this->indice] ?? null;
    }

    public function total(): int
    {
        return count($this->novedades);
    }

    public function siguiente(): void
    {
        if ($this->indice < $this->total() - 1) {
            $this->indice++;
            $this->confirmandoNoMostrar = false;
            $this->registrarVista();
        }
    }

    public function anterior(): void
    {
        if ($this->indice > 0) {
            $this->indice--;
            $this->confirmandoNoMostrar = false;
            $this->registrarVista();
        }
    }

    /**
     * Cerrar: la novedad no vuelve a salir en esta sesión, pero sigue
     * pendiente para la próxima. No la descarta.
     */
    public function cerrar(NovedadesUsuario $servicio): void
    {
        foreach ($this->novedades as $novedad) {
            $this->recordarCerrada($novedad['id']);

            if ($modelo = Novedad::find($novedad['id'])) {
                $servicio->marcarCerrada($modelo, Auth::user());
            }
        }

        $this->abierto = false;
        $this->novedades = [];

        $this->dispatch('novedades-contador-actualizado');
    }

    /**
     * Pide confirmación antes de dejar de mostrar la novedad, para que no se
     * dispare por un clic de más.
     */
    public function pedirConfirmacionNoMostrar(): void
    {
        $this->confirmandoNoMostrar = true;
    }

    public function cancelarNoMostrar(): void
    {
        $this->confirmandoNoMostrar = false;
    }

    /**
     * No volver a mostrar: aplica sólo a la novedad actual. Las demás siguen
     * su curso y las futuras también.
     */
    public function noMostrar(NovedadesUsuario $servicio): void
    {
        $actual = $this->actual();

        if (!$actual) {
            return;
        }

        if ($modelo = Novedad::find($actual['id'])) {
            $servicio->marcarNoMostrar($modelo, Auth::user());
        }

        $this->recordarCerrada($actual['id']);

        array_splice($this->novedades, $this->indice, 1);
        $this->confirmandoNoMostrar = false;

        if (empty($this->novedades)) {
            $this->abierto = false;

            return;
        }

        $this->indice = min($this->indice, count($this->novedades) - 1);
        $this->registrarVista();
    }

    /**
     * Deja constancia de que el usuario atendió la novedad actual.
     *
     * No se llama al abrir el aviso: que el modal aparezca no significa que
     * el usuario lo haya leído, y marcarlo ahí apagaba el indicador de la
     * campana en la misma carga de página. Se registra cuando hace algo
     * deliberado: navegar entre novedades, cerrarlas o descartarlas.
     */
    private function registrarVista(): void
    {
        $actual = $this->actual();

        if (!$actual || !Auth::check()) {
            return;
        }

        if ($modelo = Novedad::find($actual['id'])) {
            app(NovedadesUsuario::class)->marcarVista($modelo, Auth::user());
        }

        $this->dispatch('novedades-contador-actualizado');
    }

    /**
     * @return array<int>
     */
    private function cerradasEnSesion(): array
    {
        return session(self::SESION_CERRADAS, []);
    }

    private function recordarCerrada(int $novedadId): void
    {
        $cerradas = $this->cerradasEnSesion();
        $cerradas[] = $novedadId;

        session([self::SESION_CERRADAS => array_values(array_unique($cerradas))]);
    }
}

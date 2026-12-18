<?php

namespace App\Http\Livewire\Cancelaciones;

use App\Models\Empresa;
use App\Services\Cancelaciones\CancelacionesDashboardService;
use App\Services\EmpresaAccesoService;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Component;

class DashboardCancelaciones extends Component
{
    public string $empresaId = '';
    public string $periodo = '';
    public array $empresas = [];
    public ?string $error = null;

    public function mount(EmpresaAccesoService $acceso): void
    {
        abort_unless(Auth::user()?->can('cancelaciones-consultar'), 403);
        $this->periodo = now()->format('Y-m');
        $this->empresas = $acceso->empresas(Auth::user())
            ->map(fn (Empresa $empresa) => [
                'id' => (int) $empresa->id,
                'rfc' => strtoupper($empresa->rfc),
                'nombre' => $empresa->razonsocial,
            ])->values()->all();
    }

    public function updated($campo): void
    {
        if (in_array($campo, ['empresaId', 'periodo'], true)) {
            $this->error = null;
        }
    }

    public function limpiarFiltros(): void
    {
        $this->empresaId = '';
        $this->periodo = now()->format('Y-m');
        $this->error = null;
    }

    public function render(CancelacionesDashboardService $dashboard)
    {
        $empresas = $this->empresas;
        if ($this->empresaId !== '') {
            $empresas = array_values(array_filter(
                $empresas,
                fn (array $empresa) => $empresa['id'] === (int) $this->empresaId,
            ));
            abort_unless($empresas !== [], 403);
        }

        try {
            $metricas = $dashboard->resumen($empresas, $this->periodo);
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();
            $metricas = array_fill_keys([
                'cfdi_vigentes', 'solicitudes_enviadas', 'pendientes', 'rechazadas',
                'canceladas', 'recibidas_pendientes', 'errores_comunicacion',
            ], 0);
        }

        return view('livewire.cancelaciones.dashboard', compact('metricas'));
    }
}

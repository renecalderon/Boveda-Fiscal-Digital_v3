<?php

namespace App\Http\Livewire\Cancelaciones;

use App\Jobs\ConsultarSolicitudCancelacionJob;
use App\Services\Cancelaciones\SeguimientoCancelacionService;
use App\Services\Cancelaciones\SolicitudCancelacionRepository;
use App\Services\EmpresaAccesoService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class BandejaCancelaciones extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public string $empresaId = '';
    public string $estado = '';
    public string $motivo = '';
    public string $buscar = '';
    public string $fechaInicio = '';
    public string $fechaFin = '';
    public bool $soloDesactualizadas = false;
    public array $empresas = [];
    public ?string $exito = null;

    public function mount(EmpresaAccesoService $acceso): void
    {
        abort_unless(Auth::user()->can('cancelaciones-consultar'), 403);

        $this->empresas = $acceso->empresas(Auth::user())
            ->map(fn ($empresa) => [
                'id' => (int) $empresa->id,
                'rfc' => $empresa->rfc,
                'nombre' => $empresa->razonsocial,
            ])->values()->all();
    }

    public function updated($campo): void
    {
        if (in_array($campo, ['empresaId', 'estado', 'motivo', 'buscar', 'fechaInicio', 'fechaFin', 'soloDesactualizadas'], true)) {
            $this->resetPage();
        }
    }

    public function consultarPendientes(SolicitudCancelacionRepository $solicitudes): void
    {
        abort_unless(Auth::user()->can('cancelaciones-pendientes'), 403);
        $empresa = $this->empresaId !== '' ? $this->empresaAutorizada((int) $this->empresaId) : null;
        $pendientes = $solicitudes->pendientes(50, $empresa['rfc'] ?? null);

        foreach ($pendientes as $solicitud) {
            abort_unless(in_array((int) $solicitud->empresa_id, $this->empresaIds(), true), 403);
            ConsultarSolicitudCancelacionJob::dispatch((string) $solicitud->getKey());
        }

        $this->exito = "Se encolaron {$pendientes->count()} solicitudes para consultar su estado en el SAT.";
    }

    public function render(SolicitudCancelacionRepository $solicitudes, SeguimientoCancelacionService $seguimiento)
    {
        $solicitudesPaginadas = $solicitudes->bandeja($this->empresaIds(), [
            'empresa_id' => $this->empresaId,
            'estado' => $this->estado,
            'motivo' => $this->motivo,
            'buscar' => $this->buscar,
            'fecha_inicio' => $this->fechaInicio,
            'fecha_fin' => $this->fechaFin,
            'desactualizadas' => $this->soloDesactualizadas,
        ]);

        return view('livewire.cancelaciones.bandeja', [
            'solicitudes' => $solicitudesPaginadas,
            'seguimiento' => $seguimiento,
            'horasAlerta' => max(1, (int) config('cancelaciones.consulta.horas_alerta', 24)),
        ]);
    }

    private function empresaIds(): array
    {
        return array_column($this->empresas, 'id');
    }

    private function empresaAutorizada(int $empresaId): array
    {
        $empresa = collect($this->empresas)->firstWhere('id', $empresaId);
        abort_unless($empresa !== null, 403);

        return $empresa;
    }
}

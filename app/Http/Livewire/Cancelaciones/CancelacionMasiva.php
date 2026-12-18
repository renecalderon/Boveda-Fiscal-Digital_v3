<?php

namespace App\Http\Livewire\Cancelaciones;

use App\Jobs\SolicitarCancelacionCfdiJob;
use App\Models\Empresa;
use App\Services\Cancelaciones\CancelacionOperacionException;
use App\Services\Cancelaciones\Data\SolicitudCancelacionData;
use App\Services\Cancelaciones\EmitidaCancelacionRepository;
use App\Services\Cancelaciones\ValidadorCancelacionCfdi;
use App\Services\EmpresaAccesoService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Component;
use Throwable;

class CancelacionMasiva extends Component
{
    public string $empresaId = '';
    public string $uuid = '';
    public string $rfcReceptor = '';
    public string $receptor = '';
    public string $serie = '';
    public string $folio = '';
    public string $fechaInicio = '';
    public string $fechaFin = '';
    public string $tipo = '';
    public string $estado = 'Vigente';
    public string $motivo = '02';
    public array $empresas = [];
    public array $resultados = [];
    public array $seleccionados = [];
    public array $uuidSustitutos = [];
    public array $resumen = [];
    public bool $confirmacion = false;
    public ?string $loteId = null;
    public ?string $error = null;
    public ?string $exito = null;

    public function mount(EmpresaAccesoService $acceso): void
    {
        $this->autorizar();
        $this->empresas = $acceso->empresas(Auth::user())
            ->map(fn (Empresa $empresa) => [
                'id' => (int) $empresa->id,
                'rfc' => strtoupper($empresa->rfc),
                'nombre' => $empresa->razonsocial,
            ])->values()->all();
    }

    public function updated($campo): void
    {
        $filtros = ['empresaId', 'uuid', 'rfcReceptor', 'receptor', 'serie', 'folio', 'fechaInicio', 'fechaFin', 'tipo', 'estado'];
        if (in_array($campo, $filtros, true)) {
            $this->limpiarBusqueda();
        }

        if ($campo === 'motivo') {
            $this->uuidSustitutos = [];
            $this->limpiarConfirmacion();
        }

        if ($campo === 'seleccionados' || str_starts_with($campo, 'seleccionados.') || str_starts_with($campo, 'uuidSustitutos')) {
            $this->limpiarConfirmacion();
        }
    }

    public function buscar(EmitidaCancelacionRepository $emitidas): void
    {
        $this->limpiarBusqueda();

        try {
            $this->autorizar();
            $this->validarFiltros();
            $empresa = $this->empresaAutorizada();
            $this->resultados = $emitidas->buscar($empresa->rfc, [
                'uuid' => $this->uuid,
                'rfc_receptor' => $this->rfcReceptor,
                'receptor' => $this->receptor,
                'serie' => $this->serie,
                'folio' => $this->folio,
                'fecha_inicio' => $this->fechaInicio,
                'fecha_fin' => $this->fechaFin,
                'tipo' => $this->tipo,
                'estado' => $this->estado,
            ], (int) config('cancelaciones.masivas.resultados', 100));

            if ($this->resultados === []) {
                $this->error = 'No se encontraron CFDI con los filtros indicados.';
            }
        } catch (InvalidArgumentException|CancelacionOperacionException $e) {
            $this->error = $e->getMessage();
        } catch (Throwable $e) {
            $this->registrarError($e);
        }
    }

    public function alternarTodos(): void
    {
        $this->autorizar();
        $disponibles = collect($this->resultados)
            ->reject(fn (array $cfdi) => strcasecmp($cfdi['estado_sat'], 'Cancelado') === 0)
            ->pluck('uuid')
            ->values();
        $this->seleccionados = count($this->seleccionados) === $disponibles->count()
            ? []
            : $disponibles->all();
        $this->limpiarConfirmacion();
    }

    public function prepararConfirmacion(EmitidaCancelacionRepository $emitidas, ValidadorCancelacionCfdi $validador): void
    {
        $this->resumen = [];
        $this->confirmacion = false;
        $this->error = null;
        $this->exito = null;

        try {
            $elementos = $this->validarLote($emitidas, $validador);
            $this->resumen = array_map(fn (array $elemento) => [
                'cfdi' => $elemento['cfdi'],
                'sustituto' => $elemento['sustituto'],
                'evaluacion' => $elemento['evaluacion'],
            ], $elementos);
            $this->loteId ??= (string) Str::uuid();
            $this->confirmacion = true;
        } catch (InvalidArgumentException|CancelacionOperacionException $e) {
            $this->error = $e->getMessage();
        } catch (Throwable $e) {
            $this->registrarError($e);
        }
    }

    public function confirmar(EmitidaCancelacionRepository $emitidas, ValidadorCancelacionCfdi $validador): void
    {
        if (!$this->confirmacion || !$this->loteId) {
            $this->error = 'Primero revisa el lote y abre la confirmación.';
            return;
        }

        $this->error = null;
        $this->exito = null;

        try {
            $elementos = $this->validarLote($emitidas, $validador);
            $empresa = $this->empresaAutorizada();
            foreach ($elementos as $elemento) {
                $datos = $elemento['datos'];
                SolicitarCancelacionCfdiJob::dispatch(
                    (int) Auth::id(),
                    (int) $empresa->id,
                    $datos->rfcEmisor,
                    $datos->uuid,
                    $datos->motivo,
                    $datos->uuidSustituto,
                    $this->loteId . '|' . $datos->uuid,
                    $this->loteId,
                );
            }

            $total = count($elementos);
            $this->exito = "Se encolaron {$total} solicitudes del lote {$this->loteId}. Consulta su respuesta en el seguimiento; encolarlas no significa que los CFDI estén cancelados.";
            $this->seleccionados = [];
            $this->uuidSustitutos = [];
            $this->resumen = [];
            $this->confirmacion = false;
        } catch (InvalidArgumentException|CancelacionOperacionException $e) {
            $this->confirmacion = false;
            $this->error = $e->getMessage();
        } catch (Throwable $e) {
            $this->confirmacion = false;
            $this->registrarError($e);
        }
    }

    public function cancelarConfirmacion(): void
    {
        $this->limpiarConfirmacion();
    }

    public function render()
    {
        return view('livewire.cancelaciones.masiva');
    }

    private function validarLote(EmitidaCancelacionRepository $emitidas, ValidadorCancelacionCfdi $validador): array
    {
        $this->autorizar();
        $uuids = collect($this->seleccionados)
            ->map(fn (string $uuid) => SolicitudCancelacionData::normalizarUuid($uuid))
            ->unique()
            ->values();
        $limite = max(1, (int) config('cancelaciones.masivas.limite', 50));

        if ($uuids->isEmpty()) {
            throw new InvalidArgumentException('Selecciona al menos un CFDI.');
        }
        if ($uuids->count() > $limite) {
            throw new InvalidArgumentException("El lote excede el máximo de {$limite} CFDI configurado.");
        }

        $disponibles = collect($this->resultados)->pluck('uuid');
        if ($uuids->diff($disponibles)->isNotEmpty()) {
            throw new InvalidArgumentException('La selección ya no corresponde a los resultados. Repite la búsqueda.');
        }

        $empresa = $this->empresaAutorizada();
        $elementos = [];
        foreach ($uuids as $uuid) {
            $cfdi = $emitidas->buscarPorUuid($empresa->rfc, $uuid, false);
            if ($cfdi === null) {
                throw new InvalidArgumentException("No se encontró el CFDI {$uuid} en la empresa seleccionada.");
            }
            $evaluacion = $validador->evaluar($cfdi, $this->motivo);
            $sustituto = null;

            if ($this->motivo === '01') {
                $uuidSustituto = trim((string) ($this->uuidSustitutos[$uuid] ?? ''));
                if ($uuidSustituto === '') {
                    throw new InvalidArgumentException("Captura el UUID sustituto para {$uuid}.");
                }
                $sustituto = $emitidas->buscarPorUuid($empresa->rfc, $uuidSustituto, false);
                $validador->validarSustituto($cfdi, $sustituto);
            }

            $elementos[] = [
                'cfdi' => $cfdi,
                'sustituto' => $sustituto,
                'evaluacion' => $evaluacion,
                'datos' => new SolicitudCancelacionData(
                    $cfdi['rfc_emisor'],
                    $cfdi['uuid'],
                    $this->motivo,
                    $this->motivo === '01' ? $uuidSustituto : null,
                ),
            ];
        }

        return $elementos;
    }

    private function validarFiltros(): void
    {
        if (trim($this->uuid) === '' && ($this->fechaInicio === '' || $this->fechaFin === '')) {
            throw new InvalidArgumentException('Indica un UUID o un rango completo de fechas para acotar la búsqueda.');
        }
        if ($this->fechaInicio !== '' && $this->fechaFin !== '' && $this->fechaInicio > $this->fechaFin) {
            throw new InvalidArgumentException('La fecha inicial no puede ser posterior a la fecha final.');
        }
    }

    private function empresaAutorizada(): Empresa
    {
        return app(EmpresaAccesoService::class)->empresaAutorizadaOFallar(Auth::user(), (int) $this->empresaId);
    }

    private function autorizar(): void
    {
        abort_unless(Auth::user()?->can('cancelaciones-masivas'), 403);
    }

    private function limpiarBusqueda(): void
    {
        $this->resultados = [];
        $this->seleccionados = [];
        $this->uuidSustitutos = [];
        $this->error = null;
        $this->exito = null;
        $this->limpiarConfirmacion();
    }

    private function limpiarConfirmacion(): void
    {
        $this->resumen = [];
        $this->confirmacion = false;
        $this->loteId = null;
        $this->error = null;
        $this->exito = null;
    }

    private function registrarError(Throwable $e): void
    {
        if ($e instanceof AuthorizationException) {
            throw $e;
        }

        Log::error('[Cancelaciones] fallo en solicitud masiva', [
            'empresa_id' => (int) $this->empresaId,
            'lote_id' => $this->loteId,
            'error' => $e->getMessage(),
        ]);
        $this->error = 'No fue posible completar el lote. Revisa el seguimiento antes de reintentarlo.';
    }
}

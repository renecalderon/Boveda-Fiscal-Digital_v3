<?php

namespace App\Http\Livewire\Cancelaciones;

use App\Exceptions\CertificadoEmpresaException;
use App\Models\Empresa;
use App\Models\SolicitudCancelacion;
use App\Services\Cancelaciones\CancelacionOperacionException;
use App\Services\Cancelaciones\ConsultaRelacionadosCfdiService;
use App\Services\Cancelaciones\EmitidaCancelacionRepository;
use App\Services\Cancelaciones\SolicitudCancelacionService;
use App\Services\Cancelaciones\Data\SolicitudCancelacionData;
use App\Services\Cancelaciones\ValidadorCancelacionCfdi;
use App\Services\EmpresaAccesoService;
use App\Services\Sat\SatCancelacionException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Component;
use Throwable;

class SolicitarCancelacion extends Component
{
    public const MOTIVOS = [
        '01' => 'Comprobante emitido con errores con relación',
        '02' => 'Comprobante emitido con errores sin relación',
        '03' => 'No se llevó a cabo la operación',
        '04' => 'Operación nominativa relacionada en una factura global',
    ];

    public string $empresaId = '';
    public string $uuid = '';
    public string $motivo = '02';
    public string $uuidSustituto = '';
    public array $empresas = [];
    public ?array $cfdi = null;
    public ?array $sustituto = null;
    public array $evaluacion = [];
    public bool $confirmacion = false;
    public ?string $error = null;
    public ?string $exito = null;
    public ?string $solicitudId = null;
    public ?string $idempotencia = null;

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

    public function updatedEmpresaId(): void
    {
        $this->limpiarSeleccion();
        $this->uuid = '';
    }

    public function updatedUuid(): void
    {
        $this->limpiarSeleccion();
    }

    public function updatedMotivo(): void
    {
        $this->uuidSustituto = '';
        $this->sustituto = null;
        $this->evaluacion = [];
        $this->confirmacion = false;
        $this->error = null;
        $this->exito = null;
        $this->idempotencia = null;
    }

    public function updatedUuidSustituto(): void
    {
        $this->sustituto = null;
        $this->confirmacion = false;
        $this->error = null;
        $this->exito = null;
        $this->idempotencia = null;
    }

    public function buscar(EmitidaCancelacionRepository $emitidas, ValidadorCancelacionCfdi $validador): void
    {
        $this->limpiarSeleccion();

        try {
            $this->cfdi = $this->localizarPrincipal($emitidas, $validador);
        } catch (InvalidArgumentException|CancelacionOperacionException $e) {
            $this->error = $e->getMessage();
        } catch (Throwable $e) {
            $this->registrarError($e);
        }
    }

    public function consultarRelacionados(ConsultaRelacionadosCfdiService $consulta): void
    {
        $this->error = null;
        $this->exito = null;

        try {
            $this->autorizar();
            if (!$this->cfdi) {
                throw new InvalidArgumentException('Primero localiza el CFDI original.');
            }

            $empresa = $this->empresaAutorizada();
            $this->cfdi['relacionados'] = $consulta->consultar($this->cfdi, $empresa->rfc);
            $this->cfdi['relacionados_consultados'] = true;
        } catch (InvalidArgumentException|CancelacionOperacionException $e) {
            $this->error = $e->getMessage();
        } catch (Throwable $e) {
            $this->registrarError($e);
        }
    }

    public function buscarSustituto(EmitidaCancelacionRepository $emitidas, ValidadorCancelacionCfdi $validador): void
    {
        $this->sustituto = null;
        $this->confirmacion = false;
        $this->error = null;
        $this->exito = null;

        try {
            $this->autorizar();
            if ($this->motivo !== '01' || !$this->cfdi) {
                throw new InvalidArgumentException('Primero localiza el CFDI original y selecciona el motivo 01.');
            }
            $empresa = $this->empresaAutorizada();
            $sustituto = $emitidas->buscarPorUuid($empresa->rfc, $this->uuidSustituto);
            $validador->validarSustituto($this->cfdi, $sustituto);
            $this->sustituto = $sustituto;
        } catch (InvalidArgumentException|CancelacionOperacionException $e) {
            $this->error = $e->getMessage();
        } catch (Throwable $e) {
            $this->registrarError($e);
        }
    }

    public function prepararConfirmacion(EmitidaCancelacionRepository $emitidas, ValidadorCancelacionCfdi $validador): void
    {
        $this->confirmacion = false;
        $this->error = null;
        $this->exito = null;

        try {
            [$this->cfdi, $this->sustituto] = $this->validarFormulario($emitidas, $validador);
            $this->idempotencia = (string) Str::uuid();
            $this->confirmacion = true;
        } catch (InvalidArgumentException|CancelacionOperacionException $e) {
            $this->error = $e->getMessage();
        } catch (Throwable $e) {
            $this->registrarError($e);
        }
    }

    public function confirmar(
        SolicitudCancelacionService $solicitudes,
        EmitidaCancelacionRepository $emitidas,
        ValidadorCancelacionCfdi $validador,
    ): void {
        if (!$this->confirmacion) {
            $this->error = 'Primero revisa la solicitud y abre la confirmación.';
            return;
        }

        $this->error = null;
        $this->exito = null;

        try {
            [$this->cfdi, $this->sustituto, $datos] = $this->validarFormulario($emitidas, $validador);
            $empresa = $this->empresaAutorizada();
            $solicitud = $solicitudes->ejecutar(
                Auth::user(),
                (int) $empresa->id,
                $datos,
                $this->idempotencia ?? (string) Str::uuid(),
            );
            $this->solicitudId = (string) $solicitud->getKey();
            $this->exito = match ($solicitud->estado_solicitud) {
                SolicitudCancelacion::CANCELADA => 'El SAT confirmó la cancelación. Consulta el expediente y su acuse.',
                SolicitudCancelacion::EN_PROCESO => 'El SAT aceptó la solicitud; la cancelación sigue en proceso.',
                default => 'La operación fue registrada. Revisa la respuesta del SAT en el expediente.',
            };
            $this->confirmacion = false;
        } catch (InvalidArgumentException|CancelacionOperacionException|CertificadoEmpresaException|SatCancelacionException $e) {
            $this->confirmacion = false;
            $this->error = $e->getMessage();
        } catch (Throwable $e) {
            $this->confirmacion = false;
            $this->registrarError($e);
        }
    }

    public function cancelarConfirmacion(): void
    {
        $this->confirmacion = false;
    }

    public function render()
    {
        return view('livewire.cancelaciones.solicitar');
    }

    private function validarFormulario(
        EmitidaCancelacionRepository $emitidas,
        ValidadorCancelacionCfdi $validador,
    ): array {
        $this->evaluacion = [];
        $this->autorizar();
        $cfdi = $this->localizarPrincipal($emitidas, $validador);
        $this->evaluacion = $validador->evaluar($cfdi, $this->motivo);
        $sustituto = null;

        if ($this->motivo === '01') {
            if (trim($this->uuidSustituto) === '') {
                throw new InvalidArgumentException('El motivo 01 requiere el UUID del CFDI sustituto.');
            }
            $empresa = $this->empresaAutorizada();
            $sustituto = $emitidas->buscarPorUuid($empresa->rfc, $this->uuidSustituto);
            $validador->validarSustituto($cfdi, $sustituto);
        }

        $datos = new SolicitudCancelacionData(
            $cfdi['rfc_emisor'],
            $cfdi['uuid'],
            $this->motivo,
            $this->motivo === '01' ? $this->uuidSustituto : null,
        );

        return [$cfdi, $sustituto, $datos];
    }

    private function localizarPrincipal(
        EmitidaCancelacionRepository $emitidas,
        ValidadorCancelacionCfdi $validador,
    ): array {
        $this->autorizar();
        $empresa = $this->empresaAutorizada();
        $cfdi = $emitidas->buscarPorUuid($empresa->rfc, $this->uuid);
        if ($cfdi === null) {
            throw new InvalidArgumentException('No se encontró el UUID en los CFDI emitidos de la empresa seleccionada.');
        }
        $validador->validarPrincipal($cfdi);

        return $cfdi;
    }

    private function empresaAutorizada(): Empresa
    {
        return app(EmpresaAccesoService::class)->empresaAutorizadaOFallar(Auth::user(), (int) $this->empresaId);
    }

    private function autorizar(): void
    {
        abort_unless(Auth::user()?->can('cancelaciones-solicitar'), 403);
    }

    private function limpiarSeleccion(): void
    {
        $this->cfdi = null;
        $this->sustituto = null;
        $this->evaluacion = [];
        $this->confirmacion = false;
        $this->error = null;
        $this->exito = null;
        $this->solicitudId = null;
        $this->idempotencia = null;
    }

    private function registrarError(Throwable $e): void
    {
        if ($e instanceof \Illuminate\Auth\Access\AuthorizationException) {
            throw $e;
        }

        Log::error('[Cancelaciones] fallo al preparar o confirmar solicitud', [
            'empresa_id' => (int) $this->empresaId,
            'uuid' => $this->uuid,
            'error' => $e->getMessage(),
        ]);
        $this->error = 'No fue posible completar la operación. Revisa el expediente antes de reintentar.';
    }
}

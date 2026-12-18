<?php

namespace App\Services\Cancelaciones;

use App\Exceptions\CertificadoEmpresaException;
use App\Models\Empresa;
use App\Models\SatCredential;
use App\Models\User;
use App\Services\EmpresaAccesoService;
use App\Services\Sat\EstadoCertificadoSat;
use PhpCfdi\Credentials\Credential;
use Throwable;

class CompanyCertificateService
{
    public function __construct(
        private EmpresaAccesoService $acceso,
        private EstadoCertificadoSat $estadoSat,
    ) {
    }

    public function usarCsd(User $usuario, int $empresaId, callable $operacion): mixed
    {
        $empresa = $this->acceso->empresaAutorizadaOFallar($usuario, $empresaId);
        $registro = $this->buscar($empresa->rfc, SatCredential::TIPO_CSD);

        if (!$registro) {
            throw new CertificadoEmpresaException(
                "No hay un CSD activo registrado para la empresa {$empresa->rfc}."
            );
        }

        return $this->usarRegistro($registro, $empresa, $operacion);
    }

    public function usarParaCancelacion(
        User $usuario,
        int $empresaId,
        callable $operacion,
        bool $canalAdmiteFielPersonaFisica = false,
    ): mixed {
        $empresa = $this->acceso->empresaAutorizadaOFallar($usuario, $empresaId);
        $rfc = strtoupper(trim($empresa->rfc));
        $registro = $this->buscar($rfc, SatCredential::TIPO_CSD);

        if (!$registro && strlen($rfc) === 13 && $canalAdmiteFielPersonaFisica) {
            $registro = $this->buscar($rfc, SatCredential::TIPO_FIEL);
        }

        if (!$registro) {
            $detalle = strlen($rfc) === 12
                ? 'Las personas morales deben utilizar un CSD.'
                : 'No hay un CSD activo y el canal seleccionado no admite e.firma para esta operación.';

            throw new CertificadoEmpresaException(
                "No hay un certificado utilizable para la empresa {$rfc}. {$detalle}"
            );
        }

        return $this->usarRegistro($registro, $empresa, $operacion);
    }

    private function buscar(string $rfc, string $tipo): ?SatCredential
    {
        return SatCredential::query()
            ->whereRaw('UPPER(rfc) = ?', [strtoupper(trim($rfc))])
            ->where('tipo', $tipo)
            ->where('activo', true)
            ->orderByDesc('validado_at')
            ->orderByDesc('valido_hasta')
            ->first();
    }

    private function usarRegistro(
        SatCredential $registro,
        Empresa $empresa,
        callable $operacion,
    ): mixed {
        $credencial = null;
        $password = null;

        try {
            if ($registro->revocado_el !== null) {
                throw new CertificadoEmpresaException(
                    "El certificado de {$empresa->rfc} está registrado como revocado."
                );
            }

            $cerPath = $registro->cerPath();
            $keyPath = $registro->keyPath();

            if (!is_file($cerPath) || !is_file($keyPath)) {
                throw new CertificadoEmpresaException(
                    "No se encontraron el certificado y la llave privada de {$empresa->rfc}."
                );
            }

            $password = (string) $registro->password;

            try {
                $credencial = $this->abrirCredencial($cerPath, $keyPath, $password);
            } catch (Throwable $e) {
                throw new CertificadoEmpresaException(
                    "No se pudo abrir el certificado de {$empresa->rfc}; verifica su integridad y contraseña.",
                    0,
                    $e
                );
            }

            $this->validar($credencial, $registro, $empresa);

            return $operacion($credencial, $empresa, $registro);
        } finally {
            $credencial = null;
            $password = null;
        }
    }

    protected function abrirCredencial(string $cerPath, string $keyPath, string $password): Credential
    {
        return Credential::openFiles($cerPath, $keyPath, $password);
    }

    private function validar(Credential $credencial, SatCredential $registro, Empresa $empresa): void
    {
        $rfc = strtoupper(trim($empresa->rfc));

        if (strtoupper(trim($credencial->rfc())) !== $rfc) {
            throw new CertificadoEmpresaException(
                "El certificado seleccionado no corresponde al RFC {$rfc}."
            );
        }

        $tipoCorrecto = $registro->tipo === SatCredential::TIPO_CSD
            ? $credencial->isCsd()
            : $credencial->isFiel();

        if (!$tipoCorrecto) {
            throw new CertificadoEmpresaException(
                "El certificado de {$rfc} no corresponde al tipo {$registro->tipo}."
            );
        }

        if (!$credencial->certificate()->validOn()) {
            throw new CertificadoEmpresaException(
                "El certificado de {$rfc} está vencido o aún no entra en vigor."
            );
        }

        try {
            $estado = $this->estadoSat->consultar($credencial->certificate());
        } catch (Throwable $e) {
            throw new CertificadoEmpresaException(
                "No se pudo confirmar el estado de revocación del certificado de {$rfc}.",
                0,
                $e
            );
        }

        if ($estado['estado'] !== EstadoCertificadoSat::VIGENTE) {
            throw new CertificadoEmpresaException(
                "El SAT no reporta el certificado de {$rfc} como vigente; la operación fue bloqueada."
            );
        }
    }
}

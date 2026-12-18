<?php

namespace App\Services\Cancelaciones;

use App\Services\Declaraciones\MontoFiscal;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use InvalidArgumentException;
use Throwable;

class ValidadorCancelacionCfdi
{
    public function validarPrincipal(array $cfdi): void
    {
        if (strcasecmp((string) ($cfdi['estado_sat'] ?? ''), 'Cancelado') === 0) {
            throw new InvalidArgumentException('El CFDI ya figura como cancelado y no se enviará otra solicitud.');
        }
    }

    public function evaluar(array $cfdi, string $motivo, ?CarbonInterface $referencia = null): array
    {
        $this->validarPrincipal($cfdi);
        $advertencias = $this->validarRelacionados($cfdi, $motivo);
        $estatus = mb_strtolower(trim((string) ($cfdi['estatus_cancelacion_sat'] ?? '')));

        if (str_contains($estatus, 'cancelable sin aceptación')) {
            return $this->resultado('sin_aceptacion', 'El SAT reporta el CFDI como cancelable sin aceptación.', $advertencias);
        }

        if (str_contains($estatus, 'cancelable con aceptación')) {
            return $this->resultado('con_aceptacion', 'El SAT reporta el CFDI como cancelable con aceptación del receptor.', $advertencias);
        }

        $excepcion = $this->excepcionSinAceptacion($cfdi, $referencia ?? Carbon::now());
        if ($excepcion !== null) {
            return $this->resultado('sin_aceptacion', $excepcion, $advertencias);
        }

        return $this->resultado(
            'por_determinar',
            'Con los datos disponibles no puede determinarse si se requiere aceptación; el SAT lo validará al recibir la solicitud.',
            $advertencias,
        );
    }

    public function validarSustituto(array $cfdi, ?array $sustituto): void
    {
        if ($sustituto === null) {
            throw new InvalidArgumentException('No se encontró el CFDI sustituto en los emitidos de la empresa.');
        }

        $this->validarPrincipal($sustituto);

        if ($cfdi['uuid'] === $sustituto['uuid']) {
            throw new InvalidArgumentException('El CFDI sustituto debe ser distinto del CFDI que se cancela.');
        }

        if ($cfdi['rfc_emisor'] !== $sustituto['rfc_emisor'] || $cfdi['rfc_receptor'] !== $sustituto['rfc_receptor']) {
            throw new InvalidArgumentException('El CFDI sustituto debe tener el mismo emisor y receptor que el CFDI original.');
        }

        if ($cfdi['tipo'] !== $sustituto['tipo']) {
            throw new InvalidArgumentException('El CFDI sustituto debe ser del mismo tipo de comprobante que el original.');
        }
    }

    private function validarRelacionados(array $cfdi, string $motivo): array
    {
        if (empty($cfdi['relacionados'])) {
            return [];
        }

        if ($motivo === '01') {
            return ['El motivo 01 permite tratar los relacionados mediante el CFDI sustituto indicado; el SAT confirmará el vínculo.'];
        }

        $estatus = mb_strtolower((string) ($cfdi['estatus_cancelacion_sat'] ?? ''));
        if (str_contains($estatus, 'cancelable con aceptación') || str_contains($estatus, 'cancelable sin aceptación')) {
            return ['El CFDI tiene relacionados declarados, pero el SAT lo reporta como cancelable; conserva la evidencia de la consulta.'];
        }

        throw new InvalidArgumentException(
            'El CFDI tiene documentos relacionados y el SAT no lo reporta como cancelable para este motivo. Revisa los relacionados o utiliza el motivo 01 con su sustituto cuando corresponda.',
        );
    }

    private function excepcionSinAceptacion(array $cfdi, CarbonInterface $referencia): ?string
    {
        $tipo = strtoupper((string) ($cfdi['tipo'] ?? ''));
        $tipos = array_map('strtoupper', (array) config('cancelaciones.reglas.tipos_sin_aceptacion', []));
        if (in_array($tipo, $tipos, true)) {
            return "El tipo de comprobante {$tipo} está configurado como exento de aceptación del receptor.";
        }

        $rfc = strtoupper((string) ($cfdi['rfc_receptor'] ?? ''));
        if ($rfc !== '' && $rfc === strtoupper((string) config('cancelaciones.reglas.rfc_publico_general'))) {
            return 'El receptor corresponde al RFC genérico de público en general configurado como exento de aceptación.';
        }
        if ($rfc !== '' && $rfc === strtoupper((string) config('cancelaciones.reglas.rfc_residente_extranjero'))) {
            return 'El receptor corresponde al RFC genérico de residentes en el extranjero configurado como exento de aceptación.';
        }

        $total = trim((string) ($cfdi['total'] ?? ''));
        $limite = trim((string) config('cancelaciones.reglas.monto_maximo_sin_aceptacion', '1000.00'));
        $moneda = strtoupper((string) ($cfdi['moneda'] ?? ''));
        if ($moneda === 'MXN' && preg_match('/^\d+(?:\.\d+)?$/', $total) && preg_match('/^\d+(?:\.\d+)?$/', $limite)) {
            if (MontoFiscal::comparar($total, $limite) <= 0) {
                return "El total no excede el límite configurado de {$limite} MXN para cancelar sin aceptación.";
            }
        }

        $fecha = trim((string) ($cfdi['fecha'] ?? ''));
        $horas = max(0, (int) config('cancelaciones.reglas.horas_emision_sin_aceptacion', 24));
        try {
            if ($fecha === '') {
                return null;
            }

            $emision = Carbon::parse($fecha);
            if ($horas > 0 && $emision->lessThanOrEqualTo($referencia)
                && $emision->diffInSeconds($referencia) <= $horas * 3600) {
                return "La solicitud se prepara dentro de las {$horas} horas posteriores a la emisión configuradas como exentas de aceptación.";
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    private function resultado(string $aceptacion, string $mensaje, array $advertencias): array
    {
        return [
            'aceptacion' => $aceptacion,
            'mensaje_aceptacion' => $mensaje,
            'advertencias' => $advertencias,
        ];
    }
}

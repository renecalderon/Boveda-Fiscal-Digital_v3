<?php

namespace App\Services\Cancelaciones;

use App\Models\HistorialCancelacion;
use App\Models\SolicitudCancelacion;
use App\Models\User;
use JsonException;
use RuntimeException;

class AuditoriaCancelacionService
{
    private const HASH_GENESIS = 'bfd-cancelaciones-v1';

    public function registrar(
        SolicitudCancelacion $solicitud,
        string $accion,
        array $datos = [],
        ?User $usuario = null,
        ?string $estadoAnterior = null,
        ?string $estadoNuevo = null,
    ): HistorialCancelacion {
        $usuario ??= auth()->user();
        $datos = $this->depurar($datos);

        for ($intento = 0; $intento < 3; $intento++) {
            $anterior = HistorialCancelacion::query()
                ->where('solicitud_id', (string) $solicitud->getKey())
                ->orderByDesc('secuencia')
                ->first();

            $evento = [
                'solicitud_id' => (string) $solicitud->getKey(),
                'lote_id' => $solicitud->lote_id,
                'empresa_id' => (int) $solicitud->empresa_id,
                'rfc' => strtoupper((string) $solicitud->rfc),
                'uuid' => strtoupper((string) $solicitud->uuid),
                'usuario_id' => $usuario?->getKey(),
                'origen' => $usuario ? 'usuario' : 'proceso',
                'accion' => $accion,
                'estado_anterior' => $estadoAnterior,
                'estado_nuevo' => $estadoNuevo,
                'datos' => $datos,
                'fecha' => now(),
                'secuencia' => ((int) ($anterior?->secuencia ?? 0)) + 1,
                'hash_anterior' => $anterior?->hash_evento ?? hash('sha256', self::HASH_GENESIS),
            ];
            $evento['hash_evento'] = self::calcularHash($evento);

            try {
                return HistorialCancelacion::create($evento);
            } catch (\Throwable $e) {
                if (!str_contains(strtolower($e->getMessage()), 'duplicate') || $intento === 2) {
                    throw $e;
                }
            }
        }

        throw new RuntimeException('No se pudo registrar el evento de cancelación.');
    }

    public static function calcularHash(array $evento): string
    {
        unset($evento['hash_evento'], $evento['_id'], $evento['id']);

        try {
            $contenido = json_encode(
                $evento,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
            );
        } catch (JsonException $e) {
            throw new RuntimeException('No se pudo calcular la integridad del evento.', 0, $e);
        }

        return hash('sha256', $contenido);
    }

    private function depurar(array $datos): array
    {
        $resultado = [];

        foreach ($datos as $clave => $valor) {
            if (is_string($clave) && preg_match('/password|passwd|secret|token|authorization|private.?key|key_password|b64(key|cer)|llave/i', $clave)) {
                $resultado[$clave] = '[omitido]';
                continue;
            }

            if (is_array($valor)) {
                $resultado[$clave] = $this->depurar($valor);
            } elseif (is_string($valor)) {
                $resultado[$clave] = str_contains($valor, 'PRIVATE KEY')
                    ? '[omitido]'
                    : mb_substr($valor, 0, 4000);
            } elseif ($valor === null || is_scalar($valor)) {
                $resultado[$clave] = $valor;
            } else {
                $resultado[$clave] = '[no serializable]';
            }
        }

        return $resultado;
    }
}

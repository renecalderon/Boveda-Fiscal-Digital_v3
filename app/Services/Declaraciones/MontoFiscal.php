<?php

namespace App\Services\Declaraciones;

use InvalidArgumentException;
use MongoDB\BSON\Decimal128;

class MontoFiscal
{
    public static function decimal128(mixed $valor): ?Decimal128
    {
        if ($valor === null) {
            return null;
        }

        if (!is_string($valor) && !is_int($valor)) {
            throw new InvalidArgumentException('El monto debe proporcionarse como cadena o entero para evitar pérdida de precisión.');
        }

        $valor = trim((string) $valor);

        if (!preg_match('/^-?\d+(?:\.\d+)?$/', $valor)) {
            throw new InvalidArgumentException('El monto debe ser un decimal normalizado, sin separadores de miles.');
        }

        return new Decimal128($valor);
    }

    public static function sumar(array $valores): ?string
    {
        $valores = array_filter($valores, fn ($valor) => $valor !== null);
        if ($valores === []) {
            return null;
        }

        $partes = array_map(fn ($valor) => self::partes($valor), $valores);
        $escala = max(array_column($partes, 'escala'));
        $total = '0';
        $negativo = false;

        foreach ($partes as $parte) {
            $numero = str_pad($parte['entero'] . $parte['decimal'], strlen($parte['entero']) + $escala, '0', STR_PAD_RIGHT);
            $numero = ltrim($numero, '0') ?: '0';
            $actualNegativo = $parte['negativo'] && $numero !== '0';
            if ($total === '0') {
                $total = $numero;
                $negativo = $actualNegativo;
                continue;
            }

            if ($negativo === $actualNegativo) {
                $total = self::sumarEnteros($total, $numero);
            } else {
                $comparacion = self::compararEnteros($total, $numero);
                if ($comparacion === 0) {
                    $total = '0';
                    $negativo = false;
                } elseif ($comparacion > 0) {
                    $total = self::restarEnteros($total, $numero);
                } else {
                    $total = self::restarEnteros($numero, $total);
                    $negativo = $actualNegativo;
                }
            }
        }

        $total = str_pad($total, $escala + 1, '0', STR_PAD_LEFT);
        $resultado = $escala > 0 ? substr($total, 0, -$escala) . '.' . substr($total, -$escala) : $total;
        $resultado = preg_replace('/\.0+$/', '', $resultado);

        return ($negativo && $total !== str_repeat('0', strlen($total)) ? '-' : '') . $resultado;
    }

    public static function comparar(?string $a, ?string $b): ?int
    {
        if ($a === null || $b === null) {
            return null;
        }

        $diferencia = self::sumar([$a, str_starts_with($b, '-') ? substr($b, 1) : '-' . $b]);

        return $diferencia === '0' ? 0 : (str_starts_with($diferencia, '-') ? -1 : 1);
    }

    public static function formatear(mixed $valor): ?string
    {
        if ($valor === null || is_float($valor)) {
            return null;
        }

        if (!is_string($valor) && !is_int($valor) && !method_exists($valor, '__toString')) {
            return null;
        }

        $valor = trim((string) $valor);
        if (!preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $valor, $coincidencias)) {
            return null;
        }

        $entero = strrev(implode(',', str_split(strrev($coincidencias[2]), 3)));
        $decimales = str_pad($coincidencias[3] ?? '', 2, '0');

        return $coincidencias[1] . $entero . '.' . $decimales;
    }

    private static function partes(mixed $valor): array
    {
        if (!is_string($valor) && !is_int($valor)) {
            throw new InvalidArgumentException('El monto debe ser una cadena decimal o entero.');
        }
        if (!preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', (string) $valor, $coincidencias)) {
            throw new InvalidArgumentException('El monto no tiene un formato decimal válido.');
        }

        return [
            'negativo' => $coincidencias[1] === '-',
            'entero' => ltrim($coincidencias[2], '0') ?: '0',
            'decimal' => $coincidencias[3] ?? '',
            'escala' => strlen($coincidencias[3] ?? ''),
        ];
    }

    private static function compararEnteros(string $a, string $b): int
    {
        return strlen($a) <=> strlen($b) ?: strcmp($a, $b) <=> 0;
    }

    private static function sumarEnteros(string $a, string $b): string
    {
        $a = strrev($a);
        $b = strrev($b);
        $resultado = '';
        $acarreo = 0;
        for ($i = 0; $i < max(strlen($a), strlen($b)); $i++) {
            $suma = (int) ($a[$i] ?? '0') + (int) ($b[$i] ?? '0') + $acarreo;
            $resultado .= (string) ($suma % 10);
            $acarreo = intdiv($suma, 10);
        }

        return ltrim(strrev($resultado . ($acarreo ?: '')), '0') ?: '0';
    }

    private static function restarEnteros(string $a, string $b): string
    {
        $a = strrev($a);
        $b = strrev($b);
        $resultado = '';
        $prestamo = 0;
        for ($i = 0; $i < strlen($a); $i++) {
            $resta = (int) $a[$i] - (int) ($b[$i] ?? '0') - $prestamo;
            if ($resta < 0) {
                $resta += 10;
                $prestamo = 1;
            } else {
                $prestamo = 0;
            }
            $resultado .= (string) $resta;
        }

        return ltrim(strrev($resultado), '0') ?: '0';
    }
}

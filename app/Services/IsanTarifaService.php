<?php

namespace App\Services;

use App\Models\IsanTarifa;
use Illuminate\Support\Facades\Log;

/**
 * Cálculo de la base del ISAN a partir del subtotal de la factura, leyendo la
 * tarifa del año desde la tabla `isan_tarifas` (editable por el usuario) en vez
 * del switch hardcodeado de app/Helpers/isan.php.
 *
 * `obtenerBase()` es un port fiel de ObtenerBaseISAN: dado el subtotal (que
 * incluye el ISAN), regresa la base neta del vehículo. El ISAN embebido en la
 * factura es entonces `subtotal - base`.
 */
class IsanTarifaService
{
    /** Cache en memoria de la tarifa por año (null = no existe fila). */
    private array $cache = [];

    /**
     * Base del ISAN (precio neto del vehículo) para un subtotal dado.
     *
     * @param string $claveVehicular Clave vehicular del CFDI; solo importa el 1er dígito.
     */
    public function obtenerBase(float $subtotal, int $anio, string $claveVehicular): float
    {
        $tarifa = $this->tarifa($anio);
        if ($tarifa === null) {
            // Sin tarifa cargada para el año: no se puede determinar ISAN → base = subtotal.
            Log::debug("IsanTarifaService: sin tarifa para {$anio}");
            return $subtotal;
        }

        $clave = substr($claveVehicular, 0, 1);
        $factor = 1.0;

        if ($clave === '1') {
            // Camionetas de carga: 5% fijo.
            $base = $subtotal / (1 + (0.05 * $factor));
        } elseif ($clave === '6') {
            $base = $subtotal;
        } else {
            $base = $this->basePorTarifa($subtotal, $tarifa, $factor);
        }

        // Por debajo de la exención total no se paga ISAN → la base es el subtotal.
        if ($base <= (float) $tarifa->exencion_total) {
            $base = $subtotal;
        }

        return $base;
    }

    /**
     * ISAN embebido en el subtotal de la factura (subtotal - base), nunca negativo.
     */
    public function obtenerIsan(float $subtotal, int $anio, string $claveVehicular): float
    {
        return max(0.0, $subtotal - $this->obtenerBase($subtotal, $anio, $claveVehicular));
    }

    /** Recorre los tramos aplicando la misma aritmética que ObtenerBaseISAN. */
    private function basePorTarifa(float $subtotal, IsanTarifa $tarifa, float $factor): float
    {
        $red50Desde = (float) $tarifa->reduccion50_desde;
        $red50Hasta = (float) $tarifa->reduccion50_hasta;
        $tasa50     = (float) $tarifa->tasa_reduccion50;
        $limite7    = (float) $tarifa->limite_reduccion7;
        $tasa7      = (float) $tarifa->tasa_reduccion7;

        $base = 0.0;

        foreach ($tarifa->tramos as $t) {
            $li   = (float) $t['limite_inferior'];
            $ls   = isset($t['limite_superior']) && $t['limite_superior'] !== null
                ? (float) $t['limite_superior'] : null;
            $cf   = (float) $t['cuota_fija'];
            $tasa = (float) $t['tasa'];
            $orden = (int) ($t['orden'] ?? 0);

            $dofFull = -(((-$li * $tasa * $factor) + ($cf * $factor)) - $subtotal) / (($tasa * $factor) + 1);

            if ($ls !== null) {
                // El 50% solo aplica a los dos primeros tramos (2% y 5%). Se evalúa sobre
                // la base YA REDUCIDA (no sobre la de tasa plena): cerca del umbral la base
                // a tasa plena queda subvaluada y hacía que el precio se cayera del rango
                // del 50% (o de la exención) y no se cobrara ISAN. Debe caer además dentro
                // del propio tramo (así el bracket 2%/5% es el correcto).
                if ($orden <= 2) {
                    $dof50 = -(((-$li * $tasa * $factor * $tasa50) + ($cf * $factor * $tasa50)) - $subtotal)
                        / (($tasa * $factor * $tasa50) + 1);
                    if ($dof50 >= $red50Desde && $dof50 <= $red50Hasta && $dof50 >= $li && $dof50 < $ls) {
                        $base = $dof50;
                        continue;
                    }
                }
                if ($dofFull >= $li && $dofFull < $ls) {
                    $base = $dofFull;
                }
            } else {
                // Último tramo (17%): sin límite superior, con excepción del 7% (autos de lujo).
                if ($dofFull >= $li) {
                    if ($dofFull >= $limite7) {
                        $dofFull = -((((-$li * $tasa) + $cf) - (-$limite7 * $tasa7)) * $factor - $subtotal)
                            / (($tasa - $tasa7) * $factor + 1);
                    }
                    $base = $dofFull;
                }
            }
        }

        return $base;
    }

    /** Tarifa del año (con cache), o null si no existe. */
    private function tarifa(int $anio): ?IsanTarifa
    {
        if (!array_key_exists($anio, $this->cache)) {
            $this->cache[$anio] = IsanTarifa::where('anio', $anio)->first();
        }
        return $this->cache[$anio];
    }
}

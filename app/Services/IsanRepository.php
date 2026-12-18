<?php

namespace App\Services;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDO;

/**
 * ISAN y tipo de venta (nuevo / seminuevo) de cada factura de vehículo tomados
 * del ERP de la agencia, en lugar de calcularse con la tarifa del ejercicio.
 *
 * Fuente: tabla CFDIUnidades del MSSQL de la agencia, que se alcanza con la
 * conexión "{RFC}_sqlsrv" de config/database.php (host, base y credenciales en
 * las variables {RFC}_DB_* del .env). Cada renglón es un CFDI de unidad:
 *
 *   SerieFolio    serie y folio del CFDI concatenados (p. ej. "NM1868")
 *   VINPrincipal  NIV de la unidad (llave alterna cuando no hay serie/folio)
 *   Tipo          'Nuevos' | 'Seminuevos'
 *   ISAN          importe de ISAN de esa factura (0 si no causa)
 *
 * El cruce es por SerieFolio. Como la tabla es de una sola agencia y de pocos
 * miles de renglones, se carga completa una vez por RFC y corrida en lugar de
 * lanzar una consulta por CFDI.
 *
 * Sólo se consulta cuando config('isan.fuente') === 'erp'. Con la fuente
 * 'tarifa' (default) no se toca MSSQL y todo devuelve null, con lo que la
 * determinación sigue calculando el ISAN desde la tabla isan_tarifas.
 */
class IsanRepository
{
    /** Mapas por RFC: ['serie_folio' => [...], 'vin' => [...]] ya normalizados. */
    private array $indices = [];

    /** RFC cuya fuente ERP no está disponible (sin conexión, sin tabla, error). */
    private array $noDisponible = [];

    /** ¿La determinación debe tomar el ISAN del ERP? */
    public function usaErp(): bool
    {
        return config('isan.fuente') === 'erp';
    }

    /**
     * Devuelve ['isan' => float, 'tipo_venta' => 'nuevo'|'seminuevo'] del CFDI, o
     * null si la fuente ERP está apagada, no disponible, o el CFDI no cruza.
     */
    public function buscarPorFactura(string $rfc, ?string $vin, ?string $serie, ?string $folio): ?array
    {
        if (!$this->usaErp()) {
            return null;
        }

        $serieFolio = strtoupper(trim((string) $serie) . trim((string) $folio));
        $vin        = strtoupper(trim((string) $vin));

        // Sin ninguna de las dos llaves no hay forma de cruzar.
        if ($serieFolio === '' && $vin === '') {
            return null;
        }

        $indice = $this->indice($rfc);
        if ($indice === null) {
            return null;
        }

        return $indice['serie_folio'][$serieFolio]
            ?? $indice['vin'][$vin]
            ?? null;
    }

    /**
     * Índices (por serie+folio y por VIN) de la tabla del ERP de la agencia.
     * Se construye una sola vez por RFC; null si la fuente no está disponible.
     *
     * @return array{serie_folio: array<string,array>, vin: array<string,array>}|null
     */
    private function indice(string $rfc): ?array
    {
        if (isset($this->indices[$rfc])) {
            return $this->indices[$rfc];
        }
        if (!empty($this->noDisponible[$rfc])) {
            return null;
        }

        $conexion = "{$rfc}_sqlsrv";
        if (!config()->has("database.connections.$conexion")) {
            $this->noDisponible[$rfc] = true;
            Log::info("IsanRepository: no hay conexión {$conexion} configurada; el ISAN se calculará por tarifa.");
            return null;
        }

        $porSerieFolio = [];
        $porVin        = [];

        try {
            foreach ($this->filas($conexion, $rfc) as $row) {
                $datos = $this->normalizar($row);

                $serieFolio = strtoupper(trim((string) ($row->SerieFolio ?? '')));
                if ($serieFolio !== '') {
                    $porSerieFolio[$serieFolio] = $datos;
                }

                $vin = strtoupper(trim((string) ($row->VINPrincipal ?? '')));
                if ($vin !== '') {
                    $porVin[$vin] = $datos;
                }
            }
        } catch (\Throwable $e) {
            // ERP caído, tabla inexistente o credenciales malas: se degrada al
            // cálculo por tarifa y no se reintenta en esta corrida.
            $this->noDisponible[$rfc] = true;
            Log::warning("IsanRepository: fuente ISAN no disponible para {$rfc}: " . $e->getMessage());
            return null;
        } finally {
            DB::disconnect($conexion);
        }

        Log::info("IsanRepository: {$rfc} cargó " . count($porSerieFolio) . ' CFDI de unidades del ERP.');

        return $this->indices[$rfc] = ['serie_folio' => $porSerieFolio, 'vin' => $porVin];
    }

    /** Lee la tabla del ERP acotando la espera para no colgar el cálculo. */
    private function filas(string $conexion, string $rfc): iterable
    {
        $timeout = max(1, (int) config('isan.timeout', 10));

        Config::set("database.connections.{$conexion}.login_timeout", $timeout);
        DB::purge($conexion);

        $connection = DB::connection($conexion);

        if (defined('PDO::SQLSRV_ATTR_QUERY_TIMEOUT')) {
            try {
                $connection->getPdo()->setAttribute(PDO::SQLSRV_ATTR_QUERY_TIMEOUT, $timeout);
            } catch (\PDOException $e) {
                // El driver no soporta el atributo: se continúa sin él.
            }
        }

        return $connection->table(config('isan.tabla', 'CFDIUnidades'))
            ->where('EmisorRFC', $rfc)
            ->select('SerieFolio', 'VINPrincipal', 'Tipo', 'ISAN')
            ->get();
    }

    /** Mapea un renglón del ERP al contrato que espera la determinación. */
    private function normalizar(object $row): array
    {
        $tipo = mb_strtolower(trim((string) ($row->Tipo ?? 'Nuevos')));

        return [
            'isan'       => (float) ($row->ISAN ?? 0),
            'tipo_venta' => str_contains($tipo, 'semi') ? 'seminuevo' : 'nuevo',
        ];
    }
}

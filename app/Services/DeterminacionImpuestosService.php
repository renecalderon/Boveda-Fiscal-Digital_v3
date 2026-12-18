<?php

namespace App\Services;

use App\Helpers\ComplementoPagoMapper;
use App\Helpers\IngresoMapper;
use App\Models\DeterminacionImpuestoAgregado;
use App\Models\ClaveVehicular;
use App\Models\Emitida;
use App\Models\Recibida;
use App\Models\ReglaIsan;
use App\Models\Serie;
use Carbon\Carbon;
use Illuminate\Support\Facades\Config;

/**
 * Motor de cálculo del módulo "Determinación de Impuestos".
 *
 * Produce las cinco cédulas del dashboard (Ingresos para ISR, Cancelaciones,
 * Flujo para IVA, Deducciones/Recibidas y Retenciones por Flujo) a partir de
 * los CFDI en Mongo (por RFC) y del ISAN que aporta IsanRepository.
 *
 * "Ingresos para ISR" se acumula de enero al mes consultado del mismo
 * ejercicio; para no recorrer todo el año en cada consulta, cada mes se
 * persiste en la tabla determinacion_impuestos_agregados y sólo se recalcula
 * el mes consultado (o cuando se fuerza con "Recalcular").
 *
 * El ISAN de las facturas de vehículo tiene dos orígenes, seleccionables con la
 * variable de entorno ISAN_FUENTE (ver config/isan.php):
 *   - 'tarifa' (default): se calcula con la tarifa del ejercicio (isan_tarifas)
 *     y el catálogo local de series decide Nuevos vs Seminuevos.
 *   - 'erp': se lee de la tabla CFDIUnidades del MSSQL de la agencia vía
 *     IsanRepository, cruzando serie+folio del CFDI contra SerieFolio; la
 *     columna ISAN da el importe y la columna Tipo decide Nuevos vs Seminuevos.
 *     Los CFDI que no cruzan caen de regreso al cálculo por tarifa.
 */
class DeterminacionImpuestosService
{
    /** Categorías de la cédula de ISR, en orden de despliegue. */
    public const CATEGORIAS_ISR = [
        'Factura PUE',
        'Factura PPD',
        'Factura Seminuevos PUE',
        'Factura Seminuevos PPD',
        'Anticipo',
        'Aplicacion de Anticipo',
        'Notas de Credito',
    ];

    /** Cachés en memoria de los catálogos SAT (código → descripción), cargados una vez por request. */
    private static ?array $regimenesCache = null;
    private static ?array $usosCfdiCache = null;

    /** Cache por RFC de [serie => ['aplica_isan'=>bool,'es_seminuevo'=>bool]]. */
    private array $mapaSeriesCache = [];

    /** Cache clave_vehicular => tipo_propulsion (catálogo SAT) y "ejercicio|prop" => exenta. */
    private array $propulsionCache = [];
    private array $reglaIsanCache = [];

    public function __construct(
        private IsanRepository $isan,
        private IsanTarifaService $isanTarifa
    ) {}

    /** Nombre legible de un régimen fiscal (catálogo c_RegimenFiscal en BD). */
    public static function nombreRegimen(string $clave): string
    {
        $clave = trim($clave);
        if (self::$regimenesCache === null) {
            self::$regimenesCache = self::cargarCatalogo(\App\Models\RegimenFiscal::class);
        }
        return self::$regimenesCache[$clave] ?? ($clave !== '' ? "Régimen $clave" : 'Sin régimen');
    }

    /** Descripción del uso de CFDI (catálogo c_UsoCFDI en BD). */
    public static function nombreUsoCfdi(string $clave): string
    {
        $clave = strtoupper(trim($clave));
        if (self::$usosCfdiCache === null) {
            self::$usosCfdiCache = self::cargarCatalogo(\App\Models\UsoCfdi::class);
        }
        return self::$usosCfdiCache[$clave] ?? ($clave !== '' && $clave !== 'S/D' ? "Uso $clave" : 'Sin uso');
    }

    /** Carga un catálogo [codigo => descripcion]; ante cualquier fallo (tabla ausente) devuelve []. */
    private static function cargarCatalogo(string $modelo): array
    {
        try {
            return $modelo::pluck('descripcion', 'codigo')->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Genera las cinco cédulas para el RFC / ejercicio / mes indicados.
     */
    public function generar(string $rfc, int $ejercicio, int $mes, bool $forzar = false): array
    {
        $rfc = strtoupper($rfc);

        return [
            'rfc'           => $rfc,
            'ejercicio'     => $ejercicio,
            'mes'           => $mes,
            'ingresos_isr'  => $this->ingresosParaIsr($rfc, $ejercicio, $mes, $forzar),
            'cancelaciones' => $this->cancelaciones($rfc, $ejercicio, $mes),
            'flujo_iva'     => $this->flujoIva($rfc, $ejercicio, $mes),
            'deducciones'   => $this->deducciones($rfc, $ejercicio, $mes),
            'retenciones'   => $this->retenciones($rfc, $ejercicio, $mes),
        ];
    }

    // -----------------------------------------------------------------------
    // CÉDULA 1 — Ingresos para ISR (con acumulado ene→mes y persistencia)
    // -----------------------------------------------------------------------

    private function ingresosParaIsr(string $rfc, int $ejercicio, int $mes, bool $forzar): array
    {
        // Asegura que cada mes de enero al consultado esté calculado y persistido.
        for ($m = 1; $m <= $mes; $m++) {
            $forzarMes = $forzar && $m === $mes;
            $this->asegurarMesIsr($rfc, $ejercicio, $m, $forzarMes);
        }

        $filas = DeterminacionImpuestoAgregado::where('rfc', $rfc)
            ->where('ejercicio', $ejercicio)
            ->where('mes', '<=', $mes)
            ->get();

        $mesData  = $this->plantillaIsr();
        $acumData = $this->plantillaIsr();

        foreach ($filas as $fila) {
            $cat = $fila->categoria;
            if (!isset($acumData[$cat])) continue;

            $this->sumarIsr($acumData[$cat], $fila);
            if ((int) $fila->mes === $mes) {
                $this->sumarIsr($mesData[$cat], $fila);
            }
        }

        $calculadoAt = DeterminacionImpuestoAgregado::where('rfc', $rfc)
            ->where('ejercicio', $ejercicio)->where('mes', $mes)
            ->max('calculado_at');

        return [
            'mes'         => $this->totalizarIsr($mesData),
            'acumulado'   => $this->totalizarIsr($acumData),
            'calculado_at'=> $calculadoAt,
        ];
    }

    /** Recalcula un mes desde Mongo y lo persiste si falta o si se fuerza. */
    private function asegurarMesIsr(string $rfc, int $ejercicio, int $mes, bool $forzar): void
    {
        $existe = DeterminacionImpuestoAgregado::where('rfc', $rfc)
            ->where('ejercicio', $ejercicio)->where('mes', $mes)->exists();

        if ($existe && !$forzar) {
            return;
        }

        $agg = $this->computarMesIsr($rfc, $ejercicio, $mes);

        DeterminacionImpuestoAgregado::where('rfc', $rfc)
            ->where('ejercicio', $ejercicio)->where('mes', $mes)->delete();

        $ahora = now();
        foreach ($agg as $categoria => $v) {
            if ($v['num'] === 0 && $v['subtotal'] == 0 && $v['total'] == 0) {
                continue; // no persistir categorías vacías
            }
            DeterminacionImpuestoAgregado::create([
                'rfc'          => $rfc,
                'ejercicio'    => $ejercicio,
                'mes'          => $mes,
                'categoria'    => $categoria,
                'num'          => $v['num'],
                'subtotal'     => round($v['subtotal'], 2),
                'isan'         => round($v['isan'], 2),
                'iva'          => round($v['iva'], 2),
                'total'        => round($v['total'], 2),
                'calculado_at' => $ahora,
            ]);
        }
    }

    /** Recorre Emitidas del mes y agrega por categoría de ISR (con split seminuevos/ISAN). */
    private function computarMesIsr(string $rfc, int $ejercicio, int $mes): array
    {
        $agg = [];
        foreach (self::CATEGORIAS_ISR as $c) {
            $agg[$c] = ['num' => 0, 'subtotal' => 0.0, 'isan' => 0.0, 'iva' => 0.0, 'total' => 0.0];
        }

        foreach ($this->emitidasDelMes($rfc, $ejercicio, $mes) as $doc) {
            $comp = (array) ($doc->comprobante ?? []);
            if (strtolower($doc['@estadosat'] ?? '') === 'cancelado') {
                continue; // ISR toma vigentes
            }

            $categoria = IngresoMapper::obtenerCategoria($comp);
            $tipo      = strtoupper($comp['@tipodecomprobante'] ?? '');
            $tc        = $this->tipoCambio($comp);                       // CFDI en USD → MXN
            $subtotal  = (float) ($comp['@subtotal'] ?? 0) * $tc;
            $iva       = (float) (($comp['cfdi:impuestos']['@totalimpuestostrasladados']) ?? 0) * $tc;
            $total     = (float) ($comp['@total'] ?? 0) * $tc;
            // Facturas de vehículo: la SERIE define si es Nuevo (calcula ISAN) o
            // Seminuevo (reclasifica, sin ISAN); series no catalogadas → sin ISAN.
            [$categoria, $isan] = $this->clasificarVehiculo($rfc, $comp, $categoria, $subtotal);

            if (!isset($agg[$categoria])) {
                continue; // categorías fuera de la cédula (Complemento de Pagos, nómina)
            }

            $agg[$categoria]['num']++;
            $agg[$categoria]['subtotal'] += $subtotal;
            $agg[$categoria]['isan']     += $isan;
            $agg[$categoria]['iva']      += $iva;
            $agg[$categoria]['total']    += $total;
        }

        return $agg;
    }

    private function plantillaIsr(): array
    {
        $t = [];
        foreach (self::CATEGORIAS_ISR as $c) {
            $t[$c] = ['num' => 0, 'subtotal' => 0.0, 'isan' => 0.0, 'iva' => 0.0, 'total' => 0.0];
        }
        return $t;
    }

    private function sumarIsr(array &$dest, $fila): void
    {
        $dest['num']      += (int) $fila->num;
        $dest['subtotal'] += (float) $fila->subtotal;
        $dest['isan']     += (float) $fila->isan;
        $dest['iva']      += (float) $fila->iva;
        $dest['total']    += (float) $fila->total;
    }

    /**
     * Añade columnas derivadas (subtotal+isan) y renglones de totales de la cédula:
     * Total ingresos del periodo, (-) Aplicación de Anticipo, (-) ISAN,
     * (=) Total ingresos acumulables. ISAN es un importe aparte que se suma.
     */
    private function totalizarIsr(array $data): array
    {
        $cats = [];
        foreach ($data as $nombre => $v) {
            $cats[$nombre] = [
                'num'            => $v['num'],
                'subtotal'       => round($v['subtotal'], 2),           // Subtotal sin ISAN
                'isan'           => round($v['isan'], 2),
                'subtotal_isan'  => round($v['subtotal'] + $v['isan'], 2), // Subtotal + ISAN
                'iva'            => round($v['iva'], 2),
                'total'          => round($v['total'] + $v['isan'], 2),  // ISAN aparte suma al total
            ];
        }

        $ingresoCats = ['Factura PUE', 'Factura PPD', 'Factura Seminuevos PUE', 'Factura Seminuevos PPD', 'Anticipo'];
        $sum = fn(array $keys, string $campo) => array_sum(array_map(fn($k) => $cats[$k][$campo] ?? 0, $keys));

        $totalIngresos = [
            'num'           => $sum($ingresoCats, 'num'),
            'subtotal'      => round($sum($ingresoCats, 'subtotal'), 2),
            'isan'          => round($sum($ingresoCats, 'isan'), 2),
            'subtotal_isan' => round($sum($ingresoCats, 'subtotal_isan'), 2),
            'iva'           => round($sum($ingresoCats, 'iva'), 2),
            'total'         => round($sum($ingresoCats, 'total'), 2),
        ];

        $aplicAnticipo = $cats['Aplicacion de Anticipo'];
        $isanTotal     = $totalIngresos['isan'];

        $acumulable = [
            'subtotal'      => round($totalIngresos['subtotal'] - $aplicAnticipo['subtotal'], 2),
            'subtotal_isan' => round($totalIngresos['subtotal_isan'] - $aplicAnticipo['subtotal_isan'] - $isanTotal, 2),
            'iva'           => round($totalIngresos['iva'] - $aplicAnticipo['iva'], 2),
            'total'         => round($totalIngresos['total'] - $aplicAnticipo['total'] - $isanTotal, 2),
        ];

        return [
            'categorias'      => $cats,
            'total_ingresos'  => $totalIngresos,
            'aplic_anticipo'  => $aplicAnticipo,
            'isan_total'      => $isanTotal,
            'acumulable'      => $acumulable,
            'notas_credito'   => $cats['Notas de Credito'],
        ];
    }

    // -----------------------------------------------------------------------
    // CÉDULA 2 — Reporte de Cancelaciones
    // -----------------------------------------------------------------------

    /**
     * CFDI cancelados DURANTE el mes consultado, separados por fecha de emisión:
     * ejercicios anteriores / periodos anteriores del mismo ejercicio / mismo periodo.
     */
    private function cancelaciones(string $rfc, int $ejercicio, int $mes): array
    {
        [$ini, $fin] = $this->rangoMes($ejercicio, $mes);

        $this->usarMongo($rfc);
        $cursor = Emitida::where([
            'comprobante.cfdi:emisor.@rfc' => $rfc,
            '@estadosat'                   => 'Cancelado',
            '@fechadecancelacion'          => ['$gte' => $ini . 'T00:00:00', '$lte' => $fin . 'T23:59:59'],
        ])->select(['comprobante', '@estadosat', '@fechadecancelacion'])->cursor();

        $data = [];
        foreach (self::CATEGORIAS_ISR as $c) {
            $data[$c] = [
                'ej_ant_num' => 0, 'per_ant_num' => 0,
                'ant_subtotal' => 0.0, 'ant_iva' => 0.0, 'ant_total' => 0.0,
                'mismo_num' => 0, 'mismo_subtotal' => 0.0, 'mismo_iva' => 0.0, 'mismo_total' => 0.0,
            ];
        }

        foreach ($cursor as $doc) {
            $comp     = (array) ($doc->comprobante ?? []);
            $categoria = $this->categoriaVehiculo($rfc, $comp, IngresoMapper::obtenerCategoria($comp));
            if (!isset($data[$categoria])) continue;

            $fechaEm  = (string) ($comp['@fecha'] ?? '');
            $anioEm   = (int) substr($fechaEm, 0, 4);
            $mesEm    = (int) substr($fechaEm, 5, 2);
            $tc       = $this->tipoCambio($comp);
            $subtotal = (float) ($comp['@subtotal'] ?? 0) * $tc;
            $iva      = (float) (($comp['cfdi:impuestos']['@totalimpuestostrasladados']) ?? 0) * $tc;
            $total    = (float) ($comp['@total'] ?? 0) * $tc;

            if ($anioEm === $ejercicio && $mesEm === $mes) {
                $data[$categoria]['mismo_num']++;
                $data[$categoria]['mismo_subtotal'] += $subtotal;
                $data[$categoria]['mismo_iva']      += $iva;
                $data[$categoria]['mismo_total']    += $total;
            } else {
                if ($anioEm < $ejercicio) $data[$categoria]['ej_ant_num']++;
                else                       $data[$categoria]['per_ant_num']++;
                $data[$categoria]['ant_subtotal'] += $subtotal;
                $data[$categoria]['ant_iva']      += $iva;
                $data[$categoria]['ant_total']    += $total;
            }
        }

        foreach ($data as &$d) {
            foreach (['ant_subtotal', 'ant_iva', 'ant_total', 'mismo_subtotal', 'mismo_iva', 'mismo_total'] as $k) {
                $d[$k] = round($d[$k], 2);
            }
        }
        return $data;
    }

    // -----------------------------------------------------------------------
    // CÉDULA 3 — Flujo para IVA (Trasladado y Acreditable)
    // -----------------------------------------------------------------------

    private function flujoIva(string $rfc, int $ejercicio, int $mes): array
    {
        return [
            'trasladado' => $this->ivaTrasladado($rfc, $ejercicio, $mes),
            'acreditable'=> $this->ivaAcreditable($rfc, $ejercicio, $mes),
        ];
    }

    /**
     * IVA trasladado del periodo: Factura PUE + Anticipos PUE + Complementos de
     * Pago (por fecha de pago) − Notas de crédito − Aplicaciones de anticipo.
     * "Costo de seminuevos" depende del ISAN (stub → 0).
     */
    private function ivaTrasladado(string $rfc, int $ejercicio, int $mes): array
    {
        $this->precargarFacturasRelacionadas($rfc, $ejercicio, $mes, Emitida::class, 'cfdi:emisor.@rfc');

        $row = fn() => ['costo_seminuevos' => 0.0, 'base' => 0.0, 'iva' => 0.0, 'ret_isr' => 0.0, 'total' => 0.0];
        $r = [
            'factura_pue'       => $row(),
            'anticipos_pue'     => $row(),
            'comp_pagos'        => $row(),
            'notas_credito'     => $row(),   // contra Factura PUE (resta)
            'notas_credito_ppd' => $row(),   // contra Factura PPD / no localizada (informativo)
            'aplic_pue'         => $row(),
            'aplic_ppd'         => $row(),
            'iva_ret_periodo'   => 0.0,
            'iva_ret_ant'       => 0.0,
        ];

        foreach ($this->emitidasDelMes($rfc, $ejercicio, $mes) as $doc) {
            $comp = (array) ($doc->comprobante ?? []);
            if (strtolower($doc['@estadosat'] ?? '') === 'cancelado') continue;

            $categoria = IngresoMapper::obtenerCategoria($comp);
            $tipo      = strtoupper($comp['@tipodecomprobante'] ?? '');
            $metodo    = strtoupper($comp['@metodopago'] ?? '');
            [$base16, $iva16] = $this->baseEIva16($comp);
            $retIsr = $this->retIsr($comp);

            if ($tipo === 'I' && $categoria === 'Factura PUE') {
                $r['factura_pue']['base'] += $base16;
                $r['factura_pue']['iva']  += $iva16;
                $r['factura_pue']['ret_isr'] += $retIsr;
            } elseif ($tipo === 'I' && $categoria === 'Anticipo' && $metodo === 'PUE') {
                $r['anticipos_pue']['base'] += $base16;
                $r['anticipos_pue']['iva']  += $iva16;
                $r['anticipos_pue']['ret_isr'] += $retIsr;
            } elseif ($categoria === 'Notas de Credito') {
                // Solo las notas contra Factura PUE restan; las de PPD van por el complemento.
                $rel = $this->metodoFacturaRelacionada($comp, Emitida::class) === 'PUE' ? 'notas_credito' : 'notas_credito_ppd';
                $r[$rel]['base'] += $base16;
                $r[$rel]['iva']  += $iva16;
                $r[$rel]['ret_isr'] += $retIsr;
            } elseif ($categoria === 'Aplicacion de Anticipo') {
                $rel = $this->metodoFacturaRelacionada($comp, Emitida::class) === 'PUE' ? 'aplic_pue' : 'aplic_ppd';
                $r[$rel]['base'] += $base16;
                $r[$rel]['iva']  += $iva16;
                $r[$rel]['ret_isr'] += $retIsr;
            }
        }

        // Complementos de pago del periodo por fecha de pago (IVA trasladado 16%).
        foreach ($this->complementosPorFechaPago($rfc, $ejercicio, $mes, Emitida::class, 'cfdi:emisor.@rfc') as $p) {
            $r['comp_pagos']['base']    += $p['base16'];
            $r['comp_pagos']['iva']     += $p['iva16'];
            $r['comp_pagos']['ret_isr'] += $p['retisr'] ?? 0;
        }

        // Total por fila = Base de IVA + IVA − Retención de ISR (el costo de seminuevos no entra).
        foreach (['factura_pue', 'anticipos_pue', 'comp_pagos', 'notas_credito', 'notas_credito_ppd', 'aplic_pue', 'aplic_ppd'] as $k) {
            $r[$k]['total'] = $r[$k]['base'] + $r[$k]['iva'] - $r[$k]['ret_isr'];
        }

        $sumar = function (array $keys) use ($r) {
            $o = ['base' => 0.0, 'iva' => 0.0, 'ret_isr' => 0.0, 'total' => 0.0];
            foreach ($keys as $k) foreach (array_keys($o) as $c) $o[$c] += $r[$k][$c];
            return $o;
        };
        $sub = $sumar(['factura_pue', 'anticipos_pue', 'comp_pagos']);
        $tot = [];
        foreach (['base', 'iva', 'ret_isr', 'total'] as $c) {
            // Solo restan lo relacionado a Factura PUE (notas_credito_ppd y aplic_ppd son informativos).
            $tot[$c] = $sub[$c] - $r['notas_credito'][$c] - $r['aplic_pue'][$c];
        }

        return array_merge($this->redondearFlujo($r), [
            'subtotal_base'   => round($sub['base'], 2),
            'subtotal_iva'    => round($sub['iva'], 2),
            'subtotal_retisr' => round($sub['ret_isr'], 2),
            'subtotal_total'  => round($sub['total'], 2),
            'total_base'      => round($tot['base'], 2),
            'total_iva'       => round($tot['iva'], 2),
            'total_retisr'    => round($tot['ret_isr'], 2),
            'total_total'     => round($tot['total'], 2),
        ]);
    }

    /**
     * IVA acreditable: análogo al trasladado pero sobre CFDI recibidos.
     */
    private function ivaAcreditable(string $rfc, int $ejercicio, int $mes): array
    {
        $this->precargarFacturasRelacionadas($rfc, $ejercicio, $mes, Recibida::class, 'cfdi:receptor.@rfc');

        $row = fn() => ['costo_seminuevos' => 0.0, 'base' => 0.0, 'iva' => 0.0, 'ret_isr' => 0.0, 'total' => 0.0];
        $r = [
            'factura_pue'       => $row(),
            'anticipos_pue'     => $row(),
            'comp_pagos'        => $row(),
            'notas_credito'     => $row(),   // contra Factura PUE (resta)
            'notas_credito_ppd' => $row(),   // contra Factura PPD / no localizada (informativo)
            'aplic_pue'         => $row(),
            'aplic_ppd'         => $row(),
        ];

        // Retenciones del periodo pagadas (Facturas PUE), que restan al acreditable.
        $ivaRetPeriodo = 0.0;
        $isrRetPeriodo = 0.0;

        foreach ($this->recibidasDelMes($rfc, $ejercicio, $mes) as $doc) {
            $comp = (array) ($doc->comprobante ?? []);
            if (strtolower($doc['@estadosat'] ?? '') === 'cancelado') continue;

            $categoria = IngresoMapper::obtenerCategoria($comp);
            $tipo      = strtoupper($comp['@tipodecomprobante'] ?? '');
            $metodo    = strtoupper($comp['@metodopago'] ?? '');
            [$base16, $iva16] = $this->baseEIva16($comp);
            $retIsr = $this->retIsr($comp);

            if ($tipo === 'I' && $metodo === 'PUE') {
                $ivaRetPeriodo += $this->retIva($comp);
                $isrRetPeriodo += $retIsr;
            }

            if ($tipo === 'I' && $categoria === 'Factura PUE') {
                $r['factura_pue']['base'] += $base16;
                $r['factura_pue']['iva']  += $iva16;
                $r['factura_pue']['ret_isr'] += $retIsr;
            } elseif ($tipo === 'I' && $categoria === 'Anticipo' && $metodo === 'PUE') {
                $r['anticipos_pue']['base'] += $base16;
                $r['anticipos_pue']['iva']  += $iva16;
                $r['anticipos_pue']['ret_isr'] += $retIsr;
            } elseif ($categoria === 'Notas de Credito') {
                // Solo las notas contra Factura PUE restan; las de PPD van por el complemento.
                $rel = $this->metodoFacturaRelacionada($comp, Recibida::class) === 'PUE' ? 'notas_credito' : 'notas_credito_ppd';
                $r[$rel]['base'] += $base16;
                $r[$rel]['iva']  += $iva16;
                $r[$rel]['ret_isr'] += $retIsr;
            } elseif ($categoria === 'Aplicacion de Anticipo') {
                $rel = $this->metodoFacturaRelacionada($comp, Recibida::class) === 'PUE' ? 'aplic_pue' : 'aplic_ppd';
                $r[$rel]['base'] += $base16;
                $r[$rel]['iva']  += $iva16;
                $r[$rel]['ret_isr'] += $retIsr;
            }
        }

        foreach ($this->complementosPorFechaPago($rfc, $ejercicio, $mes, Recibida::class, 'cfdi:receptor.@rfc') as $p) {
            $r['comp_pagos']['base']    += $p['base16'];
            $r['comp_pagos']['iva']     += $p['iva16'];
            $r['comp_pagos']['ret_isr'] += $p['retisr'] ?? 0;
        }

        // Total por fila = Base de IVA + IVA − Retención de ISR (el costo de seminuevos no entra).
        foreach (['factura_pue', 'anticipos_pue', 'comp_pagos', 'notas_credito', 'notas_credito_ppd', 'aplic_pue', 'aplic_ppd'] as $k) {
            $r[$k]['total'] = $r[$k]['base'] + $r[$k]['iva'] - $r[$k]['ret_isr'];
        }

        $sumar = function (array $keys) use ($r) {
            $o = ['base' => 0.0, 'iva' => 0.0, 'ret_isr' => 0.0, 'total' => 0.0];
            foreach ($keys as $k) foreach (array_keys($o) as $c) $o[$c] += $r[$k][$c];
            return $o;
        };
        $sub = $sumar(['factura_pue', 'anticipos_pue', 'comp_pagos']);
        $tot = [];
        foreach (['base', 'iva', 'ret_isr', 'total'] as $c) {
            // Solo restan lo relacionado a Factura PUE (notas_credito_ppd y aplic_ppd son informativos).
            $tot[$c] = $sub[$c] - $r['notas_credito'][$c] - $r['aplic_pue'][$c];
        }

        // "(-) IVA Retenido del periodo pagado" / "(+) periodos anteriores" / "(=) Total del periodo".
        // Periodos anteriores requiere flujo histórico; queda en 0 hasta integrarlo.
        $ivaRetAnt = 0.0;
        $isrRetAnt = 0.0;
        $totalPeriodoBase   = $tot['base'];
        $totalPeriodoIva    = $tot['iva']     - $ivaRetPeriodo - $ivaRetAnt;
        $totalPeriodoRetIsr = $tot['ret_isr'] - $isrRetPeriodo - $isrRetAnt;

        return array_merge($this->redondearFlujo($r), [
            'subtotal_base'        => round($sub['base'], 2),
            'subtotal_iva'         => round($sub['iva'], 2),
            'subtotal_retisr'      => round($sub['ret_isr'], 2),
            'subtotal_total'       => round($sub['total'], 2),
            'total_base'           => round($tot['base'], 2),
            'total_iva'            => round($tot['iva'], 2),
            'total_retisr'         => round($tot['ret_isr'], 2),
            'total_total'          => round($tot['total'], 2),
            // Renglones de IVA retenido y total acreditable del periodo (sólo acreditable).
            'iva_ret_periodo'      => round($ivaRetPeriodo, 2),
            'isr_ret_periodo'      => round($isrRetPeriodo, 2),
            'iva_ret_ant'          => round($ivaRetAnt, 2),
            'isr_ret_ant'          => round($isrRetAnt, 2),
            'total_periodo_base'   => round($totalPeriodoBase, 2),
            'total_periodo_iva'    => round($totalPeriodoIva, 2),
            'total_periodo_retisr' => round($totalPeriodoRetIsr, 2),
        ]);
    }

    private function redondearFlujo(array $r): array
    {
        foreach ($r as $k => &$v) {
            if (is_array($v)) {
                foreach ($v as $kk => &$vv) $vv = round($vv, 2);
            }
        }
        return $r;
    }

    // -----------------------------------------------------------------------
    // CÉDULA 4 — Deducciones (Recibidas), agrupadas por uso de CFDI
    // -----------------------------------------------------------------------

    private function deducciones(string $rfc, int $ejercicio, int $mes): array
    {
        [$ini, $fin] = $this->rangoMes($ejercicio, $mes);
        $grupos = []; // [usoCfdi => agg]

        // PUE: recibidas emitidas en el mes; se pagan al timbrar (factor 1).
        foreach ($this->recibidasDelMes($rfc, $ejercicio, $mes) as $doc) {
            $comp = (array) ($doc->comprobante ?? []);
            if (strtolower($doc['@estadosat'] ?? '') === 'cancelado') continue;
            if (strtoupper($comp['@tipodecomprobante'] ?? '') !== 'I') continue;
            if (strtoupper($comp['@metodopago'] ?? '') === 'PPD') continue; // PPD entra por flujo abajo

            $this->acumularDeduccion($grupos, $comp, 1.0);
        }

        // PPD: por flujo — sólo la fracción del total liquidada en el mes, venga la
        // factura de este mes o de meses previos. Los complementos de pago se atribuyen
        // por su fecha de pago real (@fechapago); anticipos/aplicaciones/NC por su fecha
        // de emisión (ver fraccionPagadaEnMes).
        foreach ($this->recibidasPpdConPagoEnMes($rfc, $ini, $fin) as $doc) {
            $comp = (array) ($doc->comprobante ?? []);
            if (strtolower($doc['@estadosat'] ?? '') === 'cancelado') continue;

            $frac = $this->fraccionPagadaEnMes($doc, $ini, $fin);
            if ($frac <= 0) continue;

            $this->acumularDeduccion($grupos, $comp, $frac);
        }

        ksort($grupos);
        foreach ($grupos as &$g) {
            foreach ($g as $k => $v) {
                if ($k !== 'num') $g[$k] = round($v, 2);
            }
        }
        return $grupos;
    }

    /** Acumula el desglose de una recibida en el grupo por uso de CFDI, escalado por $factor. */
    private function acumularDeduccion(array &$grupos, array $comp, float $factor): void
    {
        $receptor = (array) ($comp['cfdi:receptor'] ?? []);
        $uso      = $receptor['@usocfdi'] ?? 'S/D';

        $grupos[$uso] ??= [
            'num' => 0, 'tasa0' => 0.0, 'exento' => 0.0,
            'base16' => 0.0, 'iva16' => 0.0, 'ret_isr' => 0.0, 'ret_iva' => 0.0, 'total' => 0.0,
        ];

        $d = $this->desgloseRecibida($comp);
        $grupos[$uso]['num']++;                       // # de facturas que tocan el periodo
        $grupos[$uso]['tasa0']   += $d['tasa0']   * $factor;
        $grupos[$uso]['exento']  += $d['exento']  * $factor;
        $grupos[$uso]['base16']  += $d['base16']  * $factor;
        $grupos[$uso]['iva16']   += $d['iva16']   * $factor;
        $grupos[$uso]['ret_isr'] += $d['ret_isr'] * $factor;
        $grupos[$uso]['ret_iva'] += $d['ret_iva'] * $factor;
        $grupos[$uso]['total']   += (float) ($comp['@total'] ?? 0) * $this->tipoCambio($comp) * $factor;
    }

    /**
     * Fracción del total de la factura liquidada dentro del mes [$ini, $fin] por sus
     * documentos relacionados (@uuidsquerelacionan, mapa indexado por UUID).
     *
     * Para los complementos de pago (@tipodecomprobante = "P") se atribuye por su FECHA
     * DE PAGO real (@fechapago), no por la emisión del REP —que puede timbrarse en el mes
     * siguiente—. Anticipos, aplicaciones de anticipo y notas de crédito se atribuyen por
     * su fecha de emisión (@fecha). Ambos campos ya vienen en la metadata de la factura.
     */
    private function fraccionPagadaEnMes(object $doc, string $ini, string $fin): float
    {
        $comp  = (array) ($doc->comprobante ?? []);
        $total = (float) ($comp['@total'] ?? 0);
        if ($total <= 0) return 0.0;

        $relacionan = (array) ($doc->{'@uuidsquerelacionan'} ?? []);
        $pagadoMes  = 0.0;

        foreach ($relacionan as $rel) {
            $rel = (array) $rel;

            // Complemento de pago (P): fecha de pago real; el resto: fecha de emisión.
            $esComplemento = ($rel['@tipodecomprobante'] ?? '') === 'P';
            $fechaAtrib = ($esComplemento && !empty($rel['@fechapago']))
                ? $rel['@fechapago']
                : ($rel['@fecha'] ?? '');
            $fecha = substr((string) $fechaAtrib, 0, 10);

            if ($fecha >= $ini && $fecha <= $fin) {
                $pagadoMes += (float) ($rel['@importe'] ?? 0);
            }
        }

        return max(0.0, min(1.0, $pagadoMes / $total));
    }

    /**
     * Recibidas PPD con actividad de pago que alcanza el mes: emitidas a más
     * tardar al cierre del mes y con último pago en/after el inicio del mes.
     * La atribución fina al periodo la hace fraccionPagadaEnMes().
     */
    private function recibidasPpdConPagoEnMes(string $rfc, string $ini, string $fin): iterable
    {
        $this->usarMongo($rfc);
        return Recibida::where('comprobante.cfdi:receptor.@rfc', $rfc)
            ->where('comprobante.@tipodecomprobante', 'I')
            ->where('comprobante.@metodopago', 'PPD')
            ->where('comprobante.@fecha', '<=', $fin . 'T23:59:59')
            ->where('@pagosultimo', '>=', $ini)
            ->select(['comprobante', '@estadosat', '@pagosultimo', '@uuidsquerelacionan'])
            ->cursor();
    }

    // -----------------------------------------------------------------------
    // CÉDULA 5 — Retenciones por Flujo (ISR por régimen, IVA por concepto)
    // -----------------------------------------------------------------------

    private function retenciones(string $rfc, int $ejercicio, int $mes): array
    {
        // Cada renglón tiene columnas Base y Retenido, cada una dividida en
        // Facturas PUE (por fecha de emisión) y Complemento de Pagos (por fecha
        // de pago). Las columnas PUE se llenan aquí; las de complemento (flujo de
        // las PPD) las suma agregarRetencionesComplementos() más abajo.
        $isrPorRegimen = []; // [regimen => ['nombre','base_pue','base_comp','isr_pue','isr_comp']]
        $ivaPorConcepto = [
            'Arrendamiento'                  => ['base_pue' => 0.0, 'base_comp' => 0.0, 'iva_pue' => 0.0, 'iva_comp' => 0.0],
            'Serv Profesionales/Honorarios'  => ['base_pue' => 0.0, 'base_comp' => 0.0, 'iva_pue' => 0.0, 'iva_comp' => 0.0],
            'Fletes'                         => ['base_pue' => 0.0, 'base_comp' => 0.0, 'iva_pue' => 0.0, 'iva_comp' => 0.0],
            'Otros'                          => ['base_pue' => 0.0, 'base_comp' => 0.0, 'iva_pue' => 0.0, 'iva_comp' => 0.0],
        ];

        foreach ($this->recibidasDelMes($rfc, $ejercicio, $mes) as $doc) {
            $comp = (array) ($doc->comprobante ?? []);
            if (strtolower($doc['@estadosat'] ?? '') === 'cancelado') continue;
            if (strtoupper($comp['@tipodecomprobante'] ?? '') !== 'I') continue;
            if (strtoupper($comp['@metodopago'] ?? '') !== 'PUE') continue;

            $desglose = $this->desgloseRecibida($comp);
            $base     = (float) ($comp['@subtotal'] ?? 0) * $this->tipoCambio($comp);

            if ($desglose['ret_isr'] > 0) {
                $emisor  = (array) ($comp['cfdi:emisor'] ?? []);
                $regimen = (string) ($emisor['@regimenfiscal'] ?? '');
                $isrPorRegimen[$regimen] ??= ['nombre' => self::nombreRegimen($regimen), 'base_pue' => 0.0, 'base_comp' => 0.0, 'isr_pue' => 0.0, 'isr_comp' => 0.0];
                $isrPorRegimen[$regimen]['base_pue'] += $base;
                $isrPorRegimen[$regimen]['isr_pue']  += $desglose['ret_isr'];
            }

            if ($desglose['ret_iva'] > 0) {
                $concepto = $this->clasificarConceptoIva($comp);
                $ivaPorConcepto[$concepto]['base_pue'] += $base;
                $ivaPorConcepto[$concepto]['iva_pue']  += $desglose['ret_iva'];
            }
        }

        // Complemento de Pagos: retenciones de las PPD, por fecha de pago (REP).
        $this->agregarRetencionesComplementos($isrPorRegimen, $ivaPorConcepto, $rfc, $ejercicio, $mes);

        ksort($isrPorRegimen);
        foreach ($isrPorRegimen as &$v) {
            $v['base_pue'] = round($v['base_pue'], 2); $v['base_comp'] = round($v['base_comp'], 2);
            $v['isr_pue']  = round($v['isr_pue'], 2);  $v['isr_comp']  = round($v['isr_comp'], 2);
        }
        unset($v);
        foreach ($ivaPorConcepto as &$v) {
            $v['base_pue'] = round($v['base_pue'], 2); $v['base_comp'] = round($v['base_comp'], 2);
            $v['iva_pue']  = round($v['iva_pue'], 2);  $v['iva_comp']  = round($v['iva_comp'], 2);
        }
        unset($v);

        return ['isr' => $isrPorRegimen, 'iva' => $ivaPorConcepto];
    }

    /**
     * Suma a las tablas de retenciones el "flujo" de las facturas PPD: por cada
     * complemento de pago (REP) con fecha de pago en el mes, toma la retención de
     * la FACTURA pagada (no del REP: el nodo de retenciones del REP es opcional y
     * suele omitirse) y la prorratea por el importe pagado en ese pago.
     *
     * El ISR se clasifica por el régimen del emisor de la factura y el IVA por su
     * concepto. El detalle (detalleRetenciones) usa los mismos renglones de
     * pagosRetencionComplementos() para que la hoja cuadre con esta cédula.
     *
     * @param array<string,array>  $isr  tabla ISR por régimen (por referencia)
     * @param array<string,array>  $iva  tabla IVA por concepto (por referencia)
     */
    private function agregarRetencionesComplementos(array &$isr, array &$iva, string $rfc, int $ejercicio, int $mes): void
    {
        foreach ($this->pagosRetencionComplementos($rfc, $ejercicio, $mes) as $pg) {
            $f    = $pg['factura'];
            $frac = $pg['frac'];

            if ($f['ret_isr'] > 0) {
                $reg = $f['regimen'];
                $isr[$reg] ??= ['nombre' => self::nombreRegimen($reg), 'base_pue' => 0.0, 'base_comp' => 0.0, 'isr_pue' => 0.0, 'isr_comp' => 0.0];
                $isr[$reg]['base_comp'] += $f['base'] * $frac;
                $isr[$reg]['isr_comp']  += $f['ret_isr'] * $frac;
            }
            if ($f['ret_iva'] > 0) {
                $con = $f['concepto'];
                $iva[$con] ??= ['base_pue' => 0.0, 'base_comp' => 0.0, 'iva_pue' => 0.0, 'iva_comp' => 0.0];
                $iva[$con]['base_comp'] += $f['base'] * $frac;
                $iva[$con]['iva_comp']  += $f['ret_iva'] * $frac;
            }
        }
    }

    /**
     * Renglones de retención por Complemento de Pagos del mes: uno por cada
     * factura con retención pagada en un REP (recibido, vigente) cuya fecha de
     * pago cae en el mes. La retención y base de la factura se resuelven por
     * lotes vía el IdDocumento del pago para evitar el N+1.
     *
     * @return array<int,array{rep_uuid:string,fecha_pago:string,pagado:float,rep_doc:object,nodo:array,factura:array,frac:float}>
     */
    private function pagosRetencionComplementos(string $rfc, int $ejercicio, int $mes): array
    {
        $modelo   = Recibida::class;
        $campoRfc = 'cfdi:receptor.@rfc';

        [$ini, $fin] = $this->rangoMes($ejercicio, $mes);
        $this->usarMongo($rfc);
        // REP con fecha de pago en el mes, sin importar cuándo se timbró.
        $cursor = $this->repsPorFechaPago($modelo, $campoRfc, $rfc, $ini, $fin);

        $pagos    = []; // [['uuid' => factura pagada, 'pagado' => importe pagado, 'rep_uuid', 'fecha_pago', 'rep_doc', 'nodo']]
        $uuidsRel = []; // UUIDs de facturas pagadas (para precargar su retención)

        foreach ($cursor as $doc) {
            $comp = (array) ($doc->comprobante ?? []);
            if (strtolower($doc['@estadosat'] ?? '') === 'cancelado') continue;
            $repUuid = $this->uuid($doc, $comp);

            $ver   = isset($comp['cfdi:complemento']['pago20:pagos']) ? '20' : '10';
            $pNodo = $comp['cfdi:complemento']["pago{$ver}:pagos"]["pago{$ver}:pago"] ?? [];
            $pList = isset($pNodo['@fechapago']) ? [$pNodo] : array_values((array) $pNodo);

            foreach ($pList as $p) {
                $fechaPago = substr((string) ($p['@fechapago'] ?? ''), 0, 10);
                if ($fechaPago < $ini || $fechaPago > $fin) continue;

                // Documentos pagados en este pago: UUID + importe pagado (ImpPagado).
                $dr     = $p["pago{$ver}:doctorelacionado"] ?? [];
                $drList = isset($dr['@iddocumento']) ? [$dr] : array_values((array) $dr);
                foreach ($drList as $d) {
                    $u = strtoupper((string) ($d['@iddocumento'] ?? ''));
                    if ($u === '') continue;
                    $pagado = (float) ($d['@imppagado'] ?? 0);
                    if ($pagado <= 0) continue;
                    $pagos[]      = ['uuid' => $u, 'pagado' => $pagado, 'rep_uuid' => $repUuid, 'fecha_pago' => $fechaPago,
                                     'rep_doc' => $doc, 'nodo' => (array) $p];
                    $uuidsRel[$u] = true;
                }
            }
        }

        if (empty($pagos)) return [];

        // Retención de cada factura pagada (retenciones, base, régimen y concepto),
        // resuelta por lotes.
        $facturas = $this->datosRetencionFacturas(array_keys($uuidsRel), $modelo);

        $out = [];
        foreach ($pagos as $pg) {
            $f = $facturas[$pg['uuid']] ?? null;
            if ($f === null || $f['total'] <= 0) continue;
            if ($f['ret_isr'] <= 0 && $f['ret_iva'] <= 0) continue;

            $out[] = [
                'rep_uuid'   => $pg['rep_uuid'],
                'fecha_pago' => $pg['fecha_pago'],
                'pagado'     => $pg['pagado'],
                'rep_doc'    => $pg['rep_doc'], // REP y su nodo <pago> (para la fila del reporte de Complementos de Pago)
                'nodo'       => $pg['nodo'],
                'factura'    => $f,
                // Fracción de la factura liquidada en este pago (accrual por fecha de pago).
                'frac'       => min($pg['pagado'] / $f['total'], 1.0),
            ];
        }
        return $out;
    }

    /**
     * Datos de retención de las facturas indicadas, cargados por lotes (evita N+1):
     * [UUID => ['total','base','ret_isr','ret_iva','regimen','concepto','doc']]. Solo
     * considera comprobantes tipo I (ingreso) con retención. 'doc' es el modelo de
     * la factura (para adjuntar su fila del Reporte Recibidas en el detalle).
     */
    private function datosRetencionFacturas(array $uuids, string $modelo): array
    {
        $mapa = [];
        foreach (array_chunk($uuids, 500) as $chunk) {
            $docs = $modelo::whereIn('_id', $chunk)->select(['comprobante', '@estadosat', '@fechadecancelacion'])->get();
            foreach ($docs as $doc) {
                $comp = (array) ($doc->comprobante ?? []);
                if (strtoupper($comp['@tipodecomprobante'] ?? '') !== 'I') continue;

                $desg = $this->desgloseRecibida($comp);
                if ($desg['ret_isr'] <= 0 && $desg['ret_iva'] <= 0) continue;

                $id = strtoupper((string) $doc->_id);
                $tc = $this->tipoCambio($comp);
                $mapa[$id] = [
                    'total'    => (float) ($comp['@total'] ?? 0),
                    'base'     => (float) ($comp['@subtotal'] ?? 0) * $tc,
                    'ret_isr'  => $desg['ret_isr'],
                    'ret_iva'  => $desg['ret_iva'],
                    'regimen'  => (string) ($comp['cfdi:emisor']['@regimenfiscal'] ?? ''),
                    'concepto' => $this->clasificarConceptoIva($comp),
                    'doc'      => $doc,
                ];
            }
        }
        return $mapa;
    }

    // -----------------------------------------------------------------------
    // DETALLE — documentos que alimentan cada cédula (para "Mis Reportes")
    // -----------------------------------------------------------------------

    /**
     * Devuelve, por cédula, la lista de documentos del mes que la construyen.
     * Sirve para auditar que se consideró el 100% de la información: la suma de
     * cada hoja debe cuadrar con el tab del dashboard.
     */
    public function detalle(string $rfc, int $ejercicio, int $mes): array
    {
        $rfc = strtoupper($rfc);
        return [
            'isr'           => $this->detalleIsr($rfc, $ejercicio, $mes),
            'cancelaciones' => $this->detalleCancelaciones($rfc, $ejercicio, $mes),
            'trasladado'    => $this->detalleFlujo($rfc, $ejercicio, $mes, Emitida::class, 'cfdi:emisor.@rfc', true),
            'acreditable'   => $this->detalleFlujo($rfc, $ejercicio, $mes, Recibida::class, 'cfdi:receptor.@rfc', false),
            'deducciones'   => $this->detalleDeducciones($rfc, $ejercicio, $mes),
            'retenciones'   => $this->detalleRetenciones($rfc, $ejercicio, $mes),
        ];
    }

    /**
     * Adjunta a cada fila del detalle su fila COMPLETA del Reporte Emitidas/Recibidas
     * (clave '_rep', arreglo indexado con el mismo orden que EmitidaMapper::headings()),
     * reutilizando el mapper y los mapas cruzados (relacionados/anticipos/pagos/NC) del
     * servicio de reportes. El export decide qué columnas de ese arreglo mostrar.
     *
     * $docs debe ir en paralelo a $filas (mismo índice). Requiere que la conexión Mongo
     * ya apunte al RFC (los builders la fijan vía usarMongo()).
     *
     * @param array   $filas     filas del detalle (por referencia)
     * @param array   $docs      documentos (modelos) en el mismo orden que $filas
     * @param bool    $emitidas  true = Reporte Emitidas, false = Reporte Recibidas
     */
    private function adjuntarReporte(array &$filas, array $docs, bool $emitidas): void
    {
        if (empty($filas)) return;

        $service = $emitidas
            ? app(EmitidasReporteService::class)
            : app(RecibidasReporteService::class);

        $datos = $service->datosParaColeccion(collect($docs));

        foreach ($filas as $i => &$fila) {
            $fila['_rep'] = isset($docs[$i]) ? $service->fila($docs[$i], $i + 1, $datos) : [];
        }
        unset($fila);
    }

    private function detalleIsr(string $rfc, int $ejercicio, int $mes): array
    {
        $rows = [];
        $docs = [];
        foreach ($this->emitidasDelMes($rfc, $ejercicio, $mes) as $doc) {
            $comp = (array) ($doc->comprobante ?? []);
            if (strtolower($doc['@estadosat'] ?? '') === 'cancelado') continue;

            $categoria = IngresoMapper::obtenerCategoria($comp);
            $tc       = $this->tipoCambio($comp);
            $subtotal = (float) ($comp['@subtotal'] ?? 0) * $tc;
            // La SERIE define Nuevo (ISAN) vs Seminuevo (reclasifica, sin ISAN).
            [$categoria, $isan] = $this->clasificarVehiculo($rfc, $comp, $categoria, $subtotal);
            if (!in_array($categoria, self::CATEGORIAS_ISR, true)) continue;

            $receptor = (array) ($comp['cfdi:receptor'] ?? []);
            $iva      = (float) (($comp['cfdi:impuestos']['@totalimpuestostrasladados']) ?? 0) * $tc;
            $total    = (float) ($comp['@total'] ?? 0) * $tc;

            $rows[] = [
                'categoria'      => $categoria,
                'uuid'           => $this->uuid($doc, $comp),
                'fecha'          => substr($comp['@fecha'] ?? '', 0, 10),
                'serie_folio'    => ($comp['@serie'] ?? '') . '-' . ($comp['@folio'] ?? ''),
                'rfc_receptor'   => $receptor['@rfc'] ?? '',
                'nombre_receptor'=> $receptor['@nombre'] ?? '',
                'subtotal'       => round($subtotal, 2),
                'isan'           => round($isan, 2),
                'iva'            => round($iva, 2),
                'total'          => round($total + $isan, 2),
            ];
            $docs[] = $doc;
        }
        $this->adjuntarReporte($rows, $docs, true);
        return $rows;
    }

    private function detalleCancelaciones(string $rfc, int $ejercicio, int $mes): array
    {
        [$ini, $fin] = $this->rangoMes($ejercicio, $mes);
        $this->usarMongo($rfc);
        $cursor = Emitida::where([
            'comprobante.cfdi:emisor.@rfc' => $rfc,
            '@estadosat'                   => 'Cancelado',
            '@fechadecancelacion'          => ['$gte' => $ini . 'T00:00:00', '$lte' => $fin . 'T23:59:59'],
        ])->select(['comprobante', '@estadosat', '@fechadecancelacion'])->cursor();

        $rows = [];
        $docs = [];
        foreach ($cursor as $doc) {
            $comp     = (array) ($doc->comprobante ?? []);
            $categoria = $this->categoriaVehiculo($rfc, $comp, IngresoMapper::obtenerCategoria($comp));
            if (!in_array($categoria, self::CATEGORIAS_ISR, true)) continue;

            $fechaEm = (string) ($comp['@fecha'] ?? '');
            $anioEm  = (int) substr($fechaEm, 0, 4);
            $mesEm   = (int) substr($fechaEm, 5, 2);
            $bucket  = ($anioEm === $ejercicio && $mesEm === $mes)
                ? 'Mismo periodo'
                : ($anioEm < $ejercicio ? 'Ejercicio anterior' : 'Periodo anterior');

            $receptor = (array) ($comp['cfdi:receptor'] ?? []);
            $tc       = $this->tipoCambio($comp);
            $rows[] = [
                'categoria'        => $categoria,
                'origen'           => $bucket,
                'uuid'             => $this->uuid($doc, $comp),
                'fecha_emision'    => substr($fechaEm, 0, 10),
                'fecha_cancelacion'=> substr((string) ($doc['@fechadecancelacion'] ?? ''), 0, 10),
                'serie_folio'      => ($comp['@serie'] ?? '') . '-' . ($comp['@folio'] ?? ''),
                'rfc_receptor'     => $receptor['@rfc'] ?? '',
                'nombre_receptor'  => $receptor['@nombre'] ?? '',
                'subtotal'         => round((float) ($comp['@subtotal'] ?? 0) * $tc, 2),
                'iva'              => round((float) (($comp['cfdi:impuestos']['@totalimpuestostrasladados']) ?? 0) * $tc, 2),
                'total'            => round((float) ($comp['@total'] ?? 0) * $tc, 2),
            ];
            $docs[] = $doc;
        }
        $this->adjuntarReporte($rows, $docs, true);
        return $rows;
    }

    /** Detalle de una cédula de flujo IVA (emitidas=trasladado / recibidas=acreditable). */
    private function detalleFlujo(string $rfc, int $ejercicio, int $mes, string $modelo, string $campoRfc, bool $emitidas): array
    {
        $this->precargarFacturasRelacionadas($rfc, $ejercicio, $mes, $modelo, $campoRfc);

        $rows  = [];
        $docs  = [];
        $iter  = $emitidas ? $this->emitidasDelMes($rfc, $ejercicio, $mes) : $this->recibidasDelMes($rfc, $ejercicio, $mes);
        foreach ($iter as $doc) {
            $comp = (array) ($doc->comprobante ?? []);
            if (strtolower($doc['@estadosat'] ?? '') === 'cancelado') continue;

            $categoria = IngresoMapper::obtenerCategoria($comp);
            $tipo      = strtoupper($comp['@tipodecomprobante'] ?? '');
            $metodo    = strtoupper($comp['@metodopago'] ?? '');

            $renglon = null;
            if ($tipo === 'I' && $categoria === 'Factura PUE')                      $renglon = 'Factura PUE';
            elseif ($tipo === 'I' && $categoria === 'Anticipo' && $metodo === 'PUE') $renglon = 'Anticipos PUE';
            elseif ($categoria === 'Notas de Credito')                              $renglon = $this->metodoFacturaRelacionada($comp, $modelo) === 'PUE' ? 'Notas de crédito' : 'Notas de crédito (contra Fact. PPD)';
            elseif ($categoria === 'Aplicacion de Anticipo')                        $renglon = $this->metodoFacturaRelacionada($comp, $modelo) === 'PUE' ? 'Aplicación de Anticipo PUE' : 'Aplicación de Anticipo PPD';
            if ($renglon === null) continue;

            [$base16, $iva16] = $this->baseEIva16($comp);
            $retIsr = $this->retIsr($comp);
            $rows[] = $this->filaFlujo($renglon, $this->uuid($doc, $comp), substr($comp['@fecha'] ?? '', 0, 10), $comp, $base16, $iva16, $retIsr);
            $docs[] = $doc;
        }

        $pagos = [];   // [indice de fila => ['doc' => REP, 'nodo' => nodo <pago>]]

        foreach ($this->complementosDetalle($rfc, $ejercicio, $mes, $modelo, $campoRfc) as $p) {
            $pagos[count($rows)] = ['doc' => $p['doc'], 'nodo' => $p['nodo'] ?? null];
            $rows[] = [
                'renglon'      => 'Complemento de Pagos',
                'uuid'         => $p['uuid'],
                'fecha'        => $p['fecha_emision'] ?? '', // emisión del REP
                'fecha_pago'   => $p['fecha'],               // fecha de pago de la factura acumulada
                'serie_folio'  => $p['serie_folio'] ?? '',
                'contraparte'  => $p['contraparte'] ?? '',
                'base'         => round($p['base16'], 2),
                'iva'          => round($p['iva16'], 2),
                'ret_isr'      => round($p['retisr'], 2),
                'total'        => round($p['base16'] + $p['iva16'] - $p['retisr'], 2),
            ];
            $docs[] = $p['doc']; // el REP (complemento) es el documento de esta fila
        }
        $this->adjuntarReporte($rows, $docs, $emitidas);
        $this->adjuntarReportePagos($rows, $pagos, $modelo);
        return $rows;
    }

    /**
     * Adjunta a las filas de Complemento de Pagos su fila COMPLETA del reporte de
     * Complementos de Pago (clave '_rep_pago', mismo orden que
     * ComplementoPagoMapper::headings()). Las demás filas quedan con un arreglo vacío,
     * que el export pinta como celdas en blanco.
     *
     * @param array $pagos [indice de fila => ['doc' => REP, 'nodo' => nodo <pago>]]
     */
    private function adjuntarReportePagos(array &$filas, array $pagos, string $modelo): void
    {
        if (empty($pagos)) return;

        // Documentos relacionados (los que paga cada REP), en lote para no hacer N+1.
        $uuids = [];
        foreach ($pagos as $p) {
            foreach ($this->uuidsDoctoRelacionado($p['doc'], $p['nodo']) as $u) {
                $uuids[$u] = true;
            }
        }

        $relDocs = [];
        foreach (array_chunk(array_keys($uuids), 500) as $chunk) {
            foreach ($modelo::whereIn('_id', $chunk)
                        ->project(['comprobante.@metodopago' => 1, '@estadosat' => 1,
                                   'comprobante.@tipodecomprobante' => 1,
                                   'comprobante.cfdi:conceptos.cfdi:concepto.@claveprodserv' => 1,
                                   'comprobante.cfdi:conceptos.cfdi:concepto.@descripcion' => 1,
                                   'comprobante.cfdi:cfdirelacionados.@tiporelacion' => 1])
                        ->get() as $rel) {
                $relDocs[strtoupper((string) $rel->_id)] = $rel;
            }
        }

        $num = 1;
        foreach ($filas as $i => &$fila) {
            $fila['_rep_pago'] = isset($pagos[$i])
                ? ComplementoPagoMapper::toRow($pagos[$i]['doc'], $pagos[$i]['nodo'], $relDocs, $num++)
                : [];
        }
        unset($fila);
    }

    /** UUIDs de los documentos relacionados de un REP (de un nodo <pago> o de todos). */
    private function uuidsDoctoRelacionado(object $doc, ?array $pagoNode): array
    {
        $comp = (array) ($doc->comprobante ?? []);
        $ver  = isset($comp['cfdi:complemento']['pago20:pagos']) ? '20' : '10';

        if ($pagoNode !== null) {
            $pagoList = [$pagoNode];
        } else {
            $pNodo    = $comp['cfdi:complemento']["pago{$ver}:pagos"]["pago{$ver}:pago"] ?? [];
            $pagoList = isset($pNodo['@fechapago']) ? [$pNodo] : array_values((array) $pNodo);
        }

        $uuids = [];
        foreach ($pagoList as $p) {
            $drs    = ((array) $p)["pago{$ver}:doctorelacionado"] ?? [];
            $drList = isset($drs['@iddocumento']) ? [$drs] : array_values((array) $drs);
            foreach ($drList as $dr) {
                $u = strtoupper((string) (((array) $dr)['@iddocumento'] ?? ''));
                if ($u !== '') $uuids[] = $u;
            }
        }

        return $uuids;
    }

    private function filaFlujo(string $renglon, string $uuid, string $fecha, array $comp, float $base16, float $iva16, float $retIsr): array
    {
        $emisor   = (array) ($comp['cfdi:emisor'] ?? []);
        $receptor = (array) ($comp['cfdi:receptor'] ?? []);
        return [
            'renglon'     => $renglon,
            'uuid'        => $uuid,
            'fecha'       => $fecha,
            'fecha_pago'  => '', // solo aplica a las filas de Complemento de Pagos
            'serie_folio' => ($comp['@serie'] ?? '') . '-' . ($comp['@folio'] ?? ''),
            'contraparte' => ($receptor['@rfc'] ?? $emisor['@rfc'] ?? ''),
            'base'        => round($base16, 2),
            'iva'         => round($iva16, 2),
            'ret_isr'     => round($retIsr, 2),
            'total'       => round($base16 + $iva16 - $retIsr, 2),
        ];
    }

    private function detalleDeducciones(string $rfc, int $ejercicio, int $mes): array
    {
        [$ini, $fin] = $this->rangoMes($ejercicio, $mes);
        $rows = [];
        $docs = [];

        foreach ($this->recibidasDelMes($rfc, $ejercicio, $mes) as $doc) {
            $comp = (array) ($doc->comprobante ?? []);
            if (strtolower($doc['@estadosat'] ?? '') === 'cancelado') continue;
            if (strtoupper($comp['@tipodecomprobante'] ?? '') !== 'I') continue;
            if (strtoupper($comp['@metodopago'] ?? '') === 'PPD') continue;
            $rows[] = $this->filaDeduccion($doc, $comp, 'PUE', 1.0);
            $docs[] = $doc;
        }

        foreach ($this->recibidasPpdConPagoEnMes($rfc, $ini, $fin) as $doc) {
            $comp = (array) ($doc->comprobante ?? []);
            if (strtolower($doc['@estadosat'] ?? '') === 'cancelado') continue;
            $frac = $this->fraccionPagadaEnMes($doc, $ini, $fin);
            if ($frac <= 0) continue;
            $rows[] = $this->filaDeduccion($doc, $comp, 'PPD', $frac);
            $docs[] = $doc;
        }
        $this->adjuntarReporte($rows, $docs, false);
        return $rows;
    }

    private function filaDeduccion(object $doc, array $comp, string $metodo, float $factor): array
    {
        $emisor   = (array) ($comp['cfdi:emisor'] ?? []);
        $receptor = (array) ($comp['cfdi:receptor'] ?? []);
        $d        = $this->desgloseRecibida($comp);
        return [
            'uso_cfdi'      => $receptor['@usocfdi'] ?? 'S/D',
            'metodo'        => $metodo,
            'factor'        => round($factor, 4),
            'uuid'          => $this->uuid($doc, $comp),
            'fecha'         => substr($comp['@fecha'] ?? '', 0, 10),
            'rfc_emisor'    => $emisor['@rfc'] ?? '',
            'nombre_emisor' => $emisor['@nombre'] ?? '',
            'tasa0'         => round($d['tasa0']   * $factor, 2),
            'exento'        => round($d['exento']  * $factor, 2),
            'base16'        => round($d['base16']  * $factor, 2),
            'iva16'         => round($d['iva16']   * $factor, 2),
            'ret_isr'       => round($d['ret_isr'] * $factor, 2),
            'ret_iva'       => round($d['ret_iva'] * $factor, 2),
            'total'         => round((float) ($comp['@total'] ?? 0) * $this->tipoCambio($comp) * $factor, 2),
        ];
    }

    /**
     * Detalle de la cédula de Retenciones: un renglón por Factura PUE con retención
     * (por fecha de emisión) y uno por cada factura con retención pagada en un
     * Complemento de Pagos del mes (por fecha de pago, prorrateado por ImpPagado),
     * para que el total de la hoja cuadre con ambas columnas de la cédula. El export
     * separa ambos orígenes en dos tablas; los renglones de complemento llevan además
     * la fila del reporte de Complementos de Pago del REP (clave '_rep_pago').
     */
    private function detalleRetenciones(string $rfc, int $ejercicio, int $mes): array
    {
        $rows = [];
        $docs = [];
        foreach ($this->recibidasDelMes($rfc, $ejercicio, $mes) as $doc) {
            $comp = (array) ($doc->comprobante ?? []);
            if (strtolower($doc['@estadosat'] ?? '') === 'cancelado') continue;
            if (strtoupper($comp['@tipodecomprobante'] ?? '') !== 'I') continue;
            if (strtoupper($comp['@metodopago'] ?? '') !== 'PUE') continue;

            $d = $this->desgloseRecibida($comp);
            if ($d['ret_isr'] <= 0 && $d['ret_iva'] <= 0) continue;

            $emisor  = (array) ($comp['cfdi:emisor'] ?? []);
            $regimen = (string) ($emisor['@regimenfiscal'] ?? '');
            $rows[] = [
                'origen'        => 'Factura PUE',
                'regimen'       => $regimen . ' - ' . self::nombreRegimen($regimen),
                'concepto_iva'  => $d['ret_iva'] > 0 ? $this->clasificarConceptoIva($comp) : '',
                'uuid'          => $this->uuid($doc, $comp),
                'fecha'         => substr($comp['@fecha'] ?? '', 0, 10),
                'uuid_rep'      => '',
                'fecha_pago'    => '',
                'rfc_emisor'    => $emisor['@rfc'] ?? '',
                'nombre_emisor' => $emisor['@nombre'] ?? '',
                'base'          => round((float) ($comp['@subtotal'] ?? 0) * $this->tipoCambio($comp), 2),
                'ret_isr'       => round($d['ret_isr'], 2),
                'ret_iva'       => round($d['ret_iva'], 2),
            ];
            $docs[] = $doc;
        }

        // Complemento de Pagos: mismos renglones que suma la cédula (agregarRetencionesComplementos).
        $pagos = []; // [indice de fila => ['doc' => REP, 'nodo' => nodo <pago>]]
        foreach ($this->pagosRetencionComplementos($rfc, $ejercicio, $mes) as $pg) {
            $pagos[count($rows)] = ['doc' => $pg['rep_doc'], 'nodo' => $pg['nodo']];
            $f      = $pg['factura'];
            $frac   = $pg['frac'];
            $doc    = $f['doc'];
            $comp   = (array) ($doc->comprobante ?? []);
            $emisor = (array) ($comp['cfdi:emisor'] ?? []);
            $rows[] = [
                'origen'        => 'Complemento de Pagos',
                'regimen'       => $f['regimen'] . ' - ' . self::nombreRegimen($f['regimen']),
                'concepto_iva'  => $f['ret_iva'] > 0 ? $f['concepto'] : '',
                'uuid'          => $this->uuid($doc, $comp),
                'fecha'         => substr($comp['@fecha'] ?? '', 0, 10),
                'uuid_rep'      => $pg['rep_uuid'],
                'fecha_pago'    => $pg['fecha_pago'],
                'rfc_emisor'    => $emisor['@rfc'] ?? '',
                'nombre_emisor' => $emisor['@nombre'] ?? '',
                'total_factura' => round($f['total'], 2),
                'imp_pagado'    => round($pg['pagado'], 2),
                'factor'        => round($frac, 4),
                'base'          => round($f['base'] * $frac, 2),
                'ret_isr'       => round($f['ret_isr'] * $frac, 2),
                'ret_iva'       => round($f['ret_iva'] * $frac, 2),
            ];
            $docs[] = $doc;
        }

        $this->adjuntarReporte($rows, $docs, false);
        $this->adjuntarReportePagos($rows, $pagos, Recibida::class);
        return $rows;
    }

    /** Como complementosPorFechaPago pero incluye UUID y fecha de pago para el detalle. */
    private function complementosDetalle(string $rfc, int $ejercicio, int $mes, string $modelo, string $campoRfc): iterable
    {
        [$ini, $fin] = $this->rangoMes($ejercicio, $mes);
        $this->usarMongo($rfc);
        $cursor = $this->repsPorFechaPago($modelo, $campoRfc, $rfc, $ini, $fin);

        foreach ($cursor as $doc) {
            $comp = (array) ($doc->comprobante ?? []);
            if (strtolower($doc['@estadosat'] ?? '') === 'cancelado') continue;
            $uuid = $this->uuid($doc, $comp);

            // Serie-folio, contraparte y fecha de emisión del propio complemento (REP).
            $serieFolio   = ($comp['@serie'] ?? '') . '-' . ($comp['@folio'] ?? '');
            $contraparte  = $comp['cfdi:receptor']['@rfc'] ?? $comp['cfdi:emisor']['@rfc'] ?? '';
            $fechaEmision = substr((string) ($comp['@fecha'] ?? ''), 0, 10);

            $ver   = isset($comp['cfdi:complemento']['pago20:pagos']) ? '20' : '10';
            $pNodo = $comp['cfdi:complemento']["pago{$ver}:pagos"]["pago{$ver}:pago"] ?? [];
            $pList = isset($pNodo['@fechapago']) ? [$pNodo] : array_values((array) $pNodo);

            foreach ($pList as $p) {
                $fechaPago = substr((string) ($p['@fechapago'] ?? ''), 0, 10);
                if ($fechaPago < $ini || $fechaPago > $fin) continue;

                $base16 = 0.0; $iva16 = 0.0; $retIsr = 0.0;
                $tras = $p["pago{$ver}:impuestosp"]["pago{$ver}:trasladosp"]["pago{$ver}:trasladop"] ?? [];
                if (!empty($tras)) {
                    $tras = isset($tras['@impuestop']) ? [$tras] : array_values((array) $tras);
                    foreach ($tras as $tr) {
                        if (($tr['@impuestop'] ?? '') !== '002') continue;
                        if ((float) ($tr['@tasaocuotap'] ?? 0) < 0.15) continue;
                        $base16 += (float) ($tr['@basep'] ?? 0);
                        $iva16  += (float) ($tr['@importep'] ?? 0);
                    }
                }
                $ret = $p["pago{$ver}:impuestosp"]["pago{$ver}:retencionesp"]["pago{$ver}:retencionp"] ?? [];
                if (!empty($ret)) {
                    $ret = isset($ret['@impuestop']) ? [$ret] : array_values((array) $ret);
                    foreach ($ret as $rt) {
                        if (($rt['@impuestop'] ?? '') === '001') $retIsr += (float) ($rt['@importep'] ?? 0);
                    }
                }
                $tcp = $this->tipoCambioPago($p); // pago en USD → MXN
                yield [
                    'uuid' => $uuid, 'fecha' => $fechaPago, 'fecha_emision' => $fechaEmision,
                    'serie_folio' => $serieFolio, 'contraparte' => $contraparte,
                    'base16' => $base16 * $tcp, 'iva16' => $iva16 * $tcp, 'retisr' => $retIsr * $tcp,
                    'doc'  => $doc,        // el REP, para adjuntar su fila del reporte en el detalle
                    'nodo' => (array) $p,  // el nodo <pago> de esta fila, para las columnas del reporte de pagos
                ];
            }
        }
    }

    /** UUID del CFDI (del TFD o del _id). */
    private function uuid(object $doc, array $comp): string
    {
        $tfd = (array) ($comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? []);
        return strtoupper((string) ($tfd['@uuid'] ?? $doc->_id ?? ''));
    }

    // -----------------------------------------------------------------------
    // HELPERS
    // -----------------------------------------------------------------------

    /**
     * Factor para expresar los importes de un comprobante en MXN. Los CFDI en
     * moneda extranjera (p. ej. USD de importaciones) guardan sus importes en su
     * propia moneda; hay que multiplicarlos por @tipocambio. Para MXN es 1.
     */
    private function tipoCambio(array $comp): float
    {
        $moneda = strtoupper((string) ($comp['@moneda'] ?? 'MXN'));
        if ($moneda === '' || $moneda === 'MXN' || $moneda === 'XXX') {
            return 1.0;
        }
        $tc = (float) ($comp['@tipocambio'] ?? 1);
        return $tc > 0 ? $tc : 1.0;
    }

    /** Igual que tipoCambio() pero para un nodo de pago del complemento (@monedap / @tipocambiop). */
    private function tipoCambioPago(array $pago): float
    {
        $moneda = strtoupper((string) ($pago['@monedap'] ?? 'MXN'));
        if ($moneda === '' || $moneda === 'MXN' || $moneda === 'XXX') {
            return 1.0;
        }
        $tc = (float) ($pago['@tipocambiop'] ?? 1);
        return $tc > 0 ? $tc : 1.0;
    }

    /** Base gravable e IVA a la tasa 16% de un comprobante I/E. */
    private function baseEIva16(array $comp): array
    {
        $traslados = $comp['cfdi:impuestos']['cfdi:traslados']['cfdi:traslado'] ?? [];
        if (empty($traslados)) return [0.0, 0.0];
        $traslados = isset($traslados['@impuesto']) ? [$traslados] : array_values((array) $traslados);

        $base = 0.0; $iva = 0.0;
        foreach ($traslados as $tr) {
            if (($tr['@impuesto'] ?? '') !== '002') continue;
            if ((float) ($tr['@tasaocuota'] ?? 0) < 0.15) continue;
            $base += (float) ($tr['@base'] ?? 0);
            $iva  += (float) ($tr['@importe'] ?? 0);
        }
        $tc = $this->tipoCambio($comp);
        return [$base * $tc, $iva * $tc];
    }

    /** Retención de ISR (impuesto 001) de un comprobante I/E. */
    private function retIsr(array $comp): float
    {
        $rets = $comp['cfdi:impuestos']['cfdi:retenciones']['cfdi:retencion'] ?? [];
        if (empty($rets)) return 0.0;
        $rets = isset($rets['@impuesto']) ? [$rets] : array_values((array) $rets);

        $isr = 0.0;
        foreach ($rets as $ret) {
            if (($ret['@impuesto'] ?? '') === '001') $isr += (float) ($ret['@importe'] ?? 0);
        }
        return $isr * $this->tipoCambio($comp);
    }

    /** Retención de IVA (impuesto 002) de un comprobante I/E. */
    private function retIva(array $comp): float
    {
        $rets = $comp['cfdi:impuestos']['cfdi:retenciones']['cfdi:retencion'] ?? [];
        if (empty($rets)) return 0.0;
        $rets = isset($rets['@impuesto']) ? [$rets] : array_values((array) $rets);

        $iva = 0.0;
        foreach ($rets as $ret) {
            if (($ret['@impuesto'] ?? '') === '002') $iva += (float) ($ret['@importe'] ?? 0);
        }
        return $iva * $this->tipoCambio($comp);
    }

    /** Desglose de una recibida por tasa de IVA y retenciones. */
    private function desgloseRecibida(array $comp): array
    {
        $out = ['tasa0' => 0.0, 'exento' => 0.0, 'base16' => 0.0, 'iva16' => 0.0, 'ret_isr' => 0.0, 'ret_iva' => 0.0];
        $impuestos = (array) ($comp['cfdi:impuestos'] ?? []);

        $traslados = $impuestos['cfdi:traslados']['cfdi:traslado'] ?? [];
        if (!empty($traslados)) {
            $traslados = isset($traslados['@impuesto']) ? [$traslados] : array_values((array) $traslados);
            foreach ($traslados as $tr) {
                if (($tr['@impuesto'] ?? '') !== '002') continue;
                $base = (float) ($tr['@base'] ?? 0);
                $tasa = (float) ($tr['@tasaocuota'] ?? 0);
                $factor = strtolower($tr['@tipofactor'] ?? 'tasa');
                if ($factor === 'exento') {
                    $out['exento'] += $base;
                } elseif ($tasa >= 0.15) {
                    $out['base16'] += $base;
                    $out['iva16']  += (float) ($tr['@importe'] ?? 0);
                } else {
                    $out['tasa0'] += $base;
                }
            }
        }

        $rets = $impuestos['cfdi:retenciones']['cfdi:retencion'] ?? [];
        if (!empty($rets)) {
            $rets = isset($rets['@impuesto']) ? [$rets] : array_values((array) $rets);
            foreach ($rets as $ret) {
                $imp = (float) ($ret['@importe'] ?? 0);
                if (($ret['@impuesto'] ?? '') === '001') $out['ret_isr'] += $imp;
                if (($ret['@impuesto'] ?? '') === '002') $out['ret_iva'] += $imp;
            }
        }

        // Todo el desglose a MXN (CFDI en USD × tipo de cambio).
        $tc = $this->tipoCambio($comp);
        if ($tc !== 1.0) {
            foreach ($out as $k => $v) $out[$k] = $v * $tc;
        }
        return $out;
    }

    /** Clasifica el concepto para la retención de IVA (heurística por clave/descripción). */
    private function clasificarConceptoIva(array $comp): string
    {
        $conceptos = $comp['cfdi:conceptos']['cfdi:concepto'] ?? [];
        $conceptos = isset($conceptos['@descripcion']) ? [$conceptos] : array_values((array) $conceptos);
        $desc = '';
        foreach ($conceptos as $c) { $desc .= ' ' . strtoupper($c['@descripcion'] ?? ''); }

        if (str_contains($desc, 'ARREND') || str_contains($desc, 'RENTA'))       return 'Arrendamiento';
        if (str_contains($desc, 'FLETE') || str_contains($desc, 'TRANSPORTE') || str_contains($desc, 'AUTOTRANSPORTE')) return 'Fletes';
        if (str_contains($desc, 'HONORARIO') || str_contains($desc, 'PROFESIONAL') || str_contains($desc, 'SERVICIO')) return 'Serv Profesionales/Honorarios';
        return 'Otros';
    }

    /**
     * Cursor de complementos de pago (REP) del RFC cuya @fechapago cae en [$ini, $fin],
     * sin importar cuándo se timbró el REP (cubre complementos emitidos con retraso).
     * Consulta por @fechapago —indexada (cpp_rfc_tipo_fpago20/10)— en Pagos 2.0 y 1.0;
     * el filtro fino por nodo de pago lo hace cada llamador.
     */
    private function repsPorFechaPago(string $modelo, string $campoRfc, string $rfc, string $ini, string $fin): iterable
    {
        $rutas = [
            'comprobante.cfdi:complemento.pago20:pagos.pago20:pago.@fechapago',
            'comprobante.cfdi:complemento.pago10:pagos.pago10:pago.@fechapago',
        ];

        return $modelo::where("comprobante.$campoRfc", $rfc)
            ->where('comprobante.@tipodecomprobante', 'P')
            ->where(function ($q) use ($rutas, $ini, $fin) {
                foreach ($rutas as $i => $ruta) {
                    $metodo = $i === 0 ? 'where' : 'orWhere';
                    $q->{$metodo}(function ($sub) use ($ruta, $ini, $fin) {
                        $sub->where($ruta, '>=', $ini . 'T00:00:00')
                            ->where($ruta, '<=', $fin . 'T23:59:59');
                    });
                }
            })
            ->select(['comprobante', '@estadosat'])
            ->cursor();
    }

    /** Complementos de pago cuya fecha de pago cae en el mes; devuelve base/IVA 16% trasladados. */
    private function complementosPorFechaPago(string $rfc, int $ejercicio, int $mes, string $modelo, string $campoRfc): iterable
    {
        [$ini, $fin] = $this->rangoMes($ejercicio, $mes);
        $this->usarMongo($rfc);

        $cursor = $this->repsPorFechaPago($modelo, $campoRfc, $rfc, $ini, $fin);

        foreach ($cursor as $doc) {
            $comp = (array) ($doc->comprobante ?? []);
            if (strtolower($doc['@estadosat'] ?? '') === 'cancelado') continue;

            $ver   = isset($comp['cfdi:complemento']['pago20:pagos']) ? '20' : '10';
            $pNodo = $comp['cfdi:complemento']["pago{$ver}:pagos"]["pago{$ver}:pago"] ?? [];
            $pList = isset($pNodo['@fechapago']) ? [$pNodo] : array_values((array) $pNodo);

            foreach ($pList as $p) {
                $fechaPago = substr((string) ($p['@fechapago'] ?? ''), 0, 10);
                if ($fechaPago < $ini || $fechaPago > $fin) continue;

                $base16 = 0.0; $iva16 = 0.0; $retIsr = 0.0;
                $impuestosP = $p["pago{$ver}:impuestosp"]["pago{$ver}:trasladosp"]["pago{$ver}:trasladop"] ?? [];
                if (!empty($impuestosP)) {
                    $impuestosP = isset($impuestosP['@impuestop']) ? [$impuestosP] : array_values((array) $impuestosP);
                    foreach ($impuestosP as $tr) {
                        if (($tr['@impuestop'] ?? '') !== '002') continue;
                        if ((float) ($tr['@tasaocuotap'] ?? 0) < 0.15) continue;
                        $base16 += (float) ($tr['@basep'] ?? 0);
                        $iva16  += (float) ($tr['@importep'] ?? 0);
                    }
                }
                $retNodo = $p["pago{$ver}:impuestosp"]["pago{$ver}:retencionesp"]["pago{$ver}:retencionp"] ?? [];
                if (!empty($retNodo)) {
                    $retNodo = isset($retNodo['@impuestop']) ? [$retNodo] : array_values((array) $retNodo);
                    foreach ($retNodo as $rt) {
                        if (($rt['@impuestop'] ?? '') === '001') $retIsr += (float) ($rt['@importep'] ?? 0);
                    }
                }
                $tcp = $this->tipoCambioPago($p); // pago en USD → MXN
                yield ['base16' => $base16 * $tcp, 'iva16' => $iva16 * $tcp, 'retisr' => $retIsr * $tcp];
            }
        }
    }

    /** VIN del complemento de venta de vehículos (mismo criterio que EmitidaMapper). */
    private function extraerVin(array $comp): string
    {
        $conceptos = $comp['cfdi:conceptos']['cfdi:concepto'] ?? [];
        if (isset($conceptos['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos']['@niv'])) {
            return (string) $conceptos['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos']['@niv'];
        }
        if (isset($conceptos['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos'][0]['@niv'])) {
            return (string) $conceptos['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos'][0]['@niv'];
        }
        if (is_array($conceptos) && !isset($conceptos['@descripcion'])) {
            foreach ($conceptos as $c) {
                if (isset($c['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos']['@niv'])) {
                    return (string) $c['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos']['@niv'];
                }
            }
        }
        return '';
    }

    /** Clave vehicular del complemento de venta de vehículos (mismo criterio que EmitidaMapper). */
    private function extraerClaveVehicular(array $comp): string
    {
        $conceptos = $comp['cfdi:conceptos']['cfdi:concepto'] ?? [];
        if (isset($conceptos['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos']['@clavevehicular'])) {
            return (string) $conceptos['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos']['@clavevehicular'];
        }
        if (isset($conceptos['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos'][0]['@clavevehicular'])) {
            return (string) $conceptos['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos'][0]['@clavevehicular'];
        }
        if (is_array($conceptos) && !isset($conceptos['@descripcion'])) {
            foreach ($conceptos as $c) {
                if (isset($c['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos']['@clavevehicular'])) {
                    return (string) $c['cfdi:complementoconcepto']['ventavehiculos:ventavehiculos']['@clavevehicular'];
                }
            }
        }
        return '';
    }

    /**
     * ISAN embebido en el subtotal de una factura de vehículo, calculado desde la
     * tarifa del año (tabla isan_tarifas) vía IsanTarifaService. Fallback cuando el
     * ERP (IsanRepository) no aporta el importe.
     */
    private function isanDesdeTarifa(array $comp, float $subtotal): float
    {
        $anio = (int) substr((string) ($comp['@fecha'] ?? ''), 0, 4);
        if ($anio <= 0) {
            return 0.0;
        }
        return $this->isanTarifa->obtenerIsan($subtotal, $anio, $this->extraerClaveVehicular($comp));
    }

    /**
     * Clasifica una factura de vehículo y devuelve [categoría, ISAN]:
     *  - Unidad nueva (que quedó como Factura PUE/PPD) → ISAN: el importe del ERP
     *    con ISAN_FUENTE=erp, o el de la tarifa del ejercicio (exento si es
     *    híbrido/eléctrico o si la serie es de Intercambios).
     *  - Unidad seminueva → se reclasifica a "Factura Seminuevos PUE/PPD", ISAN 0.
     *  - Factura tipo I sin complemento de venta de vehículos → tal cual, sin ISAN.
     *
     * @return array{0:string,1:float} [categoria, isan]
     */
    private function clasificarVehiculo(string $rfc, array $comp, string $categoria, float $subtotal): array
    {
        $categoria = $this->categoriaVehiculo($rfc, $comp, $categoria);

        // Solo la venta de vehículo con serie Nuevos (que quedó como Factura PUE/PPD)
        // paga ISAN; Seminuevos y no-vehículos ya vienen resueltos con ISAN 0.
        if (!in_array($categoria, ['Factura PUE', 'Factura PPD'], true) || !$this->esVentaVehiculo($comp)) {
            return [$categoria, 0.0];
        }

        // Fuente ERP (ISAN_FUENTE=erp): el importe de CFDIUnidades es el bueno y se
        // toma tal cual —ya viene en 0 cuando la unidad no causa ISAN—, sin
        // recalcular por tarifa ni volver a evaluar la exención por propulsión.
        if ($info = $this->isanErp($rfc, $comp)) {
            return [$categoria, (float) $info['isan']];
        }

        // Intercambios (unidades nuevas a otras agencias): se queda como Factura
        // PUE/PPD pero NO paga ISAN.
        if (!$this->serieEsNuevos($rfc, $comp)) {
            return [$categoria, 0.0];
        }

        // Exención por propulsión (híbridos/eléctricos). Se resuelve la propulsión
        // primero por la DESCRIPCIÓN del concepto del CFDI (lo que realmente se
        // vendió; la agencia suele anotar "MHEV", "Híbrido", "Eléctrico"…) y, si ahí
        // no se detecta, por el CATÁLOGO de la clave. Luego se consulta la regla
        // fiscal del ejercicio (reglas_isan). Si está exenta → ISAN 0.
        $anio = (int) substr((string) ($comp['@fecha'] ?? ''), 0, 4);
        $prop = $this->propulsionPorDescripcion($this->descripcionesConcepto($comp))
            ?? $this->propulsionDeClave($this->extraerClaveVehicular($comp));
        if ($prop !== null && $this->propulsionExentaIsan($anio, $prop)) {
            return [$categoria, 0.0];
        }

        return [$categoria, $this->isanDesdeTarifa($comp, $subtotal)];
    }

    /**
     * Renglón del ERP (tabla CFDIUnidades del MSSQL de la agencia) que
     * corresponde a este CFDI, cruzado por serie+folio. Devuelve null cuando la
     * fuente ERP está apagada (ISAN_FUENTE=tarifa), no está disponible, o el
     * CFDI no cruza; en esos casos la determinación cae al cálculo por tarifa y
     * al catálogo de series.
     *
     * @return array{isan:float,tipo_venta:string}|null
     */
    private function isanErp(string $rfc, array $comp): ?array
    {
        return $this->isan->buscarPorFactura(
            $rfc,
            $this->extraerVin($comp),
            (string) ($comp['@serie'] ?? ''),
            (string) ($comp['@folio'] ?? '')
        );
    }

    /**
     * Reclasifica la categoría de una factura de vehículo a "Factura Seminuevos
     * PUE/PPD" cuando tiene complemento de venta de vehículos y NO es una unidad
     * nueva. Las demás categorías (o facturas sin vehículo) pasan iguales.
     * Regla común a Ingresos ISR y a Cancelaciones.
     *
     * Quién decide "nueva vs seminueva": con ISAN_FUENTE=erp manda la columna
     * Tipo de CFDIUnidades; si el CFDI no cruza con el ERP (o la fuente es
     * 'tarifa') decide el catálogo local de series.
     */
    private function categoriaVehiculo(string $rfc, array $comp, string $categoria): string
    {
        if (!in_array($categoria, ['Factura PUE', 'Factura PPD'], true)) {
            return $categoria;
        }
        if (!$this->esVentaVehiculo($comp)) {
            return $categoria; // factura tipo I sin vehículo (refacciones/otros)
        }

        if ($info = $this->isanErp($rfc, $comp)) {
            return $info['tipo_venta'] === 'seminuevo' ? $this->categoriaSeminuevos($categoria) : $categoria;
        }

        // Nuevos (paga ISAN) e Intercambios (unidades nuevas a otra agencia, sin
        // ISAN) se quedan como Factura PUE/PPD; NO cuentan como Seminuevos.
        if ($this->serieEsNuevos($rfc, $comp) || $this->serieEsIntercambio($rfc, $comp)) {
            return $categoria;
        }
        return $this->categoriaSeminuevos($categoria);
    }

    /** "Factura PUE|PPD" → su renglón equivalente de seminuevos. */
    private function categoriaSeminuevos(string $categoria): string
    {
        return $categoria === 'Factura PPD' ? 'Factura Seminuevos PPD' : 'Factura Seminuevos PUE';
    }

    /** ¿La factura trae complemento de venta de vehículos (NIV o clave vehicular)? */
    private function esVentaVehiculo(array $comp): bool
    {
        return $this->extraerVin($comp) !== '' || $this->extraerClaveVehicular($comp) !== '';
    }

    /** ¿La serie de la factura está catalogada como tipo Nuevos (aplica ISAN)? */
    private function serieEsNuevos(string $rfc, array $comp): bool
    {
        $serie = trim((string) ($comp['@serie'] ?? ''));
        if ($serie === '') {
            return false;
        }
        $tipo = $this->mapaSeries($rfc)[$serie] ?? null;
        return $tipo !== null && !empty($tipo['aplica_isan']);
    }

    /** ¿La serie de la factura es del tipo "Intercambios" (nuevo a otra agencia, sin ISAN)? */
    private function serieEsIntercambio(string $rfc, array $comp): bool
    {
        $serie = trim((string) ($comp['@serie'] ?? ''));
        if ($serie === '') {
            return false;
        }
        $tipo = $this->mapaSeries($rfc)[$serie] ?? null;
        return $tipo !== null && !empty($tipo['es_intercambio']);
    }

    /** Descripciones de los conceptos del CFDI (una o varias), concatenadas. */
    private function descripcionesConcepto(array $comp): string
    {
        $con = $comp['cfdi:conceptos']['cfdi:concepto'] ?? [];
        $descs = [];
        if (isset($con['@descripcion'])) {
            $descs[] = (string) $con['@descripcion'];               // un solo concepto
        } elseif (is_array($con)) {
            foreach ($con as $c) {
                if (is_array($c) && isset($c['@descripcion'])) $descs[] = (string) $c['@descripcion'];
            }
        }
        return implode(' ', $descs);
    }

    /**
     * Detecta propulsión híbrida/eléctrica en un texto (descripción del CFDI).
     * Solo regresa HEV/PHEV/EV/FCEV (lo relevante para la exención) o null; no
     * distingue gasolina/diésel. Misma prioridad que el catálogo.
     */
    private function propulsionPorDescripcion(string $desc): ?string
    {
        $u = mb_strtoupper($desc, 'UTF-8');
        if (preg_match('/\b(FUEL\s*CELL|HYDROGEN|HIDR[OÓ]GENO)\b/u', $u)) return 'FCEV';
        if (preg_match('/\b(PHEV|PLUG[\s-]?IN|ENCHUFABLE)\b/u', $u)) return 'PHEV';
        if (preg_match('/\b(HEV|MHEV|HYBRID|H[IÍ]BRIDO|MILD[\s-]?HYBRID|MICRO[\s-]?HYBRID)\b/u', $u)) return 'HEV';
        // EV: primero se quitan los ACCESORIOS eléctricos (equipo/espejos/vidrios…
        // eléctricos) para no confundirlos con propulsión; luego se busca la señal.
        $uc = preg_replace('/\b(EQUIPO|ESPEJOS?|DIRECCI[OÓ]N|SERVODIRECCI[OÓ]N|ASIENTOS?|VENTANAS?|VIDRIOS?|CRISTALES?|CERRADURAS?|QUEMACOCOS|CAJUELA|PORT[OÓ]N|BOMBA|VENTILADOR|FRENOS?|ANTENA|ELEVAVIDRIOS?)\s+EL[EÉ]CTRIC[OA]S?\b/u', ' ', $u);
        if (preg_match('/\bBEV\b|\bEV\b|\bKWH\b|MOTOR\s+EL[EÉ]CTRIC|TRACCI[OÓ]N\s+EL[EÉ]CTRIC|E-POWER|E-TRON|E-REV|EL[EÉ]CTRIC[OA]|ELECTRIC/u', $uc)) return 'EV';
        return null;
    }

    /** Tipo de propulsión de un vehículo por su clave (catálogo SAT), o null si no está. */
    private function propulsionDeClave(string $clave): ?string
    {
        $clave = trim($clave);
        if ($clave === '') {
            return null;
        }
        if (!array_key_exists($clave, $this->propulsionCache)) {
            $this->propulsionCache[$clave] = ClaveVehicular::where('clave_vehicular', $clave)->value('tipo_propulsion');
        }
        return $this->propulsionCache[$clave];
    }

    /** ¿La propulsión está exenta de ISAN ese ejercicio? (reglas_isan, aplica_isan=false). */
    private function propulsionExentaIsan(int $anio, string $prop): bool
    {
        $k = $anio . '|' . $prop;
        if (!array_key_exists($k, $this->reglaIsanCache)) {
            $this->reglaIsanCache[$k] = ReglaIsan::where('ejercicio', $anio)
                ->where('tipo_propulsion', $prop)
                ->where('aplica_isan', false)
                ->exists();
        }
        return $this->reglaIsanCache[$k];
    }

    /**
     * Mapa serie → tipo para las series de las sucursales de la empresa con ese
     * RFC. Un solo query por RFC, cacheado por corrida.
     *
     * @return array<string,array{aplica_isan:bool,es_seminuevo:bool}>
     */
    private function mapaSeries(string $rfc): array
    {
        if (!array_key_exists($rfc, $this->mapaSeriesCache)) {
            $rows = Serie::query()
                ->join('sucursales', 'series.sucursal_id', '=', 'sucursales.id')
                ->join('empresas', 'sucursales.empresa_id', '=', 'empresas.id')
                ->join('serie_tipos', 'series.serie_tipo_id', '=', 'serie_tipos.id')
                ->where('empresas.rfc', $rfc)
                ->get(['series.serie', 'serie_tipos.aplica_isan', 'serie_tipos.es_seminuevo', 'serie_tipos.es_intercambio']);

            $map = [];
            foreach ($rows as $r) {
                $map[trim((string) $r->serie)] = [
                    'aplica_isan'    => (bool) $r->aplica_isan,
                    'es_seminuevo'   => (bool) $r->es_seminuevo,
                    'es_intercambio' => (bool) $r->es_intercambio,
                ];
            }
            $this->mapaSeriesCache[$rfc] = $map;
        }

        return $this->mapaSeriesCache[$rfc];
    }

    // -----------------------------------------------------------------------
    // FACTURA RELACIONADA — método de la factura a la que se aplica una nota de
    // crédito o una aplicación de anticipo (para restar solo lo contra PUE).
    // -----------------------------------------------------------------------

    /** Cache "{modelo}|{uuid}" => 'PUE'|'PPD'|null del método de la factura relacionada. */
    private array $metodoRelCache = [];

    /** Meses ya precargados: "{modelo}|{rfc}|{ejercicio}|{mes}" => true. */
    private array $relPrecargado = [];

    /**
     * Precarga en una sola consulta el método de todas las facturas relacionadas
     * por las notas de crédito / aplicaciones de anticipo (tipo E) del mes, para
     * evitar el N+1 (una consulta por documento). Llena $metodoRelCache.
     */
    private function precargarFacturasRelacionadas(string $rfc, int $ejercicio, int $mes, string $modelo, string $campoRfc): void
    {
        $flag = "$modelo|$rfc|$ejercicio|$mes";
        if (isset($this->relPrecargado[$flag])) return;
        $this->relPrecargado[$flag] = true;

        [$ini, $fin] = $this->rangoMes($ejercicio, $mes);
        $this->usarMongo($rfc);

        // UUIDs relacionados de las notas de crédito / aplicaciones (tipo E) del mes.
        $uuids = [];
        $cursor = $modelo::where("comprobante.$campoRfc", $rfc)
            ->where('comprobante.@tipodecomprobante', 'E')
            ->where('comprobante.@fecha', ['$gte' => $ini . 'T00:00:00', '$lte' => $fin . 'T23:59:59'])
            ->project(['comprobante.cfdi:cfdirelacionados' => 1])
            ->cursor();
        foreach ($cursor as $doc) {
            foreach ($this->uuidsRelacionados((array) ($doc->comprobante ?? [])) as $u) {
                $uuids[$u] = true;
            }
        }
        $uuids = array_keys($uuids);
        if (empty($uuids)) return;

        // Carga por lotes (por _id = UUID) solo los campos necesarios y llena el cache.
        foreach (array_chunk($uuids, 500) as $chunk) {
            $docs = $modelo::whereIn('_id', $chunk)
                ->project([
                    'comprobante.@tipodecomprobante' => 1,
                    'comprobante.@metodopago' => 1,
                    'comprobante.cfdi:conceptos.cfdi:concepto.@claveprodserv' => 1,
                    'comprobante.cfdi:conceptos.cfdi:concepto.@descripcion' => 1,
                ])->get();
            foreach ($docs as $doc) {
                $id = strtoupper((string) $doc->_id);
                $this->metodoRelCache["$modelo|$id"] = $this->clasificarMetodoFactura((array) ($doc->comprobante ?? []));
            }
            // Las que no existan en la colección quedan como null (no reintentar).
            foreach ($chunk as $u) {
                $this->metodoRelCache["$modelo|$u"] ??= null;
            }
        }
    }

    /** Método ('PUE'|'PPD') de la Factura relacionada, buscándola por UUID en la
     *  colección indicada; null si no la localiza o el CFDI no es una factura. */
    private function metodoFacturaRelacionada(array $comp, string $modelo): ?string
    {
        foreach ($this->uuidsRelacionados($comp) as $uuid) {
            $clave = $modelo . '|' . $uuid;
            if (!array_key_exists($clave, $this->metodoRelCache)) {
                $this->metodoRelCache[$clave] = $this->buscarMetodoFactura($uuid, $modelo);
            }
            if ($this->metodoRelCache[$clave] !== null) {
                return $this->metodoRelCache[$clave];
            }
        }
        return null;
    }

    /** UUIDs de cfdi:cfdirelacionados (soporta grupo único o arreglo de grupos). */
    private function uuidsRelacionados(array $comp): array
    {
        $rel    = $comp['cfdi:cfdirelacionados'] ?? [];
        $grupos = isset($rel['@tiporelacion']) ? [$rel] : array_values((array) $rel);

        $uuids = [];
        foreach ($grupos as $g) {
            $rd = $g['cfdi:cfdirelacionado'] ?? [];
            if (isset($rd['@uuid'])) {
                $uuids[] = strtoupper((string) $rd['@uuid']);
            } else {
                foreach (array_values((array) $rd) as $x) {
                    if (isset($x['@uuid'])) $uuids[] = strtoupper((string) $x['@uuid']);
                }
            }
        }
        return $uuids;
    }

    /** 'PUE'/'PPD' si el UUID corresponde a una Factura en la colección, o null.
     *  Fallback por documento; normalmente el cache ya viene precargado por lotes. */
    private function buscarMetodoFactura(string $uuid, string $modelo): ?string
    {
        // El _id de la colección es el UUID del CFDI (indexado por defecto).
        $doc = $modelo::where('_id', $uuid)
            ->project([
                'comprobante.@tipodecomprobante' => 1,
                'comprobante.@metodopago' => 1,
                'comprobante.cfdi:conceptos.cfdi:concepto.@claveprodserv' => 1,
                'comprobante.cfdi:conceptos.cfdi:concepto.@descripcion' => 1,
            ])->first();
        if (!$doc) return null;

        return $this->clasificarMetodoFactura((array) ($doc->comprobante ?? []));
    }

    /** Clasifica una factura relacionada como PUE/PPD; null si no es factura (p. ej. anticipo). */
    private function clasificarMetodoFactura(array $comp): ?string
    {
        if (strtoupper($comp['@tipodecomprobante'] ?? '') !== 'I') return null;

        $con   = $comp['cfdi:conceptos']['cfdi:concepto'] ?? [];
        $clave = $con['@claveprodserv'] ?? '';
        $desc  = strtoupper($con['@descripcion'] ?? '');
        if ($clave === '84111506' || $desc === 'ANTICIPO DEL BIEN O SERVICIO') {
            return null; // es un anticipo, no una factura
        }
        return strtoupper($comp['@metodopago'] ?? '') === 'PPD' ? 'PPD' : 'PUE';
    }

    private function emitidasDelMes(string $rfc, int $ejercicio, int $mes): iterable
    {
        [$ini, $fin] = $this->rangoMes($ejercicio, $mes);
        $this->usarMongo($rfc);
        return Emitida::where([
            'comprobante.cfdi:emisor.@rfc' => $rfc,
            'comprobante.@fecha'           => ['$gte' => $ini . 'T00:00:00', '$lte' => $fin . 'T23:59:59'],
        ])->select(['comprobante', '@estadosat', '@fechadecancelacion'])->cursor();
    }

    private function recibidasDelMes(string $rfc, int $ejercicio, int $mes): iterable
    {
        [$ini, $fin] = $this->rangoMes($ejercicio, $mes);
        $this->usarMongo($rfc);
        return Recibida::where([
            'comprobante.cfdi:receptor.@rfc' => $rfc,
            'comprobante.@fecha'             => ['$gte' => $ini . 'T00:00:00', '$lte' => $fin . 'T23:59:59'],
        ])->select(['comprobante', '@estadosat', '@fechadecancelacion'])->cursor();
    }

    /** [inicio, fin] del mes en formato Y-m-d. */
    private function rangoMes(int $ejercicio, int $mes): array
    {
        $ini = Carbon::create($ejercicio, $mes, 1)->startOfMonth();
        return [$ini->toDateString(), $ini->copy()->endOfMonth()->toDateString()];
    }

    private function usarMongo(string $rfc): void
    {
        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');
    }
}

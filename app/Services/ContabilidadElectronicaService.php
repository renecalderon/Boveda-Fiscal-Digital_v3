<?php

namespace App\Services;

/**
 * Servicio de validación de Contabilidad Electrónica SAT (Anexo 24).
 *
 * Valida:
 *   - Estructura XML (atributos obligatorios, versión, RFC)
 *   - Integridad contable (SumaDebe=SumaHaber, SaldoFin=SaldoIni±movs)
 *   - Catálogo (jerarquía, duplicados, cuentas solo en balanza, CodAgrup)
 *   - Naturaleza de cuentas (Deudora/Acreedora vs saldo real)
 *   - Variaciones intra-periodo e inter-periodo
 *   - Riesgos fiscales (IVA, ISR, ingresos sin movimiento)
 *   - Continuidad entre periodos (SaldoFin anterior = SaldoIni actual)
 *   - Consistencia histórica (cuentas eliminadas con saldo, cuentas nuevas con SaldoIni)
 */
class ContabilidadElectronicaService
{
    private array $hallazgos   = [];
    private int   $criticos    = 0;
    private int   $medios      = 0;
    private int   $informativos = 0;

    // -------------------------------------------------------------------------
    // PUNTO DE ENTRADA
    // -------------------------------------------------------------------------

    public function analizar(
        string  $xmlCatalogo,
        string  $xmlBalanza,
        ?string $xmlBalanzaAnterior = null
    ): array {
        $this->hallazgos    = [];
        $this->criticos     = 0;
        $this->medios       = 0;
        $this->informativos = 0;

        [$cat, $catError] = $this->parseCatalogo($xmlCatalogo);
        if ($catError) {
            return ['exito' => false, 'error' => 'Catálogo XML inválido: ' . $catError];
        }

        [$bal, $balError] = $this->parseBalanza($xmlBalanza);
        if ($balError) {
            return ['exito' => false, 'error' => 'Balanza XML inválida: ' . $balError];
        }

        $balAnt = null;
        if ($xmlBalanzaAnterior !== null) {
            [$balAnt, $balAntError] = $this->parseBalanza($xmlBalanzaAnterior);
            if ($balAntError) {
                return ['exito' => false, 'error' => 'Balanza anterior XML inválida: ' . $balAntError];
            }
        }

        // Secuencia de validaciones
        $this->validarEstructura($cat, $bal);
        $this->validarSumasBalanza($bal);
        $this->validarMatematicaCuentas($bal, $cat);
        $this->validarCatalogo($cat, $bal);
        $this->validarNaturaleza($cat, $bal);
        $this->validarVariaciones($bal, $cat, $balAnt);
        $this->validarRiesgosFiscales($cat, $bal);

        if ($balAnt !== null) {
            $this->validarContinuidad($bal, $balAnt);
            $this->validarHistorico($cat, $bal, $balAnt);
        }

        usort($this->hallazgos, function ($a, $b) {
            $orden = ['critico' => 0, 'medio' => 1, 'bajo' => 2];
            return ($orden[$a['nivel']] ?? 3) <=> ($orden[$b['nivel']] ?? 3);
        });

        return [
            'exito'          => true,
            'catalogo'       => $cat,
            'balanza'        => $bal,
            'balanzaAnterior'=> $balAnt,
            'hallazgos'      => $this->hallazgos,
            'resumen'        => [
                'totalCatalogo'  => count($cat['cuentas']),
                'totalBalanza'   => count($bal['cuentas']),
                'criticos'       => $this->criticos,
                'medios'         => $this->medios,
                'informativos'   => $this->informativos,
                'total'          => count($this->hallazgos),
            ],
            'estatus' => $this->criticos > 0 ? 'errores'
                       : ($this->medios > 0  ? 'observaciones'
                       : 'correcto'),
        ];
    }

    // -------------------------------------------------------------------------
    // PARSE XML
    // -------------------------------------------------------------------------

    private function parseCatalogo(string $xml): array
    {
        try {
            // Prevenir XXE (PHP ≤7.4 necesita disable explícito; PHP 8+ ya está desactivado)
            if (function_exists('libxml_disable_entity_loader')) {
                @libxml_disable_entity_loader(true);
            }
            libxml_use_internal_errors(true);
            $sxe = simplexml_load_string($xml);
            if ($sxe === false) {
                $errors = libxml_get_errors();
                libxml_clear_errors();
                return [null, 'XML malformado: ' . trim($errors[0]->message ?? 'error desconocido')];
            }

            // Atributos del nodo raíz (sin namespace)
            $attrs = [];
            foreach ($sxe->attributes() as $k => $v) {
                $attrs[$k] = (string)$v;
            }

            // Localizar namespace de ContabilidadE
            $ns = null;
            foreach ($sxe->getNamespaces(true) as $uri) {
                if (str_contains($uri, 'ContabilidadE')) {
                    $ns = $uri;
                    break;
                }
            }

            $cuentas  = [];
            $children = $ns ? $sxe->children($ns) : $sxe->children();
            foreach ($children as $child) {
                $a = [];
                foreach ($child->attributes() as $k => $v) {
                    $a[$k] = (string)$v;
                }
                if (!isset($a['NumCta'])) continue;

                $numCta = $a['NumCta'];
                $cuentas[$numCta] = [
                    'numCta'   => $numCta,
                    'desc'     => $a['Desc']     ?? '',
                    'nivel'    => (int)($a['Nivel']    ?? 1),
                    'natur'    => strtoupper($a['Natur']    ?? ''),
                    'subCtaDe' => $a['SubCtaDe'] ?? '',
                    'codAgrup' => $a['CodAgrup'] ?? '',
                ];
            }

            return [[
                'rfc'       => $attrs['RFC']       ?? '',
                'mes'       => $attrs['Mes']       ?? '',
                'anio'      => $attrs['Anio']      ?? '',
                'tipoEnvio' => $attrs['TipoEnvio'] ?? '',
                'version'   => $attrs['Version']   ?? '',
                'cuentas'   => $cuentas,
            ], null];

        } catch (\Throwable $e) {
            return [null, $e->getMessage()];
        }
    }

    private function parseBalanza(string $xml): array
    {
        try {
            if (function_exists('libxml_disable_entity_loader')) {
                @libxml_disable_entity_loader(true);
            }
            libxml_use_internal_errors(true);
            $sxe = simplexml_load_string($xml);
            if ($sxe === false) {
                $errors = libxml_get_errors();
                libxml_clear_errors();
                return [null, 'XML malformado: ' . trim($errors[0]->message ?? 'error desconocido')];
            }

            $attrs = [];
            foreach ($sxe->attributes() as $k => $v) {
                $attrs[$k] = (string)$v;
            }

            $ns = null;
            foreach ($sxe->getNamespaces(true) as $uri) {
                if (str_contains($uri, 'ContabilidadE')) {
                    $ns = $uri;
                    break;
                }
            }

            $cuentas  = [];
            $children = $ns ? $sxe->children($ns) : $sxe->children();
            foreach ($children as $child) {
                $a = [];
                foreach ($child->attributes() as $k => $v) {
                    $a[$k] = (string)$v;
                }
                if (!isset($a['NumCta'])) continue;

                $numCta = $a['NumCta'];
                $cuentas[$numCta] = [
                    'numCta'   => $numCta,
                    'saldoIni' => (float)($a['SaldoIni'] ?? 0),
                    'debe'     => (float)($a['Debe']     ?? 0),
                    'haber'    => (float)($a['Haber']    ?? 0),
                    'saldoFin' => (float)($a['SaldoFin'] ?? 0),
                ];
            }

            return [[
                'rfc'        => $attrs['RFC']        ?? '',
                'mes'        => $attrs['Mes']        ?? '',
                'anio'       => $attrs['Anio']       ?? '',
                'tipoEnvio'  => $attrs['TipoEnvio']  ?? '',
                'version'    => $attrs['Version']    ?? '',
                'sumaDebe'   => (float)($attrs['SumaDebe']   ?? 0),
                'sumaHaber'  => (float)($attrs['SumaHaber']  ?? 0),
                'saldoIniUd' => (float)($attrs['SaldoIniUd'] ?? 0),
                'saldoFinUd' => (float)($attrs['SaldoFinUd'] ?? 0),
                'cuentas'    => $cuentas,
            ], null];

        } catch (\Throwable $e) {
            return [null, $e->getMessage()];
        }
    }

    // -------------------------------------------------------------------------
    // GRUPO 1: ESTRUCTURA XML
    // -------------------------------------------------------------------------

    private function validarEstructura(array $cat, array $bal): void
    {
        // EXT-001: RFC debe coincidir entre catálogo y balanza
        if (!empty($cat['rfc']) && !empty($bal['rfc'])
            && strtoupper($cat['rfc']) !== strtoupper($bal['rfc'])) {
            $this->agregar(
                'EXT-001', 'critico', 'Estructura', '',
                'El RFC del catálogo (' . $cat['rfc'] . ') no coincide con el RFC de la balanza (' . $bal['rfc'] . ').',
                'Verificar que ambos archivos pertenezcan al mismo contribuyente y periodo.'
            );
        }

        // EXT-002: Versión vigente (1.3 recomendado)
        foreach ([['cat', $cat], ['bal', $bal]] as [$etiqueta, $doc]) {
            $archivo = $etiqueta === 'cat' ? 'catálogo' : 'balanza';
            if (!empty($doc['version']) && $doc['version'] !== '1.3') {
                $this->agregar(
                    'EXT-002', 'medio', 'Estructura', '',
                    ucfirst($archivo) . ' usa versión ' . $doc['version'] . '. La versión vigente requerida por el SAT es 1.3.',
                    'Generar el ' . $archivo . ' con la versión 1.3 del esquema (Anexo 24 vigente).'
                );
            }
        }

        // EXT-003: Atributos obligatorios
        $obligatorios = ['rfc' => 'RFC', 'mes' => 'Mes', 'anio' => 'Anio', 'tipoEnvio' => 'TipoEnvio'];
        foreach ($obligatorios as $campo => $etiquetaSat) {
            if (empty($cat[$campo])) {
                $this->agregar('EXT-003', 'critico', 'Estructura', '',
                    "Atributo obligatorio '$etiquetaSat' ausente en el catálogo de cuentas.",
                    "Incluir el atributo $etiquetaSat en el elemento raíz del catálogo."
                );
            }
            if (empty($bal[$campo])) {
                $this->agregar('EXT-003', 'critico', 'Estructura', '',
                    "Atributo obligatorio '$etiquetaSat' ausente en la balanza de comprobación.",
                    "Incluir el atributo $etiquetaSat en el elemento raíz de la balanza."
                );
            }
        }

        // EXT-004: TipoEnvio válido (N=Normal, C=Complementaria, F=Por solicitud)
        $tiposValidos = ['N', 'C', 'F'];
        foreach ([['catálogo', $cat], ['balanza', $bal]] as [$archivo, $doc]) {
            if (!empty($doc['tipoEnvio']) && !in_array($doc['tipoEnvio'], $tiposValidos)) {
                $this->agregar('EXT-004', 'medio', 'Estructura', '',
                    "TipoEnvio '{$doc['tipoEnvio']}' inválido en el $archivo. Valores permitidos: N (Normal), C (Complementaria), F (Por solicitud del SAT).",
                    "Corregir el atributo TipoEnvio del $archivo."
                );
            }
        }

        // EXT-005: Mes en rango válido (1-13; 13=balanza anual)
        $mes  = (int)($bal['mes']  ?? 0);
        $anio = (int)($bal['anio'] ?? 0);
        if (!empty($bal['mes']) && ($mes < 1 || $mes > 13)) {
            $this->agregar('EXT-005', 'medio', 'Estructura', '',
                "Mes '{$bal['mes']}' fuera de rango. Los valores válidos son 01-12 (mensual) o 13 (balanza anual).",
                'Corregir el atributo Mes de la balanza conforme al Anexo 24.'
            );
        }
        if (!empty($bal['anio']) && ($anio < 2014 || $anio > (int)date('Y') + 1)) {
            $this->agregar('EXT-005', 'bajo', 'Estructura', '',
                "El año '{$bal['anio']}' de la balanza parece inusual.",
                'Verificar que el año corresponda al periodo fiscal a declarar.'
            );
        }

        // EXT-006: Mes/Año del catálogo coherente con la balanza
        if (!empty($cat['mes']) && !empty($bal['mes']) && $cat['mes'] !== $bal['mes']) {
            $this->agregar('EXT-006', 'medio', 'Estructura', '',
                "El mes del catálogo ({$cat['mes']}) no coincide con el mes de la balanza ({$bal['mes']}).",
                'Usar catálogo y balanza del mismo periodo de reporte.'
            );
        }
    }

    // -------------------------------------------------------------------------
    // GRUPO 2: VALIDACIÓN CONTABLE
    // -------------------------------------------------------------------------

    private function validarSumasBalanza(array $bal): void
    {
        $tol = 0.05;

        // CONT-001: SumaDebe = SumaHaber (partida doble)
        if (abs($bal['sumaDebe'] - $bal['sumaHaber']) > $tol) {
            $diferencia = abs($bal['sumaDebe'] - $bal['sumaHaber']);
            $this->agregar('CONT-001', 'critico', 'Contable', '',
                'La suma del Debe (' . number_format($bal['sumaDebe'], 2) . ') ≠ suma del Haber ('
                    . number_format($bal['sumaHaber'], 2) . '). Diferencia: '
                    . number_format($diferencia, 2) . '. La partida doble no está cuadrada.',
                'Revisar todos los asientos del periodo. La igualdad Debe = Haber es un requisito indispensable del SAT.'
            );
        }
    }

    private function validarMatematicaCuentas(array $bal, array $cat): void
    {
        $tol      = 0.05;
        $errores  = 0;
        $limite   = 5;

        foreach ($bal['cuentas'] as $numCta => $cta) {
            $natur = $cat['cuentas'][$numCta]['natur'] ?? 'D';

            // SAT Anexo 24: el SaldoFin se calcula según la naturaleza de la cuenta
            $calculado = $natur === 'A'
                ? $cta['saldoIni'] + $cta['haber'] - $cta['debe']
                : $cta['saldoIni'] + $cta['debe']  - $cta['haber'];

            if (abs($calculado - $cta['saldoFin']) > $tol) {
                $errores++;
                if ($errores <= $limite) {
                    $this->agregar('CONT-002', 'critico', 'Contable', $numCta,
                        "Cuenta $numCta: SaldoFin declarado (" . number_format($cta['saldoFin'], 2)
                            . ') ≠ calculado (' . number_format($calculado, 2)
                            . '). Fórmula (' . ($natur === 'A' ? 'SaldoIni + Haber - Debe' : 'SaldoIni + Debe - Haber')
                            . '). Diferencia: ' . number_format(abs($calculado - $cta['saldoFin']), 2) . '.',
                        'Corregir el SaldoFin de la cuenta o los movimientos Debe/Haber del periodo.'
                    );
                }
            }
        }

        if ($errores > $limite) {
            $this->agregar('CONT-002Z', 'critico', 'Contable', '',
                "$errores cuentas con SaldoFin incorrecto matemáticamente (solo se detallan las primeras $limite).",
                'Revisar el proceso de generación del XML. Posible error sistemático en el cálculo de saldos finales.'
            );
        }
    }

    // -------------------------------------------------------------------------
    // GRUPO 3: CATÁLOGO DE CUENTAS
    // -------------------------------------------------------------------------

    private function validarCatalogo(array $cat, array $bal): void
    {
        $cuentasCat = $cat['cuentas'];
        $cuentasBal = $bal['cuentas'];

        // CAT-001: Cuentas en balanza sin existir en catálogo (crítico)
        $soloEnBal = array_diff_key($cuentasBal, $cuentasCat);
        foreach ($soloEnBal as $numCta => $cta) {
            $this->agregar('CAT-001', 'critico', 'Catálogo', $numCta,
                "Cuenta $numCta existe en la balanza pero NO está en el catálogo de cuentas.",
                "Agregar la cuenta $numCta al catálogo con descripción, nivel, naturaleza y código agrupador SAT."
            );
        }

        // CAT-002: Cuentas sin Código Agrupador SAT
        foreach ($cuentasCat as $numCta => $cta) {
            if (empty($cta['codAgrup'])) {
                $this->agregar('CAT-002', 'medio', 'Catálogo', $numCta,
                    "Cuenta $numCta ({$cta['desc']}) no tiene Código Agrupador SAT (CodAgrup).",
                    "Asignar el código agrupador del Anexo 24 correspondiente. Sin este dato el SAT puede rechazar el archivo."
                );
            }
        }

        // CAT-003: SubCtaDe referencia cuenta inexistente
        foreach ($cuentasCat as $numCta => $cta) {
            if (!empty($cta['subCtaDe']) && !isset($cuentasCat[$cta['subCtaDe']])) {
                $this->agregar('CAT-003', 'critico', 'Catálogo', $numCta,
                    "Cuenta $numCta ({$cta['desc']}) tiene SubCtaDe='{$cta['subCtaDe']}' que no existe en el catálogo.",
                    "Crear la cuenta padre '{$cta['subCtaDe']}' o corregir el atributo SubCtaDe de la cuenta $numCta."
                );
            }
        }

        // CAT-004: Nivel incongruente con la jerarquía (debe ser padre.nivel + 1)
        foreach ($cuentasCat as $numCta => $cta) {
            $padreId = $cta['subCtaDe'];
            if (!empty($padreId) && isset($cuentasCat[$padreId])) {
                $nivelEsperado = $cuentasCat[$padreId]['nivel'] + 1;
                if ($cta['nivel'] !== $nivelEsperado) {
                    $this->agregar('CAT-004', 'medio', 'Catálogo', $numCta,
                        "Cuenta $numCta tiene Nivel {$cta['nivel']} pero su padre '$padreId' tiene Nivel {$cuentasCat[$padreId]['nivel']}. Se esperaba nivel $nivelEsperado.",
                        "Corregir el atributo Nivel de la cuenta $numCta para que sea exactamente el nivel del padre más uno."
                    );
                }
            }
        }

        // CAT-005: Natur inválida (solo D o A)
        foreach ($cuentasCat as $numCta => $cta) {
            if (!in_array($cta['natur'], ['D', 'A'])) {
                $this->agregar('CAT-005', 'critico', 'Catálogo', $numCta,
                    "Cuenta $numCta ({$cta['desc']}) tiene Natur='{$cta['natur']}' inválida. Solo se permiten 'D' (Deudora) y 'A' (Acreedora).",
                    "Corregir el atributo Natur a 'D' o 'A' conforme al Anexo 24."
                );
            }
        }
    }

    // -------------------------------------------------------------------------
    // GRUPO 4: NATURALEZA DE CUENTAS
    // -------------------------------------------------------------------------

    private function validarNaturaleza(array $cat, array $bal): void
    {
        $tol = 0.01;

        foreach ($bal['cuentas'] as $numCta => $cta) {
            $catCta = $cat['cuentas'][$numCta] ?? null;
            if (!$catCta || !in_array($catCta['natur'], ['D', 'A'])) continue;

            $natur     = $catCta['natur'];
            $saldoFin  = $cta['saldoFin'];
            $codAgrup  = $catCta['codAgrup'];
            $codPrefijo = !empty($codAgrup) ? (int)explode('-', $codAgrup)[0] : 0;

            // NAT-001: Saldo contrario a la naturaleza declarada
            if ($natur === 'D' && $saldoFin < -$tol) {
                $this->agregar('NAT-001', 'medio', 'Naturaleza', $numCta,
                    "Cuenta $numCta ({$catCta['desc']}) es Deudora (Natur=D) pero tiene saldo ACREEDOR de "
                        . number_format(abs($saldoFin), 2) . '.',
                    'Verificar los asientos del periodo. Un saldo acreedor en cuenta deudora es atípico y puede indicar error de captura o reclasificación pendiente.'
                );
            }
            if ($natur === 'A' && $saldoFin < -$tol) {
                $this->agregar('NAT-001', 'medio', 'Naturaleza', $numCta,
                    "Cuenta $numCta ({$catCta['desc']}) es Acreedora (Natur=A) pero tiene saldo NEGATIVO de "
                        . number_format($saldoFin, 2) . '.',
                    'Una cuenta acreedora no debería tener saldo negativo. Revisar los asientos o la naturaleza asignada.'
                );
            }

            // NAT-002: Cuenta de activo (CodAgrup 1xx, excl. depreciaciones 180-190) con saldo acreedor
            if ($codPrefijo >= 100 && $codPrefijo < 170 && $saldoFin < -$tol) {
                $this->agregar('NAT-002', 'critico', 'Naturaleza', $numCta,
                    "Cuenta de ACTIVO $numCta ({$catCta['desc']}) tiene saldo ACREEDOR de "
                        . number_format(abs($saldoFin), 2) . '. Las cuentas de activo no deben tener saldo negativo.',
                    'Revisar asientos del periodo. Si es una contra-cuenta (depreciación/amortización), cambiar el CodAgrup a 180-xx o 190-xx.'
                );
            }

            // NAT-003: Cuenta de pasivo (2xx) con saldo deudor (posible sobrepago)
            if ($codPrefijo >= 200 && $codPrefijo < 300 && $natur === 'A' && $saldoFin > $tol) {
                $this->agregar('NAT-003', 'bajo', 'Naturaleza', $numCta,
                    "Cuenta de PASIVO $numCta ({$catCta['desc']}) muestra saldo DEUDOR de "
                        . number_format($saldoFin, 2) . '. Posible anticipo o sobrepago a proveedor.',
                    'Verificar si corresponde a un anticipo a proveedor. Si es así, reclasificar a activo (CodAgrup 107 Otros deudores).'
                );
            }
        }
    }

    // -------------------------------------------------------------------------
    // GRUPO 5: VARIACIONES
    // -------------------------------------------------------------------------

    private function validarVariaciones(array $bal, array $cat, ?array $balAnt): void
    {
        $umbralPct   = 200.0;
        $umbralMonto = 10_000.0;

        foreach ($bal['cuentas'] as $numCta => $cta) {
            $catCta = $cat['cuentas'][$numCta] ?? null;
            $desc   = $catCta ? $catCta['desc'] : $numCta;

            $saldoIni = $cta['saldoIni'];
            $saldoFin = $cta['saldoFin'];

            // VAR-001: Variación significativa SaldoIni → SaldoFin en el mismo periodo
            if (abs($saldoIni) > 0.01) {
                $pct = abs(($saldoFin - $saldoIni) / $saldoIni) * 100;
                if ($pct > $umbralPct && abs($saldoFin - $saldoIni) > $umbralMonto) {
                    $this->agregar('VAR-001', 'bajo', 'Variaciones', $numCta,
                        "Cuenta $numCta ($desc): variación intra-periodo de " . number_format($pct, 1)
                            . "% (SaldoIni: " . number_format($saldoIni, 2) . " → SaldoFin: " . number_format($saldoFin, 2) . ").",
                        'Confirmar que la variación corresponde a operaciones reales del periodo debidamente soportadas.'
                    );
                }
            }

            // VAR-002: Saldo que pasa de significativo a cero (liquidación total)
            if (abs($saldoIni) > 50_000 && abs($saldoFin) < 0.01) {
                $this->agregar('VAR-002', 'bajo', 'Variaciones', $numCta,
                    "Cuenta $numCta ($desc): saldo inicial de " . number_format($saldoIni, 2) . " quedó en CERO al cierre del periodo.",
                    'Verificar que la liquidación total de esta cuenta es correcta y tiene soporte documental (contratos, pagos, etc.).'
                );
            }

            // VAR-003: Variación inter-periodo (vs periodo anterior)
            if ($balAnt !== null) {
                $ctaAnt       = $balAnt['cuentas'][$numCta] ?? null;
                $saldoFinAnt  = $ctaAnt ? $ctaAnt['saldoFin'] : null;

                if ($saldoFinAnt !== null && abs($saldoFinAnt) > 0.01) {
                    $pctPeriodo = abs(($saldoFin - $saldoFinAnt) / $saldoFinAnt) * 100;
                    if ($pctPeriodo > $umbralPct && abs($saldoFin - $saldoFinAnt) > $umbralMonto) {
                        $this->agregar('VAR-003', 'medio', 'Variaciones', $numCta,
                            "Cuenta $numCta ($desc): variación inter-periodo de " . number_format($pctPeriodo, 1)
                                . "% (periodo anterior: " . number_format($saldoFinAnt, 2) . " → actual: " . number_format($saldoFin, 2) . ").",
                            'Analizar si esta variación corresponde a operaciones extraordinarias documentadas. Puede detonar revisión electrónica del SAT.'
                        );
                    }
                }
            }
        }
    }

    // -------------------------------------------------------------------------
    // GRUPO 6: RIESGOS FISCALES
    // -------------------------------------------------------------------------

    private function validarRiesgosFiscales(array $cat, array $bal): void
    {
        $tol         = 0.01;
        $cuentasCat  = $cat['cuentas'];
        $cuentasBal  = $bal['cuentas'];
        $mapaAgrup   = $this->construirMapaAgrup($cuentasCat);

        // RISC-001: IVA Trasladado (205, 206, 207) sin movimiento
        $cuentasIvaT = $this->buscarCuentasPorCodigos(['205', '206', '207'], $mapaAgrup);
        if (!empty($cuentasIvaT)) {
            $movIvaT = array_sum(array_map(
                fn($c) => ($cuentasBal[$c]['debe'] ?? 0) + ($cuentasBal[$c]['haber'] ?? 0),
                $cuentasIvaT
            ));
            if ($movIvaT < $tol) {
                $this->agregar('RISC-001', 'critico', 'Riesgo Fiscal', implode(', ', $cuentasIvaT),
                    'Cuentas de IVA Trasladado (CodAgrup 205/206/207) sin ningún movimiento en el periodo. Si la empresa realizó ventas gravadas, es obligatorio registrar el IVA correspondiente.',
                    'Verificar que el IVA de los CFDIs emitidos esté contabilizado. La omisión puede generar diferencias en DIOT y provocar revisión electrónica.'
                );
            }
        } else {
            $this->agregar('RISC-001', 'critico', 'Riesgo Fiscal', '',
                'No se encontraron cuentas de IVA Trasladado (CodAgrup 205/206/207) en el catálogo.',
                'Incluir cuentas de IVA Trasladado conforme al Anexo 24 (CodAgrup 205, 206 o 207).'
            );
        }

        // RISC-002: IVA Acreditable (108, 109) sin movimiento
        $cuentasIvaA = $this->buscarCuentasPorCodigos(['108', '109'], $mapaAgrup);
        if (!empty($cuentasIvaA)) {
            $movIvaA = array_sum(array_map(
                fn($c) => ($cuentasBal[$c]['debe'] ?? 0) + ($cuentasBal[$c]['haber'] ?? 0),
                $cuentasIvaA
            ));
            if ($movIvaA < $tol) {
                $this->agregar('RISC-002', 'medio', 'Riesgo Fiscal', implode(', ', $cuentasIvaA),
                    'Cuentas de IVA Acreditable (CodAgrup 108/109) sin movimiento en el periodo. Si la empresa tuvo compras o gastos gravados con IVA, debe haber IVA acreditable.',
                    'Verificar que el IVA de CFDIs recibidos esté correctamente registrado. Diferencias en DIOT pueden generar requerimientos del SAT.'
                );
            }
        } else {
            $this->agregar('RISC-002', 'medio', 'Riesgo Fiscal', '',
                'No se encontraron cuentas de IVA Acreditable (CodAgrup 108/109) en el catálogo.',
                'Agregar cuentas de IVA Acreditable al catálogo con el código agrupador 108 o 109.'
            );
        }

        // RISC-003: ISR por Pagar (213) sin movimiento
        $cuentasISR = $this->buscarCuentasPorCodigos(['213'], $mapaAgrup);
        if (!empty($cuentasISR)) {
            $movISR = array_sum(array_map(
                fn($c) => ($cuentasBal[$c]['debe'] ?? 0) + ($cuentasBal[$c]['haber'] ?? 0),
                $cuentasISR
            ));
            if ($movISR < $tol) {
                $this->agregar('RISC-003', 'medio', 'Riesgo Fiscal', implode(', ', $cuentasISR),
                    'Cuentas de ISR por Pagar (CodAgrup 213) sin movimiento en el periodo. Si la empresa tiene utilidades, debe calcularse y registrarse el ISR provisional.',
                    'Verificar que el cálculo y registro del pago provisional de ISR esté realizado. La omisión puede generar multas y recargos.'
                );
            }
        }

        // RISC-004: Cuentas de Ingresos (4xx) sin movimiento
        $cuentasIngreso = $this->buscarCuentasPorPrefijo('4', $mapaAgrup);
        if (!empty($cuentasIngreso)) {
            $movIngreso = array_sum(array_map(
                fn($c) => ($cuentasBal[$c]['debe'] ?? 0) + ($cuentasBal[$c]['haber'] ?? 0),
                $cuentasIngreso
            ));
            if ($movIngreso < $tol) {
                $this->agregar('RISC-004', 'critico', 'Riesgo Fiscal', '',
                    'No se detectaron movimientos en cuentas de INGRESOS (CodAgrup 4xx) durante el periodo. Si la empresa tuvo ventas o prestó servicios, deben estar contabilizados.',
                    'Si la empresa no tuvo actividad, presentar balanza en cero. Si tuvo ingresos, revisar que estén registrados contablemente y coincidan con los CFDIs emitidos.'
                );
            }
        }

        // RISC-005: Saldo significativo sin movimiento en el periodo (cuentas inactivas)
        $umbralSaldo = 50_000.0;
        foreach ($cuentasBal as $numCta => $cta) {
            $catCta = $cuentasCat[$numCta] ?? null;
            if (!$catCta) continue;

            $codPref = !empty($catCta['codAgrup'])
                ? (int)explode('-', $catCta['codAgrup'])[0]
                : 0;

            $esImportante = ($codPref >= 100 && $codPref < 300) || ($codPref >= 500 && $codPref < 600);

            if ($esImportante
                && abs($cta['saldoIni']) > $umbralSaldo
                && abs($cta['debe']) < $tol
                && abs($cta['haber']) < $tol) {
                $this->agregar('RISC-005', 'bajo', 'Riesgo Fiscal', $numCta,
                    "Cuenta $numCta ({$catCta['desc']}): saldo de " . number_format($cta['saldoIni'], 2)
                        . ' sin ningún movimiento en el periodo.',
                    'Verificar si esta cuenta debería tener movimientos. Saldos estancados pueden indicar errores históricos no depurados o cuentas ficticias.'
                );
            }
        }

        // RISC-006: IVA Acreditable >> IVA Trasladado (posible saldo a favor muy alto)
        if (!empty($cuentasIvaT) && !empty($cuentasIvaA)) {
            $saldoIvaT = (float)array_sum(array_map(fn($c) => $cuentasBal[$c]['saldoFin'] ?? 0, $cuentasIvaT));
            $saldoIvaA = (float)array_sum(array_map(fn($c) => $cuentasBal[$c]['saldoFin'] ?? 0, $cuentasIvaA));

            if ($saldoIvaA > ($saldoIvaT * 3) && $saldoIvaA > 50_000) {
                $this->agregar('RISC-006', 'medio', 'Riesgo Fiscal', '',
                    'IVA Acreditable (' . number_format($saldoIvaA, 2) . ') supera en más del triple al IVA Trasladado ('
                        . number_format($saldoIvaT, 2) . '). Genera saldo a favor de IVA significativo.',
                    'Verificar que los saldos de IVA correspondan a las operaciones declaradas en DIOT. Un saldo a favor elevado puede detonar revisión del SAT sobre la procedencia del acreditamiento.'
                );
            }
        }
    }

    // -------------------------------------------------------------------------
    // GRUPO 7: CONTINUIDAD ENTRE PERIODOS
    // -------------------------------------------------------------------------

    private function validarContinuidad(array $bal, array $balAnt): void
    {
        $tol     = 0.05;
        $errores = 0;
        $limite  = 5;

        foreach ($bal['cuentas'] as $numCta => $cta) {
            $ctaAnt = $balAnt['cuentas'][$numCta] ?? null;
            if ($ctaAnt === null) continue;

            if (abs($cta['saldoIni'] - $ctaAnt['saldoFin']) > $tol) {
                $errores++;
                if ($errores <= $limite) {
                    $this->agregar('CONT-003', 'critico', 'Continuidad', $numCta,
                        "Cuenta $numCta: SaldoIni actual (" . number_format($cta['saldoIni'], 2)
                            . ') ≠ SaldoFin periodo anterior (' . number_format($ctaAnt['saldoFin'], 2)
                            . '). Diferencia: ' . number_format(abs($cta['saldoIni'] - $ctaAnt['saldoFin']), 2) . '.',
                        'Los saldos iniciales deben ser idénticos a los saldos finales del periodo anterior. Revisar asientos de cierre y apertura.'
                    );
                }
            }
        }

        if ($errores > $limite) {
            $this->agregar('CONT-003Z', 'critico', 'Continuidad', '',
                "$errores cuentas con discontinuidad entre periodos (se muestran solo las primeras $limite).",
                'Revisar el proceso de cierre contable del periodo anterior y la apertura del periodo actual.'
            );
        }
    }

    // -------------------------------------------------------------------------
    // GRUPO 8: CONSISTENCIA HISTÓRICA
    // -------------------------------------------------------------------------

    private function validarHistorico(array $cat, array $bal, array $balAnt): void
    {
        $cuentasBal = $bal['cuentas'];
        $cuentasAnt = $balAnt['cuentas'];

        // CAT-006: Cuentas del periodo anterior con saldo que desaparecen
        foreach ($cuentasAnt as $numCta => $ctaAnt) {
            if (!isset($cuentasBal[$numCta]) && abs($ctaAnt['saldoFin']) > 0.01) {
                $this->agregar('CAT-006', 'critico', 'Consistencia Histórica', $numCta,
                    "Cuenta $numCta tenía saldo de " . number_format($ctaAnt['saldoFin'], 2)
                        . " en el periodo anterior pero NO aparece en la balanza actual.",
                    'Una cuenta con saldo no puede desaparecer sin antes liquidarse. Verificar si fue reclasificada, cancelada o si hay un error en la generación del XML.'
                );
            }
        }

        // CAT-007: Cuentas nuevas en el periodo actual con SaldoIni distinto de cero
        foreach ($cuentasBal as $numCta => $cta) {
            if (!isset($cuentasAnt[$numCta]) && abs($cta['saldoIni']) > 0.01) {
                $catCta = $cat['cuentas'][$numCta] ?? null;
                $desc   = $catCta ? $catCta['desc'] : '';
                $this->agregar('CAT-007', 'medio', 'Consistencia Histórica', $numCta,
                    "Cuenta $numCta ($desc) es nueva (no existía en el periodo anterior) pero tiene SaldoIni de "
                        . number_format($cta['saldoIni'], 2) . '.',
                    'Una cuenta nueva debe iniciar en cero. Si tiene saldo inicial, documentar de dónde proviene (reclasificación, apertura de ejercicio, etc.).'
                );
            }
        }

        // CAT-008: Cambio de CodAgrup para la misma cuenta entre periodos
        foreach ($cuentasBal as $numCta => $cta) {
            $catCta    = $cat['cuentas'][$numCta]    ?? null;
            if (!$catCta || empty($catCta['codAgrup'])) continue;
            // Para detectar cambios de CodAgrup necesitaríamos el catálogo anterior;
            // esto se puede agregar cuando se suba también el catálogo anterior.
        }
    }

    // -------------------------------------------------------------------------
    // AYUDANTES PÚBLICOS PARA VISTAS
    // -------------------------------------------------------------------------

    /**
     * Genera la tabla completa de cuentas de la balanza enriquecida con datos del
     * catálogo y variaciones para el DataTable del dashboard.
     */
    public function computarTablaBalanza(array $bal, array $cat, ?array $balAnt): array
    {
        $tabla = [];

        foreach ($bal['cuentas'] as $numCta => $cta) {
            $catCta      = $cat['cuentas'][$numCta] ?? null;
            $saldoIni    = $cta['saldoIni'];
            $saldoFin    = $cta['saldoFin'];

            $varInterna  = abs($saldoIni) > 0.01
                ? round(($saldoFin - $saldoIni) / abs($saldoIni) * 100, 1)
                : ($saldoFin != 0 ? 100.0 : 0.0);

            $saldoFinAnt = $balAnt ? ($balAnt['cuentas'][$numCta]['saldoFin'] ?? null) : null;
            $varPeriodo  = ($saldoFinAnt !== null && abs($saldoFinAnt) > 0.01)
                ? round(($saldoFin - $saldoFinAnt) / abs($saldoFinAnt) * 100, 1)
                : null;

            $tabla[] = [
                'numCta'      => $numCta,
                'desc'        => $catCta['desc']     ?? '',
                'nivel'       => $catCta['nivel']    ?? '',
                'natur'       => $catCta['natur']    ?? '',
                'codAgrup'    => $catCta['codAgrup'] ?? '',
                'saldoIni'    => $saldoIni,
                'debe'        => $cta['debe'],
                'haber'       => $cta['haber'],
                'saldoFin'    => $saldoFin,
                'saldoFinAnt' => $saldoFinAnt,
                'varInterna'  => $varInterna,
                'varPeriodo'  => $varPeriodo,
                'enCatalogo'  => $catCta !== null,
            ];
        }

        usort($tabla, fn($a, $b) => strcmp($a['numCta'], $b['numCta']));
        return $tabla;
    }

    /**
     * Resumen de saldos agrupados por tipo de cuenta (1xx Activo, 2xx Pasivo, etc.)
     */
    public function computarResumenTipos(array $bal, array $cat): array
    {
        $grupos = [
            '1' => ['label' => 'Activo',           'saldoFin' => 0.0, 'cuentas' => 0],
            '2' => ['label' => 'Pasivo',            'saldoFin' => 0.0, 'cuentas' => 0],
            '3' => ['label' => 'Capital',           'saldoFin' => 0.0, 'cuentas' => 0],
            '4' => ['label' => 'Ingresos',          'saldoFin' => 0.0, 'cuentas' => 0],
            '5' => ['label' => 'Costos',            'saldoFin' => 0.0, 'cuentas' => 0],
            '6' => ['label' => 'Gastos',            'saldoFin' => 0.0, 'cuentas' => 0],
            '7' => ['label' => 'Otros Ingresos',    'saldoFin' => 0.0, 'cuentas' => 0],
            '8' => ['label' => 'Otros Gastos',      'saldoFin' => 0.0, 'cuentas' => 0],
            '9' => ['label' => 'Cuentas de Orden',  'saldoFin' => 0.0, 'cuentas' => 0],
            '?' => ['label' => 'Sin Clasificar',    'saldoFin' => 0.0, 'cuentas' => 0],
        ];

        foreach ($bal['cuentas'] as $numCta => $cta) {
            $catCta   = $cat['cuentas'][$numCta] ?? null;
            $codAgrup = $catCta['codAgrup'] ?? '';
            $prefijo  = !empty($codAgrup) ? substr((string)(int)explode('-', $codAgrup)[0], 0, 1) : '?';

            $key = array_key_exists($prefijo, $grupos) ? $prefijo : '?';
            $grupos[$key]['saldoFin'] += $cta['saldoFin'];
            $grupos[$key]['cuentas']++;
        }

        return array_filter($grupos, fn($g) => $g['cuentas'] > 0);
    }

    // -------------------------------------------------------------------------
    // HELPERS PRIVADOS
    // -------------------------------------------------------------------------

    private function construirMapaAgrup(array $cuentasCat): array
    {
        $mapa = [];
        foreach ($cuentasCat as $numCta => $cta) {
            if (!empty($cta['codAgrup'])) {
                $codigo         = (string)(int)explode('-', $cta['codAgrup'])[0];
                $mapa[$codigo][] = $numCta;
            }
        }
        return $mapa;
    }

    private function buscarCuentasPorCodigos(array $codigos, array $mapaAgrup): array
    {
        $resultado = [];
        foreach ($codigos as $cod) {
            if (isset($mapaAgrup[$cod])) {
                $resultado = array_merge($resultado, $mapaAgrup[$cod]);
            }
        }
        return array_unique($resultado);
    }

    private function buscarCuentasPorPrefijo(string $prefijo, array $mapaAgrup): array
    {
        $resultado = [];
        foreach ($mapaAgrup as $cod => $cuentas) {
            if (str_starts_with((string)$cod, $prefijo)) {
                $resultado = array_merge($resultado, $cuentas);
            }
        }
        return array_unique($resultado);
    }

    private function agregar(
        string $codigo, string $nivel, string $tipo, string $cuenta,
        string $descripcion, string $recomendacion
    ): void {
        $this->hallazgos[] = compact('codigo', 'nivel', 'tipo', 'cuenta', 'descripcion', 'recomendacion');

        if ($nivel === 'critico')    $this->criticos++;
        elseif ($nivel === 'medio') $this->medios++;
        else                        $this->informativos++;
    }
}

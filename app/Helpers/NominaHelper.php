<?php

namespace App\Helpers;

/**
 * Extractor de campos de CFDIs de nómina desde documentos MongoDB.
 * Soporta complemento nomina12:nomina (v1.2) y nomina:nomina (v1.0).
 */
class NominaHelper
{
    // -------------------------------------------------------------------------
    // Extractor principal: devuelve array plano con todos los campos relevantes
    // -------------------------------------------------------------------------

    public static function extraer(array $doc, string $rfc): array
    {
        $comp   = (array) ($doc['comprobante'] ?? []);
        $nomina = self::getComplemento($comp);
        $tfd    = (array) ($comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? []);

        $emisor         = (array) ($comp['cfdi:emisor'] ?? []);
        $receptor       = (array) ($comp['cfdi:receptor'] ?? []);
        $nominaReceptor = (array) (
            $nomina['nomina12:receptor'] ?? $nomina['nomina:receptor'] ?? []
        );
        $nominaEmisor   = (array) (
            $nomina['nomina12:emisor'] ?? $nomina['nomina:emisor'] ?? []
        );

        $totalPerc = (float) ($nomina['@totalpercepciones'] ?? 0);
        $totalDed  = (float) ($nomina['@totaldeducciones']  ?? 0);
        $totalOtros= (float) ($nomina['@totalotrospagos']   ?? 0);
        $isr       = self::getIsrRetenido($nomina);
        $subsidio  = self::getSubsidioEmpleo($nomina);
        $neto      = $totalPerc - $totalDed + $totalOtros;

        $fecha = $comp['@fecha'] ?? '';
        $uuid  = strtoupper((string) ($doc['_id'] ?? $tfd['@uuid'] ?? ''));

        return [
            'uuid'               => $uuid,
            'fecha_timbrado'     => $tfd['@fechatimbrado'] ?? '',
            'fecha'              => $fecha,
            'serie'              => $comp['@serie'] ?? '',
            'folio'              => $comp['@folio'] ?? '',
            'rfc_emisor'         => strtoupper($emisor['@rfc'] ?? ''),
            'nombre_emisor'      => $emisor['@nombre'] ?? '',
            'rfc_receptor'       => strtoupper($receptor['@rfc'] ?? ''),
            'nombre_receptor'    => $receptor['@nombre'] ?? '',
            'curp'               => strtoupper($nominaReceptor['@curp'] ?? ''),
            'nss'                => $nominaReceptor['@numseguridadsocial'] ?? '',
            'registro_patronal'  => $nominaEmisor['@registropatronal'] ?? '',
            'departamento'       => $nominaReceptor['@departamento'] ?? '',
            'puesto'             => $nominaReceptor['@puesto'] ?? '',
            'tipo_regimen'       => $nominaReceptor['@tiporegimen'] ?? '',
            'tipo_contrato'      => $nominaReceptor['@tipocontrato'] ?? '',
            'tipo_jornada'       => $nominaReceptor['@tipojornada'] ?? '',
            'riesgo_puesto'      => $nominaReceptor['@riesgopuesto'] ?? '',
            'antiguedad'         => $nominaReceptor['@antiguedad'] ?? '',
            'fecha_inicio_rel'   => $nominaReceptor['@fechainiciorellaboral'] ?? '',
            'periodicidad_pago'  => $nominaReceptor['@periodicidadpago'] ?? '',
            'salario_base'       => (float) ($nominaReceptor['@salariobasecotapor'] ?? 0),
            'salario_diario_int' => (float) ($nominaReceptor['@salariodiariointegrado'] ?? 0),
            'tipo_nomina'        => $nomina['@tiponomina'] ?? '',
            'fecha_pago'         => $nomina['@fechapago'] ?? '',
            'fecha_inicial_pago' => $nomina['@fechainicialpago'] ?? '',
            'fecha_final_pago'   => $nomina['@fechafinalpago'] ?? '',
            'dias_pagados'       => (float) ($nomina['@numdiaspagados'] ?? 0),
            'total_percepciones' => $totalPerc,
            'total_deducciones'  => $totalDed,
            'total_otros_pagos'  => $totalOtros,
            'subsidio_empleo'    => $subsidio,
            'isr_retenido'       => $isr,
            'sueldo_neto'        => $neto,
            'total_cfdi'         => (float) ($comp['@total'] ?? 0),
            'estado_sat'         => $doc['@estadosat'] ?? 'Vigente',
            'fecha_cancelacion'  => $doc['@fechadecancelacion'] ?? '',
            'url_xml'            => self::proxyUrl($rfc, $fecha, $uuid, 'xml'),
            'url_pdf'            => self::proxyUrl($rfc, $fecha, $uuid, 'pdf'),
        ];
    }

    // -------------------------------------------------------------------------
    // Helpers de extracción de complemento
    // -------------------------------------------------------------------------

    /**
     * Obtener el complemento de nómina (v1.2 o v1.0).
     * Si el array tiene múltiples nóminas, retorna el primero.
     */
    public static function getComplemento(array $comprobante): array
    {
        $cfdiComp = (array) ($comprobante['cfdi:complemento'] ?? []);

        foreach (['nomina12:nomina', 'nomina:nomina'] as $key) {
            if (!empty($cfdiComp[$key])) {
                $n = (array) $cfdiComp[$key];
                // Array de múltiples nóminas (indemnización + ordinaria)
                return isset($n[0]) ? (array) $n[0] : $n;
            }
        }
        return [];
    }

    /**
     * ISR retenido = suma de deducciones con @tipodeduccion = '002'
     */
    public static function getIsrRetenido(array $nomina): float
    {
        $node = $nomina['nomina12:deducciones'] ?? $nomina['nomina:deducciones'] ?? null;
        if (!$node) return 0.0;

        $items = (array) ($node['nomina12:deduccion'] ?? $node['nomina:deduccion'] ?? []);
        if (empty($items)) return 0.0;

        // Única deducción (no es array de arrays)
        if (isset($items['@tipodeduccion'])) {
            $items = [$items];
        }

        $isr = 0.0;
        foreach ($items as $d) {
            if (($d['@tipodeduccion'] ?? '') === '002') {
                $isr += (float) ($d['@importe'] ?? 0);
            }
        }
        return $isr;
    }

    /**
     * Subsidio al empleo = suma de otros pagos con @tipootropago = '002'
     */
    public static function getSubsidioEmpleo(array $nomina): float
    {
        $node = $nomina['nomina12:otrospagos'] ?? $nomina['nomina:otrospagos'] ?? null;
        if (!$node) return 0.0;

        $items = (array) ($node['nomina12:otropago'] ?? $node['nomina:otropago'] ?? []);
        if (empty($items)) return 0.0;

        if (isset($items['@tipootropago'])) {
            $items = [$items];
        }

        $subsidio = 0.0;
        foreach ($items as $p) {
            if (($p['@tipootropago'] ?? '') === '002') {
                $subsidio += (float) ($p['@importe'] ?? 0);
            }
        }
        return $subsidio;
    }

    // -------------------------------------------------------------------------
    // URL del proxy para OBS/S3
    // -------------------------------------------------------------------------

    public static function proxyUrl(string $rfc, string $fecha, string $uuid, string $ext): ?string
    {
        if (empty($uuid) || empty($fecha)) return null;

        $year  = substr($fecha, 0, 4);
        $month = substr($fecha, 5, 2);

        if (!$year || !$month) return null;

        return route('cfdi.proxy', [
            'rfc'       => strtoupper($rfc),
            'coleccion' => 'EmitidasSAT',
            'year'      => $year,
            'month'     => $month,
            'filename'  => strtoupper($uuid) . '.' . $ext,
        ]);
    }

    // -------------------------------------------------------------------------
    // Validaciones / inconsistencias
    // -------------------------------------------------------------------------

    // -------------------------------------------------------------------------
    // Extracción completa para Excel (mismas columnas que ReporteNomina.php)
    // -------------------------------------------------------------------------

    /**
     * Retorna TODOS los campos necesarios para el Excel completo.
     * Incluye percepciones/deducciones/otros-pagos por código, campos v2 y calculados.
     */
    public static function extraerCompleto(array $doc, string $rfc): array
    {
        $base = self::extraer($doc, $rfc);
        $comp = (array) ($doc['comprobante'] ?? []);
        $nomina = self::getComplemento($comp);

        // Nodo raíz del comprobante
        $subtotal = (float) ($comp['@subtotal'] ?? 0);
        $descuento = (float) ($comp['@descuento'] ?? 0);
        $metodoPago = $comp['@metodopago'] ?? '';
        $tipoComprobante = $comp['@tipodecomprobante'] ?? '';
        $moneda = $comp['@moneda'] ?? 'MXN';
        $versionNomina = $nomina['@version'] ?? '';

        // Receptor adicional
        $nominaReceptor = (array) ($nomina['nomina12:receptor'] ?? $nomina['nomina:receptor'] ?? []);
        $sindicalizado = $nominaReceptor['@sindicalizado'] ?? '';
        $claveEntFed = $nominaReceptor['@claveentfed'] ?? '';
        $periodicidadPago = $nominaReceptor['@periodicidadpago'] ?? '';

        // Acumular totales de TODOS los complementos (un CFDI puede tener 2 nodos nómina,
        // p.ej. cuando se combinan finiquito + indemnización en el mismo comprobante).
        $totalPercAcum      = 0.0;
        $totalDedAcum       = 0.0;
        $totalOtrosAcum     = 0.0;
        $totalSueldos       = 0.0;
        $totalSepInd        = 0.0;
        $totalJubPen        = 0.0;
        $totalGravadoP      = 0.0;
        $totalExentoP       = 0.0;
        $totalUnaExhibicion = 0.0;
        $totalParcialidad   = 0.0;
        $montoDiario        = 0.0;
        $ingresoAcumJub     = 0.0;
        $ingresoNoAcumJub   = 0.0;
        $totalPagadoSep     = 0.0;
        $numAnosServicio    = '';
        $ultimoSueldoMens   = 0.0;
        $ingresoAcumSep     = 0.0;
        $ingresoNoAcumSep   = 0.0;
        $totalOtrasDeducc   = 0.0;
        $totalImpRetDed     = 0.0;

        foreach (self::getAllComplementos($comp) as $nom) {
            $totalPercAcum  += (float) ($nom['@totalpercepciones'] ?? 0);
            $totalDedAcum   += (float) ($nom['@totaldeducciones']  ?? 0);
            $totalOtrosAcum += (float) ($nom['@totalotrospagos']   ?? 0);

            $percNode = (array) ($nom['nomina12:percepciones'] ?? $nom['nomina:percepciones'] ?? []);
            $totalSueldos  += (float) ($percNode['@totalsueldos'] ?? 0);
            $totalSepInd   += (float) ($percNode['@totalseparacionindemnizacion'] ?? 0);
            $totalJubPen   += (float) ($percNode['@totaljubilacionpensionretiro'] ?? 0);
            $totalGravadoP += (float) ($percNode['@totalgravado'] ?? 0);
            $totalExentoP  += (float) ($percNode['@totalexento'] ?? 0);

            $jubNode = (array) ($percNode['nomina12:jubilacionpensionretiro'] ?? $percNode['nomina:jubilacionpensionretiro'] ?? []);
            $totalUnaExhibicion += (float) ($jubNode['@totalunaexhibicion'] ?? 0);
            $totalParcialidad   += (float) ($jubNode['@totalparcialidad'] ?? 0);
            $montoDiario        += (float) ($jubNode['@montodiario'] ?? 0);
            $ingresoAcumJub     += (float) ($jubNode['@ingresoacumulable'] ?? 0);
            $ingresoNoAcumJub   += (float) ($jubNode['@ingresonnoacumulable'] ?? 0);

            $sepNode = (array) ($percNode['nomina12:separacionindemnizacion'] ?? $percNode['nomina:separacionindemnizacion'] ?? []);
            $totalPagadoSep   += (float) ($sepNode['@totalpagado'] ?? 0);
            $ultimoSueldoMens += (float) ($sepNode['@ultimosueldomensord'] ?? 0);
            $ingresoAcumSep   += (float) ($sepNode['@ingresoacumulable'] ?? 0);
            $ingresoNoAcumSep += (float) ($sepNode['@ingresonoacumulable'] ?? 0);
            if ($numAnosServicio === '' && isset($sepNode['@numanosservicio'])) {
                $numAnosServicio = $sepNode['@numanosservicio'];
            }

            $dedNode = (array) ($nom['nomina12:deducciones'] ?? $nom['nomina:deducciones'] ?? []);
            $totalOtrasDeducc += (float) ($dedNode['@totalotrasdeducciones'] ?? 0);
            $totalImpRetDed   += (float) ($dedNode['@totalimpuestosretenidos'] ?? 0);
        }

        // CFDIs relacionados
        $uuidRelacionado = '';
        $tipoRelacion = '';
        $fechaRelacionado = '';
        $statusRelacionado = '';
        $relacionados = $comp['cfdi:cfdirelacionados']['cfdi:cfdirelacionado'] ?? null;
        if ($relacionados) {
            $rel = isset($relacionados[0]) ? (array)$relacionados[0] : (array)$relacionados;
            $uuidRelacionado  = strtoupper($rel['@uuid'] ?? '');
            $tipoRelacion     = ($comp['cfdi:cfdirelacionados']['@tiporelacion'] ?? '');
        }

        // Percepciones, deducciones y otros pagos por código (todos los complementos)
        $percepciones = self::getPercepcionesPorTipo($comp);
        $deducciones  = self::getDeduccionesPorTipo($comp);
        $otrosPagos   = self::getOtrosPagosPorTipo($comp);

        // ISR del XML (tipo 002 de deducciones)
        $isrXml = (float) ($deducciones['002'] ?? 0);

        // Percepciones netas calculadas
        $d06 = (float) ($deducciones['006'] ?? 0);
        $d13 = (float) ($deducciones['013'] ?? 0);
        $d20 = (float) ($deducciones['020'] ?? 0);
        $d24 = (float) ($deducciones['024'] ?? 0);
        $d25 = (float) ($deducciones['025'] ?? 0);
        $sumPerc = 0;
        foreach ($percepciones as $pVals) {
            $sumPerc += (float) ($pVals['exento'] ?? 0) + (float) ($pVals['gravado'] ?? 0);
        }
        $percepcionesNetas = $sumPerc - $d06 - $d13 - $d20 - $d24 - $d25;

        // TIPO: Asimilados o Sueldos y Salarios
        $p46Gravado = (float) (($percepciones['046']['gravado'] ?? 0));
        $tipo = ($p46Gravado > 0) ? 'Asimilados' : 'Sueldos y Salarios';

        // MES, AÑO, MES TEXTO
        $fechaPago = $base['fecha_pago'] ?: $base['fecha'] ?: '';
        $mesNum  = substr($fechaPago, 5, 2);
        $anioNum = substr($fechaPago, 0, 4);
        $mesesTexto = ['', 'ENERO', 'FEBRERO', 'MARZO', 'ABRIL', 'MAYO', 'JUNIO',
                       'JULIO', 'AGOSTO', 'SEPTIEMBRE', 'OCTUBRE', 'NOVIEMBRE', 'DICIEMBRE'];
        $mesTexto = (is_numeric($mesNum) && $mesNum >= 1 && $mesNum <= 12) ? $mesesTexto[(int)$mesNum] : '';

        // Helper closures
        $pe = fn(string $c) => (float) ($percepciones[$c]['exento'] ?? 0);
        $pg = fn(string $c) => (float) ($percepciones[$c]['gravado'] ?? 0);
        $dd = fn(string $c) => (float) ($deducciones[$c] ?? 0);
        $op = fn(string $c) => (float) ($otrosPagos[$c] ?? 0);

        return [
            // 1-24: Datos básicos
            'estado_sat'         => $base['estado_sat'],
            'fecha_timbrado'     => $base['fecha_timbrado'],
            'serie_folio'        => trim(($base['serie'] ?? '') . '-' . ($base['folio'] ?? ''), '-'),
            'uuid'               => $base['uuid'],
            'rfc_receptor'       => $base['rfc_receptor'],
            'nombre_receptor'    => $base['nombre_receptor'],
            'rfc_emisor'         => $base['rfc_emisor'],
            'registro_patronal'  => $base['registro_patronal'],
            'tipo_nomina'        => $base['tipo_nomina'],
            'fecha_pago'         => $base['fecha_pago'],
            'fecha_inicial_pago' => $base['fecha_inicial_pago'],
            'fecha_final_pago'   => $base['fecha_final_pago'],
            'dias_pagados'       => $base['dias_pagados'],
            'total_percepciones' => $totalPercAcum,
            'total_deducciones'  => $totalDedAcum,
            'total_otros_pagos'  => $totalOtrosAcum,
            'subtotal'           => $subtotal,
            'descuento'          => $descuento,
            'isr_xml'            => $isrXml,
            'total_cfdi'         => $base['total_cfdi'],
            'metodo_pago'        => $metodoPago,
            'tipo_comprobante'   => $tipoComprobante,
            'version_nomina'     => $versionNomina,
            'moneda'             => $moneda,
            // 25-35: Receptor nómina
            'curp'               => $base['curp'],
            'nss'                => $base['nss'],
            'fecha_inicio_rel'   => $base['fecha_inicio_rel'],
            'sindicalizado'      => $sindicalizado,
            'tipo_regimen'       => $base['tipo_regimen'],
            'departamento'       => $base['departamento'],
            'puesto'             => $base['puesto'],
            'periodicidad_pago'  => $periodicidadPago,
            'salario_base'       => $base['salario_base'],
            'salario_diario_int' => $base['salario_diario_int'],
            'clave_ent_fed'      => $claveEntFed,
            // 36-52: Percepciones/deducciones v2
            'total_sueldos'          => $totalSueldos,
            'total_separacion_ind'   => $totalSepInd,
            'total_jubilacion'       => $totalJubPen,
            'total_gravado_perc'     => $totalGravadoP,
            'total_exento_perc'      => $totalExentoP,
            'total_una_exhibicion'   => $totalUnaExhibicion,
            'total_parcialidad'      => $totalParcialidad,
            'monto_diario'           => $montoDiario,
            'ingreso_acum_jub'       => $ingresoAcumJub,
            'ingreso_no_acum_jub'    => $ingresoNoAcumJub,
            'total_pagado_sep'       => $totalPagadoSep,
            'num_anos_servicio'      => $numAnosServicio,
            'ultimo_sueldo_mens'     => $ultimoSueldoMens,
            'ingreso_acum_sep'       => $ingresoAcumSep,
            'ingreso_no_acum_sep'    => $ingresoNoAcumSep,
            'total_otras_deducc'     => $totalOtrasDeducc,
            'total_impuesto_ret_ded' => $totalImpRetDed,
            // 53-134: Percepciones P01-P51 (exento + gravado)
            'p01e' => $pe('001'), 'p01g' => $pg('001'),
            'p02e' => $pe('002'), 'p02g' => $pg('002'),
            'p03e' => $pe('003'), 'p03g' => $pg('003'),
            'p04e' => $pe('004'), 'p04g' => $pg('004'),
            'p05e' => $pe('005'), 'p05g' => $pg('005'),
            'p06e' => $pe('006'), 'p06g' => $pg('006'),
            'p09e' => $pe('009'), 'p09g' => $pg('009'),
            'p10e' => $pe('010'), 'p10g' => $pg('010'),
            'p11e' => $pe('011'), 'p11g' => $pg('011'),
            'p12e' => $pe('012'), 'p12g' => $pg('012'),
            'p13e' => $pe('013'), 'p13g' => $pg('013'),
            'p14e' => $pe('014'), 'p14g' => $pg('014'),
            'p15e' => $pe('015'), 'p15g' => $pg('015'),
            'p19e' => $pe('019'), 'p19g' => $pg('019'),
            'p20e' => $pe('020'), 'p20g' => $pg('020'),
            'p21e' => $pe('021'), 'p21g' => $pg('021'),
            'p22e' => $pe('022'), 'p22g' => $pg('022'),
            'p23e' => $pe('023'), 'p23g' => $pg('023'),
            'p24e' => $pe('024'), 'p24g' => $pg('024'),
            'p25e' => $pe('025'), 'p25g' => $pg('025'),
            'p26e' => $pe('026'), 'p26g' => $pg('026'),
            'p27e' => $pe('027'), 'p27g' => $pg('027'),
            'p28e' => $pe('028'), 'p28g' => $pg('028'),
            'p29e' => $pe('029'), 'p29g' => $pg('029'),
            'p30e' => $pe('030'), 'p30g' => $pg('030'),
            'p31e' => $pe('031'), 'p31g' => $pg('031'),
            'p32e' => $pe('032'), 'p32g' => $pg('032'),
            'p33e' => $pe('033'), 'p33g' => $pg('033'),
            'p34e' => $pe('034'), 'p34g' => $pg('034'),
            'p35e' => $pe('035'), 'p35g' => $pg('035'),
            'p36e' => $pe('036'), 'p36g' => $pg('036'),
            'p37e' => $pe('037'), 'p37g' => $pg('037'),
            'p38e' => $pe('038'), 'p38g' => $pg('038'),
            'p39e' => $pe('039'), 'p39g' => $pg('039'),
            'p44e' => $pe('044'), 'p44g' => $pg('044'),
            'p45e' => $pe('045'), 'p45g' => $pg('045'),
            'p46e' => $pe('046'), 'p46g' => $pg('046'),
            'p47e' => $pe('047'), 'p47g' => $pg('047'),
            'p48e' => $pe('048'), 'p48g' => $pg('048'),
            'p49e' => $pe('049'), 'p49g' => $pg('049'),
            'p51e' => $pe('051'), 'p51g' => $pg('051'),
            // 135-235: Deducciones D01-D101
            'd01' => $dd('001'), 'd02' => $dd('002'), 'd03' => $dd('003'), 'd04' => $dd('004'),
            'd05' => $dd('005'), 'd06' => $dd('006'), 'd07' => $dd('007'), 'd08' => $dd('008'),
            'd09' => $dd('009'), 'd10' => $dd('010'), 'd11' => $dd('011'), 'd12' => $dd('012'),
            'd13' => $dd('013'), 'd14' => $dd('014'), 'd15' => $dd('015'), 'd16' => $dd('016'),
            'd17' => $dd('017'), 'd18' => $dd('018'), 'd19' => $dd('019'), 'd20' => $dd('020'),
            'd21' => $dd('021'), 'd22' => $dd('022'), 'd23' => $dd('023'), 'd24' => $dd('024'),
            'd25' => $dd('025'), 'd26' => $dd('026'), 'd27' => $dd('027'), 'd28' => $dd('028'),
            'd29' => $dd('029'), 'd30' => $dd('030'), 'd31' => $dd('031'), 'd32' => $dd('032'),
            'd33' => $dd('033'), 'd34' => $dd('034'), 'd35' => $dd('035'), 'd36' => $dd('036'),
            'd37' => $dd('037'), 'd38' => $dd('038'), 'd39' => $dd('039'), 'd40' => $dd('040'),
            'd41' => $dd('041'), 'd42' => $dd('042'), 'd43' => $dd('043'), 'd44' => $dd('044'),
            'd45' => $dd('045'), 'd46' => $dd('046'), 'd47' => $dd('047'), 'd48' => $dd('048'),
            'd49' => $dd('049'), 'd50' => $dd('050'), 'd51' => $dd('051'), 'd52' => $dd('052'),
            'd53' => $dd('053'), 'd54' => $dd('054'), 'd55' => $dd('055'), 'd56' => $dd('056'),
            'd57' => $dd('057'), 'd58' => $dd('058'), 'd59' => $dd('059'), 'd60' => $dd('060'),
            'd61' => $dd('061'), 'd62' => $dd('062'), 'd63' => $dd('063'), 'd64' => $dd('064'),
            'd65' => $dd('065'), 'd66' => $dd('066'), 'd67' => $dd('067'), 'd68' => $dd('068'),
            'd69' => $dd('069'), 'd70' => $dd('070'), 'd71' => $dd('071'), 'd72' => $dd('072'),
            'd73' => $dd('073'), 'd74' => $dd('074'), 'd75' => $dd('075'), 'd76' => $dd('076'),
            'd77' => $dd('077'), 'd78' => $dd('078'), 'd79' => $dd('079'), 'd80' => $dd('080'),
            'd81' => $dd('081'), 'd82' => $dd('082'), 'd83' => $dd('083'), 'd84' => $dd('084'),
            'd85' => $dd('085'), 'd86' => $dd('086'), 'd87' => $dd('087'), 'd88' => $dd('088'),
            'd89' => $dd('089'), 'd90' => $dd('090'), 'd91' => $dd('091'), 'd92' => $dd('092'),
            'd93' => $dd('093'), 'd94' => $dd('094'), 'd95' => $dd('095'), 'd96' => $dd('096'),
            'd97' => $dd('097'), 'd98' => $dd('098'), 'd99' => $dd('099'), 'd100'=> $dd('100'),
            'd101'=> $dd('101'),
            // 236-241: Otros Pagos
            'op999' => $op('999'), 'op001' => $op('001'), 'op002' => $op('002'),
            'op003' => $op('003'), 'op004' => $op('004'), 'op005' => $op('005'),
            // 242-247: Estado y relaciones
            'fecha_cancelacion'  => $base['fecha_cancelacion'],
            'anio_cancelacion'   => $base['fecha_cancelacion'] ? substr($base['fecha_cancelacion'], 0, 4) : '',
            'uuid_relacionado'   => $uuidRelacionado,
            'tipo_relacion'      => $tipoRelacion,
            'fecha_relacionado'  => $fechaRelacionado,
            'status_relacionado' => $statusRelacionado,
            // 248-252: Calculados
            'percepciones_netas' => $percepcionesNetas,
            'tipo'               => $tipo,
            'mes'                => $mesNum,
            'anio'               => $anioNum,
            'mes_texto'          => $mesTexto,
            // Aliases para compatibilidad con otros módulos / Resumen
            'isr_retenido'       => (float) ($deducciones['002'] ?? 0),
            'subsidio_empleo'    => (float) ($otrosPagos['002'] ?? 0),
            'sueldo_neto'        => $totalPercAcum - $totalDedAcum + $totalOtrosAcum,
        ];
    }

    /**
     * Percepciones agrupadas por @tipopercepcion → ['001' => ['exento' => X, 'gravado' => Y]]
     * Procesa TODOS los complementos nomina del comprobante.
     */
    public static function getPercepcionesPorTipo(array $comprobante): array
    {
        $result = [];
        foreach (self::getAllComplementos($comprobante) as $nom) {
            $node  = (array) ($nom['nomina12:percepciones'] ?? $nom['nomina:percepciones'] ?? []);
            $items = $node['nomina12:percepcion'] ?? $node['nomina:percepcion'] ?? [];
            if (empty($items)) continue;
            if (isset($items['@tipopercepcion'])) $items = [$items];
            foreach ((array)$items as $p) {
                $code = str_pad((string)($p['@tipopercepcion'] ?? ''), 3, '0', STR_PAD_LEFT);
                $result[$code]['exento']  = ($result[$code]['exento']  ?? 0) + (float)($p['@importeexento'] ?? 0);
                $result[$code]['gravado'] = ($result[$code]['gravado'] ?? 0) + (float)($p['@importegravado'] ?? 0);
            }
        }
        return $result;
    }

    /**
     * Deducciones agrupadas por @tipodeduccion → ['002' => totalImporte]
     * Procesa TODOS los complementos nomina del comprobante.
     */
    public static function getDeduccionesPorTipo(array $comprobante): array
    {
        $result = [];
        foreach (self::getAllComplementos($comprobante) as $nom) {
            $node  = (array) ($nom['nomina12:deducciones'] ?? $nom['nomina:deducciones'] ?? []);
            $items = $node['nomina12:deduccion'] ?? $node['nomina:deduccion'] ?? [];
            if (empty($items)) continue;
            if (isset($items['@tipodeduccion'])) $items = [$items];
            foreach ((array)$items as $d) {
                $code = str_pad((string)($d['@tipodeduccion'] ?? ''), 3, '0', STR_PAD_LEFT);
                $result[$code] = ($result[$code] ?? 0) + (float)($d['@importe'] ?? 0);
            }
        }
        return $result;
    }

    /**
     * Otros pagos agrupados por @tipootropago → ['002' => totalImporte]
     * Procesa TODOS los complementos nomina del comprobante.
     */
    public static function getOtrosPagosPorTipo(array $comprobante): array
    {
        $result = [];
        foreach (self::getAllComplementos($comprobante) as $nom) {
            $node  = (array) ($nom['nomina12:otrospagos'] ?? $nom['nomina:otrospagos'] ?? []);
            $items = $node['nomina12:otropago'] ?? $node['nomina:otropago'] ?? [];
            if (empty($items)) continue;
            if (isset($items['@tipootropago'])) $items = [$items];
            foreach ((array)$items as $o) {
                $code = str_pad((string)($o['@tipootropago'] ?? ''), 3, '0', STR_PAD_LEFT);
                $result[$code] = ($result[$code] ?? 0) + (float)($o['@importe'] ?? 0);
            }
        }
        return $result;
    }

    /**
     * Retorna TODOS los complementos de nómina del comprobante (puede haber 2 en casos de indemnización).
     */
    public static function getAllComplementos(array $comprobante): array
    {
        $cfdiComp = (array) ($comprobante['cfdi:complemento'] ?? []);
        foreach (['nomina12:nomina', 'nomina:nomina'] as $key) {
            if (!empty($cfdiComp[$key])) {
                $n = (array) $cfdiComp[$key];
                // Array de múltiples nóminas
                if (isset($n[0])) {
                    return array_map(fn($x) => (array)$x, $n);
                }
                return [$n];
            }
        }
        return [];
    }

    // -------------------------------------------------------------------------
    // Validaciones / inconsistencias
    // -------------------------------------------------------------------------

    /**
     * Retorna lista de alertas para un row ya extraído.
     */
    public static function validar(array $row): array
    {
        $alertas = [];

        if (empty($row['curp'])) {
            $alertas[] = 'CURP vacío';
        } elseif (!preg_match('/^[A-Z]{4}\d{6}[HM][A-Z]{5}[A-Z0-9]\d$/i', $row['curp'])) {
            $alertas[] = 'CURP inválido';
        }

        if ($row['total_deducciones'] > $row['total_percepciones']) {
            $alertas[] = 'Deducciones mayores a percepciones';
        }

        if ($row['total_percepciones'] < 0) {
            $alertas[] = 'Percepciones negativas';
        }

        if (strtolower($row['estado_sat']) === 'cancelado' && empty($row['fecha_cancelacion'])) {
            $alertas[] = 'Cancelado sin fecha de cancelación';
        }

        if (empty($row['nss'])) {
            $alertas[] = 'NSS vacío';
        }

        return $alertas;
    }
}

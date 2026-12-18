<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class AnalisisNominaExport implements WithMultipleSheets
{
    private array $rows;
    private array $filtros;
    private string $nombreEmpresa;

    public function __construct(array $rows, array $filtros, string $nombreEmpresa)
    {
        $this->rows          = $rows;
        $this->filtros       = $filtros;
        $this->nombreEmpresa = $nombreEmpresa;
    }

    public function sheets(): array
    {
        return [
            new AnalisisNominaResumenSheet($this->rows, $this->filtros, $this->nombreEmpresa),
            new AnalisisNominaDetalleSheet($this->rows),
        ];
    }
}

// =============================================================================
// HOJA 1: Resumen
// =============================================================================

class AnalisisNominaResumenSheet implements
    \Maatwebsite\Excel\Concerns\FromArray,
    \Maatwebsite\Excel\Concerns\WithTitle,
    \Maatwebsite\Excel\Concerns\WithStyles,
    \Maatwebsite\Excel\Concerns\WithColumnWidths
{
    private array $rows;
    private array $filtros;
    private string $nombreEmpresa;

    public function __construct(array $rows, array $filtros, string $nombreEmpresa)
    {
        $this->rows          = $rows;
        $this->filtros       = $filtros;
        $this->nombreEmpresa = $nombreEmpresa;
    }

    public function title(): string { return 'Resumen'; }

    public function array(): array
    {
        $total        = count($this->rows);
        $vigentes     = count(array_filter($this->rows, fn($r) => strtolower($r['estado_sat'] ?? '') !== 'cancelado'));
        $cancelados   = $total - $vigentes;
        $empleados    = count(array_unique(array_filter(array_column($this->rows, 'rfc_receptor'))));
        $percepciones = array_sum(array_column($this->rows, 'total_percepciones'));
        $deducciones  = array_sum(array_column($this->rows, 'total_deducciones'));
        $isr          = array_sum(array_column($this->rows, 'isr_retenido'));
        $subsidio     = array_sum(array_column($this->rows, 'subsidio_empleo'));
        $neto         = array_sum(array_column($this->rows, 'sueldo_neto'));
        // El periodo puede ser por emisión o por fecha de pago (lo resuelve el
        // controlador); se conserva el fallback por si llega sin él.
        $periodo = $this->filtros['periodo'] ?? [];
        $fi   = $periodo['inicial'] ?? ($this->filtros['fecha_inicial'] ?? '');
        $ff   = $periodo['final']   ?? ($this->filtros['fecha_final']   ?? '');
        $tipo = $periodo['tipo']    ?? 'Emisión';

        return [
            ['ANÁLISIS DE RECIBOS DE NÓMINA'],
            [],
            ['Empresa',                $this->nombreEmpresa],
            ['RFC',                    strtoupper($this->filtros['rfc'] ?? '')],
            ['Periodo (' . $tipo . ')', "{$fi} al {$ff}"],
            ['Tipo Nómina',            $this->filtros['tipo_nomina'] ?? 'Todas'],
            ['Estado SAT',             $this->filtros['estado_sat']  ?? 'Todos'],
            ['Tipo Percepción',        $this->filtros['tipo_percepcion']     ?? 'Todas'],
            ['Concepto Percepción',    $this->filtros['concepto_percepcion'] ?? 'Todos'],
            ['Tipo Deducción',         $this->filtros['tipo_deduccion']      ?? 'Todas'],
            ['Concepto Deducción',     $this->filtros['concepto_deduccion']  ?? 'Todos'],
            ['Generado',               now()->format('d/m/Y H:i:s')],
            [],
            ['INDICADORES CLAVE',      ''],
            ['Total Recibos',          $total],
            ['Recibos Vigentes',       $vigentes],
            ['Recibos Cancelados',     $cancelados],
            ['Empleados Únicos',       $empleados],
            [],
            ['IMPORTES',               ''],
            ['Total Percepciones',     $percepciones],
            ['Total Deducciones',      $deducciones],
            ['Total ISR Retenido',     $isr],
            ['Total Subsidio Empleo',  $subsidio],
            ['Total Neto Pagado',      $neto],
            [],
            ['% Cancelados',           $total > 0 ? round($cancelados / $total * 100, 2) . '%' : '0%'],
        ];
    }

    public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet): array
    {
        return [
            1  => ['font' => ['bold' => true, 'size' => 14]],
            14 => ['font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'D9EAD3']]],
            20 => ['font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'CFE2F3']]],
        ];
    }

    public function columnWidths(): array { return ['A' => 32, 'B' => 22]; }
}

// =============================================================================
// HOJA 2: Detalle (columnas idénticas a ReporteNomina.php)
// =============================================================================

class AnalisisNominaDetalleSheet implements
    \Maatwebsite\Excel\Concerns\FromArray,
    \Maatwebsite\Excel\Concerns\WithTitle,
    \Maatwebsite\Excel\Concerns\WithHeadings,
    \Maatwebsite\Excel\Concerns\WithStyles
{
    private array $rows;

    public function __construct(array $rows) { $this->rows = $rows; }

    public function title(): string { return 'Detalle'; }

    public function headings(): array
    {
        return [
            // 1-24: Datos básicos
            'EstadoSAT','FechaTimbrado','SerieFolio','UUID','RFC Receptor','NombreReceptor',
            'RFC Emisor','RegistroPatronal','TipoNomina','FechaPago','FechaInicialPago',
            'FechaFinalPago','NumDiasPagados','TotalPercepciones','TotalDeducciones',
            'TotalOtrosPagos','SubTotal','Descuento','ISR XML','Total','MetodoPago',
            'TipoComprobante','Version','Moneda',
            // 25-35: Receptor nómina
            'ReceptorCurp','NumSeguridadSocial','FechaInicioRelLaboral','Sindicalizado',
            'TipoRegimen','Departamento','Pueston','PeriodicidadPago',
            'SalarioBaseCotApor','SalarioDiarioIntegrado','ClaveEntFed',
            // 36-52: v2
            'TotalSueldosPer','TotalSeparacionIndemnizacionPer','TotalJubilacionPensionRetiroPer',
            'TotalGravadoPercepcion','TotalExentoPercepcion',
            'TotalUnaExhibicionJubPen','TotalParcialidadJubPen','MontoDiarioJubPen',
            'IngresoAcumulableJubPen','IngresoNoAcumulableJubPen',
            'TotalPagadoSepInd','NumAñosServicioSepInd','UltimoSueldoMensOrdSepInd',
            'IngresoAcumulableSepInd','IngresoNoAcumulableSepInd',
            'TotalOtrasDeducciones','TotalImpuestosRetenidosDed',
            // 53-134: Percepciones P01-P51
            'P01_SueldoSalarioExe','P01_SueldoSalarioGra','P02_AguinaldoExe','P02_AguinaldoGra',
            'P03_UtilidadesExe','P03_UtilidadesGra','P04_GastosMedicosExe','P04_GastosMedicosGra',
            'P05_FondodeAhorroExe','P05_FondodeAhorroGra','P06_CajadeAhorroExe','P06_CajadeAhorroGra',
            'P09_ContribucionesExe','P09_ContribucionesGra','P10_PremioPuntualidadExe','P10_PremioPuntualidadGra',
            'P11_SegurodeVidaExe','P11_SegurodeVidaGra','P12_GastosMedicosMayExe','P12_GastosMedicosMayGra',
            'P13_CuotasSindicalesExe','P13_CuotasSindicalesGra','P14_IncapacidadExe','P14_IncapacidadGra',
            'P15_BecasExe','P15_BecasGra','P19_HorasExtraExe','P19_HorasExtraGra',
            'P20_PrimDomGraExe','P20_PrimDomGra','P21_PrimVacacionalExe','P21_PrimVacacionalGra',
            'P22_AntigüedadExe','P22_AntigüedadGra','P23_PagoporSeparacionExe','P23_PagoporSeparacionGra',
            'P24_SeguroRetiroExe','P24_SeguroRetiroGra','P25_IndemnizacionesExe','P25_IndemnizacionesGra',
            'P26_ReembolsoFuneralExe','P26_ReembolsoFuneralGra','P27_SeguroSocialExe','P27_SeguroSocialGra',
            'P28_ComisionesExe','P28_ComisionesGra','P29_ValesDespensaExe','P29_ValesDespensaGra',
            'P30_ValesRestauranteExe','P30_ValesRestauranteGra','P31_ValesGasolinaExe','P31_ValesGasolinaGra',
            'P32_ValesRopaExe','P32_ValesRopaGra','P33_AyudaRentaExe','P33_AyudaRentaGra',
            'P34_AyudaUtilesExe','P34_AyudaUtilesGra','P35_AyudaLentesExe','P35_AyudaLentesGra',
            'P36_AyudaTransporteExe','P36_AyudaTransporteGra','P37_AyudaGastoFunExe','P37_AyudaGastoFunGra',
            'P38_OtrosingresosExe','P38_OtrosingresosGra','P39_JubPensionRetExe','P39_JubPensionRetGra',
            'P44_JubiPensionParExe','P44_JubiPensionParGra','P45_IngresosPorBienesExe','P45_IngresosPorBienesGra',
            'P46_IngresosAsimSalariosExe','P46_IngresosAsimSalariosGra','P47_AlimentacionExe','P47_AlimentacionGra',
            'P48_HabitacionExe','P48_HabitacionGra','P49_PremiosAsistenciaExe','P49_PremiosAsistenciaGra',
            'P51_PagosGratificacionesParExe','P51_PagosGratificacionesParGra',
            // 135-235: Deducciones D01-D101
            'D01_SeguroSocial','D02_ISR','D03_ApoRetiro','D04_OtrasDeducciones','D05_FondoVivienda',
            'D06_Incapacidad','D07_PensionAlimenticia','D08_Renta','D09_INFONAVIT','D10_CreditoVivienda',
            'D11_INFONACOT','D12_AnticipoSalarios','D13_PagoAdelantado','D14_Errores','D15_Perdidas',
            'D16_Averias','D17_AdquisicionProd','D18_CajaAhorro','D19_CuotasSindicales','D20_Ausentismo',
            'D21_CuotaObreroPatronal','D22_ImpuestosLocales','D23_AportacionesVoluntarias','D24_AguinaldoNto',
            'D25_Aguinaldo','D26_UtilidadesNto','D27_Utilidades','D28_GastosMedicos','D29_FondodeAhorro',
            'D30_CajadeAhorro','D31_Contribuciones','D32_PremioPuntualidad','D33_SegurodeVida','D34_GastosMedMay',
            'D35_AjusteCuotasSindicales','D36_AjusteSubsidosIncapacidadExe','D37_Becas','D38_HorasExtra',
            'D39_HorasExtra2','D40_PrimDom','D41_PrimDom2','D42_PrimVacacional','D43_PrimVacacional2',
            'D44_Antiguedad','D45_Antiguedad2','D46_PagoporSeparacion','D47_PagoporSeparacion2','D48_SeguroRetiro',
            'D49_Indemnizaciones','D50_Indemnizaciones2','D51_ReembolsoporFuneral','D52_AjusteSeguroSocial',
            'D53_Comisiones','D54_ValesDespensa','D55_ValesRestaurante','D56_ValesGasolina','D57_ValesRopa',
            'D58_AyudaRenta','D59_AyudaUtiles','D60_AyudaLentes','D61_AyudaTransporte','D62_AyudaGastoFuneral',
            'D63_Otrosingresos','D64_Otrosingresos2','D65_JubilacionesPensionesyRetiro','D66_JubilacionesPensionesyRetiro2',
            'D67_PagosSepAcumulable','D68_PagosSepNoAcumulable','D69_JubPenyRetAcum','D70_JubPenyRetNoAcum',
            'D71_SubsidioEmpleoEntregado','D72_IngresosAccionesBienesnto','D73_IngresosAccionesBienes',
            'D74_AlimentacionExcento','D75_Alimentacion','D76_HabilitacionExcento','D77_Habilitacion',
            'D78_PremiosAsistencia','D79_PagosDistintos','D80_ViaticosNoComprobandos','D81_ViaicosAnticipados',
            'D82_FondoAhorro','D83_CadaAhorro','D84_PrimaSeguroVida','D85_SeguroGastosMedicosMay',
            'D86_AjusteSubsidosIncapacidadGra','D87_BecasTrabHijos','D88_SeguroRetiro','D89_ValesDespensa',
            'D90_ValesRestaurante','D91_ValesGasolina','D92_ValesRopa','D93_AyudaRenta','D94_AyudaArtEscolares',
            'D95_AyudaAnteojos','D96_AyudaTransporte','D97_AyudaGastosFuneral','D98_IngresosAsimilados',
            'D99_IngresosSueldoSalarios','D100_AjusteViaticos','D101_IsrRetEjercicioAnt',
            // 236-241: Otros Pagos
            'OP999_PagosDistintos','OP001_ReintegroISR_Exceso','OP002_SubsidioEmpleo',
            'OP003_Viaticos','OP004_SaldoAFavor','OP005_ReintegroISR_Retenido',
            // 242-247: Estado y relaciones
            'F.Cancel','Año Cancelacion','UUID Relacionado','Tipo Relacion',
            'Fecha UUID Relacionado','Status UUID Relacionado',
            // 248-252: Calculados
            'PERCEPCIONES NETAS','TIPO','MES','AÑO','MES TEXTO',
        ];
    }

    public function array(): array
    {
        return array_map(fn($r) => [
            // 1-24
            $r['estado_sat'],        $r['fecha_timbrado'],    $r['serie_folio'],       $r['uuid'],
            $r['rfc_receptor'],      $r['nombre_receptor'],   $r['rfc_emisor'],        $r['registro_patronal'],
            $r['tipo_nomina'],       $r['fecha_pago'],        $r['fecha_inicial_pago'],$r['fecha_final_pago'],
            $r['dias_pagados'],      $r['total_percepciones'],$r['total_deducciones'], $r['total_otros_pagos'],
            $r['subtotal'],          $r['descuento'],         $r['isr_xml'],           $r['total_cfdi'],
            $r['metodo_pago'],       $r['tipo_comprobante'],  $r['version_nomina'],    $r['moneda'],
            // 25-35
            $r['curp'],              $r['nss'],               $r['fecha_inicio_rel'],  $r['sindicalizado'],
            $r['tipo_regimen'],      $r['departamento'],      $r['puesto'],            $r['periodicidad_pago'],
            $r['salario_base'],      $r['salario_diario_int'],$r['clave_ent_fed'],
            // 36-52
            $r['total_sueldos'],     $r['total_separacion_ind'],  $r['total_jubilacion'],
            $r['total_gravado_perc'],$r['total_exento_perc'],
            $r['total_una_exhibicion'],$r['total_parcialidad'],   $r['monto_diario'],
            $r['ingreso_acum_jub'],  $r['ingreso_no_acum_jub'],
            $r['total_pagado_sep'],  $r['num_anos_servicio'],     $r['ultimo_sueldo_mens'],
            $r['ingreso_acum_sep'],  $r['ingreso_no_acum_sep'],
            $r['total_otras_deducc'],$r['total_impuesto_ret_ded'],
            // 53-134: P01-P51
            $r['p01e'],$r['p01g'], $r['p02e'],$r['p02g'], $r['p03e'],$r['p03g'],
            $r['p04e'],$r['p04g'], $r['p05e'],$r['p05g'], $r['p06e'],$r['p06g'],
            $r['p09e'],$r['p09g'], $r['p10e'],$r['p10g'], $r['p11e'],$r['p11g'],
            $r['p12e'],$r['p12g'], $r['p13e'],$r['p13g'], $r['p14e'],$r['p14g'],
            $r['p15e'],$r['p15g'], $r['p19e'],$r['p19g'], $r['p20e'],$r['p20g'],
            $r['p21e'],$r['p21g'], $r['p22e'],$r['p22g'], $r['p23e'],$r['p23g'],
            $r['p24e'],$r['p24g'], $r['p25e'],$r['p25g'], $r['p26e'],$r['p26g'],
            $r['p27e'],$r['p27g'], $r['p28e'],$r['p28g'], $r['p29e'],$r['p29g'],
            $r['p30e'],$r['p30g'], $r['p31e'],$r['p31g'], $r['p32e'],$r['p32g'],
            $r['p33e'],$r['p33g'], $r['p34e'],$r['p34g'], $r['p35e'],$r['p35g'],
            $r['p36e'],$r['p36g'], $r['p37e'],$r['p37g'], $r['p38e'],$r['p38g'],
            $r['p39e'],$r['p39g'], $r['p44e'],$r['p44g'], $r['p45e'],$r['p45g'],
            $r['p46e'],$r['p46g'], $r['p47e'],$r['p47g'], $r['p48e'],$r['p48g'],
            $r['p49e'],$r['p49g'], $r['p51e'],$r['p51g'],
            // 135-235: D01-D101
            $r['d01'],$r['d02'],$r['d03'],$r['d04'],$r['d05'],$r['d06'],$r['d07'],$r['d08'],
            $r['d09'],$r['d10'],$r['d11'],$r['d12'],$r['d13'],$r['d14'],$r['d15'],$r['d16'],
            $r['d17'],$r['d18'],$r['d19'],$r['d20'],$r['d21'],$r['d22'],$r['d23'],$r['d24'],
            $r['d25'],$r['d26'],$r['d27'],$r['d28'],$r['d29'],$r['d30'],$r['d31'],$r['d32'],
            $r['d33'],$r['d34'],$r['d35'],$r['d36'],$r['d37'],$r['d38'],$r['d39'],$r['d40'],
            $r['d41'],$r['d42'],$r['d43'],$r['d44'],$r['d45'],$r['d46'],$r['d47'],$r['d48'],
            $r['d49'],$r['d50'],$r['d51'],$r['d52'],$r['d53'],$r['d54'],$r['d55'],$r['d56'],
            $r['d57'],$r['d58'],$r['d59'],$r['d60'],$r['d61'],$r['d62'],$r['d63'],$r['d64'],
            $r['d65'],$r['d66'],$r['d67'],$r['d68'],$r['d69'],$r['d70'],$r['d71'],$r['d72'],
            $r['d73'],$r['d74'],$r['d75'],$r['d76'],$r['d77'],$r['d78'],$r['d79'],$r['d80'],
            $r['d81'],$r['d82'],$r['d83'],$r['d84'],$r['d85'],$r['d86'],$r['d87'],$r['d88'],
            $r['d89'],$r['d90'],$r['d91'],$r['d92'],$r['d93'],$r['d94'],$r['d95'],$r['d96'],
            $r['d97'],$r['d98'],$r['d99'],$r['d100'],$r['d101'],
            // 236-241: Otros Pagos
            $r['op999'],$r['op001'],$r['op002'],$r['op003'],$r['op004'],$r['op005'],
            // 242-247: Estado y relaciones
            $r['fecha_cancelacion'],$r['anio_cancelacion'],$r['uuid_relacionado'],
            $r['tipo_relacion'],$r['fecha_relacionado'],$r['status_relacionado'],
            // 248-252: Calculados
            $r['percepciones_netas'],$r['tipo'],$r['mes'],$r['anio'],$r['mes_texto'],
        ], $this->rows);
    }

    public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet): array
    {
        $last = count($this->rows) + 1;
        // Header row: dark background, white bold text
        $sheet->getStyle('A1:IZ1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '2E4053']],
        ]);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:IZ{$last}");
        return [];
    }
}

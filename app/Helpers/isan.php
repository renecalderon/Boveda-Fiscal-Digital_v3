<?php

$UMAs = array(
	"2014" => array(
		"UMA" => "67.29",
		"FechaInicio" => "2014-01-01",
		"FechaFin" => "2014-12-31",
		"Identificable" => "3210",
		"Reportable" => "6420",
	),
	"2015" => array(
		"UMA" => "70.10",
		"FechaInicio" => "2015-01-01",
		"FechaFin" => "2016-01-31",
		"Identificable" => "3210",
		"Reportable" => "6420",
	),
	"2016" => array(
		"UMA" => "73.04",
		"FechaInicio" => "2016-02-01",
		"FechaFin" => "2017-01-31",
		"Identificable" => "3210",
		"Reportable" => "6420",
	),
	"2017" => array(
		"UMA" => "75.49",
		"FechaInicio" => "2017-02-01",
		"FechaFin" => "2018-01-31",
		"Identificable" => "3210",
		"Reportable" => "6420",
	),
	"2018" => array(
		"UMA" => "80.60",
		"FechaInicio" => "2018-02-01",
		"FechaFin" => "2019-01-31",
		"Identificable" => "3210",
		"Reportable" => "6420",
	),
	"2019" => array(
		"UMA" => "84.49",
		"FechaInicio" => "2019-02-01",
		"FechaFin" => "2020-01-31",
		"Identificable" => "3210",
		"Reportable" => "6420",
	),
	"2020" => array(
		"UMA" => "86.88",
		"FechaInicio" => "2020-02-01",
		"FechaFin" => "2021-01-31",
		"Identificable" => "3210",
		"Reportable" => "6420",
	),
	"2021" => array(
		"UMA" => "89.62",
		"FechaInicio" => "2021-02-01",
		"FechaFin" => "2022-01-31",
		"Identificable" => "3210",
		"Reportable" => "6420",
	),
	"2022" => array(
		"UMA" => "96.22",
		"FechaInicio" => "2022-02-01",
		"FechaFin" => "2023-01-31",
		"Identificable" => "3210",
		"Reportable" => "6420",
	),
	"2023" => array(
		"UMA" => "103.74",
		"FechaInicio" => "2023-02-01",
		"FechaFin" => "2024-01-31",
		"Identificable" => "3210",
		"Reportable" => "6420",
	),
	"2024" => array(
		"UMA" => "108.57",
		"FechaInicio" => "2024-02-01",
		"FechaFin" => "2025-01-31",
		"Identificable" => "3210",
		"Reportable" => "6420",
	),
	"2025" => array(
		"UMA" => "113.14",
		"FechaInicio" => "2025-02-01",
		"FechaFin" => "2026-01-31",
		"Identificable" => "3210",
		"Reportable" => "6420",
	),
	"2026" => array(
		"UMA" => "117.31",
		"FechaInicio" => "2026-02-01",
		"FechaFin" => "2027-01-31",
		"Identificable" => "3210",
		"Reportable" => "6420",
	),
);

function ObtenerValorUMA($FechaFactura, $UMAs) {
	global $UMAs;
	
	$ValorUMA = [];
	$FechaFactura = strtotime(preg_replace("/T.*$/", "",$FechaFactura));
	foreach ($UMAs as $key => $valor) {		
		$FechaInicio = strtotime($valor['FechaInicio']);
		$FechaFin = strtotime($valor['FechaFin']);

		if ($FechaFactura >= $FechaInicio AND $FechaFactura <= $FechaFin) {
			$ValorUMA['Identificable'] = $valor['UMA'] * $valor['Identificable'];
			$ValorUMA['Reportable'] = $valor['UMA'] * $valor['Reportable'];
		}
	}
	return $ValorUMA;
}

//function ObtenerBaseISAN($Total, $SubTotal, $AnioFactura, $ClaveVehicular, $UUID){
function ObtenerBaseISAN($ClaveVehicular, $DatosXML){
	$Total = floatval($DatosXML['comprobante']['@total']);
	$SubTotal = floatval($DatosXML['comprobante']['@subTotal']);
	$AnioFactura = date("Y", strtotime($DatosXML['comprobante']['@fecha']));

	$BaseISAN = 0;
	$MontoISAN = 0;
	$DOF = 0;
	$ClaveVehicular = substr($ClaveVehicular,0,1);

	switch ($AnioFactura) {
		case '2025':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {
				
				$LimiteInferior = "0.01";
				$LimiteSuperior = "370741.94";
				$CuotaFija = "0";
				$Tasa = "0.02"; //2%
				$Factor = "1";

				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "343900.24";
				$LimiteSuperior50 = "435606.98";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "370741.95";
				$LimiteSuperior = "444890.26";
				$CuotaFija = "7414.71";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "343900.24";
				$LimiteSuperior50 = "435606.98";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "444890.27";
				$LimiteSuperior = "519038.86";
				$CuotaFija = "11122.30";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "519038.87";
				$LimiteSuperior = "667335.21";
				$CuotaFija = "18537.12";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "667335.22"; 
				$CuotaFija = "40718.53";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "1023744.62"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}

			$LimiteNoPagoISAN = "343900.23";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0; // No causa ISAN
			} else {
				// Calcular el ISAN según el tipo de vehículo
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0; // Vehículos exentos
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05; // Camionetas de carga: 5%
				} else {
					// Automóviles: calcular según tramo
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;

		case '2024':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {
				
				$LimiteInferior = "0.01";
				$LimiteSuperior = "353896.47";
				$CuotaFija = "0";
				$Tasa = "0.02"; //2%
				$Factor = "1";

				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "328965.22";
				$LimiteSuperior50 = "416689.29";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "353896.48";
				$LimiteSuperior = "424675.70";
				$CuotaFija = "7077.81";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "328965.22";
				$LimiteSuperior50 = "416689.29";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "424675.71";
				$LimiteSuperior = "495455.19";
				$CuotaFija = "10616.93";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "495455.20";
				$LimiteSuperior = "637013.37";
				$CuotaFija = "17694.85";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "637013.38"; 
				$CuotaFija = "38928.53";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "977228.54"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}

			$LimiteNoPagoISAN = "328965.21";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0; // No causa ISAN
			} else {
				// Calcular el ISAN según el tipo de vehículo
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0; // Vehículos exentos
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05; // Camionetas de carga: 5%
				} else {
					// Automóviles: calcular según tramo
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;
		
		case '2023':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {
				
				$LimiteInferior = "0.01";
				$LimiteSuperior = "339469.04";
				$CuotaFija = "0";
				$Tasa = "0.02"; //2%
				$Factor = "1";

				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "315342.43";
				$LimiteSuperior50 = "399433.75";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "339469.05";
				$LimiteSuperior = "407362.78";
				$CuotaFija = "6789.27";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "315342.43";
				$LimiteSuperior50 = "399433.75";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "407362.79";
				$LimiteSuperior = "475256.78";
				$CuotaFija = "10184.11";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "475256.79";
				$LimiteSuperior = "611044.00";
				$CuotaFija = "16973.48";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "611044.01"; 
				$CuotaFija = "37341.52";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "937389.49"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}

			$LimiteNoPagoISAN = "315342.42";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;

		case '2022':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {
				
				$LimiteInferior = "0.01";
				$LimiteSuperior = "313163.32";
				$CuotaFija = "0";
				$Tasa = "0.02"; //2%
				$Factor = "1";

				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "292552.58";
				$LimiteSuperior50 = "370566.61";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "313163.33";
				$LimiteSuperior = "375495.92";
				$CuotaFija = "6263.16";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "292552.57";
				$LimiteSuperior50 = "370556.61";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "375795.93";
				$LimiteSuperior = "438428.76";
				$CuotaFija = "9394.94";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "438428.77";
				$LimiteSuperior = "563693.73";
				$CuotaFija = "15658.19";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "563693.74"; 
				$CuotaFija = "34447.90";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "864750.45"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}

			$LimiteNoPagoISAN = "292552.57";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;
		
		case '2021':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {
				
				$LimiteInferior = "0.01";
				$LimiteSuperior = "294797.44";
				$CuotaFija = "0";
				$Tasa = "0.02"; //2%
				$Factor = "1";

				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "272471.44";
				$LimiteSuperior50 = "345130.49";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "294797.45";
				$LimiteSuperior = "353756.87";
				$CuotaFija = "5895.85";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "272471.43";
				$LimiteSuperior50 = "345130.49";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "353756.88";
				$LimiteSuperior = "412716.52";
				$CuotaFija = "8843.96";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "412716.53";
				$LimiteSuperior = "530635.16";
				$CuotaFija = "14739.89";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;	
				}

				$LimiteInferior = "530635.17"; 
				$CuotaFija = "32427.66";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "814036.01"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;					
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}

			$LimiteNoPagoISAN = "272471.43";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;

		case '2020':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {
				
				$LimiteInferior = "0.01";
				$LimiteSuperior = "283241.20";
				$CuotaFija = "0";
				$Tasa = "0.02"; //2%
				$Factor = "1";

				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "263690.55";
				$LimiteSuperior50 = "334008.02";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "283241.21";
				$LimiteSuperior = "339889.38";
				$CuotaFija = "5664.73";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "263690.55";
				$LimiteSuperior50 = "334008.02";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "339889.39";
				$LimiteSuperior = "396537.78";
				$CuotaFija = "8497.27";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "396537.79";
				$LimiteSuperior = "509833.94";
				$CuotaFija = "14162.08";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;	
				}

				$LimiteInferior = "509833.95"; 
				$CuotaFija = "31156.48";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "782125.30"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;					
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}

			$LimiteNoPagoISAN = "263690.54";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;

		case '2019':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {
				
				$LimiteInferior = "0.01";
				$LimiteSuperior = "274964.76";
				$CuotaFija = "0";
				$Tasa = "0.02"; //2%
				$Factor = "1";

				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "256084.83";
				$LimiteSuperior50 = "324374.11";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "274964.77";
				$LimiteSuperior = "329957.65";
				$CuotaFija = "5499.20";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "256084.83";
				$LimiteSuperior50 = "324374.11";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "329957.66";
				$LimiteSuperior = "384950.76";
				$CuotaFija = "8248.98";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "384950.77";
				$LimiteSuperior = "494936.36";
				$CuotaFija = "13748.26";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;	
				}

				$LimiteInferior = "494936.37"; 
				$CuotaFija = "30246.07";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "723804.80"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;					
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}

			$LimiteNoPagoISAN = "256084.82";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;


		case '2018':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {			

				$LimiteInferior = "0.01";
				$LimiteSuperior = "262120.84";
				$CuotaFija = "0";
				$Tasa = "0.02"; // 2%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "244565.78";
				$LimiteSuperior50 = "309783.32";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "262120.85";
				$LimiteSuperior = "314544.95";
				$CuotaFija = "5242.33";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "244565.78";
				$LimiteSuperior50 = "309783.32";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "314544.96";
				$LimiteSuperior = "366969.27";
				$CuotaFija = "7863.66";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "366969.28";
				$LimiteSuperior = "471817.31";
				$CuotaFija = "13106.06";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;		
				}

				$LimiteInferior = "471817.32"; 
				$CuotaFija = "28833.24";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "723804.80"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}

			$LimiteNoPagoISAN = "244565.77";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;

		case '2017':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {

				$LimiteInferior = "0.01";
				$LimiteSuperior = "246423.65";
				$CuotaFija = "0";
				$Tasa = "0.02"; // 2%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "229359.26";
				$LimiteSuperior50 = "290521.73";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "246423.66";
				$LimiteSuperior = "295708.33";
				$CuotaFija = "4928.39";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "229359.26";
				$LimiteSuperior50 = "290521.73";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "295708.34";
				$LimiteSuperior = "344993.20";
				$CuotaFija = "7392.74";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "344993.21";
				$LimiteSuperior = "443562.39";
				$CuotaFija = "12321.20";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;		
				}

				$LimiteInferior = "443562.40"; 
				$CuotaFija = "27106.55";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "680459.53"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}

			$LimiteNoPagoISAN = "229359.25";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;

		case '2016':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {

				$LimiteInferior = "0.01";
				$LimiteSuperior = "239106.98";
				$CuotaFija = "0";
				$Tasa = "0.02"; // 2%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "222032.20";
				$LimiteSuperior50 = "281240.78";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "239106.99";
				$LimiteSuperior = "286928.32";
				$CuotaFija = "4782.06";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "222032.20";
				$LimiteSuperior50 = "281240.78";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "286928.33";
				$LimiteSuperior = "334749.85";
				$CuotaFija = "7173.24";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "334749.86";
				$LimiteSuperior = "430392.38";
				$CuotaFija = "11955.37";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;		
				}

				$LimiteInferior = "430392.39"; 
				$CuotaFija = "26301.72";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "660255.71"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}					

			$LimiteNoPagoISAN = "222032.19";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;

		case '2015':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {

				$LimiteInferior = "0.01";
				$LimiteSuperior = "233343.40";
				$CuotaFija = "0";
				$Tasa = "0.02"; // 2%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "217231.39";
				$LimiteSuperior50 = "275159.75";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "233343.41";
				$LimiteSuperior = "280012.02";
				$CuotaFija = "4666.79";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "217231.39";
				$LimiteSuperior50 = "275159.75";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "280012.03";
				$LimiteSuperior = "326680.83";
				$CuotaFija = "7000.33";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "326680.84";
				$LimiteSuperior = "420017.94";
				$CuotaFija = "11667.19";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;		
				}

				$LimiteInferior = "420017.95"; 
				$CuotaFija = "25667.73";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "644,340.50"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}					

			$LimiteNoPagoISAN = "217231.38";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;

		case '2014':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {			

				$LimiteInferior = "0.01";
				$LimiteSuperior = "223744.75";
				$CuotaFija = "0";
				$Tasa = "0.02"; // 2%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "208555.48";
				$LimiteSuperior50 = "264170.27";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "223744.76";
				$LimiteSuperior = "268493.64";
				$CuotaFija = "4474.82";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "208555.48";
				$LimiteSuperior50 = "264170.27";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "268493.65";
				$LimiteSuperior = "313242.72";
				$CuotaFija = "6712.37";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "313242.73";
				$LimiteSuperior = "402740.38";
				$CuotaFija = "11187.26";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;		
				}

				$LimiteInferior = "402740.39"; 
				$CuotaFija = "24611.88";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "617835.36"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}					

			$LimiteNoPagoISAN = "208555.47";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;
	}
	
	// Retornar array con la base y el monto del ISAN
	return array(
		'Base' => round($BaseISAN, 2),
		'ISAN' => round($MontoISAN, 2)
	);
}

/*
function ObtenerBaseISAN($Total, $SubTotal, $AnioFactura, $ClaveVehicular, $UUID){
	$BaseISAN = 0;
	$MontoISAN = 0;
	$DOF = 0;
	$ClaveVehicular = substr($ClaveVehicular,0,1);

	switch ($AnioFactura) {
		case '2025':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {
				
				$LimiteInferior = "0.01";
				$LimiteSuperior = "370741.94";
				$CuotaFija = "0";
				$Tasa = "0.02"; //2%
				$Factor = "1";

				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "343900.24";
				$LimiteSuperior50 = "435606.98";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "370741.95";
				$LimiteSuperior = "444890.26";
				$CuotaFija = "7414.71";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "343900.24";
				$LimiteSuperior50 = "435606.98";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "444890.27";
				$LimiteSuperior = "519038.86";
				$CuotaFija = "11122.30";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "519038.87";
				$LimiteSuperior = "667335.21";
				$CuotaFija = "18537.12";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "667335.22"; 
				$CuotaFija = "40718.53";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "1023744.62"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}

			$LimiteNoPagoISAN = "343900.23";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0; // No causa ISAN
			} else {
				// Calcular el ISAN según el tipo de vehículo
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0; // Vehículos exentos
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05; // Camionetas de carga: 5%
				} else {
					// Automóviles: calcular según tramo
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;

		case '2024':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {
				
				$LimiteInferior = "0.01";
				$LimiteSuperior = "353896.47";
				$CuotaFija = "0";
				$Tasa = "0.02"; //2%
				$Factor = "1";

				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "328965.22";
				$LimiteSuperior50 = "416689.29";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "353896.48";
				$LimiteSuperior = "424675.70";
				$CuotaFija = "7077.81";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "328965.22";
				$LimiteSuperior50 = "416689.29";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "424675.71";
				$LimiteSuperior = "495455.19";
				$CuotaFija = "10616.93";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "495455.20";
				$LimiteSuperior = "637013.37";
				$CuotaFija = "17694.85";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "637013.38"; 
				$CuotaFija = "38928.53";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "977228.54"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}

			$LimiteNoPagoISAN = "328965.21";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0; // No causa ISAN
			} else {
				// Calcular el ISAN según el tipo de vehículo
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0; // Vehículos exentos
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05; // Camionetas de carga: 5%
				} else {
					// Automóviles: calcular según tramo
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;
		
		case '2023':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {
				
				$LimiteInferior = "0.01";
				$LimiteSuperior = "339469.04";
				$CuotaFija = "0";
				$Tasa = "0.02"; //2%
				$Factor = "1";

				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "315342.43";
				$LimiteSuperior50 = "399433.75";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "339469.05";
				$LimiteSuperior = "407362.78";
				$CuotaFija = "6789.27";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "315342.43";
				$LimiteSuperior50 = "399433.75";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "407362.79";
				$LimiteSuperior = "475256.78";
				$CuotaFija = "10184.11";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "475256.79";
				$LimiteSuperior = "611044.00";
				$CuotaFija = "16973.48";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "611044.01"; 
				$CuotaFija = "37341.52";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "937389.49"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}

			$LimiteNoPagoISAN = "315342.42";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;

		case '2022':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {
				
				$LimiteInferior = "0.01";
				$LimiteSuperior = "313163.32";
				$CuotaFija = "0";
				$Tasa = "0.02"; //2%
				$Factor = "1";

				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "292552.58";
				$LimiteSuperior50 = "370566.61";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "313163.33";
				$LimiteSuperior = "375495.92";
				$CuotaFija = "6263.16";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "292552.57";
				$LimiteSuperior50 = "370556.61";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "375795.93";
				$LimiteSuperior = "438428.76";
				$CuotaFija = "9394.94";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "438428.77";
				$LimiteSuperior = "563693.73";
				$CuotaFija = "15658.19";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "563693.74"; 
				$CuotaFija = "34447.90";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "864750.45"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}

			$LimiteNoPagoISAN = "292552.57";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;
		
		case '2021':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {
				
				$LimiteInferior = "0.01";
				$LimiteSuperior = "294797.44";
				$CuotaFija = "0";
				$Tasa = "0.02"; //2%
				$Factor = "1";

				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "272471.44";
				$LimiteSuperior50 = "345130.49";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "294797.45";
				$LimiteSuperior = "353756.87";
				$CuotaFija = "5895.85";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "272471.43";
				$LimiteSuperior50 = "345130.49";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "353756.88";
				$LimiteSuperior = "412716.52";
				$CuotaFija = "8843.96";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "412716.53";
				$LimiteSuperior = "530635.16";
				$CuotaFija = "14739.89";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;	
				}

				$LimiteInferior = "530635.17"; 
				$CuotaFija = "32427.66";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "814036.01"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;					
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}

			$LimiteNoPagoISAN = "272471.43";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;

		case '2020':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {
				
				$LimiteInferior = "0.01";
				$LimiteSuperior = "283241.20";
				$CuotaFija = "0";
				$Tasa = "0.02"; //2%
				$Factor = "1";

				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "263690.55";
				$LimiteSuperior50 = "334008.02";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "283241.21";
				$LimiteSuperior = "339889.38";
				$CuotaFija = "5664.73";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "263690.55";
				$LimiteSuperior50 = "334008.02";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "339889.39";
				$LimiteSuperior = "396537.78";
				$CuotaFija = "8497.27";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "396537.79";
				$LimiteSuperior = "509833.94";
				$CuotaFija = "14162.08";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;	
				}

				$LimiteInferior = "509833.95"; 
				$CuotaFija = "31156.48";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "782125.30"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;					
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}

			$LimiteNoPagoISAN = "263690.54";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;

		case '2019':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {
				
				$LimiteInferior = "0.01";
				$LimiteSuperior = "274964.76";
				$CuotaFija = "0";
				$Tasa = "0.02"; //2%
				$Factor = "1";

				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "256084.83";
				$LimiteSuperior50 = "324374.11";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "274964.77";
				$LimiteSuperior = "329957.65";
				$CuotaFija = "5499.20";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "256084.83";
				$LimiteSuperior50 = "324374.11";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "329957.66";
				$LimiteSuperior = "384950.76";
				$CuotaFija = "8248.98";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "384950.77";
				$LimiteSuperior = "494936.36";
				$CuotaFija = "13748.26";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;	
				}

				$LimiteInferior = "494936.37"; 
				$CuotaFija = "30246.07";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "723804.80"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;					
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}

			$LimiteNoPagoISAN = "256084.82";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;


		case '2018':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {			

				$LimiteInferior = "0.01";
				$LimiteSuperior = "262120.84";
				$CuotaFija = "0";
				$Tasa = "0.02"; // 2%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "244565.78";
				$LimiteSuperior50 = "309783.32";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "262120.85";
				$LimiteSuperior = "314544.95";
				$CuotaFija = "5242.33";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "244565.78";
				$LimiteSuperior50 = "309783.32";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "314544.96";
				$LimiteSuperior = "366969.27";
				$CuotaFija = "7863.66";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "366969.28";
				$LimiteSuperior = "471817.31";
				$CuotaFija = "13106.06";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;		
				}

				$LimiteInferior = "471817.32"; 
				$CuotaFija = "28833.24";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "723804.80"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}

			$LimiteNoPagoISAN = "244565.77";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;

		case '2017':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {

				$LimiteInferior = "0.01";
				$LimiteSuperior = "246423.65";
				$CuotaFija = "0";
				$Tasa = "0.02"; // 2%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "229359.26";
				$LimiteSuperior50 = "290521.73";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "246423.66";
				$LimiteSuperior = "295708.33";
				$CuotaFija = "4928.39";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "229359.26";
				$LimiteSuperior50 = "290521.73";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "295708.34";
				$LimiteSuperior = "344993.20";
				$CuotaFija = "7392.74";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "344993.21";
				$LimiteSuperior = "443562.39";
				$CuotaFija = "12321.20";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;		
				}

				$LimiteInferior = "443562.40"; 
				$CuotaFija = "27106.55";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "680459.53"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}

			$LimiteNoPagoISAN = "229359.25";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;

		case '2016':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {

				$LimiteInferior = "0.01";
				$LimiteSuperior = "239106.98";
				$CuotaFija = "0";
				$Tasa = "0.02"; // 2%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "222032.20";
				$LimiteSuperior50 = "281240.78";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "239106.99";
				$LimiteSuperior = "286928.32";
				$CuotaFija = "4782.06";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "222032.20";
				$LimiteSuperior50 = "281240.78";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "286928.33";
				$LimiteSuperior = "334749.85";
				$CuotaFija = "7173.24";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "334749.86";
				$LimiteSuperior = "430392.38";
				$CuotaFija = "11955.37";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;		
				}

				$LimiteInferior = "430392.39"; 
				$CuotaFija = "26301.72";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "660255.71"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}					

			$LimiteNoPagoISAN = "222032.19";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;

		case '2015':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {

				$LimiteInferior = "0.01";
				$LimiteSuperior = "233343.40";
				$CuotaFija = "0";
				$Tasa = "0.02"; // 2%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "217231.39";
				$LimiteSuperior50 = "275159.75";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "233343.41";
				$LimiteSuperior = "280012.02";
				$CuotaFija = "4666.79";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "217231.39";
				$LimiteSuperior50 = "275159.75";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "280012.03";
				$LimiteSuperior = "326680.83";
				$CuotaFija = "7000.33";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "326680.84";
				$LimiteSuperior = "420017.94";
				$CuotaFija = "11667.19";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;		
				}

				$LimiteInferior = "420017.95"; 
				$CuotaFija = "25667.73";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "644,340.50"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}					

			$LimiteNoPagoISAN = "217231.38";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;

		case '2014':

			if ($ClaveVehicular != "1" AND $ClaveVehicular != "6") {			

				$LimiteInferior = "0.01";
				$LimiteSuperior = "223744.75";
				$CuotaFija = "0";
				$Tasa = "0.02"; // 2%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "208555.48";
				$LimiteSuperior50 = "264170.27";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

				$LimiteInferior = "223744.76";
				$LimiteSuperior = "268493.64";
				$CuotaFija = "4474.82";
				$Tasa = "0.05"; // 5%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				// Excepcion para el 50% de ISAN
				$LimiteInferior50 = "208555.48";
				$LimiteSuperior50 = "264170.27";
				$Tasa50 = "0.5"; //50%

				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					if ($DOF >= $LimiteInferior50 AND $DOF <= $LimiteSuperior50) {
						// Aplicando el 50% de descuento al ISAN
						$DOF = round(-(( (-$LimiteInferior*$Tasa*$Factor*$Tasa50)+($CuotaFija*$Factor*$Tasa50))-$SubTotal)/(($Tasa*$Factor*$Tasa50)+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}	
				}

				$LimiteInferior = "268493.65";
				$LimiteSuperior = "313242.72";
				$CuotaFija = "6712.37";
				$Tasa = "0.10"; // 10%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;
				}

				$LimiteInferior = "313242.73";
				$LimiteSuperior = "402740.38";
				$CuotaFija = "11187.26";
				$Tasa = "0.15"; // 15%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);
				if ($DOF >= $LimiteInferior AND $DOF < $LimiteSuperior) {
					$BaseISAN = $DOF;		
				}

				$LimiteInferior = "402740.39"; 
				$CuotaFija = "24611.88";
				$Tasa = "0.17"; // 17%
				$Factor = "1";	
				$DOF = round(-(((-$LimiteInferior*$Tasa*$Factor)+($CuotaFija*$Factor))-$SubTotal)/(($Tasa*$Factor)+1), 2);

				$LimiteExcepcion = "617835.36"; //  Si el precio del automóvil es superior a $723,804.80 se reducirá del monto del impuesto determinado la cantidad que resulte de aplicar el 7% sobre la diferencia entre el precio de la unidad y los $723, 804.80
				$TasaExcepcion = "0.07"; // 7%

				if ($DOF >= $LimiteInferior) {
					if ($DOF >= $LimiteExcepcion) {
						$DOF = round(-((((-$LimiteInferior*$Tasa)+$CuotaFija)-(-$LimiteExcepcion*$TasaExcepcion))*$Factor-$SubTotal)/(($Tasa-$TasaExcepcion)*$Factor+1), 2);
						$BaseISAN = $DOF;
					}else{
						$BaseISAN = $DOF;
					}
				}

			}elseif ($ClaveVehicular == "1") {
				$TasaCamion = "0.05"; // 5% para camionetas de carga
				$Factor = "1";
				$BaseISAN = $SubTotal/(1+($TasaCamion*$Factor));
			}elseif ($ClaveVehicular == "6") {
				$BaseISAN = $SubTotal;
			}					

			$LimiteNoPagoISAN = "208555.47";
			if ($BaseISAN <= $LimiteNoPagoISAN) {
				$BaseISAN = $SubTotal;
				$MontoISAN = 0;
			} else {
				if ($ClaveVehicular == "6") {
					$MontoISAN = 0;
				} elseif ($ClaveVehicular == "1") {
					$MontoISAN = $BaseISAN * 0.05;
				} else {
					$MontoISAN = $SubTotal - $BaseISAN;
				}
			}
		break;
	}
	
	// Retornar array con la base y el monto del ISAN
	return array(
		'Base' => round($BaseISAN, 2),
		'ISAN' => round($MontoISAN, 2)
	);
}
*/

?>
<?php
/**
 * Convert XML string to array.
 *
 * @param string $xmlString
 * @return array
 */
if (!function_exists('xmlToArray')) {
    function xmlToArray($xml, $options = []) {
        $defaults = array(
            'namespaceSeparator' => ':',
            'attributePrefix' => '@',
            'alwaysArray' => array(),
            'autoArray' => true,
            'textContent' => '$',
            'autoText' => true,
            'keySearch' => false,
            'keyReplace' => false
        );
        $options = array_merge($defaults, $options);
        $namespaces = $xml->getDocNamespaces(TRUE);
        $namespaces[''] = null; //add base (empty) namespace
     
        //get attributes from all namespaces
        $attributesArray = array();
        foreach ($namespaces as $prefix => $namespace) {
            foreach ($xml->attributes($namespace) as $attributeName => $attribute) {
                //replace characters in attribute name
                if ($options['keySearch']) $attributeName =
                        str_replace($options['keySearch'], $options['keyReplace'], $attributeName);
                $attributeKey = $options['attributePrefix']
                        . ($prefix ? $prefix . $options['namespaceSeparator'] : '')
                        . $attributeName;
            if (preg_match("/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i", $attribute)) {
                    $attribute = strtoupper($attribute);
                }
            $attributesArray[$attributeKey] = (string)$attribute;
            }
        }
     
        //get child nodes from all namespaces
        $tagsArray = array();
        foreach ($namespaces as $prefix => $namespace) {
            foreach ($xml->children($namespace) as $childXml) {
                // Recurse into child nodes
                $childArray = xmlToArray($childXml, $options);
            
                // Obtener la clave y el valor del primer elemento del array
                $childTagName = key($childArray);
                $childProperties = current($childArray);
            
                // Replace characters in tag name
                if ($options['keySearch']) {
                    $childTagName = str_replace($options['keySearch'], $options['keyReplace'], $childTagName);
                }
            
                // Add namespace prefix, if any
                if ($prefix) {
                    $childTagName = $prefix . $options['namespaceSeparator'] . $childTagName;
                }
            
                if (!isset($tagsArray[$childTagName])) {
                    // Only entry with this key
                    $tagsArray[$childTagName] = in_array($childTagName, $options['alwaysArray']) || !$options['autoArray']
                        ? array($childProperties)
                        : $childProperties;
                } elseif (
                    is_array($tagsArray[$childTagName]) && array_keys($tagsArray[$childTagName]) === range(0, count($tagsArray[$childTagName]) - 1)
                ) {
                    // Key already exists and is integer indexed array
                    $tagsArray[$childTagName][] = $childProperties;
                } else {
                    // Key exists so convert to integer indexed array with previous value in position 0
                    $tagsArray[$childTagName] = array($tagsArray[$childTagName], $childProperties);
                }
            }
        }
     
        //get text content of node
        $textContentArray = array();
        $plainText = trim((string)$xml);
        if ($plainText !== '') $textContentArray[$options['textContent']] = $plainText;
     
        //stick it all together
        $propertiesArray = !$options['autoText'] || $attributesArray || $tagsArray || ($plainText === '')
                ? array_merge($attributesArray, $tagsArray, $textContentArray) : $plainText;
     
        //return node as array
        return array(
            $xml->getName() => $propertiesArray
        );
    }
}


if (!function_exists('arrayMinus')) {
    function arrayMinus($arr, $case=CASE_LOWER)
    {
        return array_map(function($item)use($case){
        if(is_array($item))
            $item = arrayMinus($item, $case);
            return $item;
        },array_change_key_case($arr, $case));
    }
}

if (!function_exists('consultaSAT')) {
    function consultaSAT($datosXML){
        $re = str_replace("&","&amp;", $datosXML['comprobante']['cfdi:emisor']['@rfc']);
        $rr = str_replace("&","&amp;", $datosXML['comprobante']['cfdi:receptor']['@rfc']);
        $total = $datosXML['comprobante']['@total'];
        $uuid = $datosXML['_id'];
        $uuid = strtoupper($uuid);

        $qr="?re=$re&rr=$rr&tt=$total&id=$uuid";

    $msg = <<<EOD
        <soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:tem="http://tempuri.org/">
        <soapenv:Header/>
        <soapenv:Body>
            <tem:Consulta>
                <!--Optional:-->
                <tem:expresionImpresa><![CDATA[%%PRM%%]]></tem:expresionImpresa>
            </tem:Consulta>
        </soapenv:Body>
        </soapenv:Envelope>
    EOD;

        $msg = str_replace("%%PRM%%",$qr,$msg);
        try{
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_HEADER,1);
            curl_setopt($ch, CURLINFO_HEADER_OUT, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-type: text/xml;charset="utf-8"',
            'Accept: text/xml',
            'SOAPAction: http://tempuri.org/IConsultaCFDIService/Consulta',
            'cache-control: no-cache',
            'Host: consultaqr.facturaelectronica.sat.gob.mx'
                    ));
            $url = "https://consultaqr.facturaelectronica.sat.gob.mx/ConsultaCFDIService.svc";
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_POST, 1 );
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($ch, CURLOPT_VERBOSE, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $msg);
            $response = curl_exec($ch);
            $header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            $ret = substr($response, $header_size);
            $codigostatus=""; $escancelable="";
            $estado=""; $estatuscancelacion="";
            $validacionefos="";

            if (preg_match("/<a:CodigoEstatus>(.*)<\/a:CodigoEstatus>/",$ret,$match)) $codigostatus = $match[0];
            if (preg_match("/<a:EsCancelable>(.*)<\/a:EsCancelable>/",$ret,$match)) $escancelable = $match[0];
            if (preg_match("/<a:Estado>(.*)<\/a:Estado>/",$ret,$match)) $estado = $match[0];
            if (preg_match("/<a:EstatusCancelacion>(.*)<\/a:EstatusCancelacion>/",$ret,$match)) $estatuscancelacion = $match[0];
            if (preg_match("/<a:ValidacionEFOS>(.*)<\/a:ValidacionEFOS>/",$ret,$match)) $validacionefos = $match[0];
            $consultaSAT['CodigoEstatus'] = strip_tags($codigostatus);
            $consultaSAT['Estado'] = strip_tags($estado);
            $consultaSAT['EsCancelable'] = strip_tags($escancelable);
            $consultaSAT['EstatusCancelacion'] = strip_tags($estatuscancelacion);
            $consultaSAT['ValidacionEFOS'] = strip_tags($validacionefos);  // output 100 esta en lista negra, 200 no se encuentra en lista negra
            
        } catch(Exception $e){
            //ini_set( 'default_socket_timeout', $timeoutactual );
            $consultaSAT['CodigoEstatus'] = "Se genero un error con el SAT";
            $consultaSAT['Estado'] = "ERROR.";
            $consultaSAT['Errores'] = "- No se logro conectar con el SAT para consultar el estado de la factura, intente mas tarde<br>";
        }
        if ($consultaSAT['Estado'] == "No Encontrado"){
            $consultaSAT['Errores'] = "- Comprobante no encontrado en el SAT<br>";
        }
        return $consultaSAT;
    }
}

/**
 * Obtiene la categoría de un CFDI basado en su tipo de comprobante
 * 
 * @param mixed $cfdi Array con datos del CFDI o Modelo con propiedades
 * @return string Categoría del CFDI
 */
if (!function_exists('obtenerCategoriaCFDI')) {
    function obtenerCategoriaCFDI($cfdi) {
        if (empty($cfdi)) {
            return 'Desconocida';
        }

        // Obtener tipo de comprobante de diferentes formas
        $tipoComprobante = null;
        
        if (is_object($cfdi)) {
            $tipoComprobante = $cfdi->tipo_comprobante ?? $cfdi->{'@tipodecomprobante'} ?? null;
        } elseif (is_array($cfdi)) {
            $tipoComprobante = $cfdi['tipo_comprobante'] ?? $cfdi['@tipodecomprobante'] ?? $cfdi['comprobante']['@tipodecomprobante'] ?? null;
        }

        if (!$tipoComprobante) {
            return 'Desconocida';
        }

        $tipoComprobante = strtoupper($tipoComprobante);

        // Mapear tipos de comprobante a categorías
        switch ($tipoComprobante) {
            case 'I':
                return 'Factura';
            case 'E':
                // Podría ser egreso, aplicación de anticipo, etc.
                // Verificar si es anticipo
                if (is_object($cfdi)) {
                    $conceptos = $cfdi->conceptos ?? null;
                    if ($conceptos && strpos(json_encode($conceptos), '001100') !== false) {
                        return 'Anticipo';
                    }
                }
                return 'Egreso';
            case 'T':
                return 'Traslado';
            case 'N':
                return 'Nota de Crédito';
            case 'P':
                return 'Pago';
            default:
                return 'Desconocida';
        }
    }
}
/**
 * Sube el memory_limit solo si el nuevo valor es mayor al vigente.
 * En un queue worker el proceso se reutiliza entre jobs: si un job previo
 * dejó el límite en 2G y el uso actual supera lo solicitado, ini_set() para
 * bajarlo lanza "Failed to set memory limit". Nunca reducimos el límite.
 */
if (!function_exists('elevarMemoria')) {
    function elevarMemoria(string $limite): void
    {
        $aBytes = static function (string $valor): int {
            $valor = trim($valor);
            if ($valor === '-1') {
                return -1;
            }
            $numero = (int) $valor;
            return match (strtolower(substr($valor, -1))) {
                'g' => $numero * 1024 ** 3,
                'm' => $numero * 1024 ** 2,
                'k' => $numero * 1024,
                default => $numero,
            };
        };

        $actual = $aBytes((string) ini_get('memory_limit'));
        $nuevo  = $aBytes($limite);

        if ($actual === -1 || ($nuevo !== -1 && $nuevo <= $actual)) {
            return;
        }

        ini_set('memory_limit', $limite);
    }
}

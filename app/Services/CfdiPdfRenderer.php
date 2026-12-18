<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;

/**
 * Genera una representación impresa (PDF) de un CFDI a partir de su XML.
 *
 * Se usa como respaldo cuando el PDF original no está disponible en el bucket.
 * Soporta los distintos tipos de comprobante: Ingreso (I), Egreso (E),
 * Traslado (T), Pago (P) y Nómina (N), incluyendo sus complementos.
 */
class CfdiPdfRenderer
{
    /**
     * Devuelve los bytes del PDF generado a partir del contenido XML.
     * Lanza excepción si el XML no se puede interpretar.
     */
    public function renderFromXml(string $xml): string
    {
        $comp = $this->parse($xml);
        $data = $this->buildData($comp);

        $pdf = Pdf::loadView('pdf.cfdi', ['d' => $data])
            ->setPaper('letter')
            ->setOption('isRemoteEnabled', false);

        return $pdf->output();
    }

    // -------------------------------------------------------------------------
    // Parseo del XML a un arreglo normalizado (mismo formato que MongoDB:
    // prefijos y atributos en minúsculas, atributos con prefijo '@').
    // -------------------------------------------------------------------------

    private function parse(string $xml): array
    {
        $prev = libxml_use_internal_errors(true);
        $dom  = new \DOMDocument();
        $ok   = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (!$ok || $dom->documentElement === null) {
            throw new \RuntimeException('XML de CFDI no válido.');
        }

        return $this->elementToArray($dom->documentElement);
    }

    private function elementToArray(\DOMElement $el): array
    {
        $out = [];

        if ($el->hasAttributes()) {
            foreach ($el->attributes as $attr) {
                $out['@' . strtolower($attr->nodeName)] = $attr->nodeValue;
            }
        }

        foreach ($el->childNodes as $child) {
            if ($child->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }
            $name     = strtolower($child->nodeName);
            $childArr = $this->elementToArray($child);

            if (!array_key_exists($name, $out)) {
                $out[$name] = $childArr;
            } else {
                if (!isset($out[$name][0])) {
                    $out[$name] = [$out[$name]];
                }
                $out[$name][] = $childArr;
            }
        }

        return $out;
    }

    // -------------------------------------------------------------------------
    // Construcción del modelo de datos para la vista
    // -------------------------------------------------------------------------

    private function buildData(array $comp): array
    {
        $emisor    = (array) ($comp['cfdi:emisor'] ?? []);
        $receptor  = (array) ($comp['cfdi:receptor'] ?? []);
        $complement = (array) ($comp['cfdi:complemento'] ?? []);
        $tfd       = (array) ($complement['tfd:timbrefiscaldigital'] ?? []);

        $tipo = strtoupper((string) ($comp['@tipodecomprobante'] ?? ''));

        $data = [
            'tipo'            => $tipo,
            'tipo_label'      => $this->tipoLabel($tipo),
            'version'         => $comp['@version'] ?? '',
            'serie'           => $comp['@serie'] ?? '',
            'folio'           => $comp['@folio'] ?? '',
            'fecha'           => $this->fecha($comp['@fecha'] ?? ''),
            'lugar_expedicion' => $comp['@lugarexpedicion'] ?? '',
            'forma_pago'      => $comp['@formapago'] ?? '',
            'metodo_pago'     => $comp['@metodopago'] ?? '',
            'condiciones'     => $comp['@condicionesdepago'] ?? '',
            'moneda'          => $comp['@moneda'] ?? 'MXN',
            'tipo_cambio'     => $comp['@tipocambio'] ?? '',
            'exportacion'     => $comp['@exportacion'] ?? '',
            'no_certificado'  => $comp['@nocertificado'] ?? '',
            'sello_cfd'       => $comp['@sello'] ?? '',
            'subtotal'        => (float) ($comp['@subtotal'] ?? 0),
            'descuento'       => (float) ($comp['@descuento'] ?? 0),
            'total'           => (float) ($comp['@total'] ?? 0),
            'total_letra'     => $this->numeroALetras((float) ($comp['@total'] ?? 0), $comp['@moneda'] ?? 'MXN'),

            'emisor' => [
                'rfc'           => strtoupper($emisor['@rfc'] ?? ''),
                'nombre'        => $emisor['@nombre'] ?? '',
                'regimenfiscal' => $emisor['@regimenfiscal'] ?? '',
            ],
            'receptor' => [
                'rfc'              => strtoupper($receptor['@rfc'] ?? ''),
                'nombre'           => $receptor['@nombre'] ?? '',
                'domiciliofiscal'  => $receptor['@domiciliofiscalreceptor'] ?? '',
                'regimenfiscal'    => $receptor['@regimenfiscalreceptor'] ?? '',
                'usocfdi'          => $receptor['@usocfdi'] ?? '',
                'residenciafiscal' => $receptor['@residenciafiscal'] ?? '',
                'numregidtrib'     => $receptor['@numregidtrib'] ?? '',
            ],

            'conceptos'        => $this->conceptos($comp),
            'impuestos'        => $this->impuestos($comp),
            'relacionados'     => $this->relacionados($comp),

            'tfd' => [
                'uuid'            => strtoupper($tfd['@uuid'] ?? ''),
                'fechatimbrado'   => $this->fecha($tfd['@fechatimbrado'] ?? ''),
                'rfcprovcertif'   => $tfd['@rfcprovcertif'] ?? '',
                'sellocfd'        => $tfd['@sellocfd'] ?? '',
                'nocertificadosat' => $tfd['@nocertificadosat'] ?? '',
                'sellosat'        => $tfd['@sellosat'] ?? '',
                'version'         => $tfd['@version'] ?? '1.1',
            ],

            'pagos'  => $this->pagos($complement),
            'nomina' => $this->nomina($complement),
        ];

        $data['cadena_sat'] = $this->cadenaOriginalSat($data['tfd']);
        $data['qr']         = $this->qr($data, $emisor, $receptor);

        return $data;
    }

    private function tipoLabel(string $tipo): string
    {
        return [
            'I' => 'Ingreso',
            'E' => 'Egreso',
            'T' => 'Traslado',
            'P' => 'Pago',
            'N' => 'Nómina',
        ][$tipo] ?? $tipo;
    }

    private function conceptos(array $comp): array
    {
        $raw = $comp['cfdi:conceptos']['cfdi:concepto'] ?? [];
        foreach ($this->lista($raw) as $c) {
            $out[] = [
                'claveprodserv'    => $c['@claveprodserv'] ?? '',
                'noidentificacion' => $c['@noidentificacion'] ?? '',
                'cantidad'         => $c['@cantidad'] ?? '',
                'claveunidad'      => $c['@claveunidad'] ?? '',
                'unidad'           => $c['@unidad'] ?? '',
                'descripcion'      => $c['@descripcion'] ?? '',
                'valorunitario'    => (float) ($c['@valorunitario'] ?? 0),
                'importe'          => (float) ($c['@importe'] ?? 0),
                'descuento'        => (float) ($c['@descuento'] ?? 0),
                'objetoimp'        => $c['@objetoimp'] ?? '',
            ];
        }
        return $out ?? [];
    }

    private function impuestos(array $comp): array
    {
        $imp = (array) ($comp['cfdi:impuestos'] ?? []);

        $traslados = [];
        foreach ($this->lista($imp['cfdi:traslados']['cfdi:traslado'] ?? []) as $t) {
            $traslados[] = [
                'impuesto'   => $this->nombreImpuesto($t['@impuesto'] ?? ''),
                'tipofactor' => $t['@tipofactor'] ?? '',
                'tasaocuota' => $t['@tasaocuota'] ?? '',
                'importe'    => (float) ($t['@importe'] ?? 0),
            ];
        }

        $retenciones = [];
        foreach ($this->lista($imp['cfdi:retenciones']['cfdi:retencion'] ?? []) as $r) {
            $retenciones[] = [
                'impuesto' => $this->nombreImpuesto($r['@impuesto'] ?? ''),
                'importe'  => (float) ($r['@importe'] ?? 0),
            ];
        }

        return [
            'traslados'              => $traslados,
            'retenciones'            => $retenciones,
            'total_trasladados'      => (float) ($imp['@totalimpuestostrasladados'] ?? 0),
            'total_retenidos'        => (float) ($imp['@totalimpuestosretenidos'] ?? 0),
        ];
    }

    private function nombreImpuesto(string $clave): string
    {
        return ['001' => 'ISR', '002' => 'IVA', '003' => 'IEPS'][$clave] ?? $clave;
    }

    private function relacionados(array $comp): array
    {
        $rel = (array) ($comp['cfdi:cfdirelacionados'] ?? []);
        if (empty($rel)) return [];

        $uuids = [];
        foreach ($this->lista($rel['cfdi:cfdirelacionado'] ?? []) as $r) {
            if (!empty($r['@uuid'])) $uuids[] = strtoupper($r['@uuid']);
        }
        if (empty($uuids)) return [];

        return [
            'tiporelacion' => $rel['@tiporelacion'] ?? '',
            'uuids'        => $uuids,
        ];
    }

    // -------------------------------------------------------------------------
    // Complemento de pagos (pago10 / pago20)
    // -------------------------------------------------------------------------

    private function pagos(array $complemento): array
    {
        $ver   = isset($complemento['pago20:pagos']) ? '20'
               : (isset($complemento['pago10:pagos']) ? '10' : null);
        if ($ver === null) return [];

        $pagosNode = (array) ($complemento["pago{$ver}:pagos"] ?? []);
        $pagos = [];

        foreach ($this->lista($pagosNode["pago{$ver}:pago"] ?? []) as $p) {
            $docs = [];
            foreach ($this->lista($p["pago{$ver}:doctorelacionado"] ?? []) as $dr) {
                $docs[] = [
                    'iddocumento'   => strtoupper($dr['@iddocumento'] ?? ''),
                    'serie'         => $dr['@serie'] ?? '',
                    'folio'         => $dr['@folio'] ?? '',
                    'moneda'        => $dr['@monedadr'] ?? '',
                    'numparcialidad' => $dr['@numparcialidad'] ?? '',
                    'saldoant'      => (float) ($dr['@impsaldoant'] ?? 0),
                    'pagado'        => (float) ($dr['@imppagado'] ?? 0),
                    'saldoinsoluto' => (float) ($dr['@impsaldoinsoluto'] ?? 0),
                ];
            }
            $pagos[] = [
                'fechapago'   => $this->fecha($p['@fechapago'] ?? ''),
                'formapago'   => $p['@formadepagop'] ?? '',
                'moneda'      => $p['@monedap'] ?? '',
                'tipocambio'  => $p['@tipocambiop'] ?? '',
                'monto'       => (float) ($p['@monto'] ?? 0),
                'docs'        => $docs,
            ];
        }

        return $pagos;
    }

    // -------------------------------------------------------------------------
    // Complemento de nómina (nomina12 / nomina)
    // -------------------------------------------------------------------------

    private function nomina(array $complemento): array
    {
        $nom = $this->pick($complemento, 'nomina12:nomina', 'nomina:nomina');
        if (empty($nom)) return [];
        // Puede haber varias nóminas (p. ej. indemnización); se toma la primera.
        if (isset($nom[0])) $nom = (array) $nom[0];

        $receptor = $this->pick($nom, 'nomina12:receptor', 'nomina:receptor');
        $emisor   = $this->pick($nom, 'nomina12:emisor', 'nomina:emisor');

        $percNode = $this->pick($nom, 'nomina12:percepciones', 'nomina:percepciones');
        $dedNode  = $this->pick($nom, 'nomina12:deducciones', 'nomina:deducciones');
        $otroNode = $this->pick($nom, 'nomina12:otrospagos', 'nomina:otrospagos');

        $percepciones = [];
        foreach ($this->lista($this->pick($percNode, 'nomina12:percepcion', 'nomina:percepcion')) as $p) {
            $percepciones[] = [
                'clave'    => $p['@clave'] ?? '',
                'concepto' => $p['@concepto'] ?? '',
                'gravado'  => (float) ($p['@importegravado'] ?? 0),
                'exento'   => (float) ($p['@importeexento'] ?? 0),
            ];
        }

        $deducciones = [];
        foreach ($this->lista($this->pick($dedNode, 'nomina12:deduccion', 'nomina:deduccion')) as $dd) {
            $deducciones[] = [
                'clave'    => $dd['@clave'] ?? '',
                'concepto' => $dd['@concepto'] ?? '',
                'importe'  => (float) ($dd['@importe'] ?? 0),
            ];
        }

        $otrosPagos = [];
        foreach ($this->lista($this->pick($otroNode, 'nomina12:otropago', 'nomina:otropago')) as $o) {
            $otrosPagos[] = [
                'clave'    => $o['@clave'] ?? '',
                'concepto' => $o['@concepto'] ?? '',
                'importe'  => (float) ($o['@importe'] ?? 0),
            ];
        }

        return [
            'tiponomina'        => $nom['@tiponomina'] ?? '',
            'fechapago'         => $this->fecha($nom['@fechapago'] ?? ''),
            'fechainicialpago'  => $this->fecha($nom['@fechainicialpago'] ?? ''),
            'fechafinalpago'    => $this->fecha($nom['@fechafinalpago'] ?? ''),
            'numdiaspagados'    => $nom['@numdiaspagados'] ?? '',
            'curp'              => strtoupper($receptor['@curp'] ?? ''),
            'nss'               => $receptor['@numseguridadsocial'] ?? '',
            'puesto'            => $receptor['@puesto'] ?? '',
            'departamento'      => $receptor['@departamento'] ?? '',
            'registropatronal'  => $emisor['@registropatronal'] ?? '',
            'periodicidad'      => $receptor['@periodicidadpago'] ?? '',
            'salariodiario'     => (float) ($receptor['@salariodiariointegrado'] ?? 0),
            'total_percepciones' => (float) ($nom['@totalpercepciones'] ?? 0),
            'total_deducciones'  => (float) ($nom['@totaldeducciones'] ?? 0),
            'total_otrospagos'   => (float) ($nom['@totalotrospagos'] ?? 0),
            'percepciones'      => $percepciones,
            'deducciones'       => $deducciones,
            'otrospagos'        => $otrosPagos,
        ];
    }

    // -------------------------------------------------------------------------
    // Timbre: cadena original y código QR de verificación SAT
    // -------------------------------------------------------------------------

    private function cadenaOriginalSat(array $tfd): string
    {
        return sprintf(
            '||%s|%s|%s|%s|%s|%s||',
            $tfd['version'] ?: '1.1',
            $tfd['uuid'],
            $tfd['fechatimbrado'],
            $tfd['rfcprovcertif'],
            $tfd['sellocfd'],
            $tfd['nocertificadosat']
        );
    }

    /**
     * Genera el QR de verificación del SAT como data-URI PNG.
     * Devuelve null si no se puede generar.
     */
    private function qr(array $data, array $emisor, array $receptor): ?string
    {
        $uuid = $data['tfd']['uuid'];
        if ($uuid === '') return null;

        $re = strtoupper($emisor['@rfc'] ?? '');
        $rr = strtoupper($receptor['@rfc'] ?? '');
        $tt = number_format((float) $data['total'], 6, '.', '');
        $fe = substr($data['sello_cfd'], -8);

        $url = 'https://verificacfd.facturaelectronica.sat.gob.mx/default.aspx'
             . '?id=' . $uuid . '&re=' . $re . '&rr=' . $rr . '&tt=' . $tt . '&fe=' . $fe;

        try {
            $options = new QROptions([
                'outputType'   => QROutputInterface::GDIMAGE_PNG,
                'eccLevel'     => EccLevel::M,
                'scale'        => 4,
                'outputBase64' => true,
                'quietzoneSize' => 2,
            ]);
            return (new QRCode($options))->render($url);
        } catch (\Throwable $e) {
            \Log::warning('CfdiPdfRenderer: no se pudo generar QR', ['error' => $e->getMessage()]);
            return null;
        }
    }

    // -------------------------------------------------------------------------
    // Utilidades
    // -------------------------------------------------------------------------

    /** Normaliza un nodo que puede venir como elemento único o lista a una lista. */
    private function lista(mixed $node): array
    {
        if (empty($node)) return [];
        if (isset($node[0])) return array_values((array) $node);
        return [$node];
    }

    /** Devuelve el primer valor no vacío entre varias claves alternativas. */
    private function pick(array $arr, string ...$keys): array
    {
        foreach ($keys as $k) {
            if (!empty($arr[$k])) return (array) $arr[$k];
        }
        return [];
    }

    private function fecha(string $f): string
    {
        return str_replace('T', ' ', $f);
    }

    // -------------------------------------------------------------------------
    // Número a letras (para el total)
    // -------------------------------------------------------------------------

    private function numeroALetras(float $numero, string $moneda): string
    {
        $moneda   = strtoupper($moneda ?: 'MXN');
        $sufijo   = $moneda === 'USD' ? 'DÓLARES' : ($moneda === 'EUR' ? 'EUROS' : 'PESOS');
        $abrev    = $moneda === 'MXN' ? ' M.N.' : '';

        $entero    = (int) floor($numero);
        $centavos  = (int) round(($numero - $entero) * 100);
        $centTxt   = str_pad((string) $centavos, 2, '0', STR_PAD_LEFT);

        $letras = $entero === 0 ? 'CERO' : trim($this->cientos($entero));

        return $letras . ' ' . $sufijo . ' ' . $centTxt . '/100' . $abrev;
    }

    private function cientos(int $n): string
    {
        if ($n === 0)   return '';
        if ($n === 100) return 'CIEN';

        $unidades = ['', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE',
            'DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE',
            'DIECIOCHO', 'DIECINUEVE', 'VEINTE'];
        $decenas  = ['', '', 'VEINTI', 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA'];
        $centenas = ['', 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS',
            'SEISCIENTOS', 'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS'];

        $salida = '';

        // Millones
        if ($n >= 1000000) {
            $mill = intdiv($n, 1000000);
            $salida .= ($mill === 1 ? 'UN MILLÓN ' : $this->cientos($mill) . ' MILLONES ');
            $n %= 1000000;
        }

        // Miles
        if ($n >= 1000) {
            $miles = intdiv($n, 1000);
            $salida .= ($miles === 1 ? 'MIL ' : $this->cientos($miles) . ' MIL ');
            $n %= 1000;
        }

        // Centenas
        if ($n >= 100) {
            $salida .= $centenas[intdiv($n, 100)] . ' ';
            $n %= 100;
        }

        // Decenas y unidades
        if ($n > 0) {
            if ($n <= 20) {
                $salida .= $unidades[$n];
            } elseif ($n < 30) {
                $salida .= $decenas[2] . $unidades[$n - 20]; // VEINTIUNO...
            } else {
                $d = intdiv($n, 10);
                $u = $n % 10;
                $salida .= $decenas[$d] . ($u > 0 ? ' Y ' . $unidades[$u] : '');
            }
        }

        return trim($salida);
    }
}

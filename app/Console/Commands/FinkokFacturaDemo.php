<?php

namespace App\Console\Commands;

use App\Services\Cancelaciones\FinkokClient;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use SoapClient;
use SoapFault;
use SoapVar;

/**
 * Script de PRUEBAS contra el ambiente DEMO de Finkok. Emite una factura (CFDI 4.0)
 * del emisor de pruebas ESCUELA KEMPER URGATE (EKU9003173C9) hacia el receptor de
 * pruebas INDUSTRIA ILUMINADORA DE ALMACENES (IIA040805DZ4) y, en un segundo paso,
 * el emisor envía la SOLICITUD DE CANCELACIÓN de ese CFDI.
 *
 * Como el total es > $1,000 MXN, el CFDI es "cancelable con aceptación": tras
 * pedir la cancelación, el receptor (IIA040805DZ4) verá la solicitud pendiente en
 * el módulo "Cancelaciones recibidas" (con CANCELACIONES_PAC=finkok) para
 * aceptarla o rechazarla. Así se cierra el flujo de extremo a extremo.
 *
 * Uso:
 *   php artisan finkok:factura-demo registrar              (alta del emisor + carga de su CSD)
 *   php artisan finkok:factura-demo emitir
 *   php artisan finkok:factura-demo cancelar               (usa el último UUID timbrado)
 *   php artisan finkok:factura-demo cancelar --uuid=XXXX --motivo=02
 *
 * Docs Finkok:
 *   Timbrado    : https://wiki.finkok.com/en/home/webservices/ws_timbrado  (sign_stamp)
 *   Cancelación : https://wiki.finkok.com/en/home/webservices/ws_cancelacion (cancel)
 *   Registro    : https://wiki.finkok.com/en/home/webservices/registro_de_clientes (add/assign)
 *
 * Requisitos (ambiente DEMO):
 *   - Colocar EKU9003173C9.cer/.key en storage/app/csd y definir FINKOK_EKU9003173C9_*
 *     en .env.
 *   - Ejecutar una vez "registrar": da de alta el RFC emisor bajo tu cuenta y sube su
 *     CSD (lo exige sign_stamp para sellar; sin esto, el timbrado da error 721/720).
 *   - Esperar 2–5 min tras timbrar antes de cancelar (regla del ambiente demo).
 */
class FinkokFacturaDemo extends Command
{
    protected $signature = 'finkok:factura-demo
        {accion : clientes | registrar | emitir | cancelar | estatus}
        {--uuid= : UUID a cancelar/consultar (por defecto, el último timbrado por este script)}
        {--motivo=02 : Motivo de cancelación SAT (01 requiere --sustitucion)}
        {--sustitucion= : UUID que sustituye al cancelado (solo para motivo 01)}
        {--total= : Total del CFDI para "estatus" (por defecto se lee del XML timbrado)}
        {--emisor-rfc= : Override del RFC emisor (por defecto EKU9003173C9)}
        {--emisor-nombre= : Override de la razón social del emisor}
        {--emisor-cp= : Override del LugarExpedicion (CP del emisor)}
        {--emisor-regimen= : Override del RégimenFiscal del emisor}
        {--receptor-rfc= : Override del RFC receptor (por defecto IIA040805DZ4)}
        {--receptor-nombre= : Override de la razón social del receptor}
        {--receptor-cp= : Override del DomicilioFiscalReceptor (CP del receptor)}
        {--receptor-regimen= : Override del RégimenFiscalReceptor}
        {--receptor-uso= : Override del UsoCFDI}
        {--sellado=local : Sellado del CFDI: "local" (arma y sella aquí, método stamp) o "finkok" (sign_stamp)}
        {--no-verify-ssl : Desactiva la verificación del certificado TLS de Finkok}';

    protected $description = 'PRUEBAS: emite un CFDI 4.0 en Finkok demo y solicita su cancelación (emisor EKU9003173C9).';

    /* ------------------------------------------------------------------ */
    /*  Datos de los contribuyentes de PRUEBA. CFDI 4.0 valida Nombre + CP +  */
    /*  Régimen contra el padrón/LCO del SAT (NO contra el certificado): para  */
    /*  estos RFC de prueba el padrón va SIN "SA DE CV" (régimen de capital),  */
    /*  tal como aparecen en la wiki de Finkok. Si no cuadra → CFDI40138.      */
    /* ------------------------------------------------------------------ */
    private const EMISOR_RFC          = 'EKU9003173C9';
    private const EMISOR_NOMBRE       = 'ESCUELA KEMPER URGATE';
    private const EMISOR_REGIMEN      = '601'; // General de Ley Personas Morales
    private const EMISOR_CP           = '20928'; // LugarExpedicion

    private const RECEPTOR_RFC        = 'IIA040805DZ4';
    // OJO: el padrón del SAT trae el typo "INDISTRIA" y SIN "SA DE CV"; CFDI 4.0
    // exige que el Nombre coincida EXACTO, así que NO lo "corrijas".
    private const RECEPTOR_NOMBRE     = 'INDISTRIA ILUMINADORA DE ALMACENES';
    private const RECEPTOR_CP         = '62964'; // DomicilioFiscalReceptor
    private const RECEPTOR_REGIMEN    = '601';
    private const RECEPTOR_USO_CFDI   = 'G03'; // Gastos en general

    /** Carpeta donde se guardan los XML timbrados y el último UUID. */
    private const DIR = 'finkok-demo';

    public function handle(): int
    {
        return match ($this->argument('accion')) {
            'clientes'  => $this->clientes(),
            'registrar' => $this->registrar(),
            'emitir'    => $this->emitir(),
            'cancelar'  => $this->cancelar(),
            'estatus'   => $this->estatus(),
            default     => tap(self::FAILURE, fn () => $this->error('Acción inválida. Usa: clientes | registrar | emitir | cancelar | estatus')),
        };
    }

    /* ===================================================================== */
    /*  Diagnóstico: qué RFC tiene de alta la cuenta (causa típica del 721)    */
    /* ===================================================================== */

    private function clientes(): int
    {
        [$user, $pass] = $this->credencialesCuenta();
        if ($user === null) {
            return self::FAILURE;
        }

        $wsdl = config('finkok.wsdl_registration');

        // Lista de RFC dados de alta bajo la cuenta.
        $this->info('RFC registrados en tu cuenta (método customers):');
        try {
            $resp = $this->soap($wsdl)->__soapCall('customers', [[
                'username' => $user,
                'password' => $pass,
                'page'     => '1',
            ]]);
            $r = json_decode(json_encode($resp->customersResult ?? $resp), true) ?: [];
            $this->line(json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } catch (SoapFault $e) {
            $this->warn('  customers no disponible (' . $e->getMessage() . ').');
        }

        // Estatus puntual del emisor y del receptor que usamos en el flujo.
        foreach ([self::EMISOR_RFC, self::RECEPTOR_RFC] as $rfc) {
            try {
                $resp = $this->soap($wsdl)->__soapCall('get', [[
                    'reseller_username' => $user,
                    'reseller_password' => $pass,
                    'taxpayer_id'       => $rfc,
                ]]);
                $r = json_decode(json_encode($resp->getResult ?? $resp), true) ?: [];
                $status = (string) ($r['status'] ?? json_encode($r, JSON_UNESCAPED_UNICODE));
                $this->line(sprintf('  %s → %s', $rfc, $status));
            } catch (SoapFault $e) {
                $this->line(sprintf('  %s → (get no disponible: %s)', $rfc, $e->getMessage()));
            }
        }

        $this->newLine();
        $this->line('Si EKU9003173C9 NO aparece arriba, ese es el motivo del error 721:');
        $this->line('agrégalo como cliente NUEVO (OnDemand) en el panel demo y sube su CSD.');

        return self::SUCCESS;
    }

    /* ===================================================================== */
    /*  0) REGISTRAR el emisor bajo la cuenta y subir su CSD                   */
    /* ===================================================================== */

    private function registrar(): int
    {
        [$user, $pass] = $this->credencialesCuenta();
        if ($user === null) {
            return self::FAILURE;
        }

        // RFC a registrar/cargar: el emisor por defecto (EKU) o el de --emisor-rfc.
        $rfc = $this->datosEmisor()['rfc'];

        // Localiza el CSD en disco (FINKOK_{RFC}_* en .env).
        try {
            $cred = (new FinkokClient())->credenciales($rfc);
        } catch (\Throwable $e) {
            $this->error("No se encontró el CSD de {$rfc}: " . $e->getMessage());
            return self::FAILURE;
        }

        // cer/key son base64Binary en el WSDL → se envían los bytes CRUDOS del archivo
        // (el .key va cifrado y su contraseña se manda aparte en `passphrase`).
        $cer  = (string) file_get_contents($this->ruta($cred['csd_path']));
        $key  = (string) file_get_contents($this->ruta($cred['key_path']));
        $wsdl = config('finkok.wsdl_registration');

        // 1) Alta (best-effort). Si el RFC ya existe, `add` es no-op y NO sube el CSD;
        //    por eso después llamamos a `edit`, que sí carga el CSD a un cliente existente.
        $this->line("Alta de {$rfc} bajo tu cuenta (add)…");
        try {
            $resp = $this->soap($wsdl)->__soapCall('add', [[
                'reseller_username' => $user,
                'reseller_password' => $pass,
                'taxpayer_id'       => $rfc,
                'type_user'         => 'O', // OnDemand (timbres ilimitados)
                'cer'               => $cer,
                'key'               => $key,
                'passphrase'        => (string) $cred['key_password'],
            ]]);
            $r = json_decode(json_encode($resp->addResult ?? $resp), true) ?: [];
            $this->line('  add: ' . ($r['message'] ?? 'ok'));
        } catch (SoapFault $e) {
            $this->warn('  add no disponible (' . $e->getMessage() . '); intento con edit.');
        }

        // 2) Carga/actualiza el CSD del cliente (esto es lo que resuelve el 721/720:
        //    sin CSD cargado, sign_stamp no puede sellar con el certificado del emisor).
        $this->line("Cargando el CSD de {$rfc} (edit)…");
        try {
            $resp = $this->soap($wsdl)->__soapCall('edit', [[
                'reseller_username' => $user,
                'reseller_password' => $pass,
                'taxpayer_id'       => $rfc,
                'status'            => 'A', // Activar
                'cer'               => $cer,
                'key'               => $key,
                'passphrase'        => (string) $cred['key_password'],
            ]]);
        } catch (SoapFault $e) {
            $this->error('Fallo SOAP en edit (carga de CSD): ' . $e->getMessage());
            return self::FAILURE;
        }

        $r       = json_decode(json_encode($resp->editResult ?? $resp), true) ?: [];
        $mensaje = (string) ($r['message'] ?? '');
        $success = filter_var($r['success'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if (!$success) {
            $this->error("No se pudo cargar el CSD de {$rfc}: " . ($mensaje ?: '(sin mensaje)'));
            return self::FAILURE;
        }

        $this->info("✓ CSD cargado para {$rfc}: " . ($mensaje ?: 'ok'));
        $this->newLine();
        $this->line('Listo. Ahora: php artisan finkok:factura-demo emitir');

        return self::SUCCESS;
    }

    /* ===================================================================== */
    /*  1) EMITIR (timbrar) vía sign_stamp                                    */
    /* ===================================================================== */

    private function emitir(): int
    {
        // Timbrado: usa el token del emisor (FINKOK_{emisor}_*) o el global.
        [$user, $pass] = $this->credencialesCuenta($this->datosEmisor()['rfc']);
        if ($user === null) {
            return self::FAILURE;
        }

        $doc = $this->construirCfdi();

        // Sellado: "local" (armamos y sellamos el XML aquí, se envía con `stamp`) o
        // "finkok" (XML sin sellar, Finkok lo sella con `sign_stamp`).
        $sellado = strtolower((string) ($this->option('sellado') ?: 'local'));
        if ($sellado === 'finkok') {
            $metodo = 'sign_stamp';
            $this->line('CFDI 4.0 sin sellar (Finkok lo sellará con sign_stamp).');
        } else {
            $metodo = 'stamp';
            try {
                $this->sellarLocal($doc);
            } catch (\Throwable $e) {
                $this->error('No se pudo sellar localmente: ' . $e->getMessage());
                return self::FAILURE;
            }
            $this->line('CFDI 4.0 armado y SELLADO localmente (sello SHA256); se envía con stamp.');
        }

        $xml = $doc->saveXML();

        try {
            // El WSDL tipa `xml` como base64Binary: SoapClient lo codifica en base64
            // solo; por eso enviamos el XML CRUDO (codificarlo aquí daría doble base64
            // y el error 705 "XML estructura inválida").
            $resp = $this->soap(config('finkok.wsdl_stamp'))->__soapCall($metodo, [[
                'xml'      => $xml,
                'username' => $user,
                'password' => $pass,
            ]]);
        } catch (SoapFault $e) {
            $this->error('Fallo SOAP al timbrar: ' . $e->getMessage());
            return self::FAILURE;
        }

        $r = json_decode(json_encode($resp->{$metodo . 'Result'} ?? $resp), true) ?: [];

        $cod  = (string) ($r['CodEstatus'] ?? '');
        $uuid = strtoupper((string) ($r['UUID'] ?? ''));

        // Las incidencias pueden venir como un objeto o una lista; las normalizamos.
        $incidencias = $r['Incidencias']['Incidencia'] ?? [];
        if (!empty($incidencias) && array_keys($incidencias) !== range(0, count($incidencias) - 1)) {
            $incidencias = [$incidencias];
        }

        if ($uuid === '' || stripos($cod, 'satisfactor') === false) {
            $this->error('No se timbró el CFDI. CodEstatus: ' . ($cod ?: '(vacío)'));
            foreach ($incidencias as $inc) {
                $this->error(sprintf(
                    '  [%s] %s %s',
                    $inc['CodigoError'] ?? '?',
                    $inc['MensajeIncidencia'] ?? '',
                    isset($inc['ExtraInfo']) ? '(' . $inc['ExtraInfo'] . ')' : ''
                ));
            }
            return self::FAILURE;
        }

        // Guardamos el XML timbrado y recordamos el UUID para el paso de cancelación.
        Storage::put(self::DIR . "/{$uuid}.xml", (string) ($r['xml'] ?? ''));
        Storage::put(self::DIR . '/last-uuid.txt', $uuid);

        $this->info('✓ CFDI timbrado correctamente.');
        $this->table(['Campo', 'Valor'], [
            ['UUID', $uuid],
            ['Fecha', $r['Fecha'] ?? ''],
            ['CodEstatus', $cod],
            ['XML guardado en', 'storage/app/' . self::DIR . "/{$uuid}.xml"],
        ]);
        $this->newLine();
        $this->warn('Espera 2–5 minutos antes de cancelar (regla del ambiente demo de Finkok).');
        $this->line("Luego: php artisan finkok:factura-demo cancelar");

        return self::SUCCESS;
    }

    /* ===================================================================== */
    /*  2) CANCELAR (solicitud del emisor) vía cancel                         */
    /* ===================================================================== */

    private function cancelar(): int
    {
        // El emisor solicita la cancelación: usa su token (FINKOK_{emisor}_*) o el global.
        [$user, $pass] = $this->credencialesCuenta($this->datosEmisor()['rfc']);
        if ($user === null) {
            return self::FAILURE;
        }

        $uuid = strtoupper((string) ($this->option('uuid') ?: trim((string) Storage::get(self::DIR . '/last-uuid.txt'))));
        if ($uuid === '') {
            $this->error('No hay UUID que cancelar. Pasa --uuid=XXXX o ejecuta primero "emitir".');
            return self::FAILURE;
        }

        $motivo = (string) $this->option('motivo');
        $folio  = (string) $this->option('sustitucion');
        if ($motivo === '01' && $folio === '') {
            $this->error('El motivo 01 (errores con relación) requiere --sustitucion=UUID.');
            return self::FAILURE;
        }

        // El emisor firma la solicitud con su propio CSD (.cer/.key del RFC EKU…).
        // El WSDL tipa `cer` y `key` como base64Binary: SoapClient los codifica en
        // base64 solo, así que aquí van como bytes CRUDOS (PEM), sin base64_encode.
        try {
            $cred = (new FinkokClient())->credenciales(self::EMISOR_RFC);
            $cer  = $this->cerAPem($cred['csd_path']);
            $key  = $this->keyAPemDescifrada($cred['key_path'], $cred['key_password']);
        } catch (\Throwable $e) {
            $this->error('No se pudo preparar el CSD del emisor: ' . $e->getMessage());
            return self::FAILURE;
        }

        // El nodo UUIDS lleva los datos como ATRIBUTOS (UUID/Motivo/FolioSustitucion);
        // SoapClient no los arma desde un arreglo, así que lo inyectamos como XML literal.
        $atributos = sprintf('UUID="%s" Motivo="%s"', $uuid, $motivo)
            . ($folio !== '' ? sprintf(' FolioSustitucion="%s"', strtoupper($folio)) : '');
        $uuids = new SoapVar(
            '<ns0:UUIDS xmlns:ns0="http://facturacion.finkok.com/cancel">'
            . '<ns1:UUID xmlns:ns1="apps.services.soap.core.views" ' . $atributos . '/>'
            . '</ns0:UUIDS>',
            XSD_ANYXML
        );

        $this->line(sprintf('Solicitando cancelación del UUID %s (motivo %s)…', $uuid, $motivo));

        try {
            $resp = $this->soap(config('finkok.wsdl_cancel'))->__soapCall('cancel', [[
                'UUIDS'         => $uuids,
                'username'      => $user,
                'password'      => $pass,
                'taxpayer_id'   => self::EMISOR_RFC,
                'cer'           => $cer,
                'key'           => $key,
                'store_pending' => false,
            ]]);
        } catch (SoapFault $e) {
            $this->error('Fallo SOAP al cancelar: ' . $e->getMessage());
            return self::FAILURE;
        }

        $r = json_decode(json_encode($resp->cancelResult ?? $resp), true) ?: [];

        // El resultado por UUID viene en Folios->Folio (objeto único o lista).
        $folios = $r['Folios']['Folio'] ?? [];
        if (!empty($folios) && array_keys($folios) !== range(0, count($folios) - 1)) {
            $folios = [$folios];
        }

        $this->info('Respuesta de Finkok:');
        if (!empty($folios)) {
            $this->table(['UUID', 'EstatusUUID', 'EstatusCancelacion'], array_map(fn ($f) => [
                $f['UUID'] ?? '',
                $f['EstatusUUID'] ?? '',
                $f['EstatusCancelacion'] ?? '',
            ], $folios));
        } else {
            $this->line(json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        if (!empty($r['Acuse'])) {
            Storage::put(self::DIR . "/{$uuid}-acuse-cancelacion.xml", (string) $r['Acuse']);
            $this->line('Acuse guardado en storage/app/' . self::DIR . "/{$uuid}-acuse-cancelacion.xml");
        }

        $this->newLine();
        $this->line('Como el total es > $1,000, queda "en proceso": el receptor ' . self::RECEPTOR_RFC);
        $this->line('debe aceptarla/rechazarla desde el módulo "Cancelaciones recibidas".');

        return self::SUCCESS;
    }

    /* ===================================================================== */
    /*  3) ESTATUS real del CFDI ante el SAT (get_sat_status)                  */
    /* ===================================================================== */

    private function estatus(): int
    {
        // Consulta de estatus: usa el token del emisor (FINKOK_{emisor}_*) o el global.
        [$user, $pass] = $this->credencialesCuenta($this->datosEmisor()['rfc']);
        if ($user === null) {
            return self::FAILURE;
        }

        $uuid = strtoupper((string) ($this->option('uuid') ?: trim((string) Storage::get(self::DIR . '/last-uuid.txt'))));
        if ($uuid === '') {
            $this->error('No hay UUID que consultar. Pasa --uuid=XXXX o ejecuta primero "emitir".');
            return self::FAILURE;
        }

        $emi = $this->datosEmisor();
        $rec = $this->datosReceptor();

        // El total debe coincidir con el del CFDI; por defecto se lee del XML timbrado.
        $total = (string) $this->option('total');
        if ($total === '' && ($xml = Storage::get(self::DIR . "/{$uuid}.xml"))) {
            $d = new \DOMDocument();
            if (@$d->loadXML($xml)) {
                $total = $d->documentElement->getAttribute('Total');
            }
        }

        $this->line("Consultando estatus SAT del UUID {$uuid} (total {$total})…");

        try {
            $resp = $this->soap(config('finkok.wsdl_cancel'))->__soapCall('get_sat_status', [[
                'username'     => $user,
                'password'     => $pass,
                'taxpayer_id'  => $emi['rfc'],
                'rtaxpayer_id' => $rec['rfc'],
                'uuid'         => $uuid,
                'total'        => $total,
            ]]);
        } catch (SoapFault $e) {
            $this->error('Fallo SOAP en get_sat_status: ' . $e->getMessage());
            return self::FAILURE;
        }

        // La respuesta es { error, sat: { Estado, EstatusCancelacion, ... } }.
        $r     = json_decode(json_encode($resp->get_sat_statusResult ?? $resp), true) ?: [];
        $error = trim((string) ($r['error'] ?? ''));
        $sat   = $r['sat'] ?? [];

        if ($error !== '') {
            $this->warn('error: ' . $error);
        }

        $this->table(['Campo', 'Valor'], [
            ['Estado', $sat['Estado'] ?? '—'],                         // Vigente | Cancelado
            ['EstatusCancelacion', $sat['EstatusCancelacion'] ?? '—'], // Cancelado con aceptación | En proceso | Plazo vencido…
            ['EsCancelable', $sat['EsCancelable'] ?? '—'],
            ['CodigoEstatus', $sat['CodigoEstatus'] ?? '—'],
            ['ValidacionEFOS', $sat['ValidacionEFOS'] ?? '—'],
        ]);

        return self::SUCCESS;
    }

    /* ===================================================================== */
    /*  Datos del emisor / receptor (constantes con override por opción)       */
    /* ===================================================================== */

    /** @return array{rfc:string,nombre:string,cp:string,regimen:string} */
    private function datosEmisor(): array
    {
        return [
            'rfc'     => strtoupper((string) ($this->option('emisor-rfc') ?: self::EMISOR_RFC)),
            'nombre'  => (string) ($this->option('emisor-nombre') ?: self::EMISOR_NOMBRE),
            'cp'      => (string) ($this->option('emisor-cp') ?: self::EMISOR_CP),
            'regimen' => (string) ($this->option('emisor-regimen') ?: self::EMISOR_REGIMEN),
        ];
    }

    /** @return array{rfc:string,nombre:string,cp:string,regimen:string,uso:string} */
    private function datosReceptor(): array
    {
        return [
            'rfc'     => strtoupper((string) ($this->option('receptor-rfc') ?: self::RECEPTOR_RFC)),
            'nombre'  => (string) ($this->option('receptor-nombre') ?: self::RECEPTOR_NOMBRE),
            'cp'      => (string) ($this->option('receptor-cp') ?: self::RECEPTOR_CP),
            'regimen' => (string) ($this->option('receptor-regimen') ?: self::RECEPTOR_REGIMEN),
            'uso'     => (string) ($this->option('receptor-uso') ?: self::RECEPTOR_USO_CFDI),
        ];
    }

    /* ===================================================================== */
    /*  Construcción del CFDI 4.0 (sin sellar)                                */
    /* ===================================================================== */

    private function construirCfdi(): \DOMDocument
    {
        // Importes: con total > $1,000 el CFDI exige aceptación del receptor para cancelarse.
        $valorUnitario = 2000.00;
        $cantidad      = 1;
        $subtotal      = $valorUnitario * $cantidad;       // 2000.00
        $iva           = round($subtotal * 0.16, 2);       // 320.00
        $total         = $subtotal + $iva;                 // 2320.00
        $f2            = fn (float $n) => number_format($n, 2, '.', '');

        $emi = $this->datosEmisor();
        $rec = $this->datosReceptor();

        // Fecha en horario del centro de México, con un minuto de margen para no
        // quedar "en el futuro" respecto del reloj del SAT.
        $fecha = Carbon::now('America/Mexico_City')->subMinute()->format('Y-m-d\TH:i:s');

        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = false;

        $cfdi = 'http://www.sat.gob.mx/cfd/4';
        $comp = $doc->createElementNS($cfdi, 'cfdi:Comprobante');
        $doc->appendChild($comp);

        $comp->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $comp->setAttributeNS(
            'http://www.w3.org/2001/XMLSchema-instance',
            'xsi:schemaLocation',
            'http://www.sat.gob.mx/cfd/4 http://www.sat.gob.mx/sitio_internet/cfd/4/cfdv40.xsd'
        );

        foreach ([
            'Version'          => '4.0',
            'Serie'            => 'DEMO',
            'Folio'            => (string) random_int(1000, 9999),
            'Fecha'            => $fecha,
            'Sello'            => '',   // lo rellena Finkok (sign_stamp)
            'FormaPago'        => '01', // Efectivo
            'NoCertificado'    => '',   // lo rellena Finkok
            'Certificado'      => '',   // lo rellena Finkok
            'SubTotal'         => $f2($subtotal),
            'Moneda'           => 'MXN',
            'Total'            => $f2($total),
            'TipoDeComprobante' => 'I', // Ingreso
            'Exportacion'      => '01', // No aplica
            'MetodoPago'       => 'PUE',
            'LugarExpedicion'  => $emi['cp'],
        ] as $attr => $val) {
            $comp->setAttribute($attr, $val);
        }

        $emisor = $doc->createElementNS($cfdi, 'cfdi:Emisor');
        $emisor->setAttribute('Rfc', $emi['rfc']);
        $emisor->setAttribute('Nombre', $emi['nombre']);
        $emisor->setAttribute('RegimenFiscal', $emi['regimen']);
        $comp->appendChild($emisor);

        $receptor = $doc->createElementNS($cfdi, 'cfdi:Receptor');
        $receptor->setAttribute('Rfc', $rec['rfc']);
        $receptor->setAttribute('Nombre', $rec['nombre']);
        $receptor->setAttribute('DomicilioFiscalReceptor', $rec['cp']);
        $receptor->setAttribute('RegimenFiscalReceptor', $rec['regimen']);
        $receptor->setAttribute('UsoCFDI', $rec['uso']);
        $comp->appendChild($receptor);

        $conceptos = $doc->createElementNS($cfdi, 'cfdi:Conceptos');
        $concepto  = $doc->createElementNS($cfdi, 'cfdi:Concepto');
        foreach ([
            'ClaveProdServ'    => '01010101', // No existe en el catálogo (genérico de pruebas)
            'Cantidad'         => (string) $cantidad,
            'ClaveUnidad'      => 'H87', // Pieza
            'Descripcion'      => 'Producto de prueba',
            'ValorUnitario'    => $f2($valorUnitario),
            'Importe'          => $f2($subtotal),
            'ObjetoImp'        => '02', // Sí objeto de impuesto
        ] as $attr => $val) {
            $concepto->setAttribute($attr, $val);
        }

        $cImp = $doc->createElementNS($cfdi, 'cfdi:Impuestos');
        $cTr  = $doc->createElementNS($cfdi, 'cfdi:Traslados');
        $cTr->appendChild($this->traslado($doc, $cfdi, $subtotal, $iva));
        $cImp->appendChild($cTr);
        $concepto->appendChild($cImp);
        $conceptos->appendChild($concepto);
        $comp->appendChild($conceptos);

        $impuestos = $doc->createElementNS($cfdi, 'cfdi:Impuestos');
        $impuestos->setAttribute('TotalImpuestosTrasladados', $f2($iva));
        $traslados = $doc->createElementNS($cfdi, 'cfdi:Traslados');
        $traslados->appendChild($this->traslado($doc, $cfdi, $subtotal, $iva));
        $impuestos->appendChild($traslados);
        $comp->appendChild($impuestos);

        return $doc;
    }

    /** Nodo cfdi:Traslado de IVA 16% (mismo formato a nivel concepto y comprobante). */
    private function traslado(\DOMDocument $doc, string $ns, float $base, float $importe): \DOMElement
    {
        $f2 = fn (float $n) => number_format($n, 2, '.', '');
        $t  = $doc->createElementNS($ns, 'cfdi:Traslado');
        $t->setAttribute('Base', $f2($base));
        $t->setAttribute('Impuesto', '002'); // IVA
        $t->setAttribute('TipoFactor', 'Tasa');
        $t->setAttribute('TasaOCuota', '0.160000');
        $t->setAttribute('Importe', $f2($importe));
        return $t;
    }

    /* ===================================================================== */
    /*  Sellado local (NoCertificado, Certificado, cadena original, Sello)    */
    /* ===================================================================== */

    /**
     * Sella el CFDI con el CSD del emisor: fija NoCertificado y Certificado, calcula
     * la cadena original (orden del XSLT oficial del SAT) y el Sello (RSA-SHA256).
     * Deja el documento listo para enviarse con el método `stamp` (ya sellado).
     *
     * @throws \RuntimeException
     */
    private function sellarLocal(\DOMDocument $doc): void
    {
        $emi  = $this->datosEmisor();
        $cred = (new FinkokClient())->credenciales($emi['rfc']);

        $der     = (string) file_get_contents($this->ruta($cred['csd_path']));
        $certPem = $this->cerAPem($cred['csd_path']);

        // NoCertificado = los 20 dígitos ASCII del número de serie del certificado.
        $info = openssl_x509_parse($certPem) ?: [];
        $hex  = (string) ($info['serialNumberHex'] ?? '');
        $noCertificado = $hex !== '' ? (string) hex2bin($hex) : '';
        if (!preg_match('/^\d{20}$/', $noCertificado)) {
            throw new \RuntimeException('No se pudo derivar el NoCertificado del .cer del emisor.');
        }

        $root = $doc->documentElement;
        $root->setAttribute('NoCertificado', $noCertificado);
        $root->setAttribute('Certificado', base64_encode($der)); // .cer (DER) en base64

        // Cadena original a partir del XML ya con NoCertificado puesto (Sello/Certificado
        // NO entran en la cadena).
        $cadena = $this->cadenaOriginal($doc);

        $pkey = openssl_pkey_get_private($this->keyAPemDescifrada($cred['key_path'], $cred['key_password']));
        if ($pkey === false) {
            throw new \RuntimeException('No se pudo abrir la llave privada del emisor.');
        }

        if (!openssl_sign($cadena, $firma, $pkey, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Falló la generación del sello (openssl_sign).');
        }

        // Verificación local: el sello debe validar contra el certificado.
        if (openssl_verify($cadena, $firma, $certPem, OPENSSL_ALGO_SHA256) !== 1) {
            throw new \RuntimeException('El sello no verifica contra el certificado (cadena original incorrecta).');
        }

        $root->setAttribute('Sello', base64_encode($firma));
    }

    /**
     * Construye la cadena original del CFDI 4.0 recorriendo los atributos en el orden
     * exacto del XSLT oficial (cadenaoriginal_4_0.xslt). Válida para la estructura fija
     * de este script (sin complementos): Comprobante, Emisor, Receptor, un Concepto con
     * un Traslado, e Impuestos a nivel comprobante con un Traslado.
     */
    private function cadenaOriginal(\DOMDocument $doc): string
    {
        $ns   = 'http://www.sat.gob.mx/cfd/4';
        $norm = fn ($v) => preg_replace('/\s+/', ' ', trim((string) $v));
        $vals = [];

        // Agrega los atributos presentes (no vacíos) de $el, en el orden dado.
        $add = function (\DOMElement $el, array $attrs) use (&$vals, $norm): void {
            foreach ($attrs as $a) {
                if ($el->hasAttribute($a) && ($v = $norm($el->getAttribute($a))) !== '') {
                    $vals[] = $v;
                }
            }
        };
        // Primer descendiente con ese nombre local en el namespace CFDI.
        $hijo = function (\DOMElement $p, string $local) use ($ns): ?\DOMElement {
            foreach ($p->childNodes as $n) {
                if ($n instanceof \DOMElement && $n->namespaceURI === $ns && $n->localName === $local) {
                    return $n;
                }
            }
            return null;
        };

        $c = $doc->documentElement;

        // Comprobante (Sello y Certificado quedan fuera de la cadena).
        $add($c, ['Version', 'Serie', 'Folio', 'Fecha', 'FormaPago', 'NoCertificado',
            'CondicionesDePago', 'SubTotal', 'Descuento', 'Moneda', 'TipoCambio', 'Total',
            'TipoDeComprobante', 'Exportacion', 'MetodoPago', 'LugarExpedicion', 'Confirmacion']);

        $add($hijo($c, 'Emisor'), ['Rfc', 'Nombre', 'RegimenFiscal', 'FacAtrAdquirente']);
        $add($hijo($c, 'Receptor'), ['Rfc', 'Nombre', 'DomicilioFiscalReceptor',
            'ResidenciaFiscal', 'NumRegIdTrib', 'RegimenFiscalReceptor', 'UsoCFDI']);

        // Conceptos: por cada Concepto, sus atributos y luego sus Traslados (y Retenciones).
        $conceptos = $hijo($c, 'Conceptos');
        foreach ($conceptos->getElementsByTagNameNS($ns, 'Concepto') as $concepto) {
            $add($concepto, ['ClaveProdServ', 'NoIdentificacion', 'Cantidad', 'ClaveUnidad',
                'Unidad', 'Descripcion', 'ValorUnitario', 'Importe', 'Descuento', 'ObjetoImp']);
            $cImp = $hijo($concepto, 'Impuestos');
            if ($cImp) {
                $cTr = $hijo($cImp, 'Traslados');
                foreach (($cTr ? $cTr->getElementsByTagNameNS($ns, 'Traslado') : []) as $t) {
                    $add($t, ['Base', 'Impuesto', 'TipoFactor', 'TasaOCuota', 'Importe']);
                }
            }
        }

        // Impuestos a nivel comprobante (hijo directo del Comprobante).
        $imp = $hijo($c, 'Impuestos');
        if ($imp) {
            $ret = $hijo($imp, 'Retenciones');
            foreach (($ret ? $ret->getElementsByTagNameNS($ns, 'Retencion') : []) as $r) {
                $add($r, ['Impuesto', 'Importe']);
            }
            $add($imp, ['TotalImpuestosRetenidos']);
            $tr = $hijo($imp, 'Traslados');
            foreach (($tr ? $tr->getElementsByTagNameNS($ns, 'Traslado') : []) as $t) {
                $add($t, ['Base', 'Impuesto', 'TipoFactor', 'TasaOCuota', 'Importe']);
            }
            $add($imp, ['TotalImpuestosTrasladados']);
        }

        return '||' . implode('|', $vals) . '||';
    }

    /* ===================================================================== */
    /*  Infraestructura: SOAP, credenciales y CSD                            */
    /* ===================================================================== */

    /**
     * Resuelve [username, password] del WS. Si se pasa $rfc y existen
     * FINKOK_{RFC}_USERNAME/PASSWORD en .env, usa ese token; si no, cae al global
     * FINKOK_USERNAME/PASSWORD. Devuelve [null, null] (y avisa) si no hay ninguno.
     *
     * @return array{0:?string,1:?string}
     */
    private function credencialesCuenta(?string $rfc = null): array
    {
        if ($rfc !== null && trim($rfc) !== '') {
            $slug = preg_replace('/[^A-Z0-9]/', '_', strtoupper(trim($rfc)));
            $u = env("FINKOK_{$slug}_USERNAME");
            $p = env("FINKOK_{$slug}_PASSWORD");
            if (!empty($u) && !empty($p)) {
                return [$u, $p];
            }
        }

        $user = config('finkok.username');
        $pass = config('finkok.password');
        if (empty($user) || empty($pass)) {
            $hint = $rfc ? ' (o FINKOK_' . preg_replace('/[^A-Z0-9]/', '_', strtoupper(trim($rfc))) . '_USERNAME/PASSWORD)' : '';
            $this->error("Faltan credenciales de Finkok: define FINKOK_USERNAME y FINKOK_PASSWORD{$hint} en .env.");
            return [null, null];
        }
        return [$user, $pass];
    }

    private function soap(string $wsdl): SoapClient
    {
        $opciones = [
            'trace'              => true,
            'exceptions'         => true,
            'connection_timeout' => (int) config('finkok.timeout', 30),
            'cache_wsdl'         => WSDL_CACHE_MEMORY,
        ];

        if ($this->option('no-verify-ssl') || !config('finkok.verify_ssl', true)) {
            $opciones['stream_context'] = stream_context_create([
                'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
            ]);
        }

        return new SoapClient($wsdl, $opciones);
    }

    /** Lee un .cer (DER) y lo devuelve en formato PEM (lo que pide el método cancel). */
    private function cerAPem(string $ruta): string
    {
        $der = (string) file_get_contents($this->ruta($ruta));
        return "-----BEGIN CERTIFICATE-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END CERTIFICATE-----\n";
    }

    /**
     * Lee la .key (DER PKCS#8 cifrada), la descifra con su contraseña y la devuelve
     * como PEM sin cifrar. El método cancel de Finkok no tiene campo de contraseña,
     * por eso la llave viaja ya descifrada (en base64) dentro del SOAP.
     */
    private function keyAPemDescifrada(string $ruta, ?string $password): string
    {
        $der = (string) file_get_contents($this->ruta($ruta));

        $pemCifrado = "-----BEGIN ENCRYPTED PRIVATE KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END ENCRYPTED PRIVATE KEY-----\n";

        $pkey = openssl_pkey_get_private($pemCifrado, (string) $password)
            ?: openssl_pkey_get_private($der, (string) $password);

        if ($pkey === false) {
            throw new \RuntimeException('No se pudo descifrar la .key del emisor (¿contraseña incorrecta?).');
        }
        if (!openssl_pkey_export($pkey, $pemPlano)) {
            throw new \RuntimeException('No se pudo exportar la llave privada del emisor.');
        }

        return $pemPlano;
    }

    /** Resuelve rutas del CSD relativas a la raíz del proyecto. */
    private function ruta(string $ruta): string
    {
        return str_starts_with($ruta, '/') ? $ruta : base_path($ruta);
    }
}

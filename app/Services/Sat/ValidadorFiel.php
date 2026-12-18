<?php

namespace App\Services\Sat;

use App\Models\Empresa;
use Carbon\Carbon;
use PhpCfdi\CfdiSatScraper\Filters\DownloadType;
use PhpCfdi\CfdiSatScraper\Filters\Options\StatesVoucherOption;
use PhpCfdi\CfdiSatScraper\QueryByFilters;
use PhpCfdi\Credentials\Certificate;
use PhpCfdi\Credentials\Credential;

/**
 * Valida una FIEL (.cer + .key + contraseña) ANTES de almacenarla.
 *
 * Son dos cosas distintas y se comprueban por separado, porque fallan por
 * motivos distintos y el usuario necesita saber cuál:
 *
 *   1. Validación local (criptográfica, sin red): los archivos son un
 *      certificado y una llave que forman pareja, la contraseña abre la llave,
 *      el certificado es una FIEL (no un CSD de sello) y sigue vigente.
 *   2. Estado ante el SAT (OCSP): la FIEL no ha sido revocada. Una FIEL
 *      revocada pasa toda la validación local y el portal sólo la rechaza con
 *      un error genérico; el OCSP lo dice explícitamente y con fecha.
 *   3. Validación en vivo contra el SAT: la FIEL autentica en el portal
 *      (queda "RFC Autenticado") y el listado de CFDIs responde de verdad.
 *      El paso de consulta no es redundante: una sesión válida con un listado
 *      que no se puede interpretar ya ocurrió antes (incompatibilidad del
 *      scraper con PHP 8.4), y desde fuera se ve como "0 resultados".
 *
 * No escribe nada: devuelve el diagnóstico y quien llama decide si almacena.
 */
class ValidadorFiel
{
    public function __construct(
        private SatScraperService $scrapers,
        private EstadoCertificadoSat $estadoSat,
    ) {
    }

    /**
     * Valida la credencial y devuelve el diagnóstico paso por paso.
     *
     * @param  bool  $probarSat  Ejecuta también la validación en vivo (lenta:
     *                           abre sesión en el portal y lista un periodo).
     * @return array{
     *     ok:bool, rfc:?string, razon_social:?string, numero_certificado:?string,
     *     valido_desde:?string, valido_hasta:?string, dias_restantes:?int,
     *     estado_sat:?string, revocado_el:?string,
     *     sat_probado:bool, sat_ok:?bool, cfdis_prueba:?int,
     *     pasos:array<int,array{nombre:string,ok:bool,detalle:string}>,
     *     avisos:array<int,string>, error:?string
     * }
     */
    public function validar(string $cerPath, string $keyPath, string $password, bool $probarSat = true): array
    {
        $r = [
            'ok'                 => false,
            'rfc'                => null,
            'razon_social'       => null,
            'numero_certificado' => null,
            'valido_desde'       => null,
            'valido_hasta'       => null,
            'dias_restantes'     => null,
            'estado_sat'         => null,
            'revocado_el'        => null,
            'sat_probado'        => false,
            'sat_ok'             => null,
            'cfdis_prueba'       => null,
            'pasos'              => [],
            'avisos'             => [],
            'error'              => null,
        ];

        // 1. Los archivos existen y tienen contenido.
        foreach ([['Certificado (.cer)', $cerPath], ['Llave privada (.key)', $keyPath]] as [$etiqueta, $ruta]) {
            if (!is_file($ruta) || filesize($ruta) === 0) {
                return $this->fallar($r, 'Archivos legibles', "{$etiqueta}: el archivo no existe o está vacío.");
            }
        }
        $this->paso($r, 'Archivos legibles', true, 'El .cer y el .key se leyeron correctamente.');

        // 2. La contraseña abre la llave y la llave corresponde al certificado.
        try {
            $credential = Credential::openFiles($cerPath, $keyPath, $password);
        } catch (\Throwable $e) {
            return $this->fallar($r, 'Contraseña y pareja .cer/.key', $this->explicarApertura($e));
        }
        $this->paso($r, 'Contraseña y pareja .cer/.key', true, 'La contraseña abre la llave y ésta corresponde al certificado.');

        $certificado = $credential->certificate();

        $r['rfc']          = strtoupper(trim($credential->rfc()));
        $r['razon_social'] = trim($credential->legalName());
        // El certificado trae las fechas en UTC; se guardan sin zona, así que
        // hay que pasarlas a la zona de la app o se leen 6 horas corridas.
        $zona = new \DateTimeZone(config('app.timezone'));
        $r['valido_desde'] = $certificado->validFromDateTime()->setTimezone($zona)->format('Y-m-d H:i:s');
        $r['valido_hasta'] = $certificado->validToDateTime()->setTimezone($zona)->format('Y-m-d H:i:s');

        try {
            // Los certificados del SAT traen el número de serie como 20 dígitos
            // imprimibles; si no lo fueran se guarda el hexadecimal.
            $serie = $certificado->serialNumber();
            $r['numero_certificado'] = $serie->bytesArePrintable() ? $serie->bytes() : $serie->hexadecimal();
        } catch (\Throwable) {
            // Sin número de serie la credencial sigue sirviendo; sólo se pierde el dato.
        }

        // 3. Es una FIEL, no un CSD de sello digital.
        if (!$credential->isFiel()) {
            $detalle = $credential->isCsd()
                ? 'El certificado es un CSD (Certificado de Sello Digital), que sirve para timbrar pero NO para entrar al portal del SAT. Necesitas la e.firma (FIEL).'
                : 'El certificado no es una e.firma (FIEL).';

            return $this->fallar($r, 'Tipo de certificado', $detalle);
        }
        $this->paso($r, 'Tipo de certificado', true, 'Es una e.firma (FIEL).');

        // 4. Vigencia del certificado.
        $hasta                = Carbon::parse($r['valido_hasta']);
        $r['dias_restantes']  = (int) floor(Carbon::now()->floatDiffInDays($hasta, false));

        if (!$certificado->validOn()) {
            $desde   = Carbon::parse($r['valido_desde']);
            $detalle = Carbon::now()->lt($desde)
                ? "El certificado aún no entra en vigor (inicia el {$desde->format('d/m/Y')})."
                : "El certificado venció el {$hasta->format('d/m/Y')}. Renueva la e.firma ante el SAT.";

            return $this->fallar($r, 'Vigencia', $detalle);
        }
        $this->paso($r, 'Vigencia', true, "Vigente hasta el {$hasta->format('d/m/Y')} ({$r['dias_restantes']} días).");

        if ($r['dias_restantes'] <= 30) {
            $r['avisos'][] = "La e.firma vence en {$r['dias_restantes']} días ({$hasta->format('d/m/Y')}). Conviene renovarla antes de que caduque.";
        }

        // 5. La FIEL no está revocada (OCSP del SAT).
        if (!$this->consultarEstadoSat($r, $certificado)) {
            return $r;
        }

        // El RFC sale del certificado, no se teclea. Si no hay empresa con ese
        // RFC la credencial se puede guardar, pero nadie podrá usarla: el
        // módulo "Actualizar estado" sólo ofrece RFCs con empresa registrada.
        try {
            if (!Empresa::whereRaw('UPPER(rfc) = ?', [$r['rfc']])->exists()) {
                $r['avisos'][] = "No hay ninguna empresa registrada con el RFC {$r['rfc']}. Da de alta la empresa para poder usar esta credencial.";
            }
        } catch (\Throwable $e) {
            // Es sólo un aviso: si el catálogo no se puede consultar, la
            // credencial se valida igual. Nunca debe tumbar el diagnóstico.
            $r['avisos'][] = 'No se pudo comprobar si el RFC tiene empresa registrada: ' . $e->getMessage();
        }

        // 6 y 7. Validación en vivo contra el portal del SAT.
        if ($probarSat) {
            $r['sat_probado'] = true;
            if (!$this->probarSat($r, $credential)) {
                return $r;
            }
        } else {
            $r['avisos'][] = 'No se probó la conexión con el SAT: sólo se validaron los archivos y la contraseña.';
        }

        $r['ok'] = true;

        return $r;
    }

    /**
     * Consulta el OCSP del SAT. Devuelve false (y deja el error en $r) sólo si
     * la FIEL está revocada: si el OCSP no responde o no conoce el
     * certificado se deja un aviso y la validación sigue, porque el servicio
     * del SAT no debe bloquear el alta de una credencial buena.
     */
    private function consultarEstadoSat(array &$r, Certificate $certificado): bool
    {
        $nombre = 'Estado ante el SAT (OCSP)';

        try {
            $estado = $this->estadoSat->consultar($certificado);
        } catch (\Throwable $e) {
            $r['avisos'][] = 'No se pudo consultar si la e.firma está revocada (OCSP del SAT): ' . $e->getMessage();

            return true;
        }

        $r['estado_sat']  = $estado['estado'];
        $r['revocado_el'] = $estado['revocado_el']?->format('Y-m-d H:i:s');

        // Con el número de certificado se puede cotejar contra lo que el SAT
        // muestra en "Recuperación de certificados": un RFC puede tener varias
        // FIEL y sólo la consultada es la que se reporta.
        $serie = $r['numero_certificado'] ? " (certificado {$r['numero_certificado']})" : '';

        if ($estado['estado'] === EstadoCertificadoSat::REVOCADO) {
            $cuando = $estado['revocado_el'] ? ' el ' . $estado['revocado_el']->format('d/m/Y H:i') : '';
            $motivo = $estado['motivo'] ? " (motivo: {$estado['motivo']})" : '';

            $this->fallar(
                $r,
                $nombre,
                "El SAT revocó esta e.firma{$serie}{$cuando}{$motivo}. Ya no sirve para entrar al portal: sube la e.firma vigente de este RFC."
            );

            return false;
        }

        if ($estado['estado'] === EstadoCertificadoSat::DESCONOCIDO) {
            $r['avisos'][] = 'El OCSP del SAT no reconoce este certificado (estado "desconocido"). Verifica que sea una e.firma emitida por el SAT.';

            return true;
        }

        $this->paso($r, $nombre, true, "El SAT reporta la e.firma{$serie} como vigente (no revocada).");

        return true;
    }

    /**
     * Abre sesión en el portal y ejecuta una consulta real. Devuelve false (y
     * deja el error en $r) cuando alguno de los dos pasos falla.
     */
    private function probarSat(array &$r, Credential $credential): bool
    {
        $scraper = $this->scrapers->scraperConCredencial($credential, 'validacion:' . $r['rfc']);

        try {
            $scraper->confirmSessionIsAlive();
        } catch (\Throwable $e) {
            $r['sat_ok'] = false;

            $this->fallar($r, 'Sesión en el portal del SAT', $this->explicarSat($e));

            return false;
        }
        $this->paso($r, 'Sesión en el portal del SAT', true, "El SAT autenticó el RFC {$r['rfc']}.");

        // Consulta real: prueba que el listado responde y se puede interpretar.
        $dias  = max(1, (int) config('sat.validacion_dias_prueba', 7));
        $hasta = Carbon::now();
        $desde = $hasta->copy()->subDays($dias);

        try {
            $query = new QueryByFilters(
                new \DateTimeImmutable($desde->format('Y-m-d') . ' 00:00:00'),
                new \DateTimeImmutable($hasta->format('Y-m-d') . ' 23:59:59')
            );
            $query->setDownloadType(DownloadType::emitidos());
            $query->setStateVoucher(StatesVoucherOption::todos());

            $r['cfdis_prueba'] = count($scraper->listByPeriod($query));
        } catch (\Throwable $e) {
            $r['sat_ok'] = false;
            $this->fallar($r, 'Consulta de prueba', $this->explicarSat($e));

            return false;
        }

        $r['sat_ok'] = true;
        $this->paso(
            $r,
            'Consulta de prueba',
            true,
            "El SAT respondió la consulta de los últimos {$dias} días: {$r['cfdis_prueba']} CFDI(s) emitidos."
        );

        return true;
    }

    /** Traduce el fallo al abrir la credencial a algo accionable. */
    private function explicarApertura(\Throwable $e): string
    {
        $mensaje = $e->getMessage();

        return match (true) {
            str_contains($mensaje, 'Certificate does not belong to private key')
                => 'El certificado (.cer) y la llave (.key) no son pareja: pertenecen a credenciales distintas.',
            str_contains($mensaje, 'Cannot open private key')
                => 'No se pudo abrir la llave privada: la contraseña es incorrecta, o el archivo .key no es una llave válida.',
            str_contains($mensaje, 'Cannot parse X509 certificate')
                => 'El archivo .cer no es un certificado X.509 válido. Verifica que subiste el certificado de la e.firma.',
            str_contains($mensaje, 'Private key is empty') || str_contains($mensaje, 'empty contents')
                => 'Uno de los archivos llegó vacío. Vuelve a subirlos.',
            default => 'No se pudo abrir la credencial: ' . $mensaje,
        };
    }

    /** Encadena las causas de un fallo del portal (DNS, TLS, timeout, login). */
    private function explicarSat(\Throwable $e): string
    {
        $partes = [];
        $actual = $e;
        $limite = 0;
        while ($actual !== null && $limite < 5) {
            $partes[] = trim(class_basename($actual) . ': ' . $actual->getMessage());
            $actual = $actual->getPrevious();
            $limite++;
        }

        $detalle = implode(' ⇐ ', array_unique($partes));

        if (str_contains($detalle, 'expected to have the session registered')) {
            return 'El SAT no registró la sesión para este RFC. Suele ser un rechazo del portal (FIEL revocada, RFC no habilitado o portal saturado). Detalle: ' . $detalle;
        }

        return $detalle;
    }

    /** Registra un paso del diagnóstico. */
    private function paso(array &$r, string $nombre, bool $ok, string $detalle): void
    {
        $r['pasos'][] = ['nombre' => $nombre, 'ok' => $ok, 'detalle' => $detalle];
    }

    /** Marca el paso como fallido, fija el error y devuelve el resultado. */
    private function fallar(array &$r, string $nombre, string $detalle): array
    {
        $this->paso($r, $nombre, false, $detalle);
        $r['ok']    = false;
        $r['error'] = $detalle;

        return $r;
    }
}

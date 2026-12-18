<?php

namespace App\Services\Sat;

use Carbon\Carbon;
use Illuminate\Support\Facades\Process;
use PhpCfdi\Credentials\Certificate;

/**
 * Consulta el estado de un certificado del SAT (FIEL o CSD) en su servicio
 * OCSP: vigente, revocado o desconocido.
 *
 * Es la única forma de saber si una e.firma fue revocada: el certificado
 * revocado sigue abriendo, haciendo pareja con su llave y estando dentro de su
 * vigencia, y el portal del SAT sólo lo rechaza al iniciar sesión con un error
 * genérico.
 *
 * La consulta se hace con el CLI de openssl porque PHP no trae cliente OCSP:
 *
 *   - El emisor (-issuer) es la AC del SAT que firmó el certificado; se elige
 *     verificando la firma contra cada AC de resources/sat/ocsp/ac.
 *   - La respuesta se acepta sólo si la firma uno de los respondedores OCSP
 *     del SAT (resources/sat/ocsp/respondedores, vía -VAfile). Se confía en
 *     ellos directamente y no en la cadena hasta Banxico porque varias raíces
 *     ARC ya expiraron.
 *   - El servidor del SAT negocia DH de 1024 bits, que OpenSSL 3 rechaza en
 *     el nivel de seguridad por defecto: se baja a SECLEVEL=1 sólo para este
 *     proceso con un OPENSSL_CONF temporal.
 *   - El respondedor firma con SHA-1. El OpenSSL de RHEL/Rocky/Alma 9 lo
 *     rechaza ("digital envelope routines::invalid digest") salvo con
 *     rh-allow-sha1-signatures, directiva propia de RHEL que las demás
 *     distribuciones ignoran sin error (probado en macOS y Ubuntu).
 *
 * Los certificados salen del Cert_Prod.zip oficial del SAT. Si el SAT publica
 * una AC o un respondedor nuevo, basta con agregar su .pem a la carpeta.
 */
class EstadoCertificadoSat
{
    public const VIGENTE     = 'vigente';
    public const REVOCADO    = 'revocado';
    public const DESCONOCIDO = 'desconocido';

    /**
     * Motivos de revocación de RFC 5280, como los imprime openssl. El SAT
     * suele mandar "unspecified", que no aporta y se omite.
     */
    private const MOTIVOS = [
        'keyCompromise'        => 'llave comprometida',
        'cACompromise'         => 'AC comprometida',
        'affiliationChanged'   => 'cambio de datos del titular',
        'superseded'           => 'reemplazado por un certificado nuevo',
        'cessationOfOperation' => 'cese de operaciones',
        'certificateHold'      => 'suspendido',
        'removeFromCRL'        => 'retirado de la lista de revocación',
        'privilegeWithdrawn'   => 'privilegio retirado',
        'aACompromise'         => 'autoridad de atributos comprometida',
    ];

    /**
     * @return array{estado:string, revocado_el:?Carbon, motivo:?string}
     *
     * @throws \RuntimeException cuando no se pudo obtener una respuesta
     *                           confiable (AC desconocida, red, firma inválida).
     */
    public function consultar(Certificate $certificado): array
    {
        $emisor = $this->emisor($certificado);
        if ($emisor === null) {
            throw new \RuntimeException('No se encontró la AC del SAT que emitió el certificado (resources/sat/ocsp/ac).');
        }

        $dir = storage_path('app/sat/tmp/ocsp-' . bin2hex(random_bytes(8)));
        if (!@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException("No se pudo crear el directorio temporal {$dir}.");
        }

        try {
            $certPath = "{$dir}/certificado.pem";
            $confPath = "{$dir}/openssl.cnf";
            $respPath = "{$dir}/respondedores.pem";

            file_put_contents($certPath, $certificado->pem());
            file_put_contents($confPath, implode("\n", [
                'openssl_conf = openssl_init',
                '[openssl_init]',
                'ssl_conf = ssl_sect',
                'alg_section = evp_properties',
                '[evp_properties]',
                'rh-allow-sha1-signatures = yes',
                '[ssl_sect]',
                'system_default = system_default_sect',
                '[system_default_sect]',
                'CipherString = DEFAULT@SECLEVEL=1',
                '',
            ]));
            file_put_contents($respPath, implode('', array_map(
                'file_get_contents',
                glob(resource_path('sat/ocsp/respondedores/*.pem')) ?: []
            )));

            $proceso = Process::env(['OPENSSL_CONF' => $confPath])
                ->timeout(max(5, (int) config('sat.ocsp_timeout', 20)))
                ->run([
                    config('sat.openssl_bin', 'openssl'), 'ocsp',
                    '-issuer', $emisor,
                    '-cert', $certPath,
                    '-url', config('sat.ocsp_url', 'https://cfdi.sat.gob.mx/edofiel'),
                    '-VAfile', $respPath,
                ]);

            return $this->interpretar($proceso->output() . "\n" . $proceso->errorOutput(), $certPath);
        } finally {
            foreach (glob("{$dir}/*") ?: [] as $archivo) {
                @unlink($archivo);
            }
            @rmdir($dir);
        }
    }

    /** Ruta del .pem de la AC cuya llave verifica la firma del certificado. */
    private function emisor(Certificate $certificado): ?string
    {
        foreach (glob(resource_path('sat/ocsp/ac/*.pem')) ?: [] as $ac) {
            if (@openssl_x509_verify($certificado->pem(), file_get_contents($ac)) === 1) {
                return $ac;
            }
        }

        return null;
    }

    /**
     * Interpreta la salida de `openssl ocsp`. Ejemplo:
     *
     *   Response verify OK
     *   /ruta/certificado.pem: revoked
     *       This Update: Oct 30 20:05:58 2026 GMT
     *       Reason: unspecified
     *       Revocation Time: Sep  2 22:25:51 2026 GMT
     */
    private function interpretar(string $salida, string $certPath): array
    {
        $salida = trim($salida);

        if (!str_contains($salida, 'Response verify OK')) {
            throw new \RuntimeException('El SAT no dio una respuesta OCSP válida: ' . ($this->resumen($salida) ?: 'sin respuesta'));
        }

        if (!preg_match('/^' . preg_quote($certPath, '/') . ':\s*(good|revoked|unknown)\b/m', $salida, $m)) {
            throw new \RuntimeException('No se pudo interpretar la respuesta OCSP del SAT: ' . $this->resumen($salida));
        }

        $estado = match ($m[1]) {
            'good'    => self::VIGENTE,
            'revoked' => self::REVOCADO,
            default   => self::DESCONOCIDO,
        };

        $revocadoEl = null;
        if (preg_match('/Revocation Time:\s*(.+)$/m', $salida, $t)) {
            try {
                $revocadoEl = Carbon::parse(trim($t[1]))->setTimezone(config('app.timezone'));
            } catch (\Throwable) {
                // Sin fecha la revocación sigue siendo cierta; sólo se pierde el dato.
            }
        }

        $motivo = null;
        if (preg_match('/Reason:\s*(\S+)/', $salida, $r) && $r[1] !== 'unspecified') {
            $motivo = self::MOTIVOS[$r[1]] ?? $r[1];
        }

        return ['estado' => $estado, 'revocado_el' => $revocadoEl, 'motivo' => $motivo];
    }

    /** Salida en una sola línea y recortada, para mensajes de error. */
    private function resumen(string $salida): string
    {
        return mb_substr(trim(preg_replace('/\s+/', ' ', $salida)), 0, 500);
    }
}

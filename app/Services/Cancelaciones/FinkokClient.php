<?php

namespace App\Services\Cancelaciones;

use Illuminate\Support\Facades\Log;
use SoapClient;
use SoapFault;

/**
 * Cliente del web service SOAP de cancelación de Finkok.
 *
 * Implementa el mismo contrato que SwClient (CancelacionesPacClient) para que el
 * módulo "Cancelaciones recibidas" funcione indistintamente con SW o Finkok según
 * config('cancelaciones.pac'). Es la ÚNICA clase que conoce el contrato SOAP de
 * Finkok; el resto del módulo trabaja con estructuras normalizadas.
 *
 * Métodos del WSDL (https://wiki.finkok.com/home/webservices/ws_cancelacion):
 *   - get_pending(username, password, rtaxpayer_id)
 *       → get_pendingResult { uuids: string[], error }
 *   - accept_reject(UUIDS_AR{UUID_AR{uuid, respuesta}}, username, password,
 *                   rtaxpayer_id, cer:base64, key:base64)
 *
 * Los campos cer/key son base64Binary: SoapClient codifica los bytes PEM. La
 * llave se entrega descifrada porque accept_reject no recibe su contraseña.
 */
class FinkokClient implements CancelacionesPacClient
{
    protected ?SoapClient $soap = null;

    /**
     * ¿Hay credenciales WS (username/password) para consultar las pendientes de
     * este RFC? Basta con las propias del RFC o, si no, las globales de Finkok.
     * El CSD no se evalúa aquí: solo se necesita al aceptar/rechazar.
     */
    public function puedeRevisar(string $rfc): bool
    {
        [$user, $pass] = $this->credencialesWs($rfc);

        return !empty($user) && !empty($pass);
    }

    /**
     * UUID con solicitud de cancelación pendiente para el RFC receptor.
     *
     * @return string[]
     * @throws FinkokException
     */
    public function consultarPendientes(string $rfc): array
    {
        $rfc  = strtoupper(trim($rfc));
        $resp = $this->call('get_pending', ['rtaxpayer_id' => $rfc], $rfc);

        $result = $resp->get_pendingResult ?? $resp;

        $uuids = $this->stringsDe($result->uuids ?? null);

        return array_values(array_unique(array_map(
            fn ($u) => strtoupper(trim((string) $u)),
            $uuids
        )));
    }

    /**
     * Acepta o rechaza la solicitud de cancelación de un UUID.
     *
     * @return array{exito:bool,aplicado:bool,codigo:?string,mensaje:?string,acuse:?string,raw:array}
     * @throws FinkokException
     */
    public function responder(string $rfc, string $uuid, string $accion): array
    {
        $rfc  = strtoupper(trim($rfc));
        $uuid = strtoupper(trim($uuid));

        if (!in_array($accion, [self::ACCION_ACEPTAR, self::ACCION_RECHAZAR], true)) {
            throw new FinkokException("Acción inválida '{$accion}' para el UUID {$uuid}.");
        }

        $cred = $this->credenciales($rfc);

        // Estructura exacta del WSDL: UUIDS_AR > uuids_ar > UUID_AR{uuid, respuesta}.
        $resp = $this->call('accept_reject', [
            'UUIDS_AR' => [
                'uuids_ar' => [
                    'UUID_AR' => [
                        ['uuid' => $uuid, 'respuesta' => $accion],
                    ],
                ],
            ],
            'rtaxpayer_id' => $rfc,
            // cer/key son base64Binary en el WSDL: SoapClient los codifica en base64
            // por sí solo, así que aquí van como bytes CRUDOS en PEM (codificarlos
            // aquí daría doble base64 y Finkok responde "Ocurrió un error durante el
            // proceso de aceptación/rechazo").
            'cer'          => $this->cerPem($cred['csd_path']),
            'key'          => $this->llaveDesencriptadaPem($cred['key_path'], $cred['key_password'], $rfc),
        ], $rfc);

        return $this->normalizarRespuesta($resp, $uuid);
    }

    /**
     * Resuelve el CSD del RFC: primero un override en config/finkok.php y, si no,
     * arma las rutas desde .env con el patrón FINKOK_{RFC}_*.
     *
     * @return array{csd_path:string,key_path:string,key_password:?string}
     * @throws FinkokException
     */
    public function credenciales(string $rfc): array
    {
        $rfc = strtoupper(trim($rfc));

        $override = config("finkok.credenciales.$rfc");
        if (is_array($override) && !empty($override['csd_path'])) {
            $cred = array_merge(['csd_path' => null, 'key_path' => null, 'key_password' => null], $override);
        } else {
            $slug = preg_replace('/[^A-Z0-9]/', '_', $rfc);
            $cred = [
                'csd_path'     => env("FINKOK_{$slug}_CSD_PATH"),
                'key_path'     => env("FINKOK_{$slug}_KEY_PATH"),
                'key_password' => env("FINKOK_{$slug}_KEY_PASSWORD"),
            ];
        }

        if (empty($cred['csd_path']) || empty($cred['key_path'])) {
            $slug = preg_replace('/[^A-Z0-9]/', '_', $rfc);
            throw new FinkokException(
                "No hay CSD configurado para el RFC {$rfc}. Define FINKOK_{$slug}_CSD_PATH, ".
                "FINKOK_{$slug}_KEY_PATH y FINKOK_{$slug}_KEY_PASSWORD en el archivo .env."
            );
        }

        foreach (['csd_path' => '.cer', 'key_path' => '.key'] as $campo => $ext) {
            if (!is_file($this->rutaAbsoluta($cred[$campo]))) {
                throw new FinkokException("No se encontró el archivo {$ext} del CSD para el RFC {$rfc}: {$cred[$campo]}");
            }
        }

        return $cred;
    }

    protected function folioPorUuid($folios, string $uuid): array
    {
        foreach ($this->listaDe($folios) as $folio) {
            $uuidFolio = $folio['UUID'] ?? $folio['uuid'] ?? null;
            if (is_string($uuidFolio) && strcasecmp($uuidFolio, $uuid) === 0) {
                return $folio;
            }
        }

        return [];
    }

    protected function listaDe($nodo): array
    {
        if (!is_array($nodo) || $nodo === []) {
            return [];
        }

        return array_is_list($nodo) ? $nodo : [$nodo];
    }

    protected function cadenaONull($valor): ?string
    {
        if ($valor === null || is_array($valor) || is_object($valor)) {
            return null;
        }

        $valor = trim((string) $valor);

        return $valor === '' ? null : $valor;
    }

    /* ===================================================================== */
    /*  Interno                                                              */
    /* ===================================================================== */

    /**
     * Ejecuta un método SOAP inyectando las credenciales de cuenta (username/password)
     * en cada llamada, como exige Finkok. Si se pasa $rfc, usa las credenciales WS
     * específicas de ese RFC (token de timbrado/cancelación de Finkok suele ser por RFC).
     *
     * @throws FinkokException
     */
    protected function call(string $metodo, array $params, ?string $rfc = null)
    {
        [$user, $pass] = $this->credencialesWs($rfc);
        if (empty($user) || empty($pass)) {
            $slug = $rfc ? preg_replace('/[^A-Z0-9]/', '_', strtoupper(trim($rfc))) : '{RFC}';
            throw new FinkokException(
                "Faltan credenciales de Finkok: define FINKOK_USERNAME y FINKOK_PASSWORD (globales) ".
                "o FINKOK_{$slug}_USERNAME y FINKOK_{$slug}_PASSWORD en el archivo .env."
            );
        }

        $params = array_merge($params, [
            'username' => $user,
            'password' => $pass,
        ]);

        try {
            return $this->soap()->__soapCall($metodo, [$params]);
        } catch (SoapFault $e) {
            Log::warning('[Finkok] Fallo SOAP', ['metodo' => $metodo, 'mensaje' => $e->getMessage()]);
            throw new FinkokException(
                "Finkok respondió con error al ejecutar {$metodo}: " . $e->getMessage(),
                $e->getMessage(),
                0,
                $e
            );
        }
    }

    /**
     * Resuelve las credenciales WS (username/password) para la operación.
     *
     * Finkok suele emitir un token por RFC; por eso un RFC puede tener credenciales
     * propias en .env con el patrón FINKOK_{RFC}_USERNAME / FINKOK_{RFC}_PASSWORD
     * (reemplaza guiones/& del RFC por "_"). Si no las hay, cae al global
     * FINKOK_USERNAME / FINKOK_PASSWORD.
     *
     * @return array{0:?string,1:?string} [username, password]
     */
    protected function credencialesWs(?string $rfc = null): array
    {
        if ($rfc !== null && trim($rfc) !== '') {
            $slug = preg_replace('/[^A-Z0-9]/', '_', strtoupper(trim($rfc)));
            $user = env("FINKOK_{$slug}_USERNAME");
            $pass = env("FINKOK_{$slug}_PASSWORD");
            if (!empty($user) && !empty($pass)) {
                return [$user, $pass];
            }
        }

        return [config('finkok.username'), config('finkok.password')];
    }

    /** Construye (y cachea) el SoapClient contra el WSDL de cancelación de Finkok. */
    protected function soap(): SoapClient
    {
        if ($this->soap !== null) {
            return $this->soap;
        }

        $wsdl = config('finkok.wsdl_cancel');
        if (empty($wsdl)) {
            throw new FinkokException('Falta configurar FINKOK_WSDL_CANCEL (o finkok.wsdl_cancel).');
        }

        $opciones = [
            'trace'              => true,
            'exceptions'         => true,
            'connection_timeout' => (int) config('finkok.timeout', 30),
            'cache_wsdl'         => WSDL_CACHE_MEMORY,
        ];

        if (!config('finkok.verify_ssl', true)) {
            $opciones['stream_context'] = stream_context_create([
                'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
            ]);
        }

        try {
            return $this->soap = new SoapClient($wsdl, $opciones);
        } catch (SoapFault $e) {
            throw new FinkokException('No se pudo inicializar el cliente SOAP de Finkok: ' . $e->getMessage(), null, 0, $e);
        }
    }

    /**
     * Sólo confirma la respuesta cuando el folio coincide con el UUID solicitado
     * y Finkok devuelve explícitamente el código 1000 para ese folio.
     */
    protected function normalizarRespuesta($resp, string $uuid): array
    {
        $result = $resp->accept_rejectResult ?? $resp;
        $raw = json_decode(json_encode($result), true) ?: [];
        $error = trim((string) ($this->buscar($raw, ['error']) ?? ''));
        $acuse = $this->buscar($raw, ['Acuse', 'acuse']);
        $folios = array_merge(
            $this->listaDe($raw['aceptacion']['Acepta'] ?? []),
            $this->listaDe($raw['rechazo']['Rechaza'] ?? []),
        );
        $folio = $this->folioPorUuid($folios, $uuid);
        $codigo = $this->cadenaONull($folio['status'] ?? null);
        $aplicado = $error === '' && $folio !== [] && $codigo === self::COD_APLICADO;

        return [
            'exito' => $error === '',
            'aplicado' => $aplicado,
            'codigo' => $codigo ?? ($error !== '' ? 'error' : null),
            'mensaje' => $error !== '' ? $error : ($this->buscar($raw, ['Mensaje', 'mensaje']) ?: null),
            'acuse' => is_string($acuse) ? $acuse : null,
            'raw' => $raw,
        ];
    }

    /** Busca la primera clave existente (recursivo) dentro de un arreglo anidado. */
    protected function buscar(array $data, array $claves)
    {
        foreach ($claves as $clave) {
            if (array_key_exists($clave, $data) && !is_array($data[$clave])) {
                return $data[$clave];
            }
        }
        foreach ($data as $valor) {
            if (is_array($valor)) {
                $encontrado = $this->buscar($valor, $claves);
                if ($encontrado !== null) {
                    return $encontrado;
                }
            }
        }
        return null;
    }

    /** Normaliza el nodo `uuids` del SOAP (objeto con ->string, arreglo o escalar) a string[]. */
    protected function stringsDe($nodo): array
    {
        if (empty($nodo)) {
            return [];
        }
        if (is_object($nodo) && isset($nodo->string)) {
            $nodo = $nodo->string;
        }
        if (is_string($nodo)) {
            return [$nodo];
        }
        return array_filter(array_map(
            fn ($v) => is_scalar($v) ? (string) $v : '',
            (array) $nodo
        ));
    }

    /** Lee un .cer (DER) y lo devuelve en formato PEM (lo que espera Finkok). */
    protected function cerPem(string $cerPath): string
    {
        $der = $this->leer($cerPath);
        return "-----BEGIN CERTIFICATE-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END CERTIFICATE-----\n";
    }

    /**
     * Devuelve la llave privada DESENCRIPTADA en formato PEM, lista para Finkok.
     * La .key del SAT es DER PKCS#8 cifrada; aquí se descifra con la contraseña.
     * (El complexType de accept_reject no tiene campo de contraseña, por eso la
     * llave viaja descifrada.)
     *
     * @throws FinkokException
     */
    protected function llaveDesencriptadaPem(string $keyPath, ?string $password, string $rfc): string
    {
        $der = $this->leer($keyPath);

        // Envolver el DER cifrado como PEM para que openssl lo procese.
        $pemCifrado = "-----BEGIN ENCRYPTED PRIVATE KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END ENCRYPTED PRIVATE KEY-----\n";

        $pkey = openssl_pkey_get_private($pemCifrado, (string) $password);
        if ($pkey === false) {
            // Por si la .key ya viniera en PEM o sin cifrar.
            $pkey = openssl_pkey_get_private($der, (string) $password);
        }
        if ($pkey === false) {
            throw new FinkokException(
                "No se pudo desencriptar la llave (.key) del RFC {$rfc}. Verifica la contraseña del CSD."
            );
        }

        if (!openssl_pkey_export($pkey, $pemPlano)) {
            throw new FinkokException("No se pudo exportar la llave del RFC {$rfc}.");
        }

        return $pemPlano;
    }

    /** Lee el contenido de un archivo del CSD (ruta absoluta o relativa al proyecto). */
    protected function leer(string $ruta): string
    {
        $abs = $this->rutaAbsoluta($ruta);
        $contenido = @file_get_contents($abs);
        if ($contenido === false) {
            throw new FinkokException("No se pudo leer el archivo del CSD: {$ruta}");
        }
        return $contenido;
    }

    /** Resuelve rutas relativas del CSD respecto a la raíz del proyecto. */
    protected function rutaAbsoluta(string $ruta): string
    {
        return (str_starts_with($ruta, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $ruta))
            ? $ruta
            : base_path($ruta);
    }
}

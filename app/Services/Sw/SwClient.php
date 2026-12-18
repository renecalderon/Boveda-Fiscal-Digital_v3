<?php

namespace App\Services\Sw;

use App\Services\Cancelaciones\CancelacionesPacClient;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente HTTP de bajo nivel para la API REST de SW sapien (SmarterWeb).
 *
 * Es la ÚNICA clase que conoce el contrato concreto de SW (URLs, headers, forma
 * del JSON). El resto del módulo trabaja con estructuras normalizadas.
 *
 * Endpoints usados (https://developers.sw.com.mx):
 *   - Autenticación v2 : POST /v2/security/authenticate   (body user/password) → data.token
 *   - Pendientes       : GET  /pendings/{rfc}             → data.uuid[] (solo UUIDs)
 *   - Aceptar/Rechazar :
 *       · modo 'portal': POST /acceptreject/{rfc}/{uuid}/{accion}  (CSD precargado en SW)
 *       · modo 'csd'   : POST /acceptreject/csd                    (CSD del receptor en base64)
 */
class SwClient implements CancelacionesPacClient
{
    // Las constantes ACCION_* y COD_* (APLICADO / SIN_PETICION / YA_RESPONDIDA)
    // se heredan de CancelacionesPacClient. Los valores de SW coinciden con la
    // normalización del contrato, por eso no se redeclaran aquí.

    /**
     * Catálogo de códigos de respuesta de aceptación/rechazo de SW
     * (campo `codStatus` y `data.folios[].estatusUUID`).
     */
    public const RESPUESTA_CODIGOS = [
        self::COD_APLICADO      => 'Se recibió la respuesta de la petición de forma exitosa.',
        self::COD_SIN_PETICION  => 'No existe una petición de cancelación en espera de respuesta para el UUID.',
        self::COD_YA_RESPONDIDA => 'Ya se había recibido una respuesta para la petición de cancelación del UUID.',
        '1003'                  => 'El sello no corresponde al RFC receptor.',
        '1004'                  => 'Existe más de una petición de cancelación para el mismo UUID.',
        '1005'                  => 'El UUID es nulo o no tiene el formato correcto.',
        '1006'                  => 'Se rebasó el número máximo de solicitudes permitidas.',
    ];

    /** Token Bearer cacheado en memoria durante la petición. */
    protected ?string $token = null;

    /**
     * Resuelve el CSD (certificado de sello digital) de un RFC para firmar la
     * aceptación/rechazo. Lee primero un override en config/sw.php y, si no
     * existe, arma las llaves desde .env con el patrón SW_{RFC}_*.
     *
     * @return array{csd_path:string,key_path:string,key_password:?string}
     * @throws SwException si no hay CSD configurado o los archivos no existen.
     */
    public function credenciales(string $rfc): array
    {
        $rfc = strtoupper(trim($rfc));

        $override = config("sw.credenciales.$rfc");
        if (is_array($override) && !empty($override['csd_path'])) {
            $cred = array_merge(['csd_path' => null, 'key_path' => null, 'key_password' => null], $override);
        } else {
            $slug = preg_replace('/[^A-Z0-9]/', '_', $rfc);
            $cred = [
                'csd_path'     => env("SW_{$slug}_CSD_PATH"),
                'key_path'     => env("SW_{$slug}_KEY_PATH"),
                'key_password' => env("SW_{$slug}_KEY_PASSWORD"),
            ];
        }

        if (empty($cred['csd_path']) || empty($cred['key_path'])) {
            $slug = preg_replace('/[^A-Z0-9]/', '_', $rfc);
            throw new SwException(
                "No hay CSD configurado para el RFC {$rfc}. Define SW_{$slug}_CSD_PATH, ".
                "SW_{$slug}_KEY_PATH y SW_{$slug}_KEY_PASSWORD en el archivo .env."
            );
        }

        foreach (['csd_path' => '.cer', 'key_path' => '.key'] as $campo => $ext) {
            if (!is_file($this->rutaAbsoluta($cred[$campo]))) {
                throw new SwException("No se encontró el archivo {$ext} del CSD para el RFC {$rfc}: {$cred[$campo]}");
            }
        }

        return $cred;
    }

    /**
     * ¿Está configurada la conexión a SW para consultar pendientes? En SW la
     * autenticación es de cuenta (global), no por RFC: basta la base_url y un
     * token permanente o el par user/password. El CSD no se evalúa aquí: solo
     * se necesita al aceptar/rechazar en modo 'csd'.
     */
    public function puedeRevisar(string $rfc): bool
    {
        if (empty(config('sw.base_url'))) {
            return false;
        }

        if (!empty(config('sw.auth.token'))) {
            return true;
        }

        return !empty(config('sw.auth.user')) && !empty(config('sw.auth.password'));
    }

    /**
     * Consulta los UUID con solicitud de cancelación pendiente de aceptar/rechazar
     * para el RFC receptor.
     *
     * @return string[] Lista de UUID en mayúsculas (vacía si no hay pendientes).
     * @throws SwException
     */
    public function consultarPendientes(string $rfc): array
    {
        $rfc  = strtoupper(trim($rfc));
        $resp = $this->http()->get($this->url('pendientes') . '/' . $rfc);

        $this->verificarRespuesta($resp, 'consultar solicitudes pendientes');

        // data.uuid puede ser null (código 1101 = no hay peticiones) o un arreglo.
        $uuids = data_get($resp->json(), 'data.uuid');
        if (empty($uuids)) {
            return [];
        }
        if (is_string($uuids)) {
            $uuids = [$uuids];
        }

        return array_values(array_unique(array_map(
            fn ($u) => strtoupper(trim((string) $u)),
            (array) $uuids
        )));
    }

    /**
     * Acepta o rechaza la solicitud de cancelación de un UUID.
     *
     * Según config('sw.firma_modo'):
     *   - 'portal': SW firma con el CSD precargado en su panel (no se envían certificados).
     *   - 'csd'   : se envía el .cer/.key del receptor en base64.
     *
     * @param  string $accion  self::ACCION_ACEPTAR | self::ACCION_RECHAZAR
     * @return array  Acuse NORMALIZADO:
     *   [
     *     'exito'    => bool,   // la petición HTTP fue aceptada por SW
     *     'aplicado' => bool,   // la respuesta SÍ quedó registrada para el UUID (código 1000)
     *     'codigo'   => ?string,// estatusUUID del folio (o codStatus general)
     *     'mensaje'  => ?string,// descripción del código
     *     'acuse'    => ?string,// acuse XML
     *     'raw'      => array,
     *   ]
     * @throws SwException
     */
    public function responder(string $rfc, string $uuid, string $accion): array
    {
        $rfc = strtoupper(trim($rfc));

        if (!in_array($accion, [self::ACCION_ACEPTAR, self::ACCION_RECHAZAR], true)) {
            throw new SwException("Acción inválida '{$accion}' para el UUID {$uuid}.");
        }

        $resp = config('sw.firma_modo', 'portal') === 'csd'
            ? $this->responderConCsd($rfc, $uuid, $accion)
            : $this->responderConPortal($rfc, $uuid, $accion);

        $this->verificarRespuesta($resp, "responder cancelación del UUID {$uuid}");

        $json   = (array) $resp->json();
        $folio  = (array) data_get($json, 'data.folios.0', []);
        $codigo = data_get($folio, 'estatusUUID') ?? data_get($json, 'codStatus');
        $codigo = $codigo !== null ? (string) $codigo : null;

        return [
            'exito'    => data_get($json, 'status') === 'success',
            'aplicado' => $codigo === self::COD_APLICADO,
            'codigo'   => $codigo,
            'mensaje'  => data_get($json, 'message') ?: (self::RESPUESTA_CODIGOS[$codigo] ?? null),
            'acuse'    => data_get($json, 'data.acuse'),
            'raw'      => $json,
        ];
    }

    /** Modo 'portal': POST /acceptreject/{rfc}/{uuid}/{accion} (sin cuerpo ni certificados). */
    protected function responderConPortal(string $rfc, string $uuid, string $accion)
    {
        $ruta = $this->url('responder_portal') . '/' . $rfc . '/' . strtolower(trim($uuid)) . '/' . $accion;

        return $this->http()->post($ruta);
    }

    /** Modo 'csd': POST /acceptreject/csd enviando el .cer/.key del receptor en base64. */
    protected function responderConCsd(string $rfc, string $uuid, string $accion)
    {
        $cred = $this->credenciales($rfc);

        return $this->http()->post($this->url('responder_csd'), [
            'uuids' => [[
                'uuid'   => strtolower(trim($uuid)),
                'action' => $accion,
            ]],
            'password' => (string) $cred['key_password'],
            'rfc'      => $rfc,
            'b64Cer'   => base64_encode((string) file_get_contents($this->rutaAbsoluta($cred['csd_path']))),
            'b64Key'   => base64_encode((string) file_get_contents($this->rutaAbsoluta($cred['key_path']))),
        ]);
    }

    /* ===================================================================== */
    /*  Interno                                                              */
    /* ===================================================================== */

    /** Construye un PendingRequest ya autenticado (Bearer) para SW. */
    protected function http(): PendingRequest
    {
        if (empty(config('sw.base_url'))) {
            throw new SwException('Falta configurar SW_BASE_URL en el archivo .env.');
        }

        $req = Http::timeout((int) config('sw.timeout', 30))
            ->acceptJson()
            ->asJson()
            ->withToken($this->token());

        if (!config('sw.verify_ssl', true)) {
            $req = $req->withoutVerifying();
        }

        return $req;
    }

    /**
     * Obtiene (y cachea por petición) el token Bearer de SW.
     *
     * Si hay un token permanente en config (SW_TOKEN) se usa tal cual; de lo
     * contrario se hace login con user/password (POST /v2/security/authenticate).
     */
    protected function token(): string
    {
        if ($this->token !== null) {
            return $this->token;
        }

        $tokenFijo = config('sw.auth.token');
        if (!empty($tokenFijo)) {
            return $this->token = $tokenFijo;
        }

        $user     = config('sw.auth.user');
        $password = config('sw.auth.password');
        if (empty($user) || empty($password)) {
            throw new SwException(
                'No hay credenciales de SW: define SW_TOKEN (token permanente) '.
                'o SW_USER y SW_PASSWORD en el archivo .env.'
            );
        }

        $req = Http::timeout((int) config('sw.timeout', 30))->acceptJson()->asJson();
        if (!config('sw.verify_ssl', true)) {
            $req = $req->withoutVerifying();
        }

        $resp = $req->post($this->url('auth'), [
            'user'     => $user,
            'password' => $password,
        ]);

        $this->verificarRespuesta($resp, 'autenticación');

        $token = data_get($resp->json(), 'data.token');
        if (empty($token)) {
            throw new SwException('SW no devolvió un token de autenticación.', $resp->json());
        }

        return $this->token = $token;
    }

    protected function url(string $endpoint): string
    {
        return config('sw.base_url') . config("sw.endpoints.$endpoint");
    }

    /** Resuelve rutas relativas del CSD respecto a la raíz del proyecto. */
    protected function rutaAbsoluta(string $ruta): string
    {
        return (str_starts_with($ruta, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $ruta))
            ? $ruta
            : base_path($ruta);
    }

    /**
     * Lanza SwException si la respuesta HTTP falló o si SW reporta status "error".
     */
    protected function verificarRespuesta($resp, string $accion): void
    {
        $json   = is_array($resp->json()) ? $resp->json() : [];
        $status = data_get($json, 'status');

        if ($resp->successful() && $status !== 'error') {
            return;
        }

        $mensaje = data_get($json, 'message')
            ?? data_get($json, 'messageDetail')
            ?? "HTTP {$resp->status()}";

        Log::warning('[SW] Error al ' . $accion, [
            'status' => $resp->status(),
            'codigo' => data_get($json, 'codStatus'),
            'mensaje' => $mensaje,
        ]);

        throw new SwException(
            "SW respondió con error al {$accion}: {$mensaje}",
            $json ?: $resp->body(),
            $resp->status()
        );
    }
}

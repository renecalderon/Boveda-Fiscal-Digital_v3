<?php

namespace App\Services\Pld;

use App\Enums\EstadoRevisionPld;
use App\Enums\EstadoSincronizacionPld;
use App\Models\Empresa;
use App\Models\PldAcceso;
use App\Models\PldDocumento;
use App\Models\PldNotificacion;
use App\Models\PldNotificacionDocumento;
use App\Models\PldSincronizacion;
use App\Models\SatCredential;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PhpCfdi\Credentials\Credential;

/**
 * Sincroniza el módulo Notificaciones del SPPLD de una empresa a MySQL.
 *
 * Una ejecución = un login con la FIEL almacenada, UN GET al listado (consulta
 * con efecto legal: queda como evidencia), alta/actualización sin duplicar,
 * descarga de adjuntos nuevos (sin "Abrir") y logout garantizado.
 *
 * Nunca abre notificaciones (showNotificacion / llamadaSetID / llamadaGuardar).
 * Nunca registra cookies, tokens, contraseñas ni HTML en logs.
 */
class PldSincronizacionService
{
    public const NOTA_CARGA_INICIAL = 'Marcada como Atendida automáticamente en la carga inicial: ya estaba en el buzón del SPPLD antes de que Bóveda Fiscal empezara a consultarlo.';

    /** @var \Closure(): SppldClient */
    private \Closure $clienteFactory;

    /**
     * @param \Closure|null $clienteFactory Fábrica del cliente HTTP; inyectable
     *        para probar sin contactar al SAT.
     */
    private PldAvisoCorreoService $aviso;

    public function __construct(
        private SppldListadoParser $parser,
        ?\Closure $clienteFactory = null,
        ?PldAvisoCorreoService $aviso = null,
    ) {
        $this->clienteFactory = $clienteFactory ?? fn () => new SppldClient();
        $this->aviso = $aviso ?? app(PldAvisoCorreoService::class);
    }

    /**
     * ¿La empresa del RFC tiene habilitada la consulta del SPPLD (checkbox en
     * Empresas)? Cada consulta da por efectuadas las notificaciones, así que es
     * una decisión explícita por empresa.
     */
    public static function rfcHabilitado(string $rfc): bool
    {
        return Empresa::pldHabilitadas()->where('rfc', strtoupper(trim($rfc)))->exists();
    }

    /** Crea el registro de una sincronización pendiente (para el Job o el comando). */
    public function registrar(Empresa $empresa, ?int $userId, string $origen): PldSincronizacion
    {
        return PldSincronizacion::create([
            'empresa_id' => $empresa->id,
            'rfc'        => strtoupper($empresa->rfc),
            'user_id'    => $userId,
            'origen'     => $origen,
            'estado'     => EstadoSincronizacionPld::Pendiente,
        ]);
    }

    /**
     * Ejecuta una sincronización registrada. Nunca lanza: el resultado queda
     * en el propio registro.
     */
    public function ejecutar(PldSincronizacion $sinc, ?callable $avance = null): PldSincronizacion
    {
        $avance ??= fn (string $msg) => null;

        if (!self::rfcHabilitado($sinc->rfc)) {
            return $this->fallar($sinc, "El RFC {$sinc->rfc} no está habilitado para consultar el SPPLD (actívalo en Empresas).");
        }

        try {
            $lock = Cache::lock('pld:sincronizacion:' . $sinc->empresa_id, config('pld.lock_segundos', 900));
            $obtenido = $lock->get();
        } catch (\Throwable $e) {
            // P. ej. storage/framework/cache sin permisos de escritura para el usuario del proceso.
            return $this->fallar($sinc, 'No se pudo obtener el candado de la sincronización: ' . self::mensajeSeguro($e));
        }
        if (!$obtenido) {
            return $this->fallar($sinc, 'Ya hay una sincronización en curso para esta empresa.');
        }

        try {
            $sinc->update(['estado' => EstadoSincronizacionPld::EnProceso, 'iniciada_at' => now(), 'mensaje_error' => null]);
            $fiel = $this->abrirFiel($sinc->rfc);

            $maxIntentos = 1 + max(0, (int) config('pld.reintentos', 2));
            for ($intento = 1; ; $intento++) {
                $sinc->update(['intentos' => $intento]);
                try {
                    $this->sesion($sinc, $fiel, $avance);
                    break;
                } catch (TransferException $e) {
                    // Errores de red: reintentar con espera.
                    $msg = 'Error de conexión con el SPPLD (' . class_basename($e) . ').';
                    if ($intento >= $maxIntentos) {
                        throw new \RuntimeException($msg . " Se agotaron {$maxIntentos} intentos.", 0, $e);
                    }
                    $avance("{$msg} Reintentando ({$intento}/{$maxIntentos})…");
                    sleep(max(1, (int) config('pld.espera_reintento', 20)));
                } catch (SppldSesionException $e) {
                    if (!$e->reintentable || $intento >= $maxIntentos) {
                        throw $e;
                    }
                    $avance($e->getMessage() . " Reintentando ({$intento}/{$maxIntentos})…");
                    sleep(max(1, (int) config('pld.espera_reintento', 20)));
                }
            }

            // Aviso por correo de las nuevas (nunca lanza; deja su evidencia).
            $this->aviso->enviar($sinc->refresh());
        } catch (\Throwable $e) {
            Log::warning('PLD: sincronización fallida', [
                'sincronizacion_id' => $sinc->id, 'rfc' => $sinc->rfc, 'error' => class_basename($e),
            ]);

            return $this->fallar($sinc, self::mensajeSeguro($e));
        } finally {
            try {
                $lock->release();
            } catch (\Throwable $e) {
                Log::warning('PLD: no se pudo liberar el candado', ['sincronizacion_id' => $sinc->id, 'error' => class_basename($e)]);
            }
        }

        return $sinc->refresh();
    }

    /** Una sesión completa: login → listado → guardar → adjuntos → logout. */
    private function sesion(PldSincronizacion $sinc, Credential $fiel, callable $avance): void
    {
        $cliente = ($this->clienteFactory)();
        try {
            $avance('Iniciando sesión en el SPPLD…');
            $r = $cliente->login($fiel);
            if (!$r['ok']) {
                // Un formulario de e.firma rechazado o el límite de sesiones no se
                // arreglan repitiendo; sólo lo demás (p. ej. cadena SSO cortada).
                $reintentable = !str_contains($r['motivo'], 'límite de sesiones')
                    && !str_contains($r['motivo'], 'login rechazado');
                throw new SppldSesionException('No se pudo iniciar sesión: ' . $r['motivo'], $reintentable);
            }
            $avisoPendientes = $cliente->avisoPendientes();

            $avance('Consultando el listado de Notificaciones…');
            $html = $cliente->verPagina(SppldClient::RUTA_NOTIFICACIONES);
            $consultaAt = now();
            $evidencia = $this->guardarEvidencia($sinc, $html, $consultaAt);
            $sinc->update([
                'consulta_sat_at'  => $consultaAt,
                'aviso_pendientes' => $avisoPendientes,
                'evidencia_ruta'   => $evidencia['ruta'],
                'evidencia_sha256' => $evidencia['sha256'],
            ]);

            $listado = $this->parser->parse($html);
            $cargaInicial = $sinc->esCargaInicial() && config('pld.carga_inicial_atendida', true);
            $nuevas = $this->guardarListado($sinc, $listado, $consultaAt, $cargaInicial);
            $sinc->update([
                'comunicados_encontrados' => count($listado['comunicado']),
                'oficios_encontrados'     => count($listado['oficio']),
                'notificaciones_nuevas'   => $nuevas,
            ]);
            $avance(sprintf('Listado: %d comunicados, %d oficios, %d nuevas.',
                count($listado['comunicado']), count($listado['oficio']), $nuevas));

            [$descargados, $errores] = $this->descargarPendientes($sinc, $cliente, $avance);

            $sinc->update([
                'estado'               => $errores > 0 ? EstadoSincronizacionPld::Parcial : EstadoSincronizacionPld::Completada,
                'adjuntos_descargados' => $descargados,
                'mensaje_error'        => $errores > 0 ? "{$errores} adjunto(s) no se pudieron descargar; se reintentarán en la siguiente sincronización." : null,
                'finalizada_at'        => now(),
            ]);
        } finally {
            try {
                $cliente->logout();
            } catch (\Throwable $e) {
                Log::warning('PLD: logout fallido', ['sincronizacion_id' => $sinc->id, 'error' => class_basename($e)]);
            }
        }
    }

    /** Alta/actualización idempotente. Devuelve cuántas notificaciones son nuevas. */
    /**
     * @param bool $cargaInicial Primera consulta de la empresa: las nuevas (el
     *        histórico) se marcan Atendida para no dejar pendientes viejas.
     */
    private function guardarListado(PldSincronizacion $sinc, array $listado, \DateTimeInterface $consultaAt, bool $cargaInicial = false): int
    {
        $nuevas = 0;

        DB::transaction(function () use ($sinc, $listado, $consultaAt, $cargaInicial, &$nuevas) {
            foreach ($listado as $seccion => $renglones) {
                foreach ($renglones as $r) {
                    $notif = PldNotificacion::firstOrNew([
                        'empresa_id' => $sinc->empresa_id,
                        'seccion'    => $seccion,
                        'folio_sat'  => $r['folio'],
                    ]);

                    if (!$notif->exists) {
                        $nuevas++;
                        $notif->fill([
                            'rfc'                       => $sinc->rfc,
                            'detectada_at'              => $consultaAt,
                            'primera_sincronizacion_id' => $sinc->id,
                        ]);
                        if ($cargaInicial) {
                            $notif->fill([
                                'estado_revision' => EstadoRevisionPld::Atendida,
                                'revisada_at'     => $consultaAt,
                                'notas_revision'  => self::NOTA_CARGA_INICIAL,
                            ]);
                        }
                    }

                    $notif->fill([
                        'remitente'                => $r['remitente'],
                        'asunto'                   => $r['asunto'],
                        'fecha_emision'            => $r['fecha'],
                        'ultima_sincronizacion_id' => $sinc->id,
                        'vista_sat_at'             => $consultaAt,
                        'metadata'                 => array_merge($notif->metadata ?? [], [
                            'fecha_texto'  => $r['fecha_texto'],
                            'tipo_adjunto' => $r['adjuntos'][0]['tipo'] ?? null,
                        ]),
                    ]);
                    $esNueva = !$notif->exists;
                    $notif->save();

                    if ($esNueva && $cargaInicial) {
                        PldAcceso::create([
                            'empresa_id'      => $sinc->empresa_id,
                            'notificacion_id' => $notif->id,
                            'accion'          => PldAcceso::CAMBIAR_ESTADO,
                            'detalle'         => "Carga inicial (sincronización #{$sinc->id}): Nueva → Atendida, automático",
                        ]);
                    }

                    foreach ($r['adjuntos'] as $adj) {
                        PldNotificacionDocumento::firstOrCreate([
                            'notificacion_id' => $notif->id,
                            'nombre_original' => mb_substr($adj['nombre'], 0, 500),
                        ]);
                    }
                }
            }
        });

        return $nuevas;
    }

    /**
     * Descarga los adjuntos de la empresa que aún no tienen binario. Los de
     * comunicados ya descargados para otra empresa (mismo folio y nombre) se
     * enlazan sin pedirlos de nuevo al SAT.
     *
     * @return array{0:int, 1:int} [descargados, errores]
     */
    private function descargarPendientes(PldSincronizacion $sinc, SppldClient $cliente, callable $avance): array
    {
        $pendientes = PldNotificacionDocumento::query()
            ->whereNull('documento_id')
            ->whereNull('vacio_en_sat_at')
            ->whereHas('notificacion', fn ($q) => $q->where('empresa_id', $sinc->empresa_id))
            ->with('notificacion')
            ->orderByDesc('id')
            ->get();

        $max = max(0, (int) config('pld.max_adjuntos_por_sincronizacion', 100));
        $descargados = $errores = 0;

        foreach ($pendientes as $doc) {
            $notif = $doc->notificacion;

            if ($notif->seccion === PldNotificacion::SECCION_COMUNICADO && ($existente = $this->documentoCompartido($notif, $doc))) {
                $doc->update(['documento_id' => $existente, 'descargado_at' => now(), 'error_descarga' => null]);
                continue;
            }

            if ($descargados >= $max) {
                break;
            }

            try {
                $tipo = (int) ($notif->metadata['tipo_adjunto'] ?? ($notif->seccion === PldNotificacion::SECCION_OFICIO ? 2 : 1));
                $d = $cliente->descargarAdjunto($doc->nombre_original, $tipo);
                // Nombres con Ñ/acentos: si en UTF-8 llega vacío, probar ISO-8859-1.
                if ($d['contenido'] === '' && !mb_check_encoding($doc->nombre_original, 'ASCII')) {
                    $d = $cliente->descargarAdjunto($doc->nombre_original, $tipo, true);
                }

                // Vacío con HTTP 200: tras N intentos se asume vacío en el propio
                // SAT y deja de reintentarse (ya no cuenta como error).
                if ($d['status'] === 200 && $d['contenido'] === '') {
                    $intentos = $doc->intentos_descarga + 1;
                    $max = max(1, (int) config('pld.max_intentos_adjunto_vacio', 3));
                    if ($intentos >= $max) {
                        $doc->update([
                            'intentos_descarga' => $intentos,
                            'vacio_en_sat_at'   => now(),
                            'error_descarga'    => "El SAT devuelve el archivo vacío ({$intentos} intentos); no se reintentará.",
                        ]);
                        $avance("Adjunto vacío en el SAT tras {$intentos} intentos: folio {$notif->folio_sat}.");
                        continue;
                    }
                    $doc->update([
                        'intentos_descarga' => $intentos,
                        'error_descarga'    => "El SAT devolvió un adjunto vacío (intento {$intentos} de {$max}).",
                    ]);
                    $errores++;
                    continue;
                }

                $this->validarDescarga($d);

                $documento = $this->almacenar($d['contenido'], $d['tipo'], $doc->nombre_original);
                $doc->update([
                    'documento_id' => $documento->id, 'descargado_at' => now(), 'error_descarga' => null,
                    'intentos_descarga' => $doc->intentos_descarga + 1,
                ]);
                $descargados++;
                $avance("Adjunto descargado: folio {$notif->folio_sat}.");
            } catch (TransferException $e) {
                // Si la red cayó a media descarga, no insistir con el resto en esta sesión.
                $doc->update(['error_descarga' => 'Error de conexión: ' . class_basename($e), 'intentos_descarga' => $doc->intentos_descarga + 1]);
                $errores++;
                break;
            } catch (\Throwable $e) {
                $doc->update(['error_descarga' => mb_substr($e->getMessage(), 0, 500), 'intentos_descarga' => $doc->intentos_descarga + 1]);
                $errores++;
            }
        }

        return [$descargados, $errores];
    }

    private function documentoCompartido(PldNotificacion $notif, PldNotificacionDocumento $doc): ?int
    {
        return PldNotificacionDocumento::query()
            ->whereNotNull('documento_id')
            ->where('nombre_original', $doc->nombre_original)
            ->whereHas('notificacion', fn ($q) => $q
                ->where('seccion', PldNotificacion::SECCION_COMUNICADO)
                ->where('folio_sat', $notif->folio_sat))
            ->value('documento_id');
    }

    private function validarDescarga(array $d): void
    {
        if ($d['status'] !== 200) {
            throw new \RuntimeException("El SAT respondió HTTP {$d['status']} al descargar el adjunto.");
        }
        if ($d['contenido'] === '') {
            throw new \RuntimeException('El SAT devolvió un adjunto vacío.');
        }
        if (stripos(substr($d['contenido'], 0, 1024), '<html') !== false || str_contains(strtolower($d['tipo']), 'text/html')) {
            throw new \RuntimeException('El SAT devolvió una página HTML en lugar del adjunto (¿sesión expirada?).');
        }
    }

    /** Guarda el binario deduplicado por SHA-256 en storage/app/pld/documentos/. */
    private function almacenar(string $contenido, string $mime, string $nombre): PldDocumento
    {
        $hash = hash('sha256', $contenido);
        $existente = PldDocumento::where('hash_sha256', $hash)->first();
        if ($existente) {
            return $existente;
        }

        $extension = strtolower(pathinfo($nombre, PATHINFO_EXTENSION)) ?: null;
        $ruta = sprintf('%s/documentos/%s/%s%s', config('pld.directorio', 'pld'), substr($hash, 0, 2), $hash, $extension ? ".{$extension}" : '');
        Storage::disk('local')->put($ruta, $contenido);

        return PldDocumento::create([
            'hash_sha256'  => $hash,
            'ruta_storage' => $ruta,
            'tamano'       => strlen($contenido),
            'mime_type'    => mb_substr(trim(explode(';', $mime)[0]), 0, 150) ?: null,
            'extension'    => $extension ? mb_substr($extension, 0, 20) : null,
        ]);
    }

    /** Copia del listado tal como lo entregó el SAT: evidencia de la consulta. */
    private function guardarEvidencia(PldSincronizacion $sinc, string $html, \DateTimeInterface $consultaAt): array
    {
        $ruta = sprintf('%s/evidencias/%s/%s-%d.html',
            config('pld.directorio', 'pld'), $sinc->rfc, $consultaAt->format('Ymd-His'), $sinc->id);
        Storage::disk('local')->put($ruta, $html);

        return ['ruta' => $ruta, 'sha256' => hash('sha256', $html)];
    }

    private function abrirFiel(string $rfc): Credential
    {
        $cred = SatCredential::fiel()->where('rfc', $rfc)->where('activo', true)->first();
        if (!$cred) {
            throw new \RuntimeException("No hay e.firma activa registrada para {$rfc}.");
        }

        $cer = $cred->cerPath();
        $key = $cred->keyPath();
        foreach (['certificado (.cer)' => $cer, 'llave privada (.key)' => $key] as $tipo => $ruta) {
            if (!is_file($ruta)) {
                throw new \RuntimeException("No se encontró el {$tipo} de {$rfc} en {$ruta}.");
            }
            if (!is_readable($ruta)) {
                throw new \RuntimeException(sprintf(
                    'El proceso (usuario %s) no puede leer el %s de %s: %s (dueño %s, permisos %s). '
                    . 'Ejecuta el comando con el mismo usuario del servidor web o del worker.',
                    $this->usuarioProceso(), $tipo, $rfc, $ruta,
                    $this->duenoArchivo($ruta), substr(sprintf('%o', (int) @fileperms($ruta)), -4)
                ));
            }
        }

        try {
            $password = (string) $cred->password;
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            throw new \RuntimeException("No se pudo descifrar la contraseña de la e.firma de {$rfc} (¿APP_KEY distinta a la que la cifró?).");
        }

        try {
            $fiel = Credential::openFiles($cer, $key, $password);
        } catch (\Throwable $e) {
            // El mensaje de phpcfdi/openssl no incluye la contraseña ni el contenido de la llave.
            throw new \RuntimeException(sprintf(
                'No se pudo abrir la e.firma de %s (%s: %s). Revisa que la contraseña corresponda a la llave.',
                $rfc, class_basename($e), mb_substr($e->getMessage(), 0, 200)
            ));
        }
        unset($password);

        if (!$fiel->isFiel() || $fiel->certificate()->rfc() !== $rfc) {
            throw new \RuntimeException("El certificado registrado para {$rfc} no es una e.firma de ese RFC.");
        }
        if (!$fiel->certificate()->validOn()) {
            throw new \RuntimeException("La e.firma de {$rfc} no está vigente.");
        }

        return $fiel;
    }

    private function usuarioProceso(): string
    {
        if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
            return (posix_getpwuid(posix_geteuid())['name'] ?? null) ?: (string) posix_geteuid();
        }
        return get_current_user() ?: 'desconocido';
    }

    private function duenoArchivo(string $ruta): string
    {
        $uid = @fileowner($ruta);
        if ($uid === false) {
            return 'desconocido';
        }
        if (function_exists('posix_getpwuid')) {
            return posix_getpwuid($uid)['name'] ?? (string) $uid;
        }
        return (string) $uid;
    }

    private function fallar(PldSincronizacion $sinc, string $mensaje): PldSincronizacion
    {
        $sinc->update([
            'estado'        => EstadoSincronizacionPld::Fallida,
            'mensaje_error' => mb_substr($mensaje, 0, 2000),
            'finalizada_at' => now(),
        ]);

        return $sinc;
    }

    /** Mensaje para el usuario sin datos sensibles (sin URLs con query, sin HTML). */
    /** Mensaje de error apto para guardarse/mostrarse (sin query strings de URLs). */
    public static function mensajeSeguro(\Throwable $e): string
    {
        $mensajes = [];
        for ($actual = $e; $actual !== null; $actual = $actual->getPrevious()) {
            // Quita query strings de URLs (artefactos SSO, nombres) sin tocar el resto del texto.
            $mensajes[] = preg_replace('#(https?://[^\s?\#]+)[?\#]\S*#', '$1', mb_substr(strip_tags($actual->getMessage()), 0, 300));
        }

        return implode(' ← ', array_unique($mensajes));
    }
}

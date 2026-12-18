<?php

namespace App\Services\Pld;

use App\Enums\EstadoSincronizacionPld;
use App\Mail\PldNotificacionesNuevasMail;
use App\Models\PldNotificacion;
use App\Models\PldSincronizacion;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;

/**
 * Envía el aviso por correo de las notificaciones PLD nuevas de una
 * sincronización y deja la evidencia (fecha, destinatarios o motivo) en el
 * propio registro. Nunca lanza: un fallo de correo no invalida la consulta.
 */
class PldAvisoCorreoService
{
    public const PERMISO = 'pld-notificaciones-aviso';

    /**
     * @param bool $forzar Reenvío manual: ignora la regla de carga inicial y un
     *                     envío previo.
     */
    public function enviar(PldSincronizacion $sinc, bool $forzar = false): void
    {
        try {
            $motivo = $this->motivoParaNoEnviar($sinc, $forzar);
            if ($motivo !== null) {
                $sinc->update(['aviso_resultado' => $motivo]);

                return;
            }

            $destinatarios = $this->destinatarios($sinc->empresa_id);
            if ($destinatarios === []) {
                $sinc->update(['aviso_resultado' => 'Sin destinatarios: nadie tiene el permiso «' . self::PERMISO . '» con acceso a la empresa ni hay correos adicionales.']);

                return;
            }

            $notificaciones = PldNotificacion::where('primera_sincronizacion_id', $sinc->id)
                ->withCount('documentos')
                ->orderByDesc('fecha_emision')->orderByDesc('id')
                ->get();

            Mail::to($destinatarios)->send(new PldNotificacionesNuevasMail($sinc->loadMissing('empresa'), $notificaciones));

            $sinc->update([
                'aviso_enviado_at'    => now(),
                'aviso_destinatarios' => $destinatarios,
                'aviso_resultado'     => sprintf('Enviado a %d destinatario(s).', count($destinatarios)),
            ]);
        } catch (\Throwable $e) {
            Log::warning('PLD: falló el aviso por correo', ['sincronizacion_id' => $sinc->id, 'error' => class_basename($e)]);
            $sinc->update(['aviso_resultado' => mb_substr('Error al enviar el correo: ' . class_basename($e) . ' — ' . $e->getMessage(), 0, 500)]);
        }
    }

    /** null = se debe enviar; string = motivo para no hacerlo. */
    private function motivoParaNoEnviar(PldSincronizacion $sinc, bool $forzar): ?string
    {
        if (!config('pld.aviso.enabled', true)) {
            return 'Aviso por correo desactivado (PLD_AVISO_CORREO_ACTIVO).';
        }
        if (!in_array($sinc->estado, [EstadoSincronizacionPld::Completada, EstadoSincronizacionPld::Parcial], true)) {
            return 'La sincronización no terminó correctamente.';
        }
        if ($sinc->notificaciones_nuevas < 1) {
            return 'Sin notificaciones nuevas.';
        }
        if ($forzar) {
            return null;
        }
        if ($sinc->aviso_enviado_at !== null) {
            return 'El aviso ya se había enviado.';
        }
        if (!config('pld.aviso.carga_inicial', false) && $sinc->esCargaInicial()) {
            return 'Carga inicial de la empresa: no se avisa del histórico (PLD_AVISO_CARGA_INICIAL).';
        }

        return null;
    }

    /**
     * Usuarios activos con el permiso de aviso (directo o por rol) y acceso a
     * la empresa, más los correos adicionales de config. Sin duplicados.
     *
     * @return list<string>
     */
    public function destinatarios(int $empresaId): array
    {
        $correos = [];

        if (Permission::where('name', self::PERMISO)->exists()) {
            $correos = User::permission(self::PERMISO)
                ->where('active', true)
                ->whereHas('sucursales.empresa', fn ($q) => $q->where('empresas.id', $empresaId))
                ->pluck('email')
                ->all();
        }

        $correos = array_merge($correos, config('pld.aviso.adicionales', []));

        $validos = array_filter(array_map(fn ($c) => strtolower(trim((string) $c)), $correos),
            fn ($c) => filter_var($c, FILTER_VALIDATE_EMAIL) !== false);

        return array_values(array_unique($validos));
    }
}

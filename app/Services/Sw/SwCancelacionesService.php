<?php

namespace App\Services\Sw;

use App\Models\CancelacionRecibida;
use App\Models\Empresa;
use App\Models\Recibida;
use App\Services\Cancelaciones\AcuseCancelacionStorage;
use App\Services\Cancelaciones\CancelacionPacException;
use App\Services\Cancelaciones\CancelacionesPacClient;
use App\Services\Cancelaciones\SolicitudCancelacionRepository;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Lógica de negocio del módulo "Cancelaciones recibidas".
 *
 * Orquesta el cliente del PAC configurado con la bitácora local
 * (App\Models\CancelacionRecibida) para:
 *   - sincronizar los UUID con solicitud de cancelación pendiente,
 *   - enriquecerlos con los datos del CFDI desde la bóveda de recibidas (Mongo),
 *   - registrar la decisión (aceptar/rechazar) y archivar el acuse en S3.
 *
 * Nota: el endpoint /pendings de SW solo devuelve los UUID; el motivo de la
 * cancelación no lo expone SW, por eso ese dato queda vacío en la bitácora.
 */
class SwCancelacionesService
{
    /** Decisión almacenada en la bitácora (columna `decision`, 2 chars). */
    public const DECISION_ACEPTAR  = '1';
    public const DECISION_RECHAZAR = '2';

    /** Catálogo SAT de motivos de cancelación (solo para etiquetar la UI). */
    public const MOTIVOS = [
        '01' => '01 - Comprobante emitido con errores con relación',
        '02' => '02 - Comprobante emitido con errores sin relación',
        '03' => '03 - No se llevó a cabo la operación',
        '04' => '04 - Operación nominativa relacionada en una factura global',
    ];

    public function __construct(
        protected CancelacionesPacClient $client,
        protected AcuseCancelacionStorage $acuses,
        protected SolicitudCancelacionRepository $solicitudes,
    ) {
    }

    /**
     * Trae de SW los UUID pendientes para el RFC, los sincroniza con la bitácora
     * local (enriqueciendo con los datos del CFDI) y devuelve los registros.
     *
     * @return \Illuminate\Support\Collection<int,CancelacionRecibida>
     * @throws SwException
     */
    public function sincronizar(string $rfc)
    {
        $rfc   = strtoupper(trim($rfc));
        $uuids = $this->client->consultarPendientes($rfc);

        $detalles = $this->detallesCfdi($rfc, $uuids);

        foreach ($uuids as $uuid) {
            $registro = CancelacionRecibida::firstOrNew([
                'rfc_receptor' => $rfc,
                'uuid'         => $uuid,
            ]);

            // Si ya la respondimos (aceptada/rechazada), no la tocamos.
            if (in_array($registro->estatus, [
                CancelacionRecibida::ESTATUS_ACEPTADA,
                CancelacionRecibida::ESTATUS_RECHAZADA,
            ], true)) {
                continue;
            }

            $det = $detalles[$uuid] ?? [];
            $registro->fill([
                'rfc_emisor'    => $det['rfc_emisor']    ?? $registro->rfc_emisor,
                'nombre_emisor' => $det['nombre_emisor'] ?? $registro->nombre_emisor,
                'serie'         => $det['serie']         ?? $registro->serie,
                'folio'         => $det['folio']         ?? $registro->folio,
                'total'         => $det['total']         ?? $registro->total,
                'estatus'       => CancelacionRecibida::ESTATUS_PENDIENTE,
            ]);

            // SW no informa cuándo se pidió la cancelación: registramos la primera
            // detección como referencia aproximada del plazo de 72 h.
            if (!$registro->exists) {
                $registro->fecha_solicitud = now();
            }

            $registro->save();
        }

        return $this->pendientes($rfc);
    }

    /**
     * Registros pendientes de respuesta para el RFC (la solicitud más antigua
     * primero, porque es la más próxima a vencer el plazo de 72 h).
     */
    public function pendientes(string $rfc)
    {
        return $this->pendientesDe([$rfc]);
    }

    /**
     * Registros pendientes de respuesta para uno o varios RFC receptores
     * (ordenados por la solicitud más antigua primero).
     *
     * @param  string[] $rfcs
     * @return \Illuminate\Support\Collection<int,CancelacionRecibida>
     */
    public function pendientesDe(array $rfcs)
    {
        $rfcs = array_values(array_unique(array_filter(array_map(
            fn ($r) => strtoupper(trim((string) $r)),
            $rfcs
        ))));

        if (empty($rfcs)) {
            return collect();
        }

        return CancelacionRecibida::whereIn('rfc_receptor', $rfcs)
            ->where('estatus', CancelacionRecibida::ESTATUS_PENDIENTE)
            ->orderBy('fecha_solicitud')
            ->get();
    }

    public function historialDe(array $rfcs, int $limite = 100)
    {
        $rfcs = array_values(array_unique(array_filter(array_map(
            fn ($r) => strtoupper(trim((string) $r)),
            $rfcs
        ))));

        if (empty($rfcs)) {
            return collect();
        }

        return CancelacionRecibida::whereIn('rfc_receptor', $rfcs)
            ->whereIn('estatus', [
                CancelacionRecibida::ESTATUS_ACEPTADA,
                CancelacionRecibida::ESTATUS_RECHAZADA,
                CancelacionRecibida::ESTATUS_EXPIRADA,
            ])
            ->orderByDesc('respondido_at')
            ->orderByDesc('fecha_solicitud')
            ->limit($limite)
            ->get();
    }

    /**
     * Acepta la cancelación de un UUID y guarda el acuse.
     * @throws SwException
     */
    public function aceptar(string $rfc, string $uuid): CancelacionRecibida
    {
        return $this->responder($rfc, $uuid, CancelacionesPacClient::ACCION_ACEPTAR, self::DECISION_ACEPTAR, CancelacionRecibida::ESTATUS_ACEPTADA);
    }

    /**
     * Rechaza la cancelación de un UUID y guarda el acuse.
     * @throws SwException
     */
    public function rechazar(string $rfc, string $uuid): CancelacionRecibida
    {
        return $this->responder($rfc, $uuid, CancelacionesPacClient::ACCION_RECHAZAR, self::DECISION_RECHAZAR, CancelacionRecibida::ESTATUS_RECHAZADA);
    }

    protected function responder(string $rfc, string $uuid, string $accion, string $decision, string $estatusFinal): CancelacionRecibida
    {
        $rfc   = strtoupper(trim($rfc));
        $uuid  = strtoupper(trim($uuid));
        $acuse = $this->client->responder($rfc, $uuid, $accion);

        // SW aceptó la petición pero la respuesta no quedó aplicada al UUID
        // (p. ej. 1001 sin petición pendiente, 1002 ya respondida, 1003 sello…).
        // No marcamos nada como aceptado/rechazado: avisamos con el motivo exacto.
        if (empty($acuse['aplicado'])) {
            $detalle = $acuse['mensaje'] ?? 'El PAC no aplicó la respuesta.';
            throw new CancelacionPacException(
                "No se registró la respuesta del UUID {$uuid}: {$detalle}",
                $acuse['raw']
            );
        }

        $registro = CancelacionRecibida::firstOrNew([
            'rfc_receptor' => $rfc,
            'uuid'         => $uuid,
        ]);

        $registro->estatus        = $estatusFinal;
        $registro->decision       = $decision;
        $registro->respondido_por = Auth::id();
        $registro->respondido_at  = now();
        $registro->acuse          = $acuse['acuse'];
        $registro->acuse_codigo   = $acuse['codigo'];
        $registro->acuse_mensaje  = $acuse['mensaje'];
        $registro->acuse_raw      = $acuse['raw'];
        $registro->save();
        $this->guardarAcuse($registro, $acuse);

        return $registro;
    }

    private function guardarAcuse(CancelacionRecibida $registro, array $respuesta): void
    {
        if (!is_string($respuesta['acuse'] ?? null) || trim($respuesta['acuse']) === '') {
            return;
        }

        try {
            $empresa = Empresa::where('rfc', $registro->rfc_receptor)->first();
            if (!$empresa) {
                throw new RuntimeException('No se encontró la empresa receptora del acuse.');
            }

            $archivo = $this->acuses->guardarRecibida($registro, $respuesta['acuse']);
            $this->solicitudes->registrarAcuse(array_merge($archivo, [
                'recibida_id' => (int) $registro->getKey(),
                'empresa_id' => (int) $empresa->getKey(),
                'rfc' => $registro->rfc_receptor,
                'uuid' => $registro->uuid,
                'tipo' => 'respuesta_pac',
                'origen' => config('cancelaciones.pac', 'sw'),
                'obtenido_at' => now(),
                'metadata' => $respuesta['raw'] ?? [],
            ]));
        } catch (Throwable $e) {
            $raw = (array) ($registro->acuse_raw ?? []);
            $raw['almacenamiento_error'] = mb_substr($e->getMessage(), 0, 4000);
            $registro->acuse_raw = $raw;
            $registro->save();

            Log::error('[Cancelaciones] No se pudo archivar el acuse recibido', [
                'recibida_id' => $registro->getKey(),
                'rfc' => $registro->rfc_receptor,
                'uuid' => $registro->uuid,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Busca en la bóveda de recibidas (Mongo, BD por RFC) los datos de cada UUID
     * para enriquecer la bitácora. Devuelve un mapa [UUID => [campos...]].
     *
     * @param  string[] $uuids
     */
    protected function detallesCfdi(string $rfc, array $uuids): array
    {
        if (empty($uuids)) {
            return [];
        }

        // La bóveda usa una base de datos Mongo por RFC; el _id del documento es el UUID.
        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        $mapa = [];
        foreach (Recibida::whereIn('_id', $uuids)->get() as $doc) {
            $comp   = (array) ($doc->comprobante ?? []);
            $emisor = (array) ($comp['cfdi:emisor'] ?? []);

            $mapa[strtoupper((string) $doc->_id)] = [
                'rfc_emisor'    => $emisor['@rfc']    ?? null,
                'nombre_emisor' => $emisor['@nombre'] ?? null,
                'serie'         => $comp['@serie']    ?? null,
                'folio'         => $comp['@folio']    ?? null,
                'total'         => isset($comp['@total']) ? (float) $comp['@total'] : null,
            ];
        }

        return $mapa;
    }

    protected function fecha($valor): ?Carbon
    {
        if (empty($valor)) {
            return null;
        }
        try {
            return Carbon::parse($valor);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function etiquetaMotivo(?string $codigo): string
    {
        if (!$codigo) {
            return '—';
        }
        return self::MOTIVOS[$codigo] ?? $codigo;
    }
}

<?php

namespace App\Services\Cancelaciones;

use App\Models\Emitida;
use App\Services\Cancelaciones\Data\SolicitudCancelacionData;
use App\Services\Sat\ConsultaEstadoCfdiService;
use Illuminate\Support\Facades\Config;

class EmitidaCancelacionRepository
{
    public function __construct(private ConsultaEstadoCfdiService $consultaEstado)
    {
    }

    public function buscar(string $rfc, array $filtros, int $limite = 100): array
    {
        $rfc = strtoupper(trim($rfc));
        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        $uuid = trim((string) ($filtros['uuid'] ?? ''));
        $uuid = $uuid !== '' ? SolicitudCancelacionData::normalizarUuid($uuid) : '';
        $fechaInicio = trim((string) ($filtros['fecha_inicio'] ?? ''));
        $fechaFin = trim((string) ($filtros['fecha_fin'] ?? ''));

        return Emitida::query()
            ->where('comprobante.cfdi:emisor.@rfc', $rfc)
            ->when($uuid !== '', fn ($query) => $query->where('_id', $uuid))
            ->when(!empty($filtros['rfc_receptor']), fn ($query) => $query->where('comprobante.cfdi:receptor.@rfc', strtoupper(trim($filtros['rfc_receptor']))))
            ->when(!empty($filtros['receptor']), fn ($query) => $query->where('comprobante.cfdi:receptor.@nombre', 'like', '%' . trim($filtros['receptor']) . '%'))
            ->when(!empty($filtros['serie']), fn ($query) => $query->where('comprobante.@serie', trim($filtros['serie'])))
            ->when(!empty($filtros['folio']), fn ($query) => $query->where('comprobante.@folio', trim($filtros['folio'])))
            ->when(!empty($filtros['tipo']), fn ($query) => $query->where('comprobante.@tipodecomprobante', strtoupper(trim($filtros['tipo']))))
            ->when(!empty($filtros['estado']), fn ($query) => $query->where('@estadosat', trim($filtros['estado'])))
            ->when($fechaInicio !== '', fn ($query) => $query->where('comprobante.@fecha', '>=', $fechaInicio . 'T00:00:00'))
            ->when($fechaFin !== '', fn ($query) => $query->where('comprobante.@fecha', '<=', $fechaFin . 'T23:59:59'))
            ->orderByDesc('comprobante.@fecha')
            ->limit(max(1, min(200, $limite)))
            ->get()
            ->map(fn (Emitida $documento) => $this->normalizar($documento))
            ->filter(fn (array $cfdi) => $cfdi['rfc_emisor'] === $rfc)
            ->values()
            ->all();
    }

    public function contarVigentes(string $rfc, string $fechaInicio, string $fechaFin): int
    {
        $rfc = strtoupper(trim($rfc));
        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        return Emitida::query()
            ->where('comprobante.cfdi:emisor.@rfc', $rfc)
            ->where('@estadosat', 'Vigente')
            ->where('comprobante.@fecha', '>=', $fechaInicio . 'T00:00:00')
            ->where('comprobante.@fecha', '<=', $fechaFin . 'T23:59:59')
            ->count();
    }

    public function buscarPorUuid(string $rfc, string $uuid, bool $consultarSat = true): ?array
    {
        $rfc = strtoupper(trim($rfc));
        $uuid = SolicitudCancelacionData::normalizarUuid($uuid);

        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        $documento = Emitida::query()->where('_id', $uuid)->first();
        if (!$documento) {
            return null;
        }

        $cfdi = $this->normalizar($documento);
        if ($cfdi['rfc_emisor'] !== $rfc) {
            throw new CancelacionOperacionException('El CFDI localizado no corresponde al RFC emisor de la empresa seleccionada.');
        }

        if ($consultarSat) {
            $estado = $this->consultaEstado->consultar((array) $documento->comprobante, $uuid);
            if ($estado !== null) {
                $cfdi['estado_sat_consultado'] = true;
                $cfdi['estado_sat'] = $estado['estado'] ?: ($cfdi['estado_sat'] ?: 'No encontrado');
                $cfdi['estatus_cancelacion_sat'] = $estado['estatus_cancelacion'];
            }
        }

        return $cfdi;
    }

    private function normalizar(Emitida $documento): array
    {
        $comprobante = (array) ($documento->comprobante ?? []);
        $emisor = (array) ($comprobante['cfdi:emisor'] ?? []);
        $receptor = (array) ($comprobante['cfdi:receptor'] ?? []);
        $timbre = (array) ($comprobante['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? []);

        return [
            'uuid' => strtoupper((string) ($timbre['@uuid'] ?? $documento->getKey())),
            'rfc_emisor' => strtoupper((string) ($emisor['@rfc'] ?? '')),
            'emisor' => (string) ($emisor['@nombre'] ?? ''),
            'rfc_receptor' => strtoupper((string) ($receptor['@rfc'] ?? '')),
            'receptor' => (string) ($receptor['@nombre'] ?? ''),
            'fecha' => (string) ($comprobante['@fecha'] ?? ''),
            'fecha_timbrado' => (string) ($timbre['@fechatimbrado'] ?? ''),
            'serie' => (string) ($comprobante['@serie'] ?? ''),
            'folio' => (string) ($comprobante['@folio'] ?? ''),
            'tipo' => strtoupper((string) ($comprobante['@tipodecomprobante'] ?? '')),
            'version' => (string) ($comprobante['@version'] ?? ''),
            'moneda' => strtoupper((string) ($comprobante['@moneda'] ?? 'MXN')),
            'total' => (string) ($comprobante['@total'] ?? '0'),
            'estado_sat' => (string) ($documento['@estadosat'] ?? ''),
            'estatus_cancelacion_sat' => '',
            'estado_sat_consultado' => false,
            'relacionados' => $this->relacionados($comprobante),
        ];
    }

    private function relacionados(array $comprobante): array
    {
        $relacionados = (array) ($comprobante['cfdi:cfdirelacionados'] ?? []);
        $tipo = (string) ($relacionados['@tiporelacion'] ?? '');
        $documentos = $relacionados['cfdi:cfdirelacionado'] ?? [];
        if (isset($documentos['@uuid'])) {
            $documentos = [$documentos];
        }

        $resultado = [];
        foreach ((array) $documentos as $documento) {
            $uuid = strtoupper(trim((string) ($documento['@uuid'] ?? '')));
            if ($uuid !== '') {
                $resultado[] = ['uuid' => $uuid, 'tipo_relacion' => $tipo];
            }
        }

        return $resultado;
    }
}

<?php

namespace App\Services\Cancelaciones;

use App\Models\AcuseCancelacion;
use App\Models\SolicitudCancelacion;

class SolicitudCancelacionRepository
{
    public function __construct(private SeguimientoCancelacionService $seguimiento)
    {
    }

    public function buscarPorIdempotencia(string $clave): ?SolicitudCancelacion
    {
        return SolicitudCancelacion::query()->where('idempotency_key', $clave)->first();
    }

    public function buscarActiva(string $clave): ?SolicitudCancelacion
    {
        return SolicitudCancelacion::query()->where('solicitud_activa_key', $clave)->first();
    }

    public function crear(array $atributos): SolicitudCancelacion
    {
        return SolicitudCancelacion::create($atributos);
    }

    public function guardar(SolicitudCancelacion $solicitud): SolicitudCancelacion
    {
        $solicitud->save();

        return $solicitud;
    }

    public function registrarAcuse(array $atributos): AcuseCancelacion
    {
        return AcuseCancelacion::create($atributos);
    }

    public function acuseParaRecibida(int $recibidaId): ?AcuseCancelacion
    {
        return AcuseCancelacion::query()
            ->where('recibida_id', $recibidaId)
            ->orderByDesc('obtenido_at')
            ->first();
    }

    public function buscarPorId(string $id): ?SolicitudCancelacion
    {
        return SolicitudCancelacion::query()->find($id);
    }

    public function bandeja(array $empresaIds, array $filtros = [], int $porPagina = 15)
    {
        $buscar = trim((string) ($filtros['buscar'] ?? ''));

        return SolicitudCancelacion::query()
            ->whereIn('empresa_id', $empresaIds)
            ->when(!empty($filtros['empresa_id']), fn ($query) => $query->where('empresa_id', (int) $filtros['empresa_id']))
            ->when(!empty($filtros['estado']), fn ($query) => $query->where('estado_solicitud', $filtros['estado']))
            ->when(!empty($filtros['motivo']), fn ($query) => $query->where('motivo', $filtros['motivo']))
            ->when(!empty($filtros['fecha_inicio']), fn ($query) => $query->where('solicitado_at', '>=', $filtros['fecha_inicio'] . ' 00:00:00'))
            ->when(!empty($filtros['fecha_fin']), fn ($query) => $query->where('solicitado_at', '<=', $filtros['fecha_fin'] . ' 23:59:59'))
            ->when(!empty($filtros['desactualizadas']), function ($query) {
                $query->where('direccion', SolicitudCancelacion::DIRECCION_EMITIDA)
                    ->whereIn('estado_solicitud', $this->seguimiento->estadosConsultables());
                $this->filtrarDesactualizadas($query);
            })
            ->when($buscar !== '', function ($query) use ($buscar) {
                $query->where(function ($query) use ($buscar) {
                    $query->where('uuid', 'like', '%' . $buscar . '%')
                        ->orWhere('rfc', 'like', '%' . strtoupper($buscar) . '%')
                        ->orWhere('codigo_respuesta', 'like', '%' . $buscar . '%');
                });
            })
            ->orderByDesc('solicitado_at')
            ->orderByDesc('_id')
            ->paginate($porPagina);
    }

    public function contarParaDashboard(array $empresaIds, array $filtros = []): int
    {
        return SolicitudCancelacion::query()
            ->whereIn('empresa_id', $empresaIds)
            ->where('direccion', SolicitudCancelacion::DIRECCION_EMITIDA)
            ->when(!empty($filtros['estados']), fn ($query) => $query->whereIn('estado_solicitud', $filtros['estados']))
            ->when(!empty($filtros['comunicacion']), fn ($query) => $query->where('estado_comunicacion', $filtros['comunicacion']))
            ->when(!empty($filtros['solicitadas']), fn ($query) => $query->whereNotNull('solicitado_at'))
            ->when(!empty($filtros['fecha_inicio']), fn ($query) => $query->where('solicitado_at', '>=', $filtros['fecha_inicio'] . ' 00:00:00'))
            ->when(!empty($filtros['fecha_fin']), fn ($query) => $query->where('solicitado_at', '<=', $filtros['fecha_fin'] . ' 23:59:59'))
            ->count();
    }

    public function pendientes(int $limite, ?string $rfc = null)
    {
        return $this->consultables()
            ->where('proxima_consulta_at', '<=', now())
            ->when($rfc, fn ($query) => $query->where('rfc', strtoupper(trim($rfc))))
            ->orderBy('proxima_consulta_at')
            ->limit(max(1, $limite))
            ->get();
    }

    public function desactualizadas(int $limite, ?string $rfc = null)
    {
        $query = $this->consultables()
            ->when($rfc, fn ($consulta) => $consulta->where('rfc', strtoupper(trim($rfc))));
        $this->filtrarDesactualizadas($query);

        return $query->orderBy('ultima_consulta_at')
            ->orderBy('solicitado_at')
            ->limit(max(1, $limite))
            ->get();
    }

    private function consultables()
    {
        return SolicitudCancelacion::query()
            ->where('direccion', SolicitudCancelacion::DIRECCION_EMITIDA)
            ->whereIn('estado_solicitud', $this->seguimiento->estadosConsultables());
    }

    private function filtrarDesactualizadas($query): void
    {
        $fechaLimite = $this->seguimiento->fechaLimite();
        $query->where(function ($consulta) use ($fechaLimite) {
            $consulta->where('ultima_consulta_at', '<=', $fechaLimite)
                ->orWhere(function ($sinConsulta) use ($fechaLimite) {
                    $sinConsulta->whereNull('ultima_consulta_at')
                        ->where('solicitado_at', '<=', $fechaLimite);
                });
        });
    }
}

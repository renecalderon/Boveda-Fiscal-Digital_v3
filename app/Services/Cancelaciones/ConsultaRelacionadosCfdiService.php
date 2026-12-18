<?php

namespace App\Services\Cancelaciones;

use App\Services\Sat\ConsultaEstadoCfdiService;

class ConsultaRelacionadosCfdiService
{
    public function __construct(
        private RelacionadoCfdiRepository $documentos,
        private ConsultaEstadoCfdiService $consultaEstado,
    ) {
    }

    public function consultar(array $cfdi, string $rfc): array
    {
        return array_map(function (array $relacionado) use ($rfc) {
            $documento = $this->documentos->buscar($rfc, $relacionado['uuid']);

            if ($documento === null) {
                return array_merge($relacionado, [
                    'localizado' => false,
                    'coleccion' => null,
                    'estado_sat' => 'No localizado en Bóveda',
                    'estatus_cancelacion_sat' => '',
                    'estado_sat_consultado' => false,
                    'rfc_emisor' => '',
                    'rfc_receptor' => '',
                ]);
            }

            $consulta = $this->consultaEstado->consultar($documento['comprobante'], $documento['uuid']);
            $estadoConsultado = ($consulta['estado'] ?? null) !== null;

            return array_merge($relacionado, [
                'localizado' => true,
                'coleccion' => $documento['coleccion'],
                'estado_sat' => ($consulta['estado'] ?? null) ?: $documento['estado_sat'],
                'estatus_cancelacion_sat' => $consulta['estatus_cancelacion'] ?? '',
                'estado_sat_consultado' => $estadoConsultado,
                'rfc_emisor' => $documento['rfc_emisor'],
                'rfc_receptor' => $documento['rfc_receptor'],
            ]);
        }, $cfdi['relacionados'] ?? []);
    }
}

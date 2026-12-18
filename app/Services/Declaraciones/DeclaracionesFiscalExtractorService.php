<?php

namespace App\Services\Declaraciones;

class DeclaracionesFiscalExtractorService
{
    public function __construct(private DeclaracionesClassifierService $classifier)
    {
    }

    public function extraer(array $paginas, string $tipoDocumento, string $tipoDeclaracion, string $motor): array
    {
        $definiciones = $this->definiciones($tipoDocumento, $tipoDeclaracion);
        $conceptos = [];
        $huellas = [];

        foreach ($definiciones as $clave => $definicion) {
            $concepto = $this->buscarConcepto($paginas, $clave, $definicion, $motor);
            if ($concepto !== null) {
                $conceptos[] = $concepto;
                $huellas[$this->huella($concepto)] = true;
            }
        }

        foreach ($this->conceptosAdicionales($paginas, $tipoDeclaracion, $motor) as $concepto) {
            $huella = $this->huella($concepto);
            if (!isset($huellas[$huella])) {
                $conceptos[] = $concepto;
                $huellas[$huella] = true;
            }
        }

        return $conceptos;
    }

    public function extraerLineaCaptura(array $paginas): ?array
    {
        foreach ($paginas as $pagina) {
            $lineas = preg_split('/\n/', $this->classifier->normalizar((string) ($pagina['texto'] ?? ''))) ?: [];
            foreach ($lineas as $indice => $linea) {
                if (!preg_match('/\b(\d{4}\s+[A-Z0-9]{4})\b/', $linea)) {
                    continue;
                }

                $actual = preg_split('/\b\d{8,}\b/', $linea)[0];
                $siguiente = preg_split('/\b\d{8,}\b/', $lineas[$indice + 1] ?? '')[0];
                $fragmento = $actual . ' ' . $siguiente;
                if (!preg_match_all('/\b[A-Z0-9]{4}\b/', $fragmento, $coincidencias)) {
                    continue;
                }

                $lineaCaptura = '';
                foreach ($coincidencias[0] as $grupo) {
                    if (strlen($lineaCaptura) < 20) {
                        $lineaCaptura .= $grupo;
                    }
                }

                if (strlen($lineaCaptura) === 20) {
                    return [
                        'valor_original' => trim($linea . ' ' . ($lineas[$indice + 1] ?? '')),
                        'valor_normalizado' => $lineaCaptura,
                        'pagina' => (int) ($pagina['pagina'] ?? 1),
                        'evidencia' => trim($linea),
                        'confianza' => $pagina['confianza'] ?? null,
                        'estado_validacion' => 'pendiente_validacion',
                    ];
                }
            }
        }

        return null;
    }

    private function definiciones(string $tipoDocumento, string $tipoDeclaracion): array
    {
        if ($tipoDocumento === 'acuse_recibo' || $tipoDocumento === 'acuse_presentacion') {
            $impuesto = $this->impuesto($tipoDeclaracion);

            return [
                'a_cargo' => ['A cargo', $impuesto, '/^\s*A cargo:\s*(importe)\s*$/miu'],
                'monto_pagado_con_anterioridad' => ['Monto pagado con anterioridad', $impuesto, '/^\s*Monto pagado con anterioridad:\s*(importe)\s*$/miu'],
                'cantidad_a_cargo' => ['Cantidad a cargo', $impuesto, '/^\s*Cantidad a cargo:\s*(importe)\s*$/miu'],
                'cantidad_a_pagar' => ['Cantidad a pagar', $impuesto, '/^\s*Cantidad a pagar:\s*(importe)\s*$/miu'],
            ];
        }

        if ($tipoDocumento !== 'declaracion') {
            return [];
        }

        if ($tipoDeclaracion === 'pagos_provisionales_isr') {
            return [
                'ingresos_nominales_facturados' => ['Ingresos nominales facturados', 'ISR', '/^\s*INGRESOS NOMINALES FACTURADOS\s+(importe)\s*$/miu'],
                'ingresos_nominales_a_disminuir' => ['Ingresos nominales a disminuir', 'ISR', '/^\s*INGRESOS NOMINALES A DISMINUIR\s+(importe)\s*$/miu'],
                'ingresos_nominales' => ['Ingresos nominales', 'ISR', '/^\s*INGRESOS NOMINALES\s+(importe)\s*$/miu'],
                'ingresos_nominales_periodos_anteriores' => ['Ingresos nominales de periodos anteriores', 'ISR', '/^\s*INGRESOS NOMINALES DE PERIODOS ANTERIORES\s+(importe)\s*$/miu'],
                'total_ingresos_nominales' => ['Total de ingresos nominales del periodo', 'ISR', '/^\s*TOTAL DE INGRESOS NOMINALES DEL PERIODO\s+(importe)\s*$/miu'],
                'coeficiente_utilidad' => ['Coeficiente de utilidad', 'ISR', '/^\s*COEFICIENTE DE UTILIDAD\s+(numero)\s*$/miu'],
                'utilidad_fiscal' => ['Utilidad fiscal para pago provisional', 'ISR', '/^\s*UTILIDAD FISCAL PARA PAGO PROVISIONAL\s+(importe)\s*$/miu'],
                'base_gravable' => ['Base gravable del pago provisional', 'ISR', '/^\s*BASE GRAVABLE DEL PAGO PROVISIONAL\s+(importe)\s*$/miu'],
                'isr_causado' => ['ISR causado', 'ISR', '/^\s*IMPUESTO CAUSADO\s+(importe)\s*$/miu'],
                'isr_periodo' => ['ISR del periodo', 'ISR', '/^\s*IMPUESTO DEL PERIODO\s+(importe)\s*$/miu'],
                'pagos_provisionales_anteriores' => ['Pagos provisionales efectuados de periodos anteriores', 'ISR', '/^\s*PAGOS PROVISIONALES EFECTUADOS DE PERIODOS ANTERIORES\s+(importe)\s*$/miu'],
                'isr_retenido' => ['ISR retenido', 'ISR', '/^\s*ISR RETENIDO\s+(importe)\s*$/miu'],
                'total_isr_retenido' => ['Total de ISR retenido del periodo', 'ISR', '/^\s*TOTAL DE ISR RETENIDO DEL PERIODO\s+(importe)\s*$/miu'],
                'isr_a_cargo' => ['ISR a cargo', 'ISR', '/^\s*IMPUESTO A CARGO\s+(importe)\s*$/miu'],
                'cantidad_a_cargo' => ['Cantidad a cargo', 'ISR', '/^\s*CANTIDAD A CARGO\s+(importe)\s*$/miu'],
                'cantidad_a_pagar' => ['Cantidad a pagar', 'ISR', '/^\s*CANTIDAD A PAGAR\s+(importe)\s*$/miu'],
            ];
        }

        if ($tipoDeclaracion === 'iva') {
            return [
                'actos_gravados_16' => ['Actos o actividades gravados al 16%', 'IVA', '/^\s*(?:ACTOS O ACTIVIDADES GRAVADOS? AL 16%|BASE GRAVABLE AL 16%)\s+(importe)\s*$/miu'],
                'actos_gravados_0' => ['Actos o actividades gravados a tasa 0%', 'IVA', '/^\s*(?:ACTOS O ACTIVIDADES GRAVADOS? A TASA 0%|BASE GRAVABLE A TASA 0%)\s+(importe)\s*$/miu'],
                'actos_exentos' => ['Actos o actividades exentos', 'IVA', '/^\s*ACTOS O ACTIVIDADES EXENTOS\s+(importe)\s*$/miu'],
                'iva_trasladado' => ['IVA trasladado', 'IVA', '/^\s*(?:IVA TRASLADADO|IMPUESTO TRASLADADO)\s+(importe)\s*$/miu'],
                'iva_acreditable' => ['IVA acreditable', 'IVA', '/^\s*(?:IVA ACREDITABLE|IMPUESTO ACREDITABLE)\s+(importe)\s*$/miu'],
                'iva_retenido' => ['IVA retenido', 'IVA', '/^\s*IVA RETENIDO\s+(importe)\s*$/miu'],
                'iva_a_favor' => ['IVA a favor', 'IVA', '/^\s*(?:IVA A FAVOR|SALDO A FAVOR)\s+(importe)\s*$/miu'],
                'iva_a_cargo' => ['IVA a cargo', 'IVA', '/^\s*(?:IVA A CARGO|IMPUESTO A CARGO)\s+(importe)\s*$/miu'],
                'cantidad_a_pagar' => ['Cantidad a pagar', 'IVA', '/^\s*CANTIDAD A PAGAR\s+(importe)\s*$/miu'],
            ];
        }

        if ($tipoDeclaracion === 'retenciones') {
            return [
                'base_retencion' => ['Base de retención', 'RETENCIONES', '/^\s*(?:BASE|BASE GRAVABLE)\s+(importe)\s*$/miu'],
                'importe_retenido' => ['Importe retenido', 'RETENCIONES', '/^\s*(?:IMPORTE RETENIDO|IMPUESTO RETENIDO)\s+(importe)\s*$/miu'],
                'impuesto_a_cargo' => ['Impuesto a cargo', 'RETENCIONES', '/^\s*IMPUESTO A CARGO\s+(importe)\s*$/miu'],
                'cantidad_a_pagar' => ['Cantidad a pagar', 'RETENCIONES', '/^\s*CANTIDAD A PAGAR\s+(importe)\s*$/miu'],
            ];
        }

        return [];
    }

    private function buscarConcepto(array $paginas, string $clave, array $definicion, string $motor): ?array
    {
        [$nombre, $impuesto, $patron] = $definicion;
        $patron = str_replace('(importe)', '(\$?\s*-?(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d+)?)', $patron);
        $patron = str_replace('(numero)', '(-?\d+(?:\.\d+)?)', $patron);

        $ultimaCoincidencia = in_array($clave, ['isr_a_cargo', 'cantidad_a_cargo', 'cantidad_a_pagar'], true);
        $paginasBusqueda = $ultimaCoincidencia ? array_reverse($paginas) : $paginas;

        foreach ($paginasBusqueda as $pagina) {
            $original = $this->classifier->normalizar((string) ($pagina['texto'] ?? ''));
            $lineas = preg_split('/\n/', $original) ?: [];
            $lineasBusqueda = $ultimaCoincidencia ? array_reverse($lineas) : $lineas;

            foreach ($lineasBusqueda as $linea) {
                if (!preg_match($patron, $linea, $coincidencias)) {
                    continue;
                }

                $valorOriginal = trim($coincidencias[1]);
                $normalizado = $this->normalizarNumero($valorOriginal);

                return [
                    'clave' => $clave,
                    'nombre' => $nombre,
                    'impuesto' => $impuesto,
                    'valor_original' => $valorOriginal,
                    'valor_normalizado' => $normalizado,
                    'pagina' => (int) ($pagina['pagina'] ?? 1),
                    'evidencia' => trim($linea),
                    'motor' => $motor,
                    'confianza' => $pagina['confianza'] ?? null,
                    'estado_validacion' => 'pendiente_validacion',
                    'es_adicional' => false,
                ];
            }
        }

        return null;
    }

    private function conceptosAdicionales(array $paginas, string $tipoDeclaracion, string $motor): array
    {
        $conceptos = [];
        $impuesto = $this->impuesto($tipoDeclaracion);

        foreach ($paginas as $pagina) {
            $lineas = preg_split('/\n/', $this->classifier->normalizar((string) ($pagina['texto'] ?? ''))) ?: [];
            foreach ($lineas as $linea) {
                if (!preg_match('/^\s*([A-ZÁÉÍÓÚÜÑ¿][A-ZÁÉÍÓÚÜÑ0-9ÁÉÍÓÚÜÑ¿?()\/ .-]{4,}?)\s+(\$?\s*-?(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d+)?)\s*$/u', $linea, $coincidencias)) {
                    continue;
                }

                $nombre = trim($coincidencias[1]);
                $busqueda = $this->classifier->paraBusqueda($nombre);
                if (preg_match('/^(ENERO|FEBRERO|MARZO|ABRIL|MAYO|JUNIO|JULIO|AGOSTO|SEPTIEMBRE|OCTUBRE|NOVIEMBRE|DICIEMBRE|TOTAL)\b/', $busqueda) || str_contains($busqueda, 'DECLARACION') || str_contains($busqueda, 'PRESENTACION')) {
                    continue;
                }

                $valorOriginal = trim($coincidencias[2]);
                $conceptos[] = [
                    'clave' => 'adicional_' . substr(hash('sha256', $busqueda), 0, 16),
                    'nombre' => $nombre,
                    'impuesto' => $impuesto,
                    'valor_original' => $valorOriginal,
                    'valor_normalizado' => $this->normalizarNumero($valorOriginal),
                    'pagina' => (int) ($pagina['pagina'] ?? 1),
                    'evidencia' => trim($linea),
                    'motor' => $motor,
                    'confianza' => $pagina['confianza'] ?? null,
                    'estado_validacion' => 'pendiente_validacion',
                    'es_adicional' => true,
                ];
            }
        }

        return $conceptos;
    }

    private function normalizarNumero(string $valor): string
    {
        return str_replace(['$', ',', ' '], '', trim($valor));
    }

    private function impuesto(string $tipoDeclaracion): ?string
    {
        return match ($tipoDeclaracion) {
            'pagos_provisionales_isr' => 'ISR',
            'iva' => 'IVA',
            'retenciones' => 'RETENCIONES',
            'por_clasificar' => null,
            default => 'OTROS',
        };
    }

    private function huella(array $concepto): string
    {
        $etiqueta = preg_replace('/\s+' . preg_quote($concepto['valor_original'], '/') . '\s*$/', '', $concepto['evidencia']);
        $etiqueta = rtrim(trim((string) $etiqueta), ':');

        return $this->classifier->paraBusqueda($etiqueta !== '' ? $etiqueta : $concepto['nombre']) . '|' . $concepto['valor_normalizado'];
    }
}

<?php

namespace App\Services\Declaraciones;

use Carbon\Carbon;

class DeclaracionesClassifierService
{
    private const MESES = [
        'ENERO' => 1,
        'FEBRERO' => 2,
        'MARZO' => 3,
        'ABRIL' => 4,
        'MAYO' => 5,
        'JUNIO' => 6,
        'JULIO' => 7,
        'AGOSTO' => 8,
        'SEPTIEMBRE' => 9,
        'SETIEMBRE' => 9,
        'OCTUBRE' => 10,
        'NOVIEMBRE' => 11,
        'DICIEMBRE' => 12,
    ];

    public function normalizar(string $texto): string
    {
        return str_replace(
            ["ﬀ", "ﬁ", "ﬂ", "ﬃ", "ﬄ", "ﬅ", "ﬆ", "\r\n", "\r"],
            ['ff', 'fi', 'fl', 'ffi', 'ffl', 'ft', 'st', "\n", "\n"],
            $texto
        );
    }

    public function clasificar(string $texto): string
    {
        $normalizado = $this->paraBusqueda($texto);

        if (str_contains($normalizado, 'ACUSE DE RECIBO')) {
            return 'acuse_recibo';
        }

        if (str_contains($normalizado, 'ACUSE DE PRESENTACION')) {
            return 'acuse_presentacion';
        }

        if (str_contains($normalizado, 'COMPROBANTE DE PAGO')) {
            return 'comprobante_pago';
        }

        if (str_contains($normalizado, 'FORMATO PARA PAGO DE CONTRIBUCIONES FEDERALES')) {
            return 'formato_pago';
        }

        if (str_contains($normalizado, 'DECLARACION PROVISIONAL') || str_contains($normalizado, 'DECLARACION DEFINITIVA')) {
            return 'declaracion';
        }

        if (str_contains($normalizado, 'LINEA DE CAPTURA')) {
            return 'linea_captura';
        }

        return 'otro';
    }

    public function identificarTipoDeclaracion(string $texto): string
    {
        $normalizado = $this->paraBusqueda($texto);

        if (str_contains($normalizado, 'RETENCION')) {
            return 'retenciones';
        }

        if (preg_match('/\bISR\b|PERSONAS MORALES|PERSONAS FISICAS/', $normalizado)) {
            return 'pagos_provisionales_isr';
        }

        if (preg_match('/\bIVA\b|VALOR AGREGADO/', $normalizado)) {
            return 'iva';
        }

        if ($this->clasificar($texto) === 'declaracion') {
            return 'otros_impuestos';
        }

        return 'por_clasificar';
    }

    public function extraerMetadatos(array $paginas): array
    {
        $metadatos = [
            'rfc' => null,
            'razon_social' => null,
            'ejercicio' => null,
            'periodo' => null,
            'periodo_nombre' => null,
            'tipo_declaracion' => 'por_clasificar',
            'tipo_presentacion' => 'por_identificar',
            'tipo_complementaria' => null,
            'numero_operacion' => null,
            'fecha_presentacion' => null,
            'fecha_vencimiento' => null,
            'fecha_pago' => null,
            'version' => null,
        ];
        $evidencias = [];

        foreach ($paginas as $pagina) {
            $texto = $this->normalizar((string) ($pagina['texto'] ?? ''));
            $numeroPagina = (int) ($pagina['pagina'] ?? 1);
            $confianza = $pagina['confianza'] ?? null;

            $this->capturar($texto, $numeroPagina, $confianza, 'rfc', '/^\s*RFC:\s*([A-Z&Ñ]{3,4}\d{6}[A-Z0-9]{3})\b/miu', $metadatos, $evidencias);
            $this->capturar($texto, $numeroPagina, $confianza, 'razon_social', '/^\s*Denominación o razón social:\s*(.+?)\s*$/miu', $metadatos, $evidencias);
            $this->capturar($texto, $numeroPagina, $confianza, 'ejercicio', '/^\s*Ejercicio:\s*(\d{4})\b/miu', $metadatos, $evidencias, fn ($valor) => (int) $valor);
            $this->capturar($texto, $numeroPagina, $confianza, 'periodo_nombre', '/Período de la declaración:\s*([A-Za-zÁÉÍÓÚÜÑ]+)/miu', $metadatos, $evidencias);
            $this->capturar($texto, $numeroPagina, $confianza, 'numero_operacion', '/Número de operación:\s*(\d{6,})/miu', $metadatos, $evidencias);
            $this->capturar($texto, $numeroPagina, $confianza, 'version', '/Versión:\s*([0-9.]+)/miu', $metadatos, $evidencias);
            $this->capturar($texto, $numeroPagina, $confianza, 'tipo_complementaria', '/Tipo de complementaria:\s*(.+?)(?:\s{2,}|$)/miu', $metadatos, $evidencias);
            $this->capturar($texto, $numeroPagina, $confianza, 'fecha_presentacion', '/Fecha y hora de presentación:\s*(\d{2}\/\d{2}\/\d{4})(?:\s+(\d{2}:\d{2}))?/miu', $metadatos, $evidencias, function ($valor, $coincidencias) {
                $formato = isset($coincidencias[2]) ? 'd/m/Y H:i' : 'd/m/Y';

                return Carbon::createFromFormat($formato, $valor . (isset($coincidencias[2]) ? ' ' . $coincidencias[2] : ''))->format('Y-m-d H:i:s');
            });
            $this->capturar($texto, $numeroPagina, $confianza, 'fecha_vencimiento', '/Vencimiento Obligación:\s*(\d{2}\/\d{2}\/\d{4})/miu', $metadatos, $evidencias, fn ($valor) => Carbon::createFromFormat('d/m/Y', $valor)->format('Y-m-d'));
            $this->capturar($texto, $numeroPagina, $confianza, 'fecha_pago', '/Fecha del pago realizado con anterioridad:\s*(\d{2}\/\d{2}\/\d{4})/miu', $metadatos, $evidencias, fn ($valor) => Carbon::createFromFormat('d/m/Y', $valor)->format('Y-m-d'));

            if ($metadatos['tipo_presentacion'] === 'por_identificar' && preg_match('/Tipo de declaración:\s*(Normal|Complementaria)/miu', $texto, $coincidencias)) {
                $metadatos['tipo_presentacion'] = mb_strtolower($coincidencias[1]);
                $evidencias['tipo_presentacion'] = $this->evidencia($coincidencias[1], $coincidencias[1], $numeroPagina, $this->lineaDe($texto, $coincidencias[0]), $confianza);
            }

            if ($metadatos['tipo_declaracion'] === 'por_clasificar') {
                $metadatos['tipo_declaracion'] = $this->identificarTipoDeclaracion($texto);
            }
        }

        if ($metadatos['periodo_nombre'] !== null) {
            $mes = $this->paraBusqueda($metadatos['periodo_nombre']);
            $metadatos['periodo'] = self::MESES[$mes] ?? null;
        }

        return ['metadatos' => $metadatos, 'evidencias' => $evidencias];
    }

    public function paraBusqueda(string $texto): string
    {
        $texto = mb_strtoupper($this->normalizar($texto));

        return strtr($texto, [
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U',
        ]);
    }

    private function capturar(string $texto, int $pagina, mixed $confianza, string $campo, string $patron, array &$metadatos, array &$evidencias, ?callable $normalizador = null): void
    {
        if ($metadatos[$campo] !== null || !preg_match($patron, $texto, $coincidencias)) {
            return;
        }

        $original = trim($coincidencias[1]);
        $metadatos[$campo] = $normalizador ? $normalizador($original, $coincidencias) : $original;
        $evidencias[$campo] = $this->evidencia($original, $metadatos[$campo], $pagina, $this->lineaDe($texto, $coincidencias[0]), $confianza);
    }

    private function evidencia(mixed $original, mixed $normalizado, int $pagina, string $fuente, mixed $confianza): array
    {
        return [
            'valor_original' => $original,
            'valor_normalizado' => $normalizado,
            'pagina' => $pagina,
            'evidencia' => trim($fuente),
            'confianza' => $confianza,
            'estado_validacion' => 'pendiente_validacion',
        ];
    }

    private function lineaDe(string $texto, string $fragmento): string
    {
        $inicio = strpos($texto, $fragmento);
        if ($inicio === false) {
            return $fragmento;
        }

        $antes = strrpos(substr($texto, 0, $inicio), "\n");
        $despues = strpos($texto, "\n", $inicio);

        return substr($texto, $antes === false ? 0 : $antes + 1, ($despues === false ? strlen($texto) : $despues) - ($antes === false ? 0 : $antes + 1));
    }
}

<?php

namespace App\Services\Declaraciones;

use App\Models\Declaracion;
use App\Models\DeclaracionDocumento;
use App\Models\DeclaracionHistorial;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class DeclaracionesProcessingService
{
    public function __construct(
        private DeclaracionesStorage $storage,
        private DeclaracionesPdfExtractorService $pdfExtractor,
        private DeclaracionesClassifierService $classifier,
        private DeclaracionesFiscalExtractorService $fiscalExtractor
    ) {
    }

    public function extraerTexto(string $documentoId): DeclaracionDocumento
    {
        $documento = DeclaracionDocumento::findOrFail($documentoId);
        $declaracion = $documento->declaracion;
        $documento->estado_procesamiento = DeclaracionDocumento::PROCESAMIENTO_PROCESANDO;
        $documento->save();
        $declaracion->estado_extraccion = Declaracion::EXTRACCION_PROCESANDO;
        $declaracion->save();

        $temporal = tempnam(sys_get_temp_dir(), 'declaracion-pdf-');
        if ($temporal === false) {
            throw new RuntimeException('No se pudo crear un archivo temporal para procesar el PDF.');
        }

        try {
            $contenido = $this->storage->leer($documento);
            if (!hash_equals((string) $documento->sha256, hash('sha256', $contenido))) {
                throw new RuntimeException('La integridad SHA-256 del documento original no coincide.');
            }

            if (file_put_contents($temporal, $contenido) === false) {
                throw new RuntimeException('No se pudo preparar el PDF para su procesamiento.');
            }

            $resultado = $this->pdfExtractor->extraer($temporal);
            $derivado = $this->storage->guardarTexto(
                $resultado['texto'],
                $documento->rfc,
                $documento->declaracion->ejercicio,
                $documento->declaracion->periodo,
                $documento->id . '-' . Str::uuid()
            );

            $identificacion = $this->classifier->extraerMetadatos($resultado['paginas']);
            $tipoDetectado = $this->classifier->clasificar($resultado['texto']);
            $metadata = $documento->metadata ?? [];
            $metadata['tipo_documento_declarado'] ??= $documento->tipo_documento;
            $metadata['tipo_documento_detectado'] = $tipoDetectado;
            $metadata['extraccion'] = $identificacion['metadatos'];
            $metadata['evidencias'] = $identificacion['evidencias'];
            $metadata['advertencias'] = $resultado['advertencias'];

            $procesamiento = $documento->procesamiento ?? [];
            $procesamiento['motor'] = $resultado['motor'];
            $procesamiento['confianza'] = $resultado['confianza'];
            $procesamiento['paginas'] = count($resultado['paginas']);
            $procesamiento['confianza_paginas'] = array_map(fn (array $pagina) => [
                'pagina' => $pagina['pagina'],
                'confianza' => $pagina['confianza'],
            ], $resultado['paginas']);
            $procesamiento['errores'] = [];
            $procesamiento['campos_pendientes'] = [];

            $documento->fill([
                'tipo_documento' => $tipoDetectado === 'otro' ? $documento->tipo_documento : $tipoDetectado,
                'texto_storage_path' => $derivado['storage_path'],
                'texto_sha256' => $derivado['sha256'],
                'metadata' => $metadata,
                'procesamiento' => $procesamiento,
                'fecha_procesamiento' => now(),
            ]);
            $documento->save();

            return $documento;
        } finally {
            if (is_file($temporal)) {
                unlink($temporal);
            }
        }
    }

    public function extraerDatos(string $documentoId): DeclaracionDocumento
    {
        $documento = DeclaracionDocumento::findOrFail($documentoId);
        $declaracion = $documento->declaracion;
        $texto = $this->storage->leerTexto($documento);
        $paginas = $this->reconstruirPaginas($texto, $documento->procesamiento ?? []);
        $identificacion = $this->classifier->extraerMetadatos($paginas);
        $metadatos = $identificacion['metadatos'];
        $conceptos = $this->fiscalExtractor->extraer(
            $paginas,
            $documento->tipo_documento,
            $metadatos['tipo_declaracion'],
            $documento->procesamiento['motor'] ?? 'desconocido'
        );

        foreach ($conceptos as &$concepto) {
            $concepto['documento_id'] = $documento->id;
        }
        unset($concepto);

        $pendientes = $this->detectarDiscrepancias($declaracion, $metadatos);
        $confianza = $documento->procesamiento['confianza'] ?? null;
        if ($confianza !== null && $confianza < (float) config('declaraciones.extraccion.confianza_revision', 75)) {
            $pendientes[] = 'confianza_ocr';
        }

        if (in_array($documento->tipo_documento, ['declaracion', 'acuse_recibo', 'acuse_presentacion'], true)) {
            foreach (['rfc', 'ejercicio', 'periodo', 'numero_operacion'] as $campo) {
                if ($metadatos[$campo] === null) {
                    $pendientes[] = $campo . '_no_identificado';
                }
            }
        }

        $pendientes = array_values(array_unique(array_merge($pendientes, $documento->metadata['advertencias'] ?? [])));
        $metadata = $documento->metadata ?? [];
        $metadata['extraccion'] = $metadatos;
        $metadata['evidencias'] = $identificacion['evidencias'];
        $metadata['linea_captura'] = $this->fiscalExtractor->extraerLineaCaptura($paginas);
        $documento->metadata = $metadata;
        $documento->estado_procesamiento = $pendientes === []
            ? DeclaracionDocumento::PROCESAMIENTO_PROCESADO
            : DeclaracionDocumento::PROCESAMIENTO_PENDIENTE_REVISION;
        $documento->procesamiento = array_merge($documento->procesamiento ?? [], [
            'campos_pendientes' => $pendientes,
            'errores' => [],
        ]);
        $documento->fecha_procesamiento = now();
        $documento->save();

        $this->actualizarDeclaracion($declaracion, $documento, $metadatos, $conceptos, $pendientes);

        return $documento->fresh();
    }

    public function registrarError(string $documentoId, Throwable $error): void
    {
        $documento = DeclaracionDocumento::find($documentoId);
        if (!$documento) {
            return;
        }

        $documento->estado_procesamiento = DeclaracionDocumento::PROCESAMIENTO_ERROR;
        $documento->procesamiento = array_merge($documento->procesamiento ?? [], [
            'errores' => [$error->getMessage()],
        ]);
        $documento->fecha_procesamiento = now();
        $documento->save();

        $declaracion = $documento->declaracion;
        $declaracion->estado = Declaracion::ESTADO_ERROR;
        $declaracion->estado_extraccion = Declaracion::EXTRACCION_ERROR;
        $declaracion->save();

        DeclaracionHistorial::create([
            'declaracion_id' => $declaracion->id,
            'documento_id' => $documento->id,
            'empresa_id' => $documento->empresa_id,
            'usuario_id' => null,
            'accion' => 'error_extraccion',
            'datos_anteriores' => null,
            'datos_nuevos' => ['error' => $error->getMessage()],
            'fecha' => now(),
        ]);
    }

    private function actualizarDeclaracion(Declaracion $declaracion, DeclaracionDocumento $documento, array $metadatos, array $conceptos, array $pendientes): void
    {
        $anteriores = [
            'estado' => $declaracion->estado,
            'estado_extraccion' => $declaracion->estado_extraccion,
        ];
        $existentes = $declaracion->conceptos ?? [];
        $conservados = array_values(array_filter($existentes, function (array $concepto) use ($documento) {
            if (($concepto['documento_id'] ?? null) !== $documento->id) {
                return true;
            }

            return in_array($concepto['estado_validacion'] ?? null, ['corregido', 'validado_manualmente'], true);
        }));

        $declaracion->conceptos = array_merge($conservados, $conceptos);
        $declaracion->impuestos = array_map(fn (string $impuesto) => ['nombre' => $impuesto], array_values(array_unique(array_filter(array_map(
            fn (array $concepto) => $concepto['impuesto'] ?? null,
            $declaracion->conceptos
        )))));
        $declaracion->totales = $this->calcularTotales($declaracion->conceptos);
        $declaracion->pago = $this->resolverPago($declaracion, $documento, $declaracion->conceptos);
        $declaracion->estado_pago = $declaracion->pago['estado'];

        foreach (['numero_operacion', 'fecha_presentacion', 'fecha_vencimiento'] as $campo) {
            if ($metadatos[$campo] !== null && empty($declaracion->{$campo})) {
                $declaracion->{$campo} = $metadatos[$campo];
            }
        }

        if ($declaracion->estado !== Declaracion::ESTADO_VALIDADA) {
            $declaracion->estado = $pendientes === [] ? Declaracion::ESTADO_REGISTRADA : Declaracion::ESTADO_PENDIENTE_REVISION;
        }
        $declaracion->estado_extraccion = $pendientes === []
            ? Declaracion::EXTRACCION_PROCESADA
            : Declaracion::EXTRACCION_PENDIENTE_REVISION;
        $declaracion->save();

        DeclaracionHistorial::create([
            'declaracion_id' => $declaracion->id,
            'documento_id' => $documento->id,
            'empresa_id' => $declaracion->empresa_id,
            'usuario_id' => null,
            'accion' => 'extraccion_documento',
            'datos_anteriores' => $anteriores,
            'datos_nuevos' => [
                'estado' => $declaracion->estado,
                'estado_extraccion' => $declaracion->estado_extraccion,
                'conceptos_extraidos' => count($conceptos),
                'campos_pendientes' => $pendientes,
            ],
            'fecha' => now(),
        ]);
    }

    private function detectarDiscrepancias(Declaracion $declaracion, array $metadatos): array
    {
        $discrepancias = [];
        foreach (['rfc', 'ejercicio', 'periodo', 'tipo_declaracion', 'tipo_presentacion', 'numero_operacion'] as $campo) {
            $extraido = $metadatos[$campo];
            $registrado = $declaracion->{$campo};
            if ($extraido === null || $extraido === 'por_clasificar' || $extraido === 'por_identificar' || empty($registrado)) {
                continue;
            }

            if ((string) $extraido !== (string) $registrado) {
                $discrepancias[] = 'discrepancia_' . $campo;
            }
        }

        return $discrepancias;
    }

    private function calcularTotales(array $conceptos): array
    {
        $totales = ['total_cargo' => null, 'total_pagar' => null];
        $claves = [
            'total_cargo' => ['isr_a_cargo', 'iva_a_cargo', 'impuesto_a_cargo', 'a_cargo'],
            'total_pagar' => ['cantidad_a_pagar'],
        ];

        foreach ($claves as $total => $clavesAceptadas) {
            foreach (array_reverse($conceptos) as $concepto) {
                if (in_array($concepto['clave'], $clavesAceptadas, true)) {
                    $totales[$total] = $concepto['valor_normalizado'];
                    break;
                }
            }
        }

        return $totales;
    }

    private function resolverPago(Declaracion $declaracion, DeclaracionDocumento $documento, array $conceptos): array
    {
        $pago = $declaracion->pago ?? [];
        $linea = $documento->metadata['linea_captura'] ?? null;
        if ($linea !== null) {
            $pago['linea_captura'] = $linea['valor_normalizado'];
            $pago['linea_captura_evidencia'] = $linea;
        }
        if (in_array($documento->tipo_documento, ['acuse_recibo', 'acuse_presentacion'], true) && !empty($documento->metadata['extraccion']['fecha_pago'])) {
            $pago['fecha_pago'] = $documento->metadata['extraccion']['fecha_pago'];
        }

        $montoPagado = null;
        foreach (array_reverse($conceptos) as $concepto) {
            if ($concepto['clave'] === 'monto_pagado_con_anterioridad') {
                $montoPagado = $concepto;
                break;
            }
        }

        if ($montoPagado !== null && $this->esPositivo($montoPagado['valor_normalizado'])) {
            $pago['estado'] = Declaracion::PAGO_PAGADO;
            $pago['monto_pagado'] = $montoPagado['valor_normalizado'];
            $pago['evidencia_documento_id'] = $montoPagado['documento_id'];
            $pago['evidencia'] = $montoPagado;
        } elseif (isset($pago['linea_captura']) && $this->esPositivo($declaracion->totales['total_pagar'] ?? null)) {
            $pago['estado'] = Declaracion::PAGO_PENDIENTE_ACREDITAR;
        } else {
            $pago['estado'] = $pago['estado'] ?? Declaracion::PAGO_SIN_EVIDENCIA;
        }

        return $pago;
    }

    private function reconstruirPaginas(string $texto, array $procesamiento): array
    {
        $confianzas = collect($procesamiento['confianza_paginas'] ?? [])->keyBy('pagina');
        $contenidos = explode("\f", $texto);
        if (count($contenidos) > 1 && trim((string) end($contenidos)) === '') {
            array_pop($contenidos);
        }

        return array_map(fn (string $contenido, int $indice) => [
            'pagina' => $indice + 1,
            'texto' => $contenido,
            'confianza' => $confianzas->get($indice + 1)['confianza'] ?? null,
        ], $contenidos, array_keys($contenidos));
    }

    private function esPositivo(?string $valor): bool
    {
        if ($valor === null || !preg_match('/^-?\d+(?:\.\d+)?$/', $valor)) {
            return false;
        }

        return !str_starts_with($valor, '-') && preg_match('/[1-9]/', $valor) === 1;
    }
}

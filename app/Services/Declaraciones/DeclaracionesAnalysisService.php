<?php

namespace App\Services\Declaraciones;

use App\Models\Declaracion;
use App\Models\DeclaracionDocumento;
use App\Models\User;
use Illuminate\Support\Collection;

class DeclaracionesAnalysisService
{
    public function __construct(
        private DeclaracionesService $declaraciones,
        private EmpresaAccesoService $acceso
    ) {
    }

    public function dashboard(User $usuario, array $filtros = []): array
    {
        $registros = $this->declaraciones->consultaParaUsuario($usuario, $filtros)->get();
        if (!empty($filtros['impuesto'])) {
            $registros = $registros->filter(fn ($declaracion) => collect($declaracion->impuestos ?? [])->contains('nombre', $filtros['impuesto']))->values();
        }

        $ids = $registros->modelKeys();
        $documentos = $ids === [] ? collect() : DeclaracionDocumento::whereIn('declaracion_id', $ids)->get();
        $conAcuse = $documentos->whereIn('tipo_documento', ['acuse_recibo', 'acuse_presentacion'])->pluck('declaracion_id')->unique();
        $porImpuesto = [];
        $totalPagar = [];

        foreach ($registros as $declaracion) {
            $totalPagar[] = $declaracion->totales['total_pagar'] ?? null;
            foreach ($this->importesACargo($declaracion) as $impuesto => $valor) {
                $porImpuesto[$impuesto][] = $valor;
            }
        }

        return [
            'indicadores' => [
                'total' => $registros->count(),
                'normales' => $registros->where('tipo_presentacion', 'normal')->count(),
                'complementarias' => $registros->where('tipo_presentacion', 'complementaria')->count(),
                'pendientes_pago' => $registros->where('estado_pago', Declaracion::PAGO_PENDIENTE_ACREDITAR)->count(),
                'pagadas' => $registros->where('estado_pago', Declaracion::PAGO_PAGADO)->count(),
                'sin_acuse' => $registros->reject(fn ($declaracion) => $conAcuse->contains($declaracion->id))->count(),
                'pendientes_revision' => $registros->where('estado_extraccion', Declaracion::EXTRACCION_PENDIENTE_REVISION)->count(),
                'total_pagar' => MontoFiscal::sumar($totalPagar),
            ],
            'por_impuesto' => collect($porImpuesto)->map(fn (array $valores) => MontoFiscal::sumar($valores)),
            'por_ejercicio' => $registros->groupBy('ejercicio')->map->count()->sortKeysDesc(),
            'ultimos_documentos' => $documentos->sortByDesc('created_at')->take(10)->values(),
            'declaraciones' => $registros,
        ];
    }

    public function matrizDocumental(User $usuario, int $ejercicio, ?int $empresaId = null): array
    {
        $empresas = $this->acceso->empresas($usuario);
        if ($empresaId !== null) {
            $empresas = $empresas->where('id', $empresaId)->values();
        }

        $registros = $this->declaraciones->consultaParaUsuario($usuario, [
            'empresa_id' => $empresaId,
            'ejercicio' => $ejercicio,
        ])->orderBy('periodo')->get();
        $ids = $registros->modelKeys();
        $documentos = $ids === [] ? collect() : DeclaracionDocumento::whereIn('declaracion_id', $ids)->get();

        return $this->construirMatriz($empresas, $registros, $documentos, $ejercicio);
    }

    public function construirMatriz(Collection $empresas, Collection $registros, Collection $documentos, int $ejercicio): array
    {
        $filas = $empresas->map(function ($empresa) use ($registros, $documentos) {
            $periodos = [];
            $deEmpresa = $registros->where('empresa_id', $empresa->id);

            for ($periodo = 1; $periodo <= 12; $periodo++) {
                $delPeriodo = $deEmpresa->where('periodo', $periodo)->values();
                $ids = $delPeriodo->map->getKey()->values()->all();
                $propios = $documentos->whereIn('declaracion_id', $ids);
                $periodos[$periodo] = $this->estadoDocumental($delPeriodo, $propios);
            }

            return [
                'empresa' => $empresa,
                'periodos' => $periodos,
            ];
        })->values()->all();

        return [
            'ejercicio' => $ejercicio,
            'filas' => $filas,
        ];
    }

    public function analisisEmpresa(User $usuario, int $empresaId, int $ejercicio): array
    {
        $registros = $this->declaraciones->consultaParaUsuario($usuario, [
            'empresa_id' => $empresaId,
            'ejercicio' => $ejercicio,
        ])->orderBy('periodo')->get();
        $series = [];

        foreach ($registros as $declaracion) {
            foreach (['isr_a_cargo', 'iva_a_cargo', 'importe_retenido', 'ingresos_nominales', 'iva_a_favor', 'cantidad_a_pagar'] as $clave) {
                $valores = collect($declaracion->conceptos ?? [])->where('clave', $clave)->pluck('valor_normalizado')->all();
                $valor = MontoFiscal::sumar($valores);
                if ($valor !== null) {
                    $series[$clave][$declaracion->periodo][] = $valor;
                }
            }
        }

        return [
            'declaraciones' => $registros,
            'series' => collect($series)->map(fn (array $meses) => collect($meses)->map(fn (array $valores) => MontoFiscal::sumar($valores))),
            'totales_ejercicio' => [
                'isr_a_cargo' => MontoFiscal::sumar($registros->map(fn ($d) => $this->valor($d, 'isr_a_cargo'))->all()),
                'iva_a_cargo' => MontoFiscal::sumar($registros->map(fn ($d) => $this->valor($d, 'iva_a_cargo'))->all()),
                'pagado' => MontoFiscal::sumar($registros->where('estado_pago', Declaracion::PAGO_PAGADO)->map(fn ($d) => $d->pago['monto_pagado'] ?? null)->all()),
                'saldo_favor' => MontoFiscal::sumar($registros->map(fn ($d) => $this->valor($d, 'iva_a_favor'))->all()),
            ],
            'alertas' => $this->alertasEmpresa($registros),
        ];
    }

    public function comparar(User $usuario, int $empresaId, array $periodos): array
    {
        $registros = $this->declaraciones->consultaParaUsuario($usuario, ['empresa_id' => $empresaId])
            ->get()
            ->filter(fn ($declaracion) => in_array(sprintf('%04d-%02d', $declaracion->ejercicio, $declaracion->periodo), $periodos, true))
            ->values();

        return $this->comparativo($registros, $periodos);
    }

    public function comparativo(Collection $registros, array $periodos): array
    {
        $claves = ['isr_a_cargo', 'iva_a_cargo', 'importe_retenido', 'ingresos_nominales', 'iva_a_favor', 'cantidad_a_pagar'];
        $filas = [];
        $anterior = null;

        foreach ($periodos as $periodo) {
            $delPeriodo = $registros->filter(fn ($declaracion) => sprintf('%04d-%02d', $declaracion->ejercicio, $declaracion->periodo) === $periodo);
            foreach ($claves as $clave) {
                $valor = MontoFiscal::sumar($delPeriodo->map(fn ($declaracion) => $this->valor($declaracion, $clave))->all());
                $filas[$clave][$periodo] = [
                    'valor' => $valor,
                    'variacion' => $anterior === null ? null : $this->variacion($anterior[$clave], $valor),
                    'declaracion_ids' => $delPeriodo->map->getKey()->values()->all(),
                ];
            }
            $anterior = [];
            foreach ($claves as $clave) {
                $anterior[$clave] = $filas[$clave][$periodo]['valor'];
            }
        }

        return $filas;
    }

    public function consultaHistorica(User $usuario, array $datos): array
    {
        $registros = $this->declaraciones->consultaParaUsuario($usuario, [
            'empresa_id' => $datos['empresa_id'],
            'ejercicio' => $datos['ejercicio'] ?? null,
        ])->orderBy('ejercicio')->orderBy('periodo')->get();
        $tipo = $datos['consulta'];

        if ($tipo === 'isr_ejercicio' || $tipo === 'ingresos_nominales') {
            $registros = $registros->where('tipo_declaracion', 'pagos_provisionales_isr');
        } elseif ($tipo === 'iva_trimestre') {
            $inicio = ((int) $datos['trimestre'] - 1) * 3 + 1;
            $registros = $registros->where('tipo_declaracion', 'iva')->whereBetween('periodo', [$inicio, $inicio + 2]);
        } elseif ($tipo === 'complementarias') {
            $registros = $registros->where('tipo_presentacion', 'complementaria');
        } elseif ($tipo === 'saldos_favor') {
            $registros = $registros->filter(fn ($d) => $this->positivo($this->valor($d, 'iva_a_favor')));
        } elseif ($tipo === 'pagos_pendientes') {
            $registros = $registros->where('estado_pago', Declaracion::PAGO_PENDIENTE_ACREDITAR);
        }

        $clave = match ($tipo) {
            'isr_ejercicio' => 'isr_a_cargo',
            'iva_trimestre' => 'iva_a_cargo',
            'ingresos_nominales' => 'ingresos_nominales',
            'saldos_favor' => 'iva_a_favor',
            default => null,
        };

        return [
            'declaraciones' => $registros->values(),
            'clave' => $clave,
            'total' => $clave ? MontoFiscal::sumar($registros->map(fn ($d) => $this->valor($d, $clave))->all()) : null,
        ];
    }

    private function alertasEmpresa(Collection $registros): array
    {
        $alertas = [];
        $ids = $registros->modelKeys();
        $documentos = $ids === [] ? collect() : DeclaracionDocumento::whereIn('declaracion_id', $ids)->get();

        foreach ($registros as $declaracion) {
            $propios = $documentos->where('declaracion_id', $declaracion->id);
            $referencia = ['declaracion_id' => $declaracion->id, 'periodo' => sprintf('%04d-%02d', $declaracion->ejercicio, $declaracion->periodo)];
            if ($propios->whereIn('tipo_documento', ['acuse_recibo', 'acuse_presentacion'])->isEmpty()) {
                $alertas[] = $referencia + ['tipo' => 'sin_acuse', 'mensaje' => 'Declaración sin acuse asociado.'];
            }
            if ($declaracion->tipo_presentacion === 'complementaria') {
                $alertas[] = $referencia + ['tipo' => 'complementaria', 'mensaje' => 'Declaración complementaria identificada.'];
            }
            if ($declaracion->estado_pago === Declaracion::PAGO_PENDIENTE_ACREDITAR) {
                $alertas[] = $referencia + ['tipo' => 'pago_pendiente', 'mensaje' => 'Existe línea de captura sin evidencia de pago acreditado.'];
            }
            if ($declaracion->estado_extraccion === Declaracion::EXTRACCION_PENDIENTE_REVISION) {
                $alertas[] = $referencia + ['tipo' => 'revision', 'mensaje' => 'Existen datos pendientes de validar.'];
            }
        }

        $duplicados = $registros->whereNotNull('numero_operacion')->groupBy(fn ($d) => $d->empresa_id . '|' . $d->ejercicio . '|' . $d->periodo . '|' . $d->numero_operacion)->filter(fn ($grupo) => $grupo->count() > 1);
        foreach ($duplicados as $grupo) {
            $alertas[] = ['declaracion_id' => $grupo->first()->id, 'periodo' => null, 'tipo' => 'duplicada', 'mensaje' => 'Existen registros duplicados con el mismo número de operación.'];
        }

        foreach ($registros->groupBy('tipo_declaracion') as $tipo => $grupo) {
            $grupo = $grupo->sortBy(fn ($d) => [$d->ejercicio, $d->periodo])->values();
            if ($grupo->count() < 2) {
                continue;
            }
            $presentes = $grupo->mapWithKeys(fn ($d) => [$d->ejercicio * 12 + $d->periodo - 1 => $d]);
            $primero = $presentes->keys()->min();
            $ultimo = $presentes->keys()->max();
            for ($indice = $primero; $indice <= $ultimo; $indice++) {
                if (!$presentes->has($indice)) {
                    $alertas[] = ['declaracion_id' => null, 'periodo' => sprintf('%04d-%02d', intdiv($indice, 12), $indice % 12 + 1), 'tipo' => 'documento_no_localizado', 'mensaje' => "Documentación no localizada para {$tipo}; esto no acredita por sí solo un incumplimiento."];
                }
            }

            $anterior = null;
            foreach ($grupo as $declaracion) {
                $actual = $this->valor($declaracion, $tipo === 'iva' ? 'iva_a_cargo' : 'isr_a_cargo');
                $variacion = $anterior !== null ? $this->variacion($anterior, $actual) : null;
                if ($variacion !== null && abs($variacion) >= 30) {
                    $alertas[] = ['declaracion_id' => $declaracion->id, 'periodo' => sprintf('%04d-%02d', $declaracion->ejercicio, $declaracion->periodo), 'tipo' => 'variacion', 'mensaje' => "Variación de {$variacion}% respecto al periodo documentado anterior; requiere revisión."];
                }
                $anterior = $actual ?? $anterior;
            }
        }

        return $alertas;
    }

    private function estadoDocumental(Collection $declaraciones, Collection $documentos): array
    {
        $referencia = $declaraciones->firstWhere('tipo_presentacion', 'complementaria') ?? $declaraciones->first();
        $celda = [
            'declaracion_id' => $referencia?->id,
            'declaraciones' => $declaraciones->count(),
            'documentos' => $documentos->count(),
        ];

        if ($declaraciones->isEmpty()) {
            return $celda + [
                'estado' => 'sin_archivo',
                'etiqueta' => 'Sin archivo',
                'clase' => 'secondary',
                'descripcion' => 'No se localizó una declaración registrada para este periodo.',
            ];
        }

        $conError = $declaraciones->contains(fn ($d) => in_array($d->estado_extraccion, [Declaracion::EXTRACCION_ERROR], true) || $d->estado === Declaracion::ESTADO_ERROR)
            || $documentos->contains('estado_procesamiento', DeclaracionDocumento::PROCESAMIENTO_ERROR);
        $pendienteRevision = $declaraciones->contains('estado_extraccion', Declaracion::EXTRACCION_PENDIENTE_REVISION)
            || $documentos->contains('estado_procesamiento', DeclaracionDocumento::PROCESAMIENTO_PENDIENTE_REVISION);
        $procesando = $declaraciones->contains(fn ($d) => in_array($d->estado_extraccion, [Declaracion::EXTRACCION_PENDIENTE, Declaracion::EXTRACCION_PROCESANDO], true))
            || $documentos->contains(fn ($d) => in_array($d->estado_procesamiento, [DeclaracionDocumento::PROCESAMIENTO_PENDIENTE, DeclaracionDocumento::PROCESAMIENTO_PROCESANDO], true));
        $tieneAcuse = $documentos->whereIn('tipo_documento', ['acuse_recibo', 'acuse_presentacion'])->isNotEmpty();

        if ($conError || $pendienteRevision) {
            $descripcion = $conError
                ? 'Existe un error de procesamiento que requiere revisión.'
                : 'Existen datos o documentos pendientes de revisión.';

            return $celda + ['estado' => 'revisar', 'etiqueta' => 'Revisar', 'clase' => 'danger', 'descripcion' => $descripcion];
        }

        if ($procesando) {
            return $celda + ['estado' => 'procesando', 'etiqueta' => 'Procesando', 'clase' => 'info', 'descripcion' => 'La extracción o clasificación aún está en curso.'];
        }

        if (!$tieneAcuse) {
            return $celda + ['estado' => 'revisar', 'etiqueta' => 'Revisar', 'clase' => 'warning', 'descripcion' => 'La declaración está registrada, pero no tiene un acuse asociado.'];
        }

        if ($declaraciones->contains('tipo_presentacion', 'complementaria')) {
            return $celda + ['estado' => 'complementaria', 'etiqueta' => 'Complementaria', 'clase' => 'warning', 'descripcion' => 'Existe al menos una declaración complementaria en el periodo.'];
        }

        return $celda + ['estado' => 'ok', 'etiqueta' => 'OK', 'clase' => 'success', 'descripcion' => 'Declaración y acuse registrados; procesamiento concluido.'];
    }

    private function importesACargo(Declaracion $declaracion): array
    {
        $valores = [];
        foreach ($declaracion->conceptos ?? [] as $concepto) {
            if (in_array($concepto['clave'], ['isr_a_cargo', 'iva_a_cargo', 'impuesto_a_cargo', 'a_cargo'], true)) {
                $valores[$concepto['impuesto'] ?? 'Sin identificar'] = $concepto['valor_normalizado'];
            }
        }

        return $valores;
    }

    private function valor(Declaracion $declaracion, string $clave): ?string
    {
        $concepto = collect($declaracion->conceptos ?? [])->last(fn ($concepto) => $concepto['clave'] === $clave);

        return $concepto['valor_normalizado'] ?? null;
    }

    private function variacion(?string $anterior, ?string $actual): ?float
    {
        if ($anterior === null || $actual === null || !$this->positivo($anterior) && !$this->negativo($anterior)) {
            return null;
        }

        return round(((float) $actual - (float) $anterior) / abs((float) $anterior) * 100, 2);
    }

    private function positivo(?string $valor): bool
    {
        return $valor !== null && !str_starts_with($valor, '-') && preg_match('/[1-9]/', $valor) === 1;
    }

    private function negativo(?string $valor): bool
    {
        return $valor !== null && str_starts_with($valor, '-') && preg_match('/[1-9]/', $valor) === 1;
    }
}

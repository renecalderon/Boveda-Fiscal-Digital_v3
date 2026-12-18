<?php

namespace App\Services\Declaraciones;

use App\Jobs\ExtraerTextoDeclaracionJob;
use App\Models\Declaracion;
use App\Models\DeclaracionDocumento;
use App\Models\DeclaracionHistorial;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class DeclaracionesDocumentService
{
    public function __construct(
        private EmpresaAccesoService $acceso,
        private DeclaracionesStorage $storage
    ) {
    }

    public function cargarManual(User $usuario, array $datos, array $archivos, array $tiposDocumento): array
    {
        $empresa = $this->acceso->empresaAutorizada($usuario, (int) $datos['empresa_id']);

        if (!$empresa) {
            throw ValidationException::withMessages([
                'empresa_id' => 'No tiene acceso a la empresa seleccionada.',
            ]);
        }

        $preparados = $this->validarArchivos($archivos, $tiposDocumento);
        $declaracion = $this->buscarDeclaracionExistente($empresa->id, $datos);
        $reutilizada = $declaracion !== null;
        $declaracion ??= Declaracion::create([
            'empresa_id' => $empresa->id,
            'rfc' => strtoupper($empresa->rfc),
            'ejercicio' => (int) $datos['ejercicio'],
            'periodo' => (int) $datos['periodo'],
            'tipo_declaracion' => $datos['tipo_declaracion'],
            'tipo_presentacion' => $datos['tipo_presentacion'],
            'observaciones' => $datos['observaciones'] ?? null,
            'created_by' => $usuario->id,
            'updated_by' => $usuario->id,
        ]);

        if ($reutilizada && !empty($datos['observaciones'])) {
            $observacion = trim($datos['observaciones']);
            $declaracion->observaciones = trim((string) $declaracion->observaciones) === ''
                ? $observacion
                : $declaracion->observaciones . PHP_EOL . $observacion;
            $declaracion->updated_by = $usuario->id;
            $declaracion->save();
        }

        $documentos = [];

        foreach ($preparados as $indice => $preparado) {
            $documentos[] = $this->guardarDocumento($declaracion, $usuario, $preparado, $indice);
        }

        DeclaracionHistorial::create([
            'declaracion_id' => $declaracion->id,
            'empresa_id' => $declaracion->empresa_id,
            'usuario_id' => $usuario->id,
            'accion' => $reutilizada ? 'documentos_asociados' : 'carga_manual',
            'datos_anteriores' => null,
            'datos_nuevos' => [
                'documento_ids' => array_map(fn ($documento) => $documento->id, $documentos),
                'origen' => 'manual',
            ],
            'fecha' => now(),
        ]);

        foreach ($documentos as $documento) {
            ExtraerTextoDeclaracionJob::dispatch($documento->id);
        }

        $advertencias = [];
        if ($reutilizada) {
            $advertencias[] = 'Ya existía una declaración con la misma empresa, ejercicio, periodo, tipo y presentación. Los documentos se asociaron a ese registro sin sobrescribirlo.';
        }

        return [
            'declaracion' => $declaracion,
            'documentos' => $documentos,
            'advertencias' => $advertencias,
        ];
    }

    private function buscarDeclaracionExistente(int $empresaId, array $datos): ?Declaracion
    {
        return Declaracion::where([
            'empresa_id' => $empresaId,
            'ejercicio' => (int) $datos['ejercicio'],
            'periodo' => (int) $datos['periodo'],
            'tipo_declaracion' => $datos['tipo_declaracion'],
            'tipo_presentacion' => $datos['tipo_presentacion'],
        ])->latest('created_at')->first();
    }

    private function validarArchivos(array $archivos, array $tiposDocumento): array
    {
        $preparados = [];
        $tiposPermitidos = array_keys(config('declaraciones.tipos_documento', []));

        foreach ($archivos as $indice => $archivo) {
            if (!$archivo instanceof UploadedFile) {
                throw ValidationException::withMessages(["documentos.{$indice}" => 'El archivo no se cargó correctamente.']);
            }

            $nombre = $archivo->getClientOriginalName();
            $tipo = $tiposDocumento[$indice] ?? null;

            if (!in_array($tipo, $tiposPermitidos, true)) {
                throw ValidationException::withMessages(["tipos_documento.{$indice}" => 'Seleccione un tipo de documento válido.']);
            }

            $sha256 = app(DeclaracionPdfValidator::class)->validar($archivo, $indice);

            if (DeclaracionDocumento::where('sha256', $sha256)->exists()) {
                throw ValidationException::withMessages(["documentos.{$indice}" => "{$nombre} ya fue registrado; no se duplicará."]);
            }

            $preparados[$indice] = [
                'archivo' => $archivo,
                'tipo_documento' => $tipo,
                'sha256' => $sha256,
            ];
        }

        return $preparados;
    }

    private function guardarDocumento(Declaracion $declaracion, User $usuario, array $preparado, int|string $indice): DeclaracionDocumento
    {
        $archivo = $preparado['archivo'];
        $contenido = file_get_contents($archivo->getRealPath());

        if (!is_string($contenido)) {
            throw new RuntimeException('No se pudo leer el archivo cargado.');
        }

        $almacenado = $this->storage->guardarOriginal(
            $contenido,
            $declaracion->rfc,
            $declaracion->ejercicio,
            $declaracion->periodo
        );

        try {
            return DeclaracionDocumento::create([
                'declaracion_id' => $declaracion->id,
                'empresa_id' => $declaracion->empresa_id,
                'rfc' => $declaracion->rfc,
                'tipo_documento' => $preparado['tipo_documento'],
                'nombre_original' => $archivo->getClientOriginalName(),
                'storage_disk' => $almacenado['storage_disk'],
                'storage_path' => $almacenado['storage_path'],
                'mime_type' => 'application/pdf',
                'size' => $almacenado['size'],
                'sha256' => $almacenado['sha256'],
                'procesamiento' => [
                    'motor' => null,
                    'confianza' => null,
                    'campos_pendientes' => [],
                    'errores' => [],
                ],
                'origen' => 'manual',
                'created_by' => $usuario->id,
            ]);
        } catch (\Throwable $e) {
            $this->storage->eliminarCargaIncompleta($almacenado['storage_disk'], $almacenado['storage_path']);

            if (str_contains($e->getMessage(), 'E11000')) {
                throw ValidationException::withMessages([
                    "documentos.{$indice}" => 'El archivo ya fue registrado por otra operación; no se duplicará.',
                ]);
            }

            throw $e;
        }
    }
}

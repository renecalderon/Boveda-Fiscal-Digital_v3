<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Emitida;
use App\Helpers\EmitidaMapper;
use App\Services\Sat\EstadoRedEnVivoService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class ConsultaCFDIController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:reporte-emitidas');
    }

    public function index()
    {
        $sucursales = auth()->user()->sucursales()->with('empresa')->get();

        $empresasDisponibles = $sucursales
            ->filter(fn($s) => $s->empresa !== null)
            ->map(fn($s) => $s->empresa)
            ->unique('id')
            ->sortBy('razonsocial')
            ->values();

        return view('emitidas.consulta-cfdi', compact('empresasDisponibles'));
    }

    public function buscar(Request $request, EstadoRedEnVivoService $estadoEnVivo)
    {
        $request->validate([
            'rfc'   => 'required|string',
            'uuid'  => 'nullable|string|regex:/^[0-9a-fA-F\-]{36}$/',
            'serie' => 'nullable|string|max:25',
            'folio' => 'nullable|string|max:40',
        ], [
            'uuid.regex' => 'El folio fiscal no cumple con el formato requerido.',
        ]);

        $rfc  = strtoupper(trim($request->rfc));
        $uuid = strtoupper(trim($request->uuid ?? ''));

        // Buscar el documento principal
        if (!empty($uuid)) {
            $principal = $this->buscarPorUUID($rfc, $uuid);
        } else {
            $serie = strtoupper(trim($request->serie ?? ''));
            $folio = trim($request->folio ?? '');
            if (empty($serie) && empty($folio)) {
                return response()->json(['error' => 'Ingrese UUID o Serie+Folio.'], 422);
            }
            $principal = $this->buscarPorSerieFolio($rfc, $serie, $folio);
        }

        if (!$principal) {
            return response()->json(['error' => 'No se encontró el documento.'], 404);
        }

        $uuidPrincipal = strtoupper((string) ($principal->_id ?? ''));

        // Construir red de documentos relacionados
        $docs = collect([$principal]);

        // 1. Documentos que el principal RELACIONA (cfdi:cfdirelacionados)
        $uuidsRelacionados = $this->extraerUUIDsRelacionados($principal);
        if (!empty($uuidsRelacionados)) {
            $relacionados = $this->buscarPorUUIDs($rfc, $uuidsRelacionados);
            $docs = $docs->merge($relacionados);
        }

        // 2. Documentos relacionados en complemento de pagos (doctorelacionado)
        if ($this->esComplementoPago($principal)) {
            $uuidsPago = $this->extraerUUIDsDoctoRelacionado($principal);
            if (!empty($uuidsPago)) {
                $docsPago = $this->buscarPorUUIDs($rfc, $uuidsPago);
                $docs = $docs->merge($docsPago);
            }
        }

        // 3. Documentos que RELACIONAN al principal (otros CFDIs que lo listan en cfdirelacionados)
        $queLoCitan = $this->buscarQueLoCitan($rfc, $uuidPrincipal);
        $docs = $docs->merge($queLoCitan);

        // 4. Complementos de pago que lo incluyen como doctorelacionado
        $complementosPago = $this->buscarComplementosPago($rfc, $uuidPrincipal);
        $docs = $docs->merge($complementosPago);

        // Eliminar duplicados por _id
        $docs = $docs->unique(fn($d) => strtoupper((string) ($d->_id ?? '')));

        // Estado actual de cada documento en el SAT (web service, sin FIEL)
        $enVivo = $estadoEnVivo->consultar($rfc, 'Emitidas', $docs);

        // Mapear a vista
        $resultado = $docs->map(function ($doc) use ($uuidPrincipal, $rfc, $enVivo) {
            $comp     = (array) ($doc->comprobante ?? []);
            $emisor   = $comp['cfdi:emisor']   ?? [];
            $receptor = $comp['cfdi:receptor'] ?? [];
            $tfd      = $comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? [];
            $impuestos = $comp['cfdi:impuestos'] ?? [];
            $tipo     = strtoupper($comp['@tipodecomprobante'] ?? '');
            $docUuid  = strtoupper((string) ($doc->_id ?? ''));

            // Total y forma de pago para complementos de pago
            $total    = (float) ($comp['@total'] ?? 0);
            $formaPago = $comp['@formapago'] ?? '';
            if ($tipo === 'P') {
                $ver      = isset($comp['cfdi:complemento']['pago20:pagos']) ? '20' : '10';
                $pagoNodo = $comp['cfdi:complemento']["pago$ver:pagos"]["pago$ver:pago"] ?? [];
                $total    = (float) ($pagoNodo['@monto'] ?? $total);
                // pago 2.0 usa @formadepagop; pago 1.0 usa @formadepago
                $formaPago = $pagoNodo['@formadepagop'] ?? $pagoNodo['@formadepago'] ?? $formaPago;
            }

            $categoria = EmitidaMapper::obtenerCategoria($comp);

            // Relación con el principal
            $relacion = 'Principal';
            if ($docUuid !== $uuidPrincipal) {
                $tipoRel = $comp['cfdi:cfdirelacionados']['@tiporelacion'] ?? '';
                $relacion = $tipoRel ? "Relacionado ($tipoRel)" : 'Relacionado';
                if ($tipo === 'P') {
                    $relacion = 'Complemento de Pago';
                }
            }

            return EstadoRedEnVivoService::camposEstado($doc, $enVivo) + [
                'es_principal'    => $docUuid === $uuidPrincipal,
                'relacion'        => $relacion,
                'categoria'       => $categoria,
                'tipo'            => $tipo,
                'metodo_pago'     => $comp['@metodopago'] ?? '',
                'forma_pago'      => $formaPago,
                'fecha'           => str_replace('T', ' ', $comp['@fecha'] ?? ''),
                'serie'           => $comp['@serie'] ?? '',
                'folio'           => $comp['@folio'] ?? '',
                'uuid'            => $docUuid,
                'receptor'        => $receptor['@nombre'] ?? '',
                'receptor_rfc'    => $receptor['@rfc']    ?? '',
                'subtotal'        => (float) ($comp['@subtotal']  ?? 0),
                'iva'             => (float) ($impuestos['@totalimpuestostrasladados'] ?? 0),
                'descuento'       => (float) ($comp['@descuento'] ?? 0),
                'total'           => $total,
                'fecha_cancelacion'=> $doc['@fechadecancelacion'] ?? '',
                'tipo_relacion_cfdi' => $comp['cfdi:cfdirelacionados']['@tiporelacion'] ?? '',
                'url_pdf'           => $this->getProxyUrl($rfc, $comp['@fecha'] ?? '', $docUuid, 'EmitidasSAT', 'pdf'),
                'url_xml'           => $this->getProxyUrl($rfc, $comp['@fecha'] ?? '', $docUuid, 'EmitidasSAT', 'xml'),
                'url_acuse_solicitud'   => route('emitidas.acuse-cancelacion', ['rfc' => $rfc, 'uuid' => $docUuid, 'tipo' => 'solicitud']),
                'url_acuse_cancelacion' => route('emitidas.acuse-cancelacion', ['rfc' => $rfc, 'uuid' => $docUuid, 'tipo' => 'cancelacion']),
                'url_info_sat'          => route('emitidas.info-sat', ['rfc' => $rfc, 'uuid' => $docUuid]),
            ];
        })->values()->toArray();

        return response()->json($resultado);
    }

    // -------------------------------------------------------------------------
    // Helpers privados
    // -------------------------------------------------------------------------

    // -------------------------------------------------------------------------
    // Proxy OBS
    // -------------------------------------------------------------------------

    /**
     * Genera la URL del proxy para un archivo en Huawei OBS.
     * Ruta en OBS: {rfc}/{coleccion}/{year}/{month}/{uuid}.{ext}
     */
    private function getProxyUrl(string $rfc, string $fecha, string $uuid, string $coleccion, string $ext): ?string
    {
        if (empty($uuid) || empty($fecha)) return null;

        $year  = substr($fecha, 0, 4);
        $month = substr($fecha, 5, 2);

        if (!$year || !$month) return null;

        return route('cfdi.proxy', [
            'rfc'       => strtoupper($rfc),
            'coleccion' => $coleccion,
            'year'      => $year,
            'month'     => $month,
            'filename'  => strtoupper($uuid) . '.' . $ext,
        ]);
    }

    /**
     * Proxy para servir archivos PDF/XML desde Huawei OBS.
     * Descarga el archivo en memoria y lo sirve con Content-Disposition: inline.
     */
    public function proxyFile(string $rfc, string $coleccion, string $year, string $month, string $filename)
    {
        // Validar colección permitida para prevenir path traversal
        $coleccionesPermitidas = ['EmitidasSAT', 'RecibidasSAT'];
        if (!in_array($coleccion, $coleccionesPermitidas, true)) {
            abort(400, 'Colección no válida.');
        }

        // Validar formato del filename (UUID + extensión)
        if (!preg_match('/^([A-F0-9\-]{36})\.(pdf|xml)$/i', $filename, $matches)) {
            abort(400, 'Nombre de archivo no válido.');
        }

        // UUID en mayúsculas, extensión en minúsculas (OBS es case-sensitive)
        $uuidPart = strtoupper($matches[1]);
        $extPart  = strtolower($matches[2]);
        $path = strtoupper($rfc) . '/' . $coleccion . '/' . $year . '/' . $month . '/' . $uuidPart . '.' . $extPart;

        $disk = Storage::disk('s3');

        // Verificar existencia fuera del try para no convertir 404 en 500
        try {
            $exists = $disk->exists($path);
        } catch (\Throwable $e) {
            \Log::error('proxyFile: error al verificar existencia', ['path' => $path, 'error' => $e->getMessage()]);
            abort(500, 'Error al conectar con el almacenamiento.');
        }

        if (!$exists) {
            // Respaldo: si el PDF no está en el bucket, generar una representación
            // impresa a partir del XML del CFDI (cualquier tipo: I, E, P, N, T).
            if ($extPart === 'pdf') {
                $pdf = $this->generarPdfDesdeXml($disk, $rfc, $coleccion, $year, $month, $uuidPart);
                if ($pdf !== null) {
                    return response($pdf, 200)
                        ->header('Content-Type', 'application/pdf')
                        ->header('Content-Disposition', 'inline; filename="' . $uuidPart . '.pdf"')
                        ->header('Cache-Control', 'private, max-age=3600');
                }
            }
            abort(404, 'Archivo no encontrado.');
        }

        try {
            $content  = $disk->get($path);
            $mimeType = $extPart === 'pdf' ? 'application/pdf' : 'application/xml';

            return response($content, 200)
                ->header('Content-Type', $mimeType)
                ->header('Content-Disposition', 'inline; filename="' . $uuidPart . '.' . $extPart . '"')
                ->header('Cache-Control', 'private, max-age=3600');

        } catch (\Throwable $e) {
            \Log::error('proxyFile: error al descargar archivo', ['path' => $path, 'error' => $e->getMessage()]);
            abort(500, 'Error al cargar el archivo.');
        }
    }

    /**
     * Genera una representación impresa (PDF) del CFDI a partir de su XML
     * en el bucket. Devuelve los bytes del PDF o null si no es posible.
     */
    private function generarPdfDesdeXml(
        \Illuminate\Contracts\Filesystem\Filesystem $disk,
        string $rfc,
        string $coleccion,
        string $year,
        string $month,
        string $uuid
    ): ?string {
        $xmlPath = strtoupper($rfc) . '/' . $coleccion . '/' . $year . '/' . $month . '/' . $uuid . '.xml';

        try {
            if (!$disk->exists($xmlPath)) {
                return null;
            }
            $xml = $disk->get($xmlPath);
        } catch (\Throwable $e) {
            \Log::warning('proxyFile: no se pudo obtener XML para generar PDF', [
                'path' => $xmlPath, 'error' => $e->getMessage(),
            ]);
            return null;
        }

        try {
            return (new \App\Services\CfdiPdfRenderer())->renderFromXml($xml);
        } catch (\Throwable $e) {
            \Log::error('proxyFile: error al generar PDF desde XML', [
                'path' => $xmlPath, 'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    private function configurarMongoDB(string $rfc): void
    {
        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');
    }

    private function buscarPorUUID(string $rfc, string $uuid): ?Emitida
    {
        $this->configurarMongoDB($rfc);
        return Emitida::where('_id', $uuid)->first();
    }

    private function buscarPorSerieFolio(string $rfc, string $serie, string $folio): ?Emitida
    {
        $this->configurarMongoDB($rfc);
        $query = Emitida::query();
        if ($serie) $query->where('comprobante.@serie', $serie);
        if ($folio) $query->where('comprobante.@folio', $folio);
        return $query->first();
    }

    private function buscarPorUUIDs(string $rfc, array $uuids): \Illuminate\Database\Eloquent\Collection
    {
        $this->configurarMongoDB($rfc);
        return Emitida::whereIn('_id', array_values(array_unique($uuids)))->get();
    }

    private function extraerUUIDsRelacionados(Emitida $doc): array
    {
        $comp  = (array) ($doc->comprobante ?? []);
        $rel   = $comp['cfdi:cfdirelacionados'] ?? [];
        $items = $rel['cfdi:cfdirelacionado']   ?? [];
        if (empty($items)) return [];

        if (isset($items['@uuid'])) return [strtoupper($items['@uuid'])];

        $uuids = [];
        foreach ((array) $items as $r) {
            if (isset($r['@uuid'])) $uuids[] = strtoupper($r['@uuid']);
        }
        return $uuids;
    }

    private function esComplementoPago(Emitida $doc): bool
    {
        $comp = (array) ($doc->comprobante ?? []);
        return strtoupper($comp['@tipodecomprobante'] ?? '') === 'P';
    }

    private function extraerUUIDsDoctoRelacionado(Emitida $doc): array
    {
        $comp = (array) ($doc->comprobante ?? []);
        $ver  = isset($comp['cfdi:complemento']['pago20:pagos']) ? '20' : '10';
        $pagos = $comp['cfdi:complemento']["pago$ver:pagos"]["pago$ver:pago"]["pago$ver:doctorelacionado"] ?? [];
        if (empty($pagos)) return [];

        if (isset($pagos['@iddocumento'])) return [strtoupper($pagos['@iddocumento'])];

        $uuids = [];
        foreach ((array) $pagos as $p) {
            if (isset($p['@iddocumento'])) $uuids[] = strtoupper($p['@iddocumento']);
        }
        return $uuids;
    }

    private function buscarQueLoCitan(string $rfc, string $uuid): \Illuminate\Database\Eloquent\Collection
    {
        $this->configurarMongoDB($rfc);
        return Emitida::where(
            'comprobante.cfdi:cfdirelacionados.cfdi:cfdirelacionado.@uuid', $uuid
        )->get();
    }

    private function buscarComplementosPago(string $rfc, string $uuid): \Illuminate\Database\Eloquent\Collection
    {
        $this->configurarMongoDB($rfc);
        return Emitida::where(function ($q) use ($uuid) {
            $q->where('comprobante.cfdi:complemento.pago10:pagos.pago10:pago.pago10:doctorelacionado.@iddocumento', $uuid)
              ->orWhere('comprobante.cfdi:complemento.pago20:pagos.pago20:pago.pago20:doctorelacionado.@iddocumento', $uuid);
        })->get();
    }
}

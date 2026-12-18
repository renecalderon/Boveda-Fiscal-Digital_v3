<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Recibida;
use App\Helpers\RecibidaMapper;
use App\Services\Sat\EstadoRedEnVivoService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;

class ConsultaCFDIRecibidasController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:reporte-recibidas');
    }

    public function index(Request $request)
    {
        $sucursales = auth()->user()->sucursales()->with('empresa')->get();

        $empresasDisponibles = $sucursales
            ->filter(fn($s) => $s->empresa !== null)
            ->map(fn($s) => $s->empresa)
            ->unique('id')
            ->sortBy('razonsocial')
            ->values();

        $preRfc  = strtoupper(trim($request->query('rfc',  '')));
        $preUuid = strtoupper(trim($request->query('uuid', '')));

        return view('recibidas.consulta-cfdi', compact('empresasDisponibles', 'preRfc', 'preUuid'));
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

        $docs = collect([$principal]);

        // Documentos que el principal relaciona
        $uuidsRelacionados = $this->extraerUUIDsRelacionados($principal);
        if (!empty($uuidsRelacionados)) {
            $docs = $docs->merge($this->buscarPorUUIDs($rfc, $uuidsRelacionados));
        }

        // Documentos relacionados en complemento de pagos
        if ($this->esComplementoPago($principal)) {
            $uuidsPago = $this->extraerUUIDsDoctoRelacionado($principal);
            if (!empty($uuidsPago)) {
                $docs = $docs->merge($this->buscarPorUUIDs($rfc, $uuidsPago));
            }
        }

        // Documentos que citan al principal en cfdirelacionados
        $docs = $docs->merge($this->buscarQueLoCitan($rfc, $uuidPrincipal));

        // Complementos de pago que lo incluyen como doctorelacionado
        $docs = $docs->merge($this->buscarComplementosPago($rfc, $uuidPrincipal));

        $docs = $docs->unique(fn($d) => strtoupper((string) ($d->_id ?? '')));

        // Estado actual de cada documento en el SAT (web service, sin FIEL)
        $enVivo = $estadoEnVivo->consultar($rfc, 'Recibidas', $docs);

        $resultado = $docs->map(function ($doc) use ($uuidPrincipal, $rfc, $enVivo) {
            $comp      = (array) ($doc->comprobante ?? []);
            $emisor    = $comp['cfdi:emisor']   ?? [];
            $receptor  = $comp['cfdi:receptor'] ?? [];
            $tfd       = $comp['cfdi:complemento']['tfd:timbrefiscaldigital'] ?? [];
            $impuestos = $comp['cfdi:impuestos'] ?? [];
            $tipo      = strtoupper($comp['@tipodecomprobante'] ?? '');
            $docUuid   = strtoupper((string) ($doc->_id ?? ''));

            $total     = (float) ($comp['@total'] ?? 0);
            $formaPago = $comp['@formapago'] ?? '';
            if ($tipo === 'P') {
                $ver       = isset($comp['cfdi:complemento']['pago20:pagos']) ? '20' : '10';
                $pagoNodo  = $comp['cfdi:complemento']["pago$ver:pagos"]["pago$ver:pago"] ?? [];
                $total     = (float) ($pagoNodo['@monto'] ?? $total);
                // pago 2.0 usa @formadepagop; pago 1.0 usa @formadepago
                $formaPago = $pagoNodo['@formadepagop'] ?? $pagoNodo['@formadepago'] ?? $formaPago;
            }

            $categoria  = RecibidaMapper::obtenerCategoria($comp);
            $tipoRelCfdi = $comp['cfdi:cfdirelacionados']['@tiporelacion'] ?? '';

            $relacion = 'Principal';
            if ($docUuid !== $uuidPrincipal) {
                $relacion = $tipoRelCfdi ? "Relacionado ($tipoRelCfdi)" : 'Relacionado';
                if ($tipo === 'P') $relacion = 'Complemento de Pago';
            }

            return EstadoRedEnVivoService::camposEstado($doc, $enVivo) + [
                'es_principal'       => $docUuid === $uuidPrincipal,
                'relacion'           => $relacion,
                'categoria'          => $categoria,
                'tipo'               => $tipo,
                'metodo_pago'        => $comp['@metodopago'] ?? '',
                'forma_pago'         => $formaPago,
                'fecha'              => str_replace('T', ' ', $comp['@fecha'] ?? ''),
                'serie'              => $comp['@serie'] ?? '',
                'folio'              => $comp['@folio'] ?? '',
                'uuid'               => $docUuid,
                'emisor'             => $emisor['@nombre'] ?? '',
                'emisor_rfc'         => $emisor['@rfc']    ?? '',
                'receptor'           => $receptor['@nombre'] ?? '',
                'receptor_rfc'       => $receptor['@rfc']   ?? '',
                'subtotal'           => (float) ($comp['@subtotal']  ?? 0),
                'iva'                => (float) ($impuestos['@totalimpuestostrasladados'] ?? 0),
                'descuento'          => (float) ($comp['@descuento'] ?? 0),
                'total'              => $total,
                'fecha_cancelacion'  => $doc['@fechadecancelacion']  ?? '',
                'tipo_relacion_cfdi' => $tipoRelCfdi,
                'url_pdf'            => $this->getProxyUrl($rfc, $comp['@fecha'] ?? '', $docUuid, 'RecibidasSAT', 'pdf'),
                'url_xml'            => $this->getProxyUrl($rfc, $comp['@fecha'] ?? '', $docUuid, 'RecibidasSAT', 'xml'),
                // En recibidos el SAT sólo entrega el acuse de cancelación (el de solicitud es del emisor)
                'url_acuse_cancelacion' => route('recibidas.acuse-cancelacion', ['rfc' => $rfc, 'uuid' => $docUuid, 'tipo' => 'cancelacion']),
                'url_info_sat'          => route('recibidas.info-sat', ['rfc' => $rfc, 'uuid' => $docUuid]),
            ];
        })->values()->toArray();

        return response()->json($resultado);
    }

    // -------------------------------------------------------------------------
    // Helpers privados
    // -------------------------------------------------------------------------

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

    private function configurarMongoDB(string $rfc): void
    {
        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');
    }

    private function buscarPorUUID(string $rfc, string $uuid): ?Recibida
    {
        $this->configurarMongoDB($rfc);
        return Recibida::where('_id', $uuid)->first();
    }

    private function buscarPorSerieFolio(string $rfc, string $serie, string $folio): ?Recibida
    {
        $this->configurarMongoDB($rfc);
        $query = Recibida::query();
        if ($serie) $query->where('comprobante.@serie', $serie);
        if ($folio) $query->where('comprobante.@folio', $folio);
        return $query->first();
    }

    private function buscarPorUUIDs(string $rfc, array $uuids): \Illuminate\Database\Eloquent\Collection
    {
        $this->configurarMongoDB($rfc);
        return Recibida::whereIn('_id', array_values(array_unique($uuids)))->get();
    }

    private function extraerUUIDsRelacionados(Recibida $doc): array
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

    private function esComplementoPago(Recibida $doc): bool
    {
        $comp = (array) ($doc->comprobante ?? []);
        return strtoupper($comp['@tipodecomprobante'] ?? '') === 'P';
    }

    private function extraerUUIDsDoctoRelacionado(Recibida $doc): array
    {
        $comp  = (array) ($doc->comprobante ?? []);
        $ver   = isset($comp['cfdi:complemento']['pago20:pagos']) ? '20' : '10';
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
        return Recibida::where(
            'comprobante.cfdi:cfdirelacionados.cfdi:cfdirelacionado.@uuid', $uuid
        )->get();
    }

    private function buscarComplementosPago(string $rfc, string $uuid): \Illuminate\Database\Eloquent\Collection
    {
        $this->configurarMongoDB($rfc);
        return Recibida::where(function ($q) use ($uuid) {
            $q->where('comprobante.cfdi:complemento.pago10:pagos.pago10:pago.pago10:doctorelacionado.@iddocumento', $uuid)
              ->orWhere('comprobante.cfdi:complemento.pago20:pagos.pago20:pago.pago20:doctorelacionado.@iddocumento', $uuid);
        })->get();
    }
}

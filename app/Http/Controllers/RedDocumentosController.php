<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Emitida;
use App\Models\Recibida;
use App\Helpers\EmitidaMapper;
use App\Helpers\RecibidaMapper;
use App\Services\Sat\ConsultaEstadoCfdiService;
use App\Services\Sat\EstadoCfdiActualizador;
use Illuminate\Support\Facades\Config;

class RedDocumentosController extends Controller
{
    public function buscar(
        Request $request,
        ConsultaEstadoCfdiService $consultaEstado,
        EstadoCfdiActualizador $actualizador
    ) {
        $request->validate([
            'rfc'  => 'required|string|max:13',
            'uuid' => 'required|string|regex:/^[0-9a-fA-F\-]{36}$/',
            'tipo' => 'required|in:emitidas,recibidas',
        ], [
            'uuid.regex' => 'El folio fiscal no cumple con el formato requerido.',
        ]);

        $rfc       = strtoupper(trim($request->rfc));
        $uuid      = strtoupper(trim($request->uuid));
        $esEmitida = $request->tipo === 'emitidas';
        $coleccion = $esEmitida ? 'EmitidasSAT' : 'RecibidasSAT';

        $this->configurarMongoDB($rfc);

        $principal = $esEmitida
            ? Emitida::where('_id', $uuid)->first()
            : Recibida::where('_id', $uuid)->first();

        if (!$principal) {
            return response()->json(['error' => 'No se encontró el documento.'], 404);
        }

        $uuidPrincipal = strtoupper((string) ($principal->_id ?? ''));

        $docs = collect([$principal]);

        // 1. Documentos que el principal relaciona (cfdi:cfdirelacionados)
        $uuidsRelacionados = $this->extraerUUIDsRelacionados($principal);
        if (!empty($uuidsRelacionados)) {
            $docs = $docs->merge($this->buscarPorUUIDs($rfc, $uuidsRelacionados, $esEmitida));
        }

        // 2. Documentos en complemento de pagos (doctorelacionado)
        if ($this->esComplementoPago($principal)) {
            $uuidsPago = $this->extraerUUIDsDoctoRelacionado($principal);
            if (!empty($uuidsPago)) {
                $docs = $docs->merge($this->buscarPorUUIDs($rfc, $uuidsPago, $esEmitida));
            }
        }

        // 3. Documentos que citan al principal en cfdirelacionados
        $docs = $docs->merge($this->buscarQueLoCitan($rfc, $uuidPrincipal, $esEmitida));

        // 4. Complementos de pago que lo incluyen como doctorelacionado
        $docs = $docs->merge($this->buscarComplementosPago($rfc, $uuidPrincipal, $esEmitida));

        $docs = $docs->unique(fn($d) => strtoupper((string) ($d->_id ?? '')));

        // Refresca el estado en vivo contra el SAT: sólo Vigente → Cancelado.
        $this->actualizarEstadoEnVivo($rfc, $esEmitida, $docs, $consultaEstado, $actualizador);

        $resultado = $docs->map(function ($doc) use ($uuidPrincipal, $rfc, $coleccion, $esEmitida) {
            $comp      = (array) ($doc->comprobante ?? []);
            $emisor    = $comp['cfdi:emisor']   ?? [];
            $receptor  = $comp['cfdi:receptor'] ?? [];
            $impuestos = $comp['cfdi:impuestos'] ?? [];
            $tipo      = strtoupper($comp['@tipodecomprobante'] ?? '');
            $docUuid   = strtoupper((string) ($doc->_id ?? ''));

            $total     = (float) ($comp['@total'] ?? 0);
            $formaPago = $comp['@formapago'] ?? '';
            if ($tipo === 'P') {
                $ver       = isset($comp['cfdi:complemento']['pago20:pagos']) ? '20' : '10';
                $pagoNodo  = $comp['cfdi:complemento']["pago$ver:pagos"]["pago$ver:pago"] ?? [];
                $total     = (float) ($pagoNodo['@monto'] ?? $total);
                $formaPago = $pagoNodo['@formadepagop'] ?? $pagoNodo['@formadepago'] ?? $formaPago;
            }

            $tipoRelCfdi = $comp['cfdi:cfdirelacionados']['@tiporelacion'] ?? '';
            $relacion = 'Principal';
            if ($docUuid !== $uuidPrincipal) {
                $relacion = $tipoRelCfdi ? "Relacionado ($tipoRelCfdi)" : 'Relacionado';
                if ($tipo === 'P') $relacion = 'Complemento de Pago';
            }

            $categoria = $esEmitida
                ? EmitidaMapper::obtenerCategoria($comp)
                : RecibidaMapper::obtenerCategoria($comp);

            // Contraparte: receptor en emitidas, emisor en recibidas
            $contraparte    = $esEmitida ? ($receptor['@nombre'] ?? '') : ($emisor['@nombre'] ?? '');
            $contraparteRfc = $esEmitida ? ($receptor['@rfc']    ?? '') : ($emisor['@rfc']    ?? '');

            return [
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
                'contraparte'        => $contraparte,
                'contraparte_rfc'    => $contraparteRfc,
                'subtotal'           => (float) ($comp['@subtotal'] ?? 0),
                'iva'                => (float) ($impuestos['@totalimpuestostrasladados'] ?? 0),
                'descuento'          => (float) ($comp['@descuento'] ?? 0),
                'total'              => $total,
                'estado_sat'         => $doc['@estadosat']          ?? '',
                'fecha_cancelacion'  => $doc['@fechadecancelacion'] ?? '',
                'tipo_relacion_cfdi' => $tipoRelCfdi,
                'url_pdf'            => $this->getProxyUrl($rfc, $comp['@fecha'] ?? '', $docUuid, $coleccion, 'pdf'),
                'url_xml'            => $this->getProxyUrl($rfc, $comp['@fecha'] ?? '', $docUuid, $coleccion, 'xml'),
            ];
        })->values()->toArray();

        return response()->json($resultado);
    }

    // -------------------------------------------------------------------------
    // Helpers privados
    // -------------------------------------------------------------------------

    /**
     * Consulta al SAT (web service público, sin FIEL) el estado en vivo de los
     * documentos de la red y, cuando el SAT reporta Cancelado, marca únicamente
     * @estadosat = "Cancelado" (sin @fechadecancelacion). Sólo se revisan los
     * que aún no están cancelados: nunca se degrada un Cancelado a Vigente. El
     * cambio se refleja en los modelos en memoria (para la respuesta) y se
     * persiste en Mongo para beneficiar futuras consultas.
     */
    private function actualizarEstadoEnVivo(
        string $rfc,
        bool $esEmitida,
        \Illuminate\Support\Collection $docs,
        ConsultaEstadoCfdiService $consultaEstado,
        EstadoCfdiActualizador $actualizador
    ): void {
        $cancelados = [];

        foreach ($docs as $doc) {
            if (strcasecmp((string) ($doc['@estadosat'] ?? ''), 'Cancelado') === 0) {
                continue;
            }

            $comp = (array) ($doc->comprobante ?? []);
            $uuid = strtoupper((string) ($doc->_id ?? ''));

            if ($consultaEstado->estaCancelado($comp, $uuid)) {
                $doc['@estadosat'] = 'Cancelado';   // se refleja en la respuesta
                $cancelados[] = ['uuid' => $uuid];  // sin fechaCancelacion
            }
        }

        if (!empty($cancelados)) {
            $tipo = $esEmitida ? 'Emitidas' : 'Recibidas';
            $actualizador->marcarCancelados($rfc, $tipo, $cancelados);
        }
    }

    private function configurarMongoDB(string $rfc): void
    {
        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');
    }

    private function buscarPorUUIDs(string $rfc, array $uuids, bool $esEmitida): \Illuminate\Database\Eloquent\Collection
    {
        $this->configurarMongoDB($rfc);
        return $esEmitida
            ? Emitida::whereIn('_id', array_values(array_unique($uuids)))->get()
            : Recibida::whereIn('_id', array_values(array_unique($uuids)))->get();
    }

    private function extraerUUIDsRelacionados($doc): array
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

    private function esComplementoPago($doc): bool
    {
        $comp = (array) ($doc->comprobante ?? []);
        return strtoupper($comp['@tipodecomprobante'] ?? '') === 'P';
    }

    private function extraerUUIDsDoctoRelacionado($doc): array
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

    private function buscarQueLoCitan(string $rfc, string $uuid, bool $esEmitida): \Illuminate\Database\Eloquent\Collection
    {
        $this->configurarMongoDB($rfc);
        $where = ['comprobante.cfdi:cfdirelacionados.cfdi:cfdirelacionado.@uuid' => $uuid];
        return $esEmitida ? Emitida::where($where)->get() : Recibida::where($where)->get();
    }

    private function buscarComplementosPago(string $rfc, string $uuid, bool $esEmitida): \Illuminate\Database\Eloquent\Collection
    {
        $this->configurarMongoDB($rfc);
        $callback = function ($q) use ($uuid) {
            $q->where('comprobante.cfdi:complemento.pago10:pagos.pago10:pago.pago10:doctorelacionado.@iddocumento', $uuid)
              ->orWhere('comprobante.cfdi:complemento.pago20:pagos.pago20:pago.pago20:doctorelacionado.@iddocumento', $uuid);
        };
        return $esEmitida ? Emitida::where($callback)->get() : Recibida::where($callback)->get();
    }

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
}

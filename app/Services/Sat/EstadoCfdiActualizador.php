<?php

namespace App\Services\Sat;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use MongoDB\Database;

/**
 * Operaciones sobre MongoDB para el módulo "Actualizar estado".
 *
 * Todo se ejecuta contra la base de datos del RFC (una BD por RFC), igual que
 * el resto de los módulos: se apunta la conexión 'mongodb' al RFC y se usa el
 * driver nativo para escrituras masivas.
 */
class EstadoCfdiActualizador
{
    /**
     * Devuelve los documentos del rango cuyo @estadosat aún NO es "Vigente" ni
     * "Cancelado" (no existe o tiene otro valor) junto con los datos mínimos
     * para consultar su estado en el SAT (expresión impresa: emisor, receptor,
     * total, versión y sello). ($nin también hace match cuando el campo no
     * existe.) No modifica nada: sólo lista los candidatos a verificar.
     *
     * @return array<int,array{uuid:string,comprobante:array}>
     */
    public function candidatosNormalizacion(string $rfc, string $coleccion, string $fi, string $ff): array
    {
        return $this->buscarComprobantes($rfc, $coleccion, $this->filtroRango($fi, $ff) + [
            '@estadosat' => ['$nin' => ['Vigente', 'Cancelado']],
        ]);
    }

    /**
     * Documentos del rango marcados como "Cancelado" pero SIN
     * @fechadecancelacion. Es la huella de una marcación masiva errónea: cuando
     * la cancelación es real el SAT la acompaña siempre de su fecha, así que un
     * "Cancelado" sin fecha proviene de un renglón que el portal devolvió sin
     * estar cancelado. Devuelve los datos mínimos para reverificar el estado en
     * el web service público. No modifica nada.
     *
     * @return array<int,array{uuid:string,comprobante:array}>
     */
    public function canceladosSinFecha(string $rfc, string $coleccion, ?string $fi = null, ?string $ff = null): array
    {
        return $this->buscarComprobantes($rfc, $coleccion, $this->filtroRango($fi, $ff) + [
            '@estadosat' => 'Cancelado',
            '$or'        => $this->sinFechaCancelacion(),
        ]);
    }

    /**
     * Conteos del rango para auditar el alcance de una marcación errónea.
     *
     * @return array{total:int,cancelados:int,sin_fecha:int}
     */
    public function resumenCancelados(string $rfc, string $coleccion, ?string $fi = null, ?string $ff = null): array
    {
        $rango     = $this->filtroRango($fi, $ff);
        $col       = $this->db($rfc)->getCollection($coleccion);
        $cancelado = $rango + ['@estadosat' => 'Cancelado'];

        return [
            'total'      => $col->countDocuments($rango),
            'cancelados' => $col->countDocuments($cancelado),
            'sin_fecha'  => $col->countDocuments($cancelado + ['$or' => $this->sinFechaCancelacion()]),
        ];
    }

    /** Número de documentos del rango (denominador de las cotas de cordura). */
    public function contarEnRango(string $rfc, string $coleccion, string $fi, string $ff): int
    {
        return $this->db($rfc)->getCollection($coleccion)->countDocuments($this->filtroRango($fi, $ff));
    }

    /** Obtiene de la bóveda los datos mínimos para consultar un UUID en el SAT. */
    public function comprobanteParaConsulta(string $rfc, string $coleccion, string $uuid): ?array
    {
        $documentos = $this->buscarComprobantes($rfc, $coleccion, ['_id' => strtoupper(trim($uuid))]);

        return $documentos[0]['comprobante'] ?? null;
    }

    /**
     * Ejecuta la búsqueda con la proyección mínima que necesita la consulta al
     * web service del SAT (expresión impresa: emisor, receptor, total, versión
     * y sello).
     *
     * @return array<int,array{uuid:string,comprobante:array}>
     */
    private function buscarComprobantes(string $rfc, string $coleccion, array $filtro): array
    {
        $cursor = $this->db($rfc)->getCollection($coleccion)->find(
            $filtro,
            [
                'projection' => [
                    'comprobante.@version'           => 1,
                    'comprobante.@total'             => 1,
                    'comprobante.@sello'             => 1,
                    'comprobante.@fecha'             => 1,
                    'comprobante.cfdi:emisor.@rfc'   => 1,
                    'comprobante.cfdi:receptor.@rfc' => 1,
                ],
                'typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array'],
            ]
        );

        $encontrados = [];
        foreach ($cursor as $doc) {
            $uuid = strtoupper((string) ($doc['_id'] ?? ''));
            if ($uuid === '') {
                continue;
            }
            $encontrados[] = [
                'uuid'        => $uuid,
                'comprobante' => (array) ($doc['comprobante'] ?? []),
            ];
        }

        return $encontrados;
    }

    /** Filtro por fecha de emisión; vacío cuando no se acota el periodo. */
    private function filtroRango(?string $fi, ?string $ff): array
    {
        if ($fi === null || $ff === null) {
            return [];
        }

        return ['comprobante.@fecha' => ['$gte' => $fi . 'T00:00:00', '$lte' => $ff . 'T23:59:59']];
    }

    /** Cláusulas que capturan un @fechadecancelacion ausente o vacío. */
    private function sinFechaCancelacion(): array
    {
        return [
            ['@fechadecancelacion' => ['$exists' => false]],
            ['@fechadecancelacion' => ''],
            ['@fechadecancelacion' => null],
        ];
    }

    /**
     * Fija @estadosat = "Vigente" para los UUIDs indicados (los _id se
     * almacenan en mayúsculas). Pensado para los candidatos que el SAT confirmó
     * como vigentes en la normalización.
     *
     * @param  array<int,string>  $uuids
     * @return int Documentos modificados.
     */
    public function marcarVigentes(string $rfc, string $coleccion, array $uuids): int
    {
        $uuids = array_values(array_unique(array_map('strtoupper', $uuids)));
        if ($uuids === []) {
            return 0;
        }

        $resultado = $this->db($rfc)->getCollection($coleccion)->updateMany(
            ['_id' => ['$in' => $uuids]],
            ['$set' => ['@estadosat' => 'Vigente']]
        );

        return $resultado->getModifiedCount();
    }

    /**
     * Marca como "Cancelado" (y fija @fechadecancelacion cuando el SAT la
     * proporciona) los UUIDs indicados. Para Emitidas actualiza EmitidasSAT y
     * Emitidas; para Recibidas, RecibidasSAT. Los _id se almacenan en mayúsculas.
     *
     * @param  array<int,array{uuid:string,fechaCancelacion?:string}>  $cancelados
     * @return int Número de CFDIs efectivamente modificados.
     */
    public function marcarCancelados(string $rfc, string $tipo, array $cancelados): int
    {
        $colecciones = $tipo === 'Emitidas' ? ['EmitidasSAT', 'Emitidas'] : ['RecibidasSAT'];
        $db = $this->db($rfc);

        $modificados = 0;
        foreach ($cancelados as $c) {
            $uuid = strtoupper((string) ($c['uuid'] ?? ''));
            if ($uuid === '') {
                continue;
            }

            // Segunda barrera (la primera está en SatScraperService): jamás se
            // marca como cancelado un renglón cuyo estado reportado no lo sea.
            // Sin la clave 'estado' se asume cancelado, para no romper a los
            // llamadores que ya resolvieron el estado por su cuenta.
            $estadoReportado = mb_strtolower(trim((string) ($c['estado'] ?? 'Cancelado')));
            if ($estadoReportado !== '' && !str_starts_with($estadoReportado, 'cancelado')) {
                continue;
            }

            $set = ['@estadosat' => 'Cancelado'];
            if (!empty($c['fechaCancelacion'])) {
                $set['@fechadecancelacion'] = $c['fechaCancelacion'];
            }

            $cambio = false;
            foreach ($colecciones as $coleccion) {
                $res = $db->getCollection($coleccion)->updateOne(
                    ['_id' => $uuid],
                    ['$set' => $set]
                );
                if ($res->getModifiedCount() > 0) {
                    $cambio = true;
                }
            }
            if ($cambio) {
                $modificados++;
            }
        }

        return $modificados;
    }

    /** Apunta la conexión 'mongodb' a la BD del RFC y devuelve el Database nativo. */
    private function db(string $rfc): Database
    {
        Config::set('database.connections.mongodb.database', $rfc);
        app('db')->purge('mongodb');

        return DB::connection('mongodb')->getDatabase();
    }
}

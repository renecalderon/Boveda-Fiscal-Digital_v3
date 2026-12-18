<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Recibida;
use App\Models\Proveedor;
use App\Models\Empresa;
use Carbon\Carbon;

class ImportaProveedores extends Command
{
    protected $signature = 'importa:proveedores';
    protected $description = 'Importa proveedores únicos de Recibida a la tabla proveedores';

    public function handle()
    {
        $fechaLimite = Carbon::now()->subYears(1)->toDateString();

        // 1. Obtener todos los RFCs de empresas
        $empresas = Empresa::pluck('rfc');
        if ($empresas->isEmpty()) {
            $this->info('No se encontraron empresas.');
            return;
        }

        $total = 0;
        foreach ($empresas as $rfcEmpresa) {
            $this->info("Procesando empresa: $rfcEmpresa");

            // 2. Cambiar la conexión de MongoDB dinámicamente
            config(['database.connections.mongodb.database' => $rfcEmpresa]);
            \DB::purge('mongodb'); // Limpiar la conexión para que tome la nueva base

            // 3. Obtener proveedores únicos de Recibida
            $proveedores = Recibida::where('comprobante.@fecha', '>=', $fechaLimite.'T00:00:00')
                ->get(['comprobante.cfdi:emisor.@rfc', 'comprobante.cfdi:emisor.@nombre'])
                ->groupBy('comprobante.cfdi:emisor.@rfc');

            foreach ($proveedores as $rfc => $items) {
                if (empty($items[0]['comprobante']['cfdi:emisor']['@nombre'])) {
                    $this->warn("RFC $rfc tiene el nombre vacío, saltando...");
                    continue;
                }

                $nombre = $items->first()['comprobante']['cfdi:emisor']['@nombre'] ?? 'SIN NOMBRE';

                // 4. Solo si no existe el proveedor para esta empresa
                if (!Proveedor::where('rfc', $rfc)->exists()) {
                    Proveedor::create([
                        'autorizar' => NULL,
                        'permitir_con_pagos_pendientes' => NULL,
                        'user_id' => NULL,
                        'nombre_comercial' => $nombre,
                        'razon_social' => $nombre,
                        'rfc' => $rfc,
                        'codigo_postal' => '39890',
                        'direccion' => 'DIRECCION DEL PROVEEDOR',
                        'telefono' => '55-123-4567',
                        'correo' => "$total@correo.com",
                        'observaciones' => NULL,
                        'tipo_proveedor_id' => 2,
                    ]);
                    $total++;
                    $this->info("Proveedor creado: $rfc - $nombre para empresa $rfcEmpresa");
                }
            }
        }

        $this->info("Total de proveedores importados: $total");
    }
}
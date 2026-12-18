<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class DatabaseSeeder extends Seeder
{
    public function run()
    {
        // Limpiar el caché de permisos de Spatie antes de sembrar
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $this->call([
            EmpresaSeeder::class,
            EmpresasAdicionalesSeeder::class,
            MarcaSeeder::class,
            SucursalSeeder::class,
            RegimenesFiscalesSeeder::class,
            UsosCfdiSeeder::class,
            UmasSeeder::class,
            IsanTarifasSeeder::class,
            ClavesVehicularesSeeder::class,
            ReglasIsanSeeder::class,
            SerieTiposSeeder::class,
            IntercambiosSerieTipoSeeder::class,
            RoleTableSeeder::class,
            UserTableSeeder::class,
            ReporteEmitidasPermissionSeeder::class,
            ReporteRecibidasPermissionSeeder::class,
            AnalisisIngresosPermissionSeeder::class,
            AnalisisFiscalPermissionSeeder::class,
            AnalisisRetencionesPermissionSeeder::class,
            ComplementosPagosEmitidasPermissionSeeder::class,
            RefacturacionesEmitidasPermissionSeeder::class,
            ComplementosPagosRecibidasPermissionSeeder::class,
            AnalisisPPDPermissionSeeder::class,
            AnalisisPUEPermissionSeeder::class,
            RetencionesConsolidadoPermissionSeeder::class,
            NominaSueldosPermissionSeeder::class,
            ConciliacionSatPermissionSeeder::class,
            CancelacionesRecibidasPermissionSeeder::class,
            ReporteSatVsErpPermissionSeeder::class,
            AsistenteCfdiPermissionSeeder::class,
            AnalisisNominaPermissionSeeder::class,
            PpdPendientesEmitidasPermissionSeeder::class,
            ActualizarEstadoPermissionSeeder::class,
            CredencialFielPermissionSeeder::class,
            DeterminacionImpuestosPermissionSeeder::class,
            UmaPermissionSeeder::class,
            IsanTarifaPermissionSeeder::class,
            SeriePermissionSeeder::class,
            ConteoCfdiPermissionSeeder::class,
            ContabilidadElectronicaPermissionSeeder::class,
            PpdPendientesPermissionSeeder::class,
            NovedadPermissionsSeeder::class,
            DeclaracionesSatPermissionSeeder::class,
            CancelacionesCfdiPermissionSeeder::class,
        ]);
    }
}

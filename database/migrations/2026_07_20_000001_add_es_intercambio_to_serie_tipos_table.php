<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Flag `es_intercambio` para el tipo de serie "Intercambios": ventas de unidades
 * NUEVAS a otras agencias. No pagan ISAN y NO se reclasifican a Seminuevos
 * (quedan como Factura PUE/PPD normal).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('serie_tipos', function (Blueprint $table) {
            $table->boolean('es_intercambio')->default(false)->after('es_seminuevo');
        });
    }

    public function down(): void
    {
        Schema::table('serie_tipos', function (Blueprint $table) {
            $table->dropColumn('es_intercambio');
        });
    }
};

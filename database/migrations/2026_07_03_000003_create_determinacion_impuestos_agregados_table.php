<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agregados mensuales del módulo "Determinación de Impuestos".
 *
 * Cachea, por RFC / ejercicio / mes / categoría, los totales que alimentan la
 * cédula "Ingresos para ISR" (y su columna ACUMULADO al mes de la consulta),
 * para no recorrer todo el ejercicio en Mongo cada vez que se consulta un mes.
 * El mes consultado se recalcula bajo demanda (botón "Recalcular"); los meses
 * previos del mismo ejercicio se leen de esta tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('determinacion_impuestos_agregados', function (Blueprint $table) {
            $table->id();
            $table->string('rfc', 20);
            $table->smallInteger('ejercicio');            // año YYYY
            $table->tinyInteger('mes');                   // 1-12
            $table->string('categoria', 60);              // Factura PUE, Factura Seminuevos PUE, Anticipo, ...
            $table->integer('num')->default(0);           // # de comprobantes vigentes
            $table->decimal('subtotal', 18, 2)->default(0); // @subtotal (sin ISAN)
            $table->decimal('isan', 18, 2)->default(0);     // ISAN (de la vista MSSQL; 0 mientras no exista)
            $table->decimal('iva', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->timestamp('calculado_at')->nullable();
            $table->timestamps();

            $table->unique(['rfc', 'ejercicio', 'mes', 'categoria'], 'det_imp_rfc_ejercicio_mes_cat_uq');
            $table->index(['rfc', 'ejercicio']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('determinacion_impuestos_agregados');
    }
};

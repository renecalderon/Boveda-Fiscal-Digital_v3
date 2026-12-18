<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Histórico de cálculos del módulo "Determinación de Impuestos". Cada corrida
 * (primera consulta o "Recalcular") se guarda como un registro nuevo con su
 * resultado serializado, quién la ejecutó y cuándo. El dashboard muestra el
 * último cálculo completado; los anteriores quedan como historial de auditoría.
 *
 * El cálculo (que recorre decenas de miles de CFDIs) corre en segundo plano,
 * para que el dashboard lea el resultado al instante sin agotar el timeout web.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('determinacion_impuestos_calculos', function (Blueprint $table) {
            $table->id();
            $table->string('rfc', 20);
            $table->unsignedSmallInteger('ejercicio');
            $table->unsignedTinyInteger('mes');
            $table->string('status', 20)->default('pending'); // pending | processing | completed | failed
            $table->longText('payload')->nullable();           // serialize($datos)
            $table->string('mensaje', 1000)->nullable();
            $table->timestamp('calculado_at')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();

            // Búsqueda del último cálculo por RFC/ejercicio/mes.
            $table->index(['rfc', 'ejercicio', 'mes', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('determinacion_impuestos_calculos');
    }
};

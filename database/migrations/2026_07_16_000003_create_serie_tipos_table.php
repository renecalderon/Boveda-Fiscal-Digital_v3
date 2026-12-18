<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tipos de serie (Nuevos, Seminuevos, Refacciones, Servicio, …). Cada serie de
 * una agencia pertenece a un tipo. Los flags gobiernan el cálculo del ISAN en la
 * determinación:
 *   - aplica_isan  → la serie es de vehículos Nuevos: se le calcula ISAN.
 *   - es_seminuevo → la serie es de Seminuevos: se reclasifica y no paga ISAN.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('serie_tipos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->unique();
            $table->boolean('aplica_isan')->default(false);
            $table->boolean('es_seminuevo')->default(false);
            $table->string('descripcion')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serie_tipos');
    }
};

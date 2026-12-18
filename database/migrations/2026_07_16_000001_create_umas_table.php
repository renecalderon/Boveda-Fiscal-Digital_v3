<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de la UMA (Unidad de Medida y Actualización) por año, junto con los
 * umbrales de la Ley Antilavado (LFPIORPI) expresados en número de UMAs:
 * "identificable" (aviso de identificación) y "reportable" (aviso). Se guarda
 * en BD para poder actualizarlo cada año cuando INEGI publica el nuevo valor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('umas', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('anio')->unique();
            $table->decimal('uma', 10, 2);
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->decimal('identificable', 12, 2);
            $table->decimal('reportable', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('umas');
    }
};

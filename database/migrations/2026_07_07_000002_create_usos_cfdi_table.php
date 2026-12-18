<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo c_UsoCFDI del SAT. Se guarda en BD (en vez de una constante) para
 * poder actualizarlo cuando el SAT agregue o cambie usos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usos_cfdi', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 5)->unique();
            $table->string('descripcion');
            $table->boolean('fisica')->default(false);
            $table->boolean('moral')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usos_cfdi');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reglas fiscales del ISAN por tipo de propulsión y ejercicio (separadas del
 * catálogo técnico catalogo_clave_vehicular). Solo se registran los casos con
 * tratamiento especial (exención o estímulo); la ausencia de fila = ISAN normal.
 * Hoy: híbridos y eléctricos (HEV/PHEV/EV/FCEV) exentos — Art. 8 fr. IV de la
 * Ley Federal del ISAN. Cuando la legislación cambie, se agregan/editan filas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reglas_isan', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('ejercicio');
            $table->string('tipo_propulsion', 20);
            $table->boolean('aplica_isan');                       // false = exento
            $table->boolean('tiene_estimulo')->default(false);
            $table->decimal('porcentaje_estimulo', 5, 2)->nullable();
            $table->string('fundamento_legal', 500)->nullable();
            $table->date('fecha_inicio')->nullable();
            $table->date('fecha_fin')->nullable();
            $table->timestamps();

            $table->unique(['ejercicio', 'tipo_propulsion']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reglas_isan');
    }
};

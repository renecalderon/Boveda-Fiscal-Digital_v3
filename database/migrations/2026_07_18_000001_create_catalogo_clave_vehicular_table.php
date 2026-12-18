<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de claves vehiculares del SAT (Anexo 15 "C. Código de claves
 * vehiculares"). Solo información técnica y de clasificación del vehículo; las
 * reglas fiscales del ISAN por propulsión/ejercicio viven aparte. Se usa para
 * resolver la propulsión de una factura (por su @clavevehicular del CFDI) en el
 * cálculo del ISAN del módulo Determinación de Impuestos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalogo_clave_vehicular', function (Blueprint $table) {
            $table->id();
            $table->string('clave_vehicular', 10)->unique();
            $table->string('empresa', 255)->nullable();
            $table->string('marca', 120)->nullable();
            $table->string('submarca', 120)->nullable();
            $table->string('modelo', 400)->nullable();
            $table->string('version', 600)->nullable();
            $table->text('descripcion_completa')->nullable();
            $table->string('motor', 150)->nullable();
            $table->decimal('cilindrada', 6, 2)->nullable();
            $table->integer('cilindros')->nullable();
            $table->string('transmision', 50)->nullable();
            $table->integer('puertas')->nullable();
            $table->string('tipo_propulsion', 20)->nullable();
            $table->boolean('es_gasolina')->default(false);
            $table->boolean('es_diesel')->default(false);
            $table->boolean('es_hibrido')->default(false);
            $table->boolean('es_hibrido_conectable')->default(false);
            $table->boolean('es_electrico')->default(false);
            $table->boolean('es_hidrogeno')->default(false);
            $table->boolean('requiere_revision_isan')->default(false);
            $table->string('observaciones', 500)->nullable();
            $table->timestamps();

            $table->index(['marca', 'modelo']);
            $table->index('tipo_propulsion');
            $table->index('requiere_revision_isan');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalogo_clave_vehicular');
    }
};

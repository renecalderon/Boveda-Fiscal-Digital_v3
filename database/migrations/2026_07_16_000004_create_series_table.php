<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Series de facturación por agencia (Sucursal). Cada serie (comprobante.@serie
 * del CFDI) se asocia a una sucursal y a un tipo (Nuevos/Seminuevos/…). La
 * determinación cruza por RFC (empresa de la sucursal) + serie para saber si una
 * factura de vehículo es Nuevo (calcula ISAN) o Seminuevo (no).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('series', function (Blueprint $table) {
            $table->id();
            $table->string('serie', 50);
            $table->foreignId('serie_tipo_id')->constrained('serie_tipos')->restrictOnDelete();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->string('descripcion')->nullable();
            $table->timestamps();

            $table->unique(['sucursal_id', 'serie']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('series');
    }
};

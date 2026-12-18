<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCancelacionesRecibidasTable extends Migration
{
    public function up()
    {
        Schema::create('cancelaciones_recibidas', function (Blueprint $table) {
            $table->id();

            // Identificación de la solicitud
            $table->string('rfc_receptor', 13)->index();   // empresa nuestra (receptor)
            $table->string('uuid', 36);                     // folio fiscal del CFDI
            $table->string('rfc_emisor', 13)->nullable();   // proveedor que solicita
            $table->string('nombre_emisor', 254)->nullable();
            $table->string('serie', 25)->nullable();
            $table->string('folio', 40)->nullable();
            $table->decimal('total', 18, 2)->nullable();
            $table->dateTime('fecha_solicitud')->nullable();
            $table->string('motivo', 2)->nullable();        // 01..04 (catálogo SAT)
            $table->string('folio_sustitucion', 36)->nullable();

            // Estado y decisión
            $table->string('estatus', 20)->default('pendiente'); // pendiente|aceptada|rechazada|expirada
            $table->string('decision', 2)->nullable();           // 1=acepta, 2=rechaza
            $table->unsignedBigInteger('respondido_por')->nullable();
            $table->dateTime('respondido_at')->nullable();

            // Acuse devuelto por el PAC
            $table->longText('acuse')->nullable();
            $table->string('acuse_codigo', 50)->nullable();
            $table->string('acuse_mensaje', 500)->nullable();
            $table->json('acuse_raw')->nullable();

            // Carga original de Edicom (diagnóstico)
            $table->json('raw')->nullable();

            $table->timestamps();

            $table->unique(['rfc_receptor', 'uuid']);
            $table->index(['rfc_receptor', 'estatus']);

            $table->foreign('respondido_por')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down()
    {
        Schema::dropIfExists('cancelaciones_recibidas');
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Control de reintentos de descarga de adjuntos PLD. Un adjunto que el SAT
 * devuelve vacío config('pld.max_intentos_adjunto_vacio') veces se marca con
 * vacio_en_sat_at y deja de reintentarse.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pld_notificacion_documentos', function (Blueprint $table) {
            $table->unsignedTinyInteger('intentos_descarga')->default(0)->after('descargado_at');
            $table->dateTime('vacio_en_sat_at')->nullable()->after('intentos_descarga');
        });
    }

    public function down(): void
    {
        Schema::table('pld_notificacion_documentos', function (Blueprint $table) {
            $table->dropColumn(['intentos_descarga', 'vacio_en_sat_at']);
        });
    }
};

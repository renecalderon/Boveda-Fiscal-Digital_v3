<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSatListasTable extends Migration
{
    public function up()
    {
        // ── Artículo 69-B (EFOS) ──────────────────────────────────────────────
        // Empresas que facturan operaciones simuladas (lista negra principal)
        Schema::create('sat_lista_69b', function (Blueprint $table) {
            $table->id();
            $table->string('rfc', 20)->index();
            $table->string('nombre', 300)->nullable();
            $table->string('situacion', 80)->nullable(); // Ej: "Definitivo", "Presunto"
            $table->date('fecha_publicacion')->nullable();
            $table->string('numero_dof', 30)->nullable(); // Número de DOF donde se publicó
            $table->timestamps();

            $table->unique('rfc');
        });

        // ── Artículo 69 (Incumplidos / Créditos firmes) ───────────────────────
        // Contribuyentes con créditos exigibles, condonaciones, cancelaciones, etc.
        Schema::create('sat_lista_69', function (Blueprint $table) {
            $table->id();
            $table->string('rfc', 20)->index();
            $table->string('nombre', 300)->nullable();
            $table->string('supuesto', 150)->nullable(); // Ej: "Crédito fiscal firme", etc.
            $table->date('fecha_publicacion')->nullable();
            $table->timestamps();

            $table->unique('rfc');
        });

        // ── Control de actualizaciones ────────────────────────────────────────
        Schema::create('sat_listas_log', function (Blueprint $table) {
            $table->id();
            $table->enum('lista', ['69b', '69']);
            $table->string('url', 500);
            $table->enum('resultado', ['ok', 'error']);
            $table->integer('registros_procesados')->default(0);
            $table->text('mensaje')->nullable();
            $table->timestamp('ejecutado_at')->useCurrent();
        });
    }

    public function down()
    {
        Schema::dropIfExists('sat_lista_69b');
        Schema::dropIfExists('sat_lista_69');
        Schema::dropIfExists('sat_listas_log');
    }
}

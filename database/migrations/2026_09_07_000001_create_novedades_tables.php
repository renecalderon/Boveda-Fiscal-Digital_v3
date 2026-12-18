<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateNovedadesTables extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // Novedades del sistema: lo que cambió y hay que contarle al usuario.
        // La vigencia se resuelve por fechas, sin cron que las desactive.
        Schema::create('novedades', function (Blueprint $table) {
            $table->id();
            $table->string('titulo');
            $table->string('slug')->unique();
            $table->string('resumen', 500)->nullable();
            $table->longText('contenido');

            // Valores en App\Enums\ImportanciaNovedad. Se guarda como string y
            // no como enum de MySQL para poder agregar niveles sin migración.
            $table->string('importancia', 20)->default('normal');

            // Texto libre a propósito: el catálogo de módulos difiere entre
            // Bóveda de Proveedores y Bóveda Fiscal.
            $table->string('modulo', 100)->nullable();
            $table->string('version', 30)->nullable();

            $table->dateTime('fecha_inicio');
            $table->dateTime('fecha_fin')->nullable();
            $table->boolean('activo')->default(true);

            // Segmentación: ambas en NULL significa "para todos". Deja lugar a
            // segmentar por empresa o sucursal más adelante sin tocar el esquema.
            $table->json('roles')->nullable();
            $table->json('usuarios')->nullable();

            // Auditoría mínima. Nullable para que borrar un usuario no
            // arrastre las novedades que publicó.
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // El popup y el historial siempre filtran por estas tres columnas.
            $table->index(['activo', 'fecha_inicio', 'fecha_fin'], 'nov_vigencia_idx');
            $table->index('importancia', 'nov_importancia_idx');
            $table->index('modulo', 'nov_modulo_idx');
        });

        // Qué ha hecho cada usuario con cada novedad. Un renglón por par, y
        // sólo cuando hay algo que registrar: la ausencia de renglón significa
        // que el usuario todavía no la ha visto.
        Schema::create('novedad_usuario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('novedad_id')->constrained('novedades')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            $table->timestamp('visto_en')->nullable();
            $table->timestamp('cerrado_en')->nullable();
            $table->boolean('no_mostrar_nuevamente')->default(false);
            $table->timestamps();

            $table->unique(['novedad_id', 'user_id'], 'nov_usuario_unique');
            // El cálculo de pendientes parte del usuario.
            $table->index(['user_id', 'no_mostrar_nuevamente'], 'nov_usuario_pendientes_idx');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('novedad_usuario');
        Schema::dropIfExists('novedades');
    }
}

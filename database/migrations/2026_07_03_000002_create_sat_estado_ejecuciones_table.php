<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSatEstadoEjecucionesTable extends Migration
{
    public function up()
    {
        Schema::create('sat_estado_ejecuciones', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('rfc', 20);
            $table->string('tipo', 20);                       // Emitidas | Recibidas
            $table->date('fecha_inicial');
            $table->date('fecha_final');
            $table->string('status', 20)->default('pending'); // pending|processing|completed|failed
            $table->unsignedInteger('normalizados')->default(0);
            $table->unsignedInteger('cancelados')->default(0);
            $table->text('mensaje')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('sat_estado_ejecuciones');
    }
}

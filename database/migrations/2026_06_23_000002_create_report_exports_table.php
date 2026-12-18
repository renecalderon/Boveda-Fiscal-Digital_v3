<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateReportExportsTable extends Migration
{
    public function up()
    {
        Schema::create('report_exports', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('tipo', 20);                 // emitidas | recibidas
            $table->string('rfc', 20);
            $table->string('razon_social')->nullable();
            $table->date('fecha_inicial');
            $table->date('fecha_final');
            $table->json('filtros')->nullable();
            $table->string('status', 20)->default('pending'); // pending|processing|completed|failed
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->unsignedInteger('rows')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('report_exports');
    }
}

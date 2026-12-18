<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateSatCredentialsTable extends Migration
{
    public function up()
    {
        Schema::create('sat_credentials', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('rfc', 20)->unique();
            // Contraseña de la FIEL cifrada con Laravel Crypt (cast 'encrypted').
            $table->text('password');
            // Rutas (o nombres de archivo) del certificado y la llave. Si son nulas
            // se resuelven como {config('sat.cert_path')}/{RFC}.cer|.key
            $table->string('cer_path')->nullable();
            $table->string('key_path')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('sat_credentials');
    }
}

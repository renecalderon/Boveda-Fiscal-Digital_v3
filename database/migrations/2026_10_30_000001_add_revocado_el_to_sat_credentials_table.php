<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddRevocadoElToSatCredentialsTable extends Migration
{
    /**
     * Fecha en que el SAT revocó la FIEL, según su OCSP (ValidadorFiel). Una
     * FIEL revocada sigue dentro de su vigencia y abre con su contraseña, así
     * que el listado no puede deducirla de valido_hasta: se guarda aparte.
     * Null = no revocada (o nunca consultada).
     */
    public function up()
    {
        Schema::table('sat_credentials', function (Blueprint $table) {
            $table->dateTime('revocado_el')->nullable()->after('valido_hasta');
        });
    }

    public function down()
    {
        Schema::table('sat_credentials', function (Blueprint $table) {
            $table->dropColumn('revocado_el');
        });
    }
}

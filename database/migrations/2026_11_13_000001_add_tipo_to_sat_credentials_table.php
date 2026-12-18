<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sat_credentials', function (Blueprint $table) {
            $table->dropUnique('sat_credentials_rfc_unique');
            $table->string('tipo', 10)->default('fiel')->after('rfc');
            $table->index(['rfc', 'tipo', 'activo'], 'sat_cred_rfc_tipo_activo_idx');
            $table->index(['rfc', 'tipo', 'numero_certificado'], 'sat_cred_rfc_tipo_serie_idx');
        });
    }

    public function down(): void
    {
        Schema::table('sat_credentials', function (Blueprint $table) {
            $table->dropIndex('sat_cred_rfc_tipo_activo_idx');
            $table->dropIndex('sat_cred_rfc_tipo_serie_idx');
            $table->dropColumn('tipo');
            $table->unique('rfc');
        });
    }
};

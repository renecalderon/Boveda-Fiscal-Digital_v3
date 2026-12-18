<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Habilitar la consulta del buzón PLD (SPPLD) pasa de la variable de entorno
 * PLD_RFCS_HABILITADOS a un campo por empresa. Para no cambiar el comportamiento
 * al desplegar, se habilitan las empresas que hoy estén en esa variable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas', function (Blueprint $table) {
            $table->boolean('pld_habilitado')->default(false);
            $table->dateTime('pld_habilitado_at')->nullable();
            $table->foreignId('pld_habilitado_por')->nullable()->constrained('users')->nullOnDelete();
        });

        $rfcs = array_values(array_filter(array_map(
            fn ($rfc) => strtoupper(trim($rfc)),
            explode(',', (string) env('PLD_RFCS_HABILITADOS', ''))
        )));
        if ($rfcs) {
            DB::table('empresas')->whereIn(DB::raw('UPPER(rfc)'), $rfcs)
                ->update(['pld_habilitado' => true, 'pld_habilitado_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('empresas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pld_habilitado_por');
            $table->dropColumn(['pld_habilitado', 'pld_habilitado_at']);
        });
    }
};

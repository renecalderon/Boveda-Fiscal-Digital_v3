<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddValidacionToSatCredentialsTable extends Migration
{
    /**
     * Datos que deja la validación de la FIEL al cargarla desde el módulo
     * "Credenciales FIEL". Se guardan desnormalizados del certificado para
     * poder listar vigencias y avisar de vencimientos sin tener que abrir los
     * archivos (que exigen la contraseña) en cada pantalla.
     */
    public function up()
    {
        Schema::table('sat_credentials', function (Blueprint $table) {
            $table->string('razon_social')->nullable()->after('rfc');
            $table->string('numero_certificado', 30)->nullable()->after('key_path');
            $table->dateTime('valido_desde')->nullable()->after('numero_certificado');
            $table->dateTime('valido_hasta')->nullable()->after('valido_desde');

            // Resultado de la última validación: cuándo se hizo, si la prueba
            // contra el portal del SAT pasó y el detalle para mostrarlo.
            $table->timestamp('validado_at')->nullable()->after('activo');
            $table->boolean('validacion_sat')->nullable()->after('validado_at');
            $table->text('validacion_mensaje')->nullable()->after('validacion_sat');

            // Quién la cargó por última vez (auditoría: la FIEL es la llave
            // fiscal de la empresa). Nullable para no arrastrar la credencial
            // si se elimina el usuario.
            $table->foreignId('cargada_por')->nullable()->after('validacion_mensaje')
                ->constrained('users')->nullOnDelete();

            // El listado ordena y filtra por vencimiento próximo.
            $table->index('valido_hasta', 'sat_cred_vigencia_idx');
        });
    }

    public function down()
    {
        Schema::table('sat_credentials', function (Blueprint $table) {
            $table->dropIndex('sat_cred_vigencia_idx');
            $table->dropConstrainedForeignId('cargada_por');
            $table->dropColumn([
                'razon_social', 'numero_certificado', 'valido_desde', 'valido_hasta',
                'validado_at', 'validacion_sat', 'validacion_mensaje',
            ]);
        });
    }
}

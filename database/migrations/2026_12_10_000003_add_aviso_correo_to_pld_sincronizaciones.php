<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Evidencia del aviso por correo de notificaciones PLD nuevas enviado al
 * terminar cada sincronización.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pld_sincronizaciones', function (Blueprint $table) {
            $table->dateTime('aviso_enviado_at')->nullable()->after('evidencia_sha256');
            $table->json('aviso_destinatarios')->nullable()->after('aviso_enviado_at');
            // Motivo de no envío o error (p. ej. "carga inicial", "sin destinatarios", fallo SMTP).
            $table->string('aviso_resultado', 500)->nullable()->after('aviso_destinatarios');
        });
    }

    public function down(): void
    {
        Schema::table('pld_sincronizaciones', function (Blueprint $table) {
            $table->dropColumn(['aviso_enviado_at', 'aviso_destinatarios', 'aviso_resultado']);
        });
    }
};

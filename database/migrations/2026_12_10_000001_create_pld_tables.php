<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo "Notificaciones PLD": réplica local del módulo Notificaciones del
 * SPPLD (sppld.sat.gob.mx). Todo en MySQL; los binarios de los adjuntos viven
 * en storage/app/pld/ y aquí sólo su referencia.
 *
 * OJO legal: según el propio SPPLD, "se considerarán por efectuadas las
 * notificaciones el día en que consultes este módulo". Cada sincronización es
 * por tanto una consulta formal; pld_sincronizaciones.consulta_sat_at es la
 * evidencia de esa consulta.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Cada consulta al SPPLD (manual o programada) por empresa.
        Schema::create('pld_sincronizaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('rfc', 13);

            // Quién la lanzó; NULL = proceso programado.
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('origen', 20)->default('manual');          // manual | programada
            $table->string('estado', 20)->default('pendiente');       // App\Enums\EstadoSincronizacionPld
            $table->unsignedTinyInteger('intentos')->default(0);

            $table->dateTime('iniciada_at')->nullable();
            $table->dateTime('finalizada_at')->nullable();

            // Momento exacto del GET al listado: fecha legal de la consulta.
            $table->dateTime('consulta_sat_at')->nullable();
            // Aviso global "Tiene notificaciones pendientes" de la página de
            // inicio; el SPPLD no reporta estado de lectura por renglón.
            $table->boolean('aviso_pendientes')->nullable();

            $table->unsignedInteger('comunicados_encontrados')->default(0);
            $table->unsignedInteger('oficios_encontrados')->default(0);
            $table->unsignedInteger('notificaciones_nuevas')->default(0);
            $table->unsignedInteger('adjuntos_descargados')->default(0);

            // Copia del HTML del listado tal como lo entregó el SAT (evidencia).
            $table->string('evidencia_ruta', 255)->nullable();
            $table->char('evidencia_sha256', 64)->nullable();

            $table->text('mensaje_error')->nullable();
            $table->timestamps();

            $table->index(['empresa_id', 'created_at'], 'pld_sinc_empresa_idx');
            $table->index(['estado', 'created_at'], 'pld_sinc_estado_idx');
        });

        // Una notificación (comunicado u oficio) del buzón de una empresa.
        Schema::create('pld_notificaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->string('rfc', 13);

            // Sección del SPPLD: comunicado (#tablaComunicados) u oficio (#tablaOficios).
            $table->string('seccion', 20);
            // Folio del SAT ("#"). Los comunicados de la UIF son masivos: el
            // mismo folio aparece en el buzón de muchas empresas.
            $table->string('folio_sat', 30);
            $table->string('remitente', 255)->nullable();   // Autoridad emisora / Unidad Administrativa
            $table->string('asunto', 1000)->nullable();
            $table->date('fecha_emision')->nullable();

            // Sólo se obtendría con "Abrir" (efecto legal): queda NULL a propósito.
            $table->longText('contenido')->nullable();

            // Seguimiento interno de Bóveda; NO es el estado de lectura del SAT.
            $table->string('estado_revision', 20)->default('nueva');  // App\Enums\EstadoRevisionPld
            $table->foreignId('revisada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('revisada_at')->nullable();
            $table->text('notas_revision')->nullable();

            $table->foreignId('primera_sincronizacion_id')->nullable()->constrained('pld_sincronizaciones')->nullOnDelete();
            $table->foreignId('ultima_sincronizacion_id')->nullable()->constrained('pld_sincronizaciones')->nullOnDelete();
            $table->dateTime('detectada_at')->nullable();   // primera vez que apareció en una consulta
            $table->dateTime('vista_sat_at')->nullable();   // última consulta en que seguía listada

            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['empresa_id', 'seccion', 'folio_sat'], 'pld_notif_empresa_folio_uq');
            $table->index(['empresa_id', 'fecha_emision'], 'pld_notif_empresa_fecha_idx');
            $table->index(['estado_revision', 'empresa_id'], 'pld_notif_revision_idx');
            $table->index('rfc', 'pld_notif_rfc_idx');
        });

        // Binario de un adjunto, deduplicado por contenido: los comunicados
        // masivos traen el mismo archivo para todas las empresas.
        Schema::create('pld_documentos', function (Blueprint $table) {
            $table->id();
            $table->char('hash_sha256', 64)->unique('pld_doc_hash_uq');
            $table->string('ruta_storage', 255);     // relativa al disco local: pld/xx/hash.ext
            $table->unsignedBigInteger('tamano');
            $table->string('mime_type', 150)->nullable();
            $table->string('extension', 20)->nullable();
            $table->timestamps();
        });

        // Adjunto listado en una notificación ("Archivos adjuntos").
        Schema::create('pld_notificacion_documentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notificacion_id')->constrained('pld_notificaciones')->cascadeOnDelete();
            $table->string('nombre_original', 500);
            // NULL mientras no se haya descargado.
            $table->foreignId('documento_id')->nullable()->constrained('pld_documentos')->restrictOnDelete();
            $table->dateTime('descargado_at')->nullable();
            $table->string('error_descarga', 500)->nullable();
            $table->timestamps();

            $table->unique(['notificacion_id', 'nombre_original'], 'pld_notif_doc_uq');
        });

        // Bitácora de quién consulta notificaciones y descarga documentos.
        Schema::create('pld_accesos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('notificacion_id')->nullable()->constrained('pld_notificaciones')->nullOnDelete();
            $table->foreignId('notificacion_documento_id')->nullable()->constrained('pld_notificacion_documentos')->nullOnDelete();
            $table->string('accion', 30);   // ver | descargar | cambiar_estado | sincronizar
            $table->string('detalle', 255)->nullable();
            $table->string('ip', 45)->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->index(['empresa_id', 'created_at'], 'pld_acc_empresa_idx');
            $table->index(['notificacion_id', 'created_at'], 'pld_acc_notif_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pld_accesos');
        Schema::dropIfExists('pld_notificacion_documentos');
        Schema::dropIfExists('pld_documentos');
        Schema::dropIfExists('pld_notificaciones');
        Schema::dropIfExists('pld_sincronizaciones');
    }
};

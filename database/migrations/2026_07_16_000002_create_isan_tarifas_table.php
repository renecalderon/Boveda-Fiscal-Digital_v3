<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tarifa del ISAN (Impuesto Sobre Automóviles Nuevos) por año, según la circular
 * anual de la AMDA (basada en el DOF). Sustituye el switch hardcodeado de
 * app/Helpers/isan.php (ObtenerBaseISAN): los valores se cargan/editan aquí y el
 * cálculo los lee vía App\Services\IsanTarifaService.
 *
 * Los 5 tramos de la tarifa se guardan en la columna JSON `tramos`. Los valores
 * escalares (exención total y rango del 50% del Art. 8º fr. II; límite y tasa de
 * la reducción del 7% para autos de lujo) van en columnas propias.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('isan_tarifas', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('anio')->unique();

            // Art. 8º fracción II de la Ley Federal del ISAN.
            $table->decimal('exencion_total', 14, 2);      // 1er párrafo: exención total (LimiteNoPagoISAN)
            $table->decimal('reduccion50_desde', 14, 2);   // 2º párrafo, desde (LimiteInferior50)
            $table->decimal('reduccion50_hasta', 14, 2);   // 2º párrafo, hasta (LimiteSuperior50)
            $table->decimal('tasa_reduccion50', 6, 4)->default(0.5);

            // Reducción del 7% para autos con precio superior al límite (nota de la tarifa).
            $table->decimal('limite_reduccion7', 14, 2);   // LimiteExcepcion
            $table->decimal('tasa_reduccion7', 6, 4)->default(0.07);

            // 5 tramos: [{orden, limite_inferior, limite_superior|null, cuota_fija, tasa}]
            $table->json('tramos');

            $table->string('archivo_pdf')->nullable();      // circular AMDA (disco public)
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('isan_tarifas');
    }
};
